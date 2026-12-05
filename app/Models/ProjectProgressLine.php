<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectProgressLine extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_progress_report_id',
        'work_order_id',
        'bom_item_id',
        'progress_percent',
        'qty_done',
        'notes',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'progress_percent' => 'decimal:2',
        'qty_done' => 'decimal:4',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(ProjectProgressReport::class, 'project_progress_report_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(BomItem::class);
    }
}
