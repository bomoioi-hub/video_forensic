<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForensicReport extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Submitted', 'under_review' => 'Under Review', 'revision_required' => 'Revision Required',
        'approved' => 'Approved', 'published' => 'Published'];

    public const CLASSIFICATIONS = [
        'no_anomaly' => 'No Significant Anomaly Detected', 'indicators' => 'Potential Manipulation Indicators Detected',
        'inconclusive' => 'Inconclusive', 'further' => 'Further Examination Required',
    ];

    protected $guarded = ['id'];

    protected $casts = ['submitted_at' => 'datetime', 'approved_at' => 'datetime', 'published_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AnalysisJob::class, 'analysis_job_id');
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ForensicCase::class, 'case_id');
    }

    public function examiner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'examiner_id')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id')->withTrashed();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ReportVersion::class)->orderByDesc('version');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ReportReview::class)->orderBy('id');
    }

    public function latest(): ?ReportVersion
    {
        return $this->versions()->where('version', $this->current_version)->first();
    }

    public function finalVersion(): ?ReportVersion
    {
        return $this->versions()->where('kind', 'final')->where('status', 'ready')->first();
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('cases.view_all') ? $query : $query->whereHas('case', fn ($q) => $q->visibleTo($user));
    }

    /** Draft dan laporan yang diminta revisi masih boleh diubah pemeriksa; status lain terkunci. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'revision_required'], true);
    }
}
