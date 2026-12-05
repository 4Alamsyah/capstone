<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProjectProgressPhoto extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_progress_report_id',
        'path',
        'original_name',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(ProjectProgressReport::class, 'project_progress_report_id');
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
