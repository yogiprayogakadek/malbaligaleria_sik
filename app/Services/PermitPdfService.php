<?php

namespace App\Services;

use App\Exceptions\OfficialDocumentIntegrityException;
use App\Models\AuditLog;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateSetting;
use App\Models\LoadingPermit;
use App\Models\OfficialDocumentVersion;
use App\Models\User;
use App\Models\WorkPermit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;

class PermitPdfService
{
    public function __construct(
        private readonly PermitDocxRenderer $docxRenderer,
        private readonly OfficialLetterCodeService $letterCodes,
    ) {}

    public function loadingPermit(LoadingPermit $permit): Response
    {
        return $this->loadingPermitResponse($permit, false);
    }

    public function loadingPermitInline(LoadingPermit $permit): Response
    {
        return $this->loadingPermitResponse($permit, true);
    }

    public function workPermit(WorkPermit $permit): Response
    {
        return $this->workPermitResponse($permit, false);
    }

    public function workPermitInline(WorkPermit $permit): Response
    {
        return $this->workPermitResponse($permit, true);
    }

    private function loadingPermitResponse(LoadingPermit $permit, bool $inline): Response
    {
        $document = $this->ensureLoadingPermit($permit);
        $filename = $this->filename('loading-unloading', $permit->permit_number);

        return $this->documentResponse($document, $filename, $inline);
    }

    private function workPermitResponse(WorkPermit $permit, bool $inline): Response
    {
        $document = $this->ensureWorkPermit($permit);
        $filename = $this->filename($permit->isEventPermit() ? 'izin-event' : 'izin-kerja', $permit->permit_number);

        return $this->documentResponse($document, $filename, $inline);
    }

    public function sealLoadingPermit(LoadingPermit $permit): LoadingPermit
    {
        abort_unless($permit->status === 'approved' && ! $permit->revoked_at, 409, 'Surat loading belum dapat diterbitkan.');

        return $this->seal(
            $permit->loadMissing('reviewer'),
            'loading',
            fn (LoadingPermit $sealedPermit): string => $this->renderLoading($sealedPermit),
        );
    }

    public function sealWorkPermit(WorkPermit $permit): WorkPermit
    {
        abort_unless(in_array($permit->status, ['approved', 'completed', 'refund_processing', 'refunded'], true) && ! $permit->revoked_at, 409, 'Surat izin kerja belum dapat diterbitkan.');

        $type = $permit->isEventPermit() ? 'event' : 'work';
        $view = $permit->isEventPermit() ? 'pdf.event-permit' : 'pdf.work-permit';

        return $this->seal(
            $permit->loadMissing(['workers', 'reviewer']),
            $type,
            fn (WorkPermit $sealedPermit): string => $this->renderWork($sealedPermit, $type, $view),
        );
    }

    public function reissueLoadingPermit(LoadingPermit $permit, User $admin, string $reason): LoadingPermit
    {
        return $this->reissue(
            $permit,
            $admin,
            $reason,
            'loading',
            ['reviewer'],
            fn (LoadingPermit $reissued): string => $this->renderLoading($reissued),
        );
    }

    public function reissueWorkPermit(WorkPermit $permit, User $admin, string $reason): WorkPermit
    {
        $type = $permit->isEventPermit() ? 'event' : 'work';
        $view = $permit->isEventPermit() ? 'pdf.event-permit' : 'pdf.work-permit';

        return $this->reissue(
            $permit,
            $admin,
            $reason,
            $type,
            ['workers', 'reviewer'],
            fn (WorkPermit $reissued): string => $this->renderWork($reissued, $type, $view),
        );
    }

    private function renderLoading(LoadingPermit $permit): string
    {
        return $this->renderSelected(
            'loading',
            fn (): string => $this->docxRenderer->loading($permit, DocumentTemplateSetting::current()),
            fn (): string => Pdf::loadView('pdf.loading-permit', [
                'permit' => $permit,
                ...$this->assets(
                    route('scanner.verify', ['token' => $permit->barcode_token]),
                    route('permit-approvals.verify', ['documentId' => $permit->official_document_id]),
                ),
            ])->setPaper('a4')->output(),
        );
    }

    private function renderWork(WorkPermit $permit, string $type, string $view): string
    {
        return $this->renderSelected(
            $type,
            fn (): string => $this->docxRenderer->work($permit, DocumentTemplateSetting::current()),
            fn (): string => Pdf::loadView($view, [
                'permit' => $permit,
                ...$this->assets(
                    route('scanner.verify', ['token' => $permit->official_scan_token ?: $permit->public_token]),
                    route('permit-approvals.verify', ['documentId' => $permit->official_document_id]),
                ),
            ])->setPaper('a4')->output(),
            filled($permit->loading_material_description) ? ['other_work_type'] : [],
        );
    }

    private function renderSelected(string $type, callable $libreOffice, callable $default, array $additionalPlaceholders = []): string
    {
        $setting = DocumentTemplateSetting::current();
        if (! $setting->usesLibreOfficeFor($type)) {
            return $default();
        }

        $template = DocumentTemplate::activeFor($type);
        $missingPlaceholders = array_diff(['letter_code', ...$additionalPlaceholders], $template?->placeholders ?? []);
        if ($template && $missingPlaceholders !== []) {
            if ($setting->fallback_enabled) {
                return $default();
            }

            $placeholder = reset($missingPlaceholders);
            throw new RuntimeException('Template DOCX aktif belum memiliki placeholder ${'.$placeholder.'}. Perbarui template sebelum menerbitkan surat.');
        }

        $circuitKey = 'document-converter:unavailable';
        if (Cache::has($circuitKey)) {
            if ($setting->fallback_enabled) {
                return $default();
            }

            throw new RuntimeException('Layanan dokumen sedang dalam masa pemulihan.');
        }

        try {
            return $libreOffice();
        } catch (Throwable $exception) {
            Cache::put($circuitKey, true, now()->addSeconds((int) config('document-templates.circuit_breaker_seconds', 60)));
            Log::error('Konversi template DOCX gagal.', [
                'permit_type' => $type,
                'fallback_enabled' => $setting->fallback_enabled,
                'exception' => $exception->getMessage(),
            ]);

            if ($setting->fallback_enabled) {
                return $default();
            }

            if (str_contains($exception->getMessage(), '${letter_code}')) {
                throw new RuntimeException('Template DOCX aktif belum memiliki placeholder ${letter_code}. Perbarui template sebelum menerbitkan surat.', previous: $exception);
            }

            throw new RuntimeException('Surat belum dapat diterbitkan karena layanan converter tidak tersedia.', previous: $exception);
        }
    }

    public function assertLoadingPermitIntegrity(LoadingPermit $permit): LoadingPermit
    {
        return $this->ensureLoadingPermit($permit);
    }

    public function assertWorkPermitIntegrity(WorkPermit $permit): WorkPermit
    {
        return $this->ensureWorkPermit($permit);
    }

    private function ensureLoadingPermit(LoadingPermit $permit): LoadingPermit
    {
        return DB::transaction(function () use ($permit): LoadingPermit {
            $locked = LoadingPermit::query()->lockForUpdate()->findOrFail($permit->id);

            return $this->hasDocumentMetadata($locked)
                ? $this->verify($locked)
                : $this->sealLoadingPermit($locked);
        });
    }

    private function ensureWorkPermit(WorkPermit $permit): WorkPermit
    {
        return DB::transaction(function () use ($permit): WorkPermit {
            $locked = WorkPermit::query()->lockForUpdate()->findOrFail($permit->id);

            return $this->hasDocumentMetadata($locked)
                ? $this->verify($locked)
                : $this->sealWorkPermit($locked);
        });
    }

    private function seal(LoadingPermit|WorkPermit $permit, string $type, callable $renderer): LoadingPermit|WorkPermit
    {
        if ($this->hasAnyDocumentMetadata($permit)) {
            return $this->verify($permit);
        }

        $storedPath = null;
        $letterCode = null;
        $permit->official_document_id = (string) Str::uuid();
        try {
            $letterCode = $this->letterCodes->issue($permit, $permit->official_document_id);
            $permit->setRelation('activeLetterCode', $letterCode);
            $permit->official_approved_by_division = $this->approvalDivision($permit);
            $permit->official_approved_by_name = $permit->reviewer?->name ?: 'Validator '.$permit->official_approved_by_division;
            $content = $renderer($permit);
            $hash = hash('sha256', $content);
            $storedPath = "permits/official/{$type}/{$permit->id}-{$hash}.pdf";

            if (! Storage::disk('local')->put($storedPath, $content)) {
                throw new RuntimeException('Dokumen resmi gagal disimpan.');
            }

            $permit->official_document_path = $storedPath;
            $permit->official_document_sha256 = $hash;
            $permit->official_document_issued_at = now();
            $permit->save();

            return $permit;
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            if ($letterCode) {
                $letterCode->delete();
            }

            throw $exception;
        }
    }

    /**
     * @param  array<int, string>  $relations
     * @param  callable(LoadingPermit|WorkPermit): string  $renderer
     */
    private function reissue(LoadingPermit|WorkPermit $permit, User $admin, string $reason, string $type, array $relations, callable $renderer): LoadingPermit|WorkPermit
    {
        $newPath = null;

        try {
            return DB::transaction(function () use ($permit, $admin, $reason, $type, $relations, $renderer, &$newPath): LoadingPermit|WorkPermit {
                $model = $permit instanceof LoadingPermit ? LoadingPermit::class : WorkPermit::class;
                $locked = $model::query()->lockForUpdate()->findOrFail($permit->id);
                abort_if($locked->revoked_at, 409, 'Surat izin yang telah dicabut tidak dapat diterbitkan ulang.');
                abort_unless(
                    $locked instanceof LoadingPermit
                        ? $locked->status === 'approved'
                        : in_array($locked->status, ['approved', 'completed', 'refund_processing', 'refunded'], true),
                    409,
                    'Surat resmi belum tersedia untuk diterbitkan ulang.',
                );
                $this->verify($locked);
                $locked->loadMissing($relations);

                $version = (int) OfficialDocumentVersion::query()
                    ->where('permit_type', $type)
                    ->where('permit_id', $locked->id)
                    ->lockForUpdate()
                    ->max('version') + 1;
                $newDocumentId = (string) Str::uuid();
                $scanToken = Str::random(64);
                $oldLetterCode = $locked->letter_code;

                OfficialDocumentVersion::query()->create([
                    'permit_type' => $type,
                    'permit_id' => $locked->id,
                    'version' => $version,
                    'permit_number' => $locked->permit_number,
                    'document_id' => $locked->official_document_id,
                    'letter_code' => $oldLetterCode,
                    'storage_path' => $locked->official_document_path,
                    'sha256' => $locked->official_document_sha256,
                    'issued_at' => $locked->official_document_issued_at,
                    'approved_by_name' => $locked->official_approved_by_name,
                    'approved_by_division' => $locked->official_approved_by_division,
                    'replaced_at' => now(),
                    'replaced_by' => $admin->id,
                    'replacement_reason' => $reason,
                    'replacement_document_id' => $newDocumentId,
                ]);

                $locked->forceFill(['official_document_id' => $newDocumentId]);
                if ($locked instanceof LoadingPermit) {
                    $locked->forceFill(['barcode_token' => $scanToken]);
                } else {
                    $locked->forceFill(['official_scan_token' => $scanToken]);
                }
                $newLetterCode = $this->letterCodes->rotate($locked, $newDocumentId);
                $locked->setRelation('activeLetterCode', $newLetterCode);

                $content = $renderer($locked)."\n% MBG-DOCUMENT-ID: {$newDocumentId}\n";
                $hash = hash('sha256', $content);
                $newPath = "permits/official/{$type}/{$locked->id}-{$hash}.pdf";
                if (! Storage::disk('local')->put($newPath, $content)) {
                    throw new RuntimeException('Dokumen pengganti gagal disimpan.');
                }

                $updates = [
                    'official_document_id' => $newDocumentId,
                    'official_document_path' => $newPath,
                    'official_document_sha256' => $hash,
                    'official_document_issued_at' => now(),
                    'updated_at' => now(),
                ];
                $updates[$locked instanceof LoadingPermit ? 'barcode_token' : 'official_scan_token'] = $scanToken;
                $model::query()->whereKey($locked->id)->update($updates);

                AuditLog::query()->create([
                    'actor_id' => $admin->id,
                    'event' => 'official_document_reissued',
                    'auditable_type' => $model,
                    'auditable_id' => $locked->id,
                    'route_name' => request()->route()?->getName(),
                    'request_method' => request()->method(),
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'old_values' => [
                        'document_id' => $locked->getOriginal('official_document_id'),
                        'sha256' => $locked->getOriginal('official_document_sha256'),
                    ],
                    'new_values' => [
                        'document_id' => $newDocumentId,
                        'sha256' => $hash,
                        'reason' => $reason,
                    ],
                ]);

                return $model::query()->findOrFail($locked->id);
            }, 3);
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }

            throw $exception;
        }
    }

    private function verify(LoadingPermit|WorkPermit $permit): LoadingPermit|WorkPermit
    {
        if (! $this->hasDocumentMetadata($permit)) {
            $this->integrityFailure($permit, 'metadata_incomplete');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($permit->official_document_path)) {
            $this->integrityFailure($permit, 'file_missing');
        }

        $actualHash = hash('sha256', $disk->get($permit->official_document_path));
        if (! hash_equals($permit->official_document_sha256, $actualHash)) {
            $this->integrityFailure($permit, 'hash_mismatch');
        }

        return $permit;
    }

    private function hasDocumentMetadata(LoadingPermit|WorkPermit $permit): bool
    {
        return filled($permit->official_document_id)
            && filled($permit->official_document_path)
            && filled($permit->official_document_sha256)
            && $permit->official_document_issued_at !== null;
    }

    private function hasAnyDocumentMetadata(LoadingPermit|WorkPermit $permit): bool
    {
        return filled($permit->official_document_id)
            || filled($permit->official_document_path)
            || filled($permit->official_document_sha256)
            || $permit->official_document_issued_at !== null;
    }

    private function integrityFailure(LoadingPermit|WorkPermit $permit, string $reason): never
    {
        Log::critical('Integritas dokumen resmi gagal diverifikasi.', [
            'permit_type' => $permit instanceof LoadingPermit ? 'loading' : ($permit->isEventPermit() ? 'event' : 'work'),
            'permit_id' => $permit->id,
            'document_id' => $permit->official_document_id,
            'reason' => $reason,
        ]);

        throw new OfficialDocumentIntegrityException;
    }

    private function documentResponse(LoadingPermit|WorkPermit $permit, string $filename, bool $inline): Response
    {
        $content = Storage::disk('local')->get($permit->official_document_path);
        $disposition = $inline ? 'inline' : 'attachment';

        return $this->secureDownload(response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'X-Document-Id' => $permit->official_document_id,
            'X-Document-SHA256' => $permit->official_document_sha256,
        ]));
    }

    private function assets(string $verificationUrl, string $approvalVerificationUrl): array
    {
        $logo = base64_encode((string) file_get_contents(public_path('logo.png')));

        return [
            'logoDataUri' => "data:image/png;base64,{$logo}",
            'qrDataUri' => $this->qrDataUri($verificationUrl),
            'validatorQrDataUri' => $this->qrDataUri($approvalVerificationUrl),
        ];
    }

    private function qrDataUri(string $url): string
    {
        $qrCode = (string) QrCode::format('svg')
            ->errorCorrection('H')
            ->size(116)
            ->margin(0)
            ->generate($url);

        return 'data:image/svg+xml;base64,'.base64_encode($qrCode);
    }

    private function approvalDivision(LoadingPermit|WorkPermit $permit): string
    {
        if ($permit instanceof LoadingPermit) {
            return 'Tenant Relationship';
        }

        if ($permit->isEventPermit()) {
            return 'Event Promotion';
        }

        return $permit->assigned_division === 'MEP' ? 'Engineering' : (string) $permit->assigned_division;
    }

    private function filename(string $type, string $permitNumber): string
    {
        return 'surat-'.$type.'-'.Str::slug(str_replace('/', '-', $permitNumber)).'.pdf';
    }

    private function secureDownload(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
