<?php

namespace App\Models;

use App\Services\WoNumberService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Invoice extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 1;

    public const STATUS_SENT = 2;

    public const STATUS_PAID = 3;

    public const STATUS_PARTIALLY_PAID = 4;

    public const STATUS_CANCELLED = 9;

    public const PAYMENT_APPROVAL_NOT_REQUESTED = 0;

    public const PAYMENT_APPROVAL_PENDING = 1;

    public const PAYMENT_APPROVAL_APPROVED = 2;

    public const PAYMENT_APPROVAL_REJECTED = 3;

    /**
     * DB defaults don't show up on a just-created in-memory model, so mirror them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'pph_rate' => 0,
        'pph_amount' => 0,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'invoice_number',
        'customer_id',
        'customer_order_id',
        'status',
        'payment_approval_status',
        'payment_requested_by',
        'payment_requested_at',
        'payment_approved_by',
        'payment_approved_at',
        'payment_rejected_by',
        'payment_rejected_at',
        'invoice_date',
        'due_date',
        'currency_code',
        'carrying_exchange_rate',
        'subtotal',
        'tax_amount',
        'pph_type',
        'pph_rate',
        'pph_amount',
        'total_amount',
        'notes',
        'payment_approval_notes',
        'paid_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'carrying_exchange_rate' => 'decimal:6',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'pph_rate' => 'decimal:2',
        'pph_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'payment_requested_at' => 'datetime',
        'payment_approved_at' => 'datetime',
        'payment_rejected_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /**
     * Amount the customer actually pays: total minus the income tax (PPh) they
     * withhold. This is what AR, payments and aging are measured against.
     */
    public function netAmount(): float
    {
        return round((float) $this->total_amount - (float) $this->pph_amount, 2);
    }

    /**
     * PPh types selectable on a sales invoice, with the rates configured in
     * Accounting > Tax Setting.
     *
     * @return array<string, array{label: string, rate: float}>
     */
    public static function pphOptions(): array
    {
        return [
            'pph23' => ['label' => 'PPh 23', 'rate' => (float) AppSetting::get('pph23_rate', 2)],
            'pph_final' => ['label' => 'PPh Final', 'rate' => (float) AppSetting::get('pph_final_rate', 1.7)],
        ];
    }

    public static function generateNumber(): string
    {
        $prefix = AppSetting::get('invoice_prefix', 'INV');
        $yearMonth = now()->format('Ym');
        $stem = "{$prefix}-{$yearMonth}";

        $pattern = "{$stem}-%";
        $existing = static::where('invoice_number', 'like', $pattern)->pluck('invoice_number');
        $sequence = WoNumberService::nextSequenceNumber($stem, '-', $existing);
        $seq = str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);

        return "{$stem}-{$seq}";
    }

    /**
     * @return array<int, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SENT => 'Sent',
            self::STATUS_PARTIALLY_PAID => 'Partially Paid',
            self::STATUS_PAID => 'Paid',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function paymentApprovalLabels(): array
    {
        return [
            self::PAYMENT_APPROVAL_NOT_REQUESTED => 'Not Requested',
            self::PAYMENT_APPROVAL_PENDING => 'Pending Approval',
            self::PAYMENT_APPROVAL_APPROVED => 'Approved',
            self::PAYMENT_APPROVAL_REJECTED => 'Rejected',
        ];
    }
}
