<?php

namespace App\Models;

use App\Services\WoNumberService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrder extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'wo_number',
        'project_code',
        'bom_id',
        'purchase_order_id',
        'warehouse_id',
        'quantity',
        'status',
        'scheduled_date',
        'notes',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'quantity'       => 'decimal:4',
        'scheduled_date' => 'date',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(WorkOrderReport::class)->latest();
    }

    public function reportOperations(): HasMany
    {
        return $this->hasMany(WorkOrderReportOperation::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(WorkOrderLog::class)->latest();
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest();
    }

    public static function generateNumber(): string
    {
        $format = json_decode(AppSetting::get('wo_format', ''), true) ?? self::defaultFormat();
        $stem = WoNumberService::stem($format);
        $separator = $format['separator'] ?? '-';
        $pattern = ($stem ? $stem . $separator : '') . '%';

        $existing = static::where('wo_number', 'like', $pattern)->pluck('wo_number');
        $sequence = WoNumberService::nextSequenceNumber($stem, $separator, $existing);

        return WoNumberService::generate($format, $sequence);
    }

    private static function defaultFormat(): array
    {
        return [
            'prefix' => 'MO',
            'separator' => '-',
            'components' => [
                ['type' => 'prefix', 'format' => 'raw'],
                ['type' => 'year', 'format' => 'YYYY'],
                ['type' => 'month', 'format' => 'MM'],
                ['type' => 'sequential', 'format' => '5'],
            ],
        ];
    }

    /**
     * Status label map.
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'draft'       => 'Draft',
            'released'    => 'Released',
            'in_progress' => 'In Progress',
            'qc'          => 'Menunggu QC',
            'completed'   => 'Completed',
            'cancelled'   => 'Cancelled',
        ];
    }

    /**
     * All configured QC reject reasons, including inactive ones, for the
     * settings management page.
     *
     * @return list<array{key: string, reason: string, is_active: bool}>
     */
    public static function allQcRejectReasons(): array
    {
        $raw = AppSetting::get('qc_reject_reasons');

        if (! is_string($raw)) {
            return self::defaultQcRejectReasons();
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || $decoded === []) {
            return self::defaultQcRejectReasons();
        }

        return collect($decoded)
            ->filter(fn ($item): bool => is_array($item) && isset($item['key'], $item['reason']))
            ->map(fn (array $item): array => [
                'key'       => (string) $item['key'],
                'reason'    => (string) $item['reason'],
                'is_active' => (bool) ($item['is_active'] ?? true),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{key: string, reason: string, is_active: bool}>  $reasons
     */
    public static function saveQcRejectReasons(array $reasons): void
    {
        AppSetting::set('qc_reject_reasons', json_encode(array_values($reasons), JSON_UNESCAPED_UNICODE));
    }

    /**
     * Active reject-reason options for the QC step, keyed for storage in
     * WorkOrderLog metadata.
     *
     * @return array<string, string>
     */
    public static function qcRejectReasons(): array
    {
        return collect(self::allQcRejectReasons())
            ->filter(fn (array $item): bool => $item['is_active'])
            ->pluck('reason', 'key')
            ->all();
    }

    /**
     * @return list<array{key: string, reason: string, is_active: bool}>
     */
    private static function defaultQcRejectReasons(): array
    {
        return [
            ['key' => 'spec_mismatch', 'reason' => 'Spesifikasi tidak sesuai', 'is_active' => true],
            ['key' => 'damaged',       'reason' => 'Rusak',                    'is_active' => true],
        ];
    }
}
