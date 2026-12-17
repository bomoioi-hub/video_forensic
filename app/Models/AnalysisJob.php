<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AnalysisJob extends Model
{
    public const STATUSES = ['queued' => 'Menunggu', 'running' => 'Berjalan', 'completed' => 'Selesai', 'failed' => 'Gagal', 'cancelled' => 'Dibatalkan'];

    protected $guarded = ['id'];

    protected $casts = ['parameters' => 'array', 'environment' => 'array', 'warnings' => 'array', 'frames_summary' => 'array', 'charts' => 'array',
        'progress' => 'float', 'heartbeat_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    public function results(): HasMany
    {
        return $this->hasMany(AnalysisResult::class);
    }

    public function frames(): HasMany
    {
        return $this->hasMany(ExtractedFrame::class);
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(DetectedScene::class)->orderBy('scene_number');
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(ManipulationIndicator::class);
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(TimelineEvent::class);
    }

    public function audio(): HasOne
    {
        return $this->hasOne(AudioAnalysis::class);
    }

    public function deepfakes(): HasMany
    {
        return $this->hasMany(DeepfakeAnalysis::class);
    }

    public function metadata(): HasOne
    {
        return $this->hasOne(VideoMetadata::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ForensicReport::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('cases.view_all') ? $query : $query->whereHas('evidence', fn ($q) => $q->visibleTo($user));
    }

    public function dir(): string
    {
        return 'analysis/'.$this->uuid;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
