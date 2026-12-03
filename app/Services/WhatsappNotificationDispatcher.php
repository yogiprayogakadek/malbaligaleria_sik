<?php

namespace App\Services;

use App\Jobs\SendWhatsappMessage;
use App\Models\LoadingPermit;
use App\Models\SecurityGateEvent;
use App\Models\SecurityOfficer;
use App\Models\User;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappSetting;
use App\Models\WorkPermit;
use App\Support\ApplicantStatusUrl;
use App\Support\IndonesianPhoneNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

class WhatsappNotificationDispatcher
{
    public function gateEvidence(LoadingPermit $permit, SecurityGateEvent $event, SecurityOfficer $officer, ?User $reviewer): bool
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active
            || ! $reviewer?->whatsapp_notifications_enabled
            || ! $reviewer->canValidateDivision('TR')
            || ! IndonesianPhoneNumber::normalize($reviewer->phone)) {
            return false;
        }

        $movement = $event->event === 'check_in' ? 'Barang Masuk' : 'Barang Keluar';
        $quantity = $event->item_quantity ? " · Jumlah: {$event->item_quantity} {$permit->item_unit}" : '';
        $note = $event->security_note ? ' · Catatan: '.mb_substr($event->security_note, 0, 180) : '';
        $timeLabel = $event->is_supplemental ? 'Waktu unggah' : 'Waktu';
        $message = $this->message(
            $event->is_supplemental ? 'Foto Masuk Pelengkap' : "Foto Bukti {$movement}",
            $permit->permit_number,
            $permit->status_label,
            "Tenant: {$permit->tenant_name} · Petugas: {$officer->name}{$quantity}{$note} · {$timeLabel}: ".$event->occurred_at->format('d M Y, H:i').' WITA',
            route('tr.loading-evidence.index', ['q' => $permit->permit_number]),
        );

        $this->dispatchStaff(
            $reviewer,
            'loading',
            $permit->id,
            "gate_evidence_uploaded_{$event->id}",
            $message,
            0,
        );

        return true;
    }

    public function securityOfficerCredentials(SecurityOfficer $officer, string $pin, string $event = 'credentials_created', int $delaySeconds = 0): bool
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active || ! $officer->is_active || ! IndonesianPhoneNumber::normalize($officer->whatsapp)) {
            return false;
        }

        $message = implode("\n", [
            '*Mal Bali Galeria*',
            'Akses Scanner Security',
            '',
            "Halo {$officer->name}, berikut akses scanner untuk digunakan selama bertugas:",
            "Username / Nomor ID: {$officer->officer_id}",
            "PIN: {$pin}",
            '',
            'Buka scanner: '.route('scanner.index'),
            '',
            'PIN bersifat rahasia. Jangan teruskan pesan ini kepada orang lain.',
            'Pesan otomatis. Jangan membalas pesan ini.',
        ]);

        $this->queue(
            "security-officer:{$officer->id}:{$event}:".hash('sha256', $pin),
            null,
            'security_officer',
            $officer->id,
            $event,
            'security_officer',
            $officer->name,
            $officer->whatsapp,
            $message,
            max(0, $delaySeconds),
        );

        return true;
    }

    public function passwordReset(User $user, string $url): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active || ! IndonesianPhoneNumber::normalize($user->phone)) {
            return;
        }

        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
        $message = implode("\n", [
            '*Mal Bali Galeria*',
            'Pengaturan ulang kata sandi',
            '',
            "Halo {$user->name}, buka tautan berikut untuk membuat kata sandi baru:",
            $url,
            '',
            "Tautan hanya dapat digunakan satu kali dan berlaku selama {$minutes} menit.",
            'Abaikan pesan ini jika Anda tidak meminta pengaturan ulang.',
        ]);

        $this->queue(
            'password-reset:'.$user->id.':'.hash('sha256', $url),
            $user->id,
            'account',
            $user->id,
            'password_reset',
            'account',
            $user->name,
            $user->phone,
            $message,
            0,
        );
    }

    public function passwordChanged(User $user): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active || ! IndonesianPhoneNumber::normalize($user->phone)) {
            return;
        }

        $message = implode("\n", [
            '*Mal Bali Galeria*',
            'Kata sandi akun telah diubah',
            '',
            "Halo {$user->name}, kata sandi akun Portal Perizinan baru saja diubah.",
            'Seluruh sesi dan perangkat terpercaya sebelumnya telah dicabut.',
            'Segera hubungi administrator apabila Anda tidak melakukan perubahan ini.',
        ]);

        $this->queue(
            'password-changed:'.$user->id.':'.$user->password_changed_at?->timestamp,
            $user->id,
            'account',
            $user->id,
            'password_changed',
            'account',
            $user->name,
            $user->phone,
            $message,
            0,
        );
    }

    public function loading(LoadingPermit $permit, string $event, string $title, string $body): void
    {
        $this->loadingApplicant($permit, $event, $title, $body);
        $this->loadingStaff($permit, $event, $title, $body);
    }

    public function loadingApplicant(LoadingPermit $permit, string $event, string $title, string $body): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active) {
            return;
        }

        $this->dispatchApplicant(
            $setting,
            'loading',
            $permit->id,
            $event,
            $permit->applicant_name,
            $permit->applicant_phone,
            $this->message($title, $permit->permit_number, $permit->status_label, $body, ApplicantStatusUrl::loading($permit)),
        );
    }

    public function loadingStaff(LoadingPermit $permit, string $event, string $title, string $body): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active) {
            return;
        }

        $this->loadingRecipients()->each(function (User $user, int $index) use ($permit, $event, $title, $body): void {
            $this->dispatchStaff(
                $user,
                'loading',
                $permit->id,
                $event,
                $this->message(
                    $title,
                    $permit->permit_number,
                    $permit->status_label,
                    $body,
                    $this->loadingStaffUrl($user, $permit),
                ),
                $index,
            );
        });
    }

    public function work(WorkPermit $permit, string $event, string $title, string $body): void
    {
        $this->workApplicant($permit, $event, $title, $body);
        $this->workStaff($permit, $event, $title, $body);
    }

    public function workApplicant(WorkPermit $permit, string $event, string $title, string $body): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active) {
            return;
        }

        $this->dispatchApplicant(
            $setting,
            'work',
            $permit->id,
            $event,
            $permit->applicant_name,
            $permit->applicant_phone,
            $this->message($title, $permit->permit_number, $permit->status_label, $body, ApplicantStatusUrl::work($permit)),
        );
    }

    public function workStaff(WorkPermit $permit, string $event, string $title, string $body, bool $includeObservers = true, ?string $division = null): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active) {
            return;
        }

        $parameters = ['token' => $permit->public_token];
        if ($division !== null && $division !== $permit->assigned_division) {
            $parameters['workspace'] = $division;
        }
        $staffMessage = $this->message($title, $permit->permit_number, $permit->status_label, $body, route('staff.work-permits.show', $parameters));
        $this->workRecipients($division ?? $permit->actionDivision() ?? $permit->assigned_division, $includeObservers)->each(fn (User $user, int $index) => $this->dispatchStaff(
            $user,
            'work',
            $permit->id,
            $event,
            $staffMessage,
            $index,
        ));
    }

    public function slaStaff(LoadingPermit|WorkPermit $permit, Collection $recipients, string $event, string $title, string $body): void
    {
        $setting = WhatsappSetting::current();
        if (! $setting?->is_active) {
            return;
        }

        $permitType = $permit instanceof LoadingPermit ? 'loading' : ($permit->isEventPermit() ? 'event' : 'work');
        $url = fn (User $user): string => $permit instanceof LoadingPermit
            ? $this->loadingStaffUrl($user, $permit)
            : route('staff.work-permits.show', $permit->public_token);

        $recipients->where('whatsapp_notifications_enabled', true)->values()->each(
            fn (User $user, int $index) => $this->dispatchStaff(
                $user,
                $permitType,
                $permit->id,
                $event,
                $this->message($title, $permit->permit_number, $permit->status_label, $body, $url($user)),
                $index,
            )
        );
    }

    private function dispatchApplicant(
        WhatsappSetting $setting,
        string $permitType,
        int $permitId,
        string $event,
        string $name,
        ?string $phone,
        string $message,
    ): void {
        if (! $setting->notify_applicants || ! IndonesianPhoneNumber::normalize($phone)) {
            return;
        }

        $this->queue(
            "{$permitType}:{$permitId}:{$event}:applicant",
            null,
            $permitType,
            $permitId,
            $event,
            'applicant',
            $name,
            $phone,
            $message,
            0,
        );
    }

    private function dispatchStaff(User $user, string $permitType, int $permitId, string $event, string $message, int $index): void
    {
        if (! IndonesianPhoneNumber::normalize($user->phone)) {
            return;
        }

        $this->queue(
            "{$permitType}:{$permitId}:{$event}:staff:{$user->id}",
            $user->id,
            $permitType,
            $permitId,
            $event,
            'staff',
            $user->name,
            $user->phone,
            $message,
            ($index + 1) * 3,
        );
    }

    private function queue(
        string $uniqueKey,
        ?int $userId,
        string $permitType,
        int $permitId,
        string $event,
        string $recipientKind,
        ?string $recipientName,
        string $phone,
        string $message,
        int $delaySeconds,
    ): void {
        try {
            $log = WhatsappMessageLog::firstOrCreate(
                ['unique_key' => hash('sha256', $uniqueKey)],
                [
                    'user_id' => $userId,
                    'permit_type' => $permitType,
                    'permit_id' => $permitId,
                    'event' => $event,
                    'recipient_kind' => $recipientKind,
                    'recipient_name' => $recipientName,
                    'recipient_phone' => IndonesianPhoneNumber::normalize($phone),
                    'recipient_phone_hash' => hash('sha256', (string) IndonesianPhoneNumber::normalize($phone)),
                    'message' => $message,
                    'status' => 'queued',
                ],
            );
        } catch (UniqueConstraintViolationException) {
            return;
        }

        if (! $log->wasRecentlyCreated) {
            return;
        }

        SendWhatsappMessage::dispatch($log->id)
            ->delay(now()->addSeconds($delaySeconds))
            ->afterCommit();
    }

    private function loadingRecipients(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where('whatsapp_notifications_enabled', true)
            ->where(function ($query): void {
                $query->whereIn('role', ['admin', 'secretary'])
                    ->orWhere(function ($validator): void {
                        $validator->validatorForDivision('TR');
                    });
            })
            ->orderBy('id')
            ->get();
    }

    private function loadingStaffUrl(User $user, LoadingPermit $permit): string
    {
        return match (true) {
            $user->isAdmin() => route('admin.loading.show', $permit->permit_number),
            $user->isSecretary() => route('secretary.loading.show', $permit->permit_number),
            default => route('tr.show', $permit->permit_number),
        };
    }

    private function workRecipients(string $division, bool $includeObservers): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where('whatsapp_notifications_enabled', true)
            ->where(function ($query) use ($division, $includeObservers): void {
                $query->where(fn ($validator) => $validator->validatorForDivision($division));
                if ($includeObservers) {
                    $query->orWhereIn('role', ['admin', 'secretary']);
                }
            })
            ->orderBy('id')
            ->get();
    }

    private function message(string $title, string $permitNumber, string $status, string $body, ?string $url): string
    {
        $clean = fn (string $value): string => trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));
        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
        $normalizedBody = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $normalizedBody);
        $bodyLines = array_map(
            fn (string $line): string => trim($line),
            explode("\n", $normalizedBody),
        );
        $lines = [
            '*Mal Bali Galeria*',
            $clean($title),
            '',
            'Nomor: '.$clean($permitNumber),
            'Status: '.$clean($status),
        ];
        array_push($lines, ...$bodyLines);

        if ($url) {
            $lines[] = '';
            $lines[] = 'Buka detail: '.$url;
        }

        $lines[] = '';
        $lines[] = 'Pesan otomatis. Jangan membalas pesan ini.';

        return implode("\n", $lines);
    }
}
