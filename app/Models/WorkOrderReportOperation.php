<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderReportOperation extends Model
{
    protected $fillable = [
        'work_order_report_id',
        'work_order_id',
        'bom_item_id',
        'work_center_id',
        'reported_by',
        'notes',
    ];

    public function workOrderReport(): BelongsTo
    {
        return $this->belongsTo(WorkOrderReport::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(BomItem::class);
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
