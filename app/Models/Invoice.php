<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use \App\Models\Concerns\Audited;

    use SoftDeletes;
    protected $fillable = [
        'efaktura_status',
        'efaktura_id',
        'efaktura_sent_at',
        'efaktura_status_code',
        'efaktura_qr_link',
        'efaktura_error',
        'user_id',
        'invoice_number',
        'invoice_prefix',
        'invoice_sequence',
        'invoice_year',
        'document_type',
        'related_invoice_id',
        'reason_code',
        'reason',
        'vat_regime',
        'language',
        'vat_exemption',
        'client_id',
        'branch_id',
        'cost_center_id',
        'currency',
        'issue_date',
        'due_date',
        'status',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'total',
        'notes',
        'paid_date',
        'last_sent_at',
    ];

    public const CURRENCIES = [
        'MKD' => 'ден.',
        'EUR' => '€',
        'USD' => '$',
    ];

    public function getCurrencySymbolAttribute(): string
    {
        return self::CURRENCIES[$this->currency] ?? $this->currency;
    }

    protected $casts = [
        'efaktura_sent_at' => 'datetime',
        'issue_date' => 'date',
        'due_date' => 'date',
        'paid_date' => 'date',
        'last_sent_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'invoice_sequence' => 'integer',
        'invoice_year' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** Видови документи: фактура, авансна фактура, книжно одобрение / задолжение, сторно */
    public const DOCUMENT_TYPES = ['invoice', 'advance', 'credit_note', 'debit_note', 'storno'];

    /** Префикс на бројот по вид на документ (заедничка нумерација со фактурите) */
    public const DOCUMENT_PREFIX = ['advance' => 'АФ', 'credit_note' => 'КО', 'debit_note' => 'КЗ', 'storno' => 'СТ'];

    /** Причини за сторнирање (шифрарник на УЈП) */
    public const STORNO_REASONS = ['S-1', 'S-2', 'S-3', 'S-4', 'S-5'];

    /** Основ за ослободување од ДДВ кај фактура кон странски купувач: [поле во ДДВ-04, даночен индикатор, напомена MK, EN] */
    public const EXEMPTIONS = [
        'export_goods' => [7, 'DDV-7-I', 'Ослободено од ДДВ согласно член 24 став 1 точка 1 од ЗДДВ (извоз на добра).', 'VAT exempt under Article 24(1)(1) of the VAT Law — export of goods.'],
        'foreign_services' => [10, 'DDV-10-14-2', 'Прометот не е предмет на оданочување во земјата согласно член 14 став 2 од ЗДДВ — ДДВ го пресметува примателот.', 'Not subject to VAT in North Macedonia under Article 14(2) of the VAT Law — reverse charge, VAT to be accounted for by the recipient.'],
    ];

    public static function exemptionNote(?string $exemption, ?string $language): ?string
    {
        $e = self::EXEMPTIONS[$exemption] ?? null;
        if (!$e) {
            return null;
        }

        return match ($language) {
            'en' => $e[3],
            'mk_en' => $e[2] . ' / ' . $e[3],
            default => $e[2],
        };
    }

    /** Основната фактура на книжно одобрение / задолжение или сторно */
    public function related(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'related_invoice_id')->withTrashed();
    }

    /** Документи издадени кон оваа фактура (книжни одобренија, задолженија, сторно) */
    public function relatedDocuments(): HasMany
    {
        return $this->hasMany(Invoice::class, 'related_invoice_id');
    }

    /** Аванси одбиени во оваа (конечна) фактура */
    public function advances(): HasMany
    {
        return $this->hasMany(InvoiceAdvance::class, 'invoice_id');
    }

    /** Каде е одбиена оваа авансна фактура */
    public function advanceUsages(): HasMany
    {
        return $this->hasMany(InvoiceAdvance::class, 'advance_invoice_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function isReverseCharge(): bool
    {
        return str_starts_with((string) $this->vat_regime, 'reverse');
    }

    /** Сторнирана: има сторно документ */
    public function isStornoed(): bool
    {
        return $this->relatedDocuments()->where('document_type', 'storno')->exists();
    }

    /**
     * Испратена до УЈП (има EUID и не е одбиена) или сторнирана — не смее да се менува ни брише;
     * исправка само со книжно одобрение / задолжение или сторно.
     */
    public function isLocked(): bool
    {
        return ($this->efaktura_id && !in_array($this->efaktura_status, ['rejected', 'cancelled'], true))
            || $this->document_type === 'storno'
            || $this->isStornoed();
    }

    /** Износ за плаќање по одбивање на авансите */
    public function getPayableAttribute(): float
    {
        return round((float) $this->total - (float) $this->advances()->sum('amount'), 2);
    }

    public function calculateTotals(): void
    {
        $this->subtotal = $this->items->sum(function ($item) {
            $lineTotal = $item->quantity * $item->unit_price;
            $afterDiscount = $lineTotal * (1 - $item->discount / 100);
            return $afterDiscount * (1 - ($item->additional_discount ?? 0) / 100);
        });
        $this->tax_amount = $this->items->sum('tax_amount');
        $this->total = $this->subtotal + $this->tax_amount;

        if ($this->currency === 'MKD') {
            $this->total = round($this->total);
        }

        $this->save();
    }

    /**
     * Get the formatted invoice number for display.
     * Format: [PREFIX] YEAR-SEQUENCE (e.g., "FA 2026-001" or "2026-001")
     */
    public function getFormattedNumberAttribute(): string
    {
        $number = $this->invoice_year . '-' . str_pad($this->invoice_sequence, 3, '0', STR_PAD_LEFT);

        return $this->invoice_prefix ? $this->invoice_prefix . ' ' . $number : $number;
    }

    /**
     * Get the next available sequence number for a user in a given year.
     */
    public static function getNextSequence(int $userId, int $year): int
    {
        $maxSequence = self::withTrashed()
            ->where('user_id', $userId)
            ->where('invoice_year', $year)
            ->max('invoice_sequence');

        return ($maxSequence ?? 0) + 1;
    }

    /**
     * Format invoice number from prefix, year and sequence.
     */
    public static function formatInvoiceNumber(?string $prefix, int $year, int $sequence): string
    {
        $number = $sequence . '-' . $year;
        if ($prefix) {
            return trim($prefix) . ' ' . $number;
        }
        return $number;
    }

    /**
     * Generate a legacy invoice number for backward compatibility.
     * @deprecated Use invoice_prefix, invoice_sequence, invoice_year instead
     */
    public static function generateInvoiceNumber(): string
    {
        $year = date('Y');
        $lastInvoice = self::whereYear('created_at', $year)
            ->orderBy('id', 'desc')
            ->first();

        $nextNumber = $lastInvoice ? (int) substr($lastInvoice->invoice_number, -4) + 1 : 1;

        return 'INV-' . $year . '-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function documentLabel(): string
    {
        return match ($this->document_type) {
            'advance' => 'Авансна фактура',
            'credit_note' => 'Книжно одобрение',
            'debit_note' => 'Книжно задолжение',
            'storno' => 'Сторно фактура',
            default => 'Фактура',
        };
    }

    public function auditLabel(): string
    {
        return $this->documentLabel() . ' ' . $this->invoice_number;
    }
}
