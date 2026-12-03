<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DepositInvoiceSetting extends Model
{
    public const MODE_AUTOMATIC = 'automatic';

    public const MODE_MANUAL = 'manual';

    public const SIGNATURE_BARCODE = 'barcode';

    public const SIGNATURE_UPLOAD = 'upload';

    public const NUMBERING_DEFAULT = 'default';

    public const NUMBERING_CUSTOM = 'custom';

    public const DEFAULT_NUMBER_PATTERN = 'DEP/{year}/{month}/{sequence}';

    public const DEFAULT_SEQUENCE_PADDING = 4;

    protected $fillable = [
        'mode',
        'issuer_name',
        'issuer_title',
        'signature_method',
        'signature_path',
        'signature_sha256',
        'payment_instructions',
        'numbering_mode',
        'number_pattern',
        'sequence_padding',
    ];

    public static function current(): self
    {
        return self::query()->firstOrCreate(['id' => 1], [
            'mode' => self::MODE_MANUAL,
            'issuer_name' => 'Mal Bali Galeria',
            'issuer_title' => 'Property Management',
            'signature_method' => self::SIGNATURE_BARCODE,
        ]);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(DepositInvoiceAccount::class, 'setting_id')->orderBy('sort_order')->orderBy('id');
    }

    public function isAutomatic(): bool
    {
        return $this->mode === self::MODE_AUTOMATIC;
    }

    public static function lockForIssuance(): self
    {
        $query = self::query()->whereKey(1);
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            // SQLite ignores FOR UPDATE. Acquire its write lock before reading the counter.
            (clone $query)->toBase()->update(['id' => 1]);
        }

        return $query->lockForUpdate()->firstOrFail();
    }

    public function invoiceNumberPattern(): string
    {
        return $this->numbering_mode === self::NUMBERING_CUSTOM
            ? $this->number_pattern
            : self::DEFAULT_NUMBER_PATTERN;
    }

    public function invoiceSequencePadding(): int
    {
        return $this->numbering_mode === self::NUMBERING_CUSTOM
            ? $this->sequence_padding
            : self::DEFAULT_SEQUENCE_PADDING;
    }

    public function usesUploadedSignature(): bool
    {
        return $this->signature_method === self::SIGNATURE_UPLOAD;
    }
}
