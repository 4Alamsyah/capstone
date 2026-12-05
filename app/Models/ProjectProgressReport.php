<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectProgressReport extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_code',
        'reported_by',
        'notes',
        'reported_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'reported_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ProjectProgressLine::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProjectProgressPhoto::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
