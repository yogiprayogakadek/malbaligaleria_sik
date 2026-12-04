<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SecurityOfficer;
use App\Models\User;
use App\Support\WatermarkedPdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParserException;
use Throwable;

class SensitiveDocumentResponse
{
    private const MAX_IMAGE_PIXELS = 40_000_000;

    public function make(string $path, User|SecurityOfficer $viewer, Model $permit, string $documentKind, bool $imageOnly = false): Response
    {
        $absolutePath = Storage::disk('local')->path($path);
        $watermark = $this->watermarkText($viewer);
        $logoWatermark = null;
        $watermarkApplied = true;
        $watermarkFallback = null;

        try {
            $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
            if ($imageOnly && ! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw new RuntimeException('unsupported_identity_image_type');
            }
            $logoWatermark = $this->createLogoWatermark();
            [$content, $responseMime, $extension] = match ($mimeType) {
                'application/pdf' => $this->resolvePdfContent($absolutePath, $watermark, $logoWatermark, $watermarkApplied, $watermarkFallback),
                'image/jpeg' => [$this->watermarkImage($absolutePath, $watermark, $logoWatermark, 'jpeg'), 'image/jpeg', 'jpg'],
                'image/png' => [$this->watermarkImage($absolutePath, $watermark, $logoWatermark, 'png'), 'image/png', 'png'],
                'image/webp' => [$this->watermarkImage($absolutePath, $watermark, $logoWatermark, 'webp'), 'image/webp', 'webp'],
                default => throw new RuntimeException('unsupported_document_type'),
            };
        } catch (Throwable $exception) {
            Log::warning('Dokumen sensitif gagal diberi watermark.', [
                $viewer instanceof User ? 'viewer_id' : 'security_officer_id' => $viewer->id,
                'permit_type' => class_basename($permit),
                'permit_id' => $permit->getKey(),
                'document_kind' => $documentKind,
                'exception' => $exception::class,
            ]);

            abort(422, 'Dokumen tidak dapat ditampilkan dengan perlindungan watermark.');
        } finally {
            if ($logoWatermark) {
                @unlink($logoWatermark);
            }
        }

        $this->recordAccess($viewer, $permit, $documentKind, $watermarkApplied, $watermarkFallback);

        return response($content, 200, [
            'Content-Type' => $responseMime,
            'Content-Disposition' => 'inline; filename="dokumen-terlindungi.'.$extension.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Document-Watermark' => $watermarkApplied ? 'applied' : 'fallback-unsupported-pdf',
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolvePdfContent(
        string $path,
        string $watermark,
        string $logoWatermark,
        bool &$watermarkApplied,
        ?string &$watermarkFallback,
    ): array {
        try {
            return [$this->watermarkPdf($path, $watermark, $logoWatermark), 'application/pdf', 'pdf'];
        } catch (PdfParserException $exception) {
            if (! in_array($exception->getCode(), [
                CrossReferenceException::COMPRESSED_XREF,
                CrossReferenceException::ENCRYPTED,
                PdfParserException::IMPLEMENTED_IN_FPDI_PDF_PARSER,
            ], true) || ! $this->isValidPdfFile($path)) {
                throw $exception;
            }

            $raw = file_get_contents($path);
            if ($raw === false) {
                throw new RuntimeException('unreadable_pdf_file', 0, $exception);
            }

            $watermarkApplied = false;
            $watermarkFallback = $exception->getCode() === CrossReferenceException::ENCRYPTED
                ? 'encrypted_pdf'
                : 'unsupported_pdf_compression';

            return [$raw, 'application/pdf', 'pdf'];
        }
    }

    private function isValidPdfFile(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $size = filesize($path);
        if ($size === false || $size < 16) {
            return false;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            $head = fread($handle, 16);
            if ($head === false || ! str_starts_with($head, '%PDF-')) {
                return false;
            }

            $tailLength = min($size, 2048);
            fseek($handle, -$tailLength, SEEK_END);
            $tail = fread($handle, $tailLength);

            return $tail !== false && str_contains($tail, '%%EOF');
        } finally {
            fclose($handle);
        }
    }

    private function watermarkPdf(string $path, string $watermark, string $logoWatermark): string
    {
        $pdf = new WatermarkedPdf;
        $pdf->SetCompression(false);
        $pageCount = $pdf->setSourceFile($path);

        for ($page = 1; $page <= $pageCount; $page++) {
            $template = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($template);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template);
            $pdf->addLogoWatermark($logoWatermark);
            $pdf->addIdentityWatermark($watermark);
        }

        return $pdf->Output('S');
    }

    private function watermarkImage(string $path, string $watermark, string $logoWatermark, string $format): string
    {
        $dimensions = getimagesize($path);
        if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new RuntimeException('invalid_image_dimensions');
        }
        if ($dimensions[0] * $dimensions[1] > self::MAX_IMAGE_PIXELS) {
            throw new RuntimeException('image_dimensions_too_large');
        }

        $source = file_get_contents($path);
        $image = $source === false ? false : imagecreatefromstring($source);
        if ($image === false) {
            throw new RuntimeException('invalid_image');
        }

        try {
            $image = $this->orientJpeg($image, $path, $format);
            imagealphablending($image, true);
            imagesavealpha($image, true);
            $width = imagesx($image);
            $height = imagesy($image);
            $logo = imagecreatefrompng($logoWatermark);
            if ($logo === false) {
                throw new RuntimeException('watermark_logo_invalid');
            }
            $logoWidth = min((int) round($width * .42), imagesx($logo));
            $logoHeight = (int) round($logoWidth * imagesy($logo) / imagesx($logo));
            imagecopyresampled(
                $image,
                $logo,
                (int) (($width - $logoWidth) / 2),
                (int) (($height - $logoHeight) / 2),
                0,
                0,
                $logoWidth,
                $logoHeight,
                imagesx($logo),
                imagesy($logo),
            );
            imagedestroy($logo);
            $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
            if (! is_file($font)) {
                throw new RuntimeException('watermark_font_missing');
            }

            $fontSize = max(11, min(24, (int) round($width / 58)));
            $color = imagecolorallocatealpha($image, 28, 63, 105, 72);
            $box = imagettfbbox($fontSize, 30, $font, $watermark);
            if ($box === false) {
                throw new RuntimeException('watermark_measurement_failed');
            }
            $textWidth = abs($box[4] - $box[0]);
            $xStep = max((int) ($width * .72), $textWidth + 100);
            $yStep = max(100, $fontSize * 7);

            for ($y = 35; $y < $height + $yStep; $y += $yStep) {
                for ($x = -((int) ($width * .3)); $x < $width; $x += $xStep) {
                    imagettftext($image, $fontSize, 30, $x, $y, $color, $font, $watermark);
                }
            }

            ob_start();
            match ($format) {
                'jpeg' => imagejpeg($image, null, 88),
                'png' => imagepng($image, null, 6),
                'webp' => imagewebp($image, null, 88),
            };

            return (string) ob_get_clean();
        } finally {
            imagedestroy($image);
        }
    }

    private function createLogoWatermark(): string
    {
        $source = imagecreatefrompng(public_path('logo.png'));
        if ($source === false) {
            throw new RuntimeException('watermark_logo_missing');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $faded = imagecreatetruecolor($width, $height);
        imagealphablending($faded, false);
        imagesavealpha($faded, true);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgba = imagecolorat($source, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                $red = ($rgba >> 16) & 0xFF;
                $green = ($rgba >> 8) & 0xFF;
                $blue = $rgba & 0xFF;
                $fadedAlpha = 127 - (int) round((127 - $alpha) * .09);
                imagesetpixel($faded, $x, $y, imagecolorallocatealpha($faded, $red, $green, $blue, $fadedAlpha));
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'mbg-watermark-');
        if ($path === false || ! imagepng($faded, $path, 6)) {
            imagedestroy($source);
            imagedestroy($faded);
            throw new RuntimeException('watermark_logo_write_failed');
        }

        imagedestroy($source);
        imagedestroy($faded);

        return $path;
    }

    private function orientJpeg(\GdImage $image, string $path, string $format): \GdImage
    {
        if ($format !== 'jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = @exif_read_data($path)['Orientation'] ?? 1;
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            throw new RuntimeException('image_orientation_failed');
        }
        imagedestroy($image);

        return $rotated;
    }

    private function watermarkText(User|SecurityOfficer $viewer): string
    {
        $name = Str::upper(Str::limit(Str::ascii($viewer->name), 24, ''));
        if ($viewer instanceof SecurityOfficer) {
            return sprintf('MBG | %s | SECURITY %s | %s WITA', $name, Str::ascii($viewer->officer_id), now('Asia/Makassar')->format('d/m/y H:i'));
        }

        $role = $viewer->isValidator()
            ? 'VALIDATOR '.Str::upper((string) $viewer->division)
            : Str::upper($viewer->role);

        return sprintf(
            'MBG | %s | %s | U%d | %s WITA',
            $name,
            $role,
            $viewer->id,
            now('Asia/Makassar')->format('d/m/y H:i'),
        );
    }

    private function recordAccess(
        User|SecurityOfficer $viewer,
        Model $permit,
        string $documentKind,
        bool $watermarkApplied = true,
        ?string $watermarkFallback = null,
    ): void {
        $newValues = [
            'document_kind' => $documentKind,
            'watermark_applied' => $watermarkApplied,
        ];
        if ($viewer instanceof SecurityOfficer) {
            $newValues['security_officer_id'] = $viewer->id;
            $newValues['officer_id'] = $viewer->officer_id;
        }
        if ($watermarkFallback !== null) {
            $newValues['watermark_fallback'] = $watermarkFallback;
        }

        AuditLog::query()->create([
            'actor_id' => $viewer instanceof User ? $viewer->id : null,
            'event' => 'viewed',
            'auditable_type' => $permit::class,
            'auditable_id' => $permit->getKey(),
            'route_name' => request()->route()?->getName(),
            'request_method' => request()->method(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'old_values' => [],
            'new_values' => $newValues,
        ]);
    }
}
