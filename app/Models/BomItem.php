<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BomItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'bom_id',
        'parent_bom_item_id',
        'line_type',
        'component_part_id',
        'work_center_id',
        'uom_id',
        'quantity',
        'notes',
        'sort_order',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'quantity'   => 'decimal:4',
        'sort_order' => 'integer',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    /**
     * The material line this operation is performed under. Null for material lines themselves.
     */
    public function parentItem(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_bom_item_id');
    }

    /**
     * The routing operations performed under this material line. Only meaningful
     * for material (line_type = part) lines - an operation can't stand on its own.
     */
    public function operations(): HasMany
    {
        return $this->hasMany(self::class, 'parent_bom_item_id')->orderBy('sort_order');
    }

    public function componentPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'component_part_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(Uom::class);
    }
}
