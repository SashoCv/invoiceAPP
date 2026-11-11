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
        'supply_date',
        'due_date',
        'status',
        'issued_at',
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
        'supply_date' => 'date',
        'due_date' => 'date',
        'issued_at' => 'datetime',
        'snapshot' => 'array',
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

    /** Нацрт: не е издаден, не се книжи, не влегува во ДДВ ни во залихата. */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Издадена фактура се менува само преку сторно или книжно одобрение/задолжение.
     * Враќање во нацрт е дозволено само ако фактурата сè уште не „излегла“ од програмата:
     * не е испратена до УЈП, нема плаќања, нема поврзани документи и периодот не е заклучен.
     * Враќа причина зошто не смее, или null кога смее.
     */
    /** Полиња од фирмата и партнерот што се печатат на фактурата (ЗДДВ чл. 53, ЗТД чл. 10) */
    public const SNAPSHOT_AGENCY = ['name', 'legal_form', 'address', 'city', 'postal_code', 'tax_number', 'registration_number', 'activity_code',
        'activity_description', 'authorized_person', 'email', 'phone', 'website', 'logo'];
    public const SNAPSHOT_CLIENT = ['name', 'company', 'address', 'city', 'postal_code', 'country', 'tax_number', 'is_foreign'];

    protected static function booted(): void
    {
        // При издавање: фиксна копија на издавачот, купувачот и курсот; при враќање во нацрт — се брише
        static::saving(function (Invoice $invoice) {
            if ($invoice->status === 'draft') {
                $invoice->snapshot = null;
            } elseif (!$invoice->snapshot) {
                $invoice->snapshot = $invoice->buildSnapshot();
            }
        });
    }

    public function buildSnapshot(): array
    {
        $agency = $this->user?->agency;
        $client = $this->client;
        $rate = null;
        if ($this->currency && $this->currency !== 'MKD') {
            $rate = \App\Models\ExchangeRate::getRate($this->currency, ($this->supply_date ?? $this->issue_date)?->toDateString());
        }

        return [
            'at' => now()->toIso8601String(),
            'agency' => $agency ? $agency->only(self::SNAPSHOT_AGENCY) : null,
            'client' => $client ? $client->only(self::SNAPSHOT_CLIENT) : null,
            'rate' => $rate,
            // ДДВ статусот на денот на издавање (белешката „не е ДДВ обврзник“ и ДДВ бројот)
            'vat_payer' => \App\Services\Accounting\VatService::isPayerOn($agency, $this->issue_date ?? now()),
        ];
    }

    public function revertBlocker(): ?string
    {
        if ($this->isDraft() || $this->document_type !== 'invoice' || $this->status === 'cancelled') {
            return __('documents.revert_not_invoice');
        }
        if ($this->isLocked()) {
            return __('documents.locked');
        }
        if ((float) $this->paid_amount > 0 || \App\Models\PaymentAllocation::where('document_type', 'invoice')->where('document_id', $this->id)->exists()) {
            return __('documents.revert_has_payments');
        }
        if ($this->relatedDocuments()->exists() || $this->advanceUsages()->exists() || $this->advances()->exists()) {
            return __('documents.locked_delete');
        }
        $locked = $this->user?->agency?->locked_until;
        if ($locked && $this->issue_date && $this->issue_date->toDateString() <= $locked->toDateString()) {
            return __('books.period_locked', ['date' => $locked->format('d.m.Y')]);
        }

        return null;
    }

    /** Износ за плаќање по одбивање на авансите */
    public function getPayableAttribute(): float
    {
        return round((float) $this->total - (float) $this->advances()->sum('amount'), 2);
    }

    public function calculateTotals(): void
    {
        // ДДВ се пресметува по стапка од заокружената основица (како на фактурата и во ДДВ-04),
        // за основица + ДДВ = вкупно до денар/цент, без разлики од заокружување по ставка.
        $byRate = [];
        foreach ($this->items as $item) {
            $net = $item->quantity * $item->unit_price * (1 - $item->discount / 100) * (1 - ($item->additional_discount ?? 0) / 100);
            $rate = (string) (float) $item->tax_rate;
            $byRate[$rate] = ($byRate[$rate] ?? 0) + $net;
        }
        $subtotal = 0.0;
        $tax = 0.0;
        foreach ($byRate as $rate => $net) {
            $base = round($net, 2);
            $subtotal += $base;
            $tax += round($base * (float) $rate / 100, 2);
        }
        $this->subtotal = round($subtotal, 2);
        $this->tax_amount = round($tax, 2);
        $this->total = round($subtotal + $tax, 2);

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
