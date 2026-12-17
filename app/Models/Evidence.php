<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Evidence extends Model
{
    public const STATUSES = ['processing' => 'Diproses', 'ready' => 'Siap diperiksa', 'rejected' => 'Tidak terbaca'];

    public const INTEGRITY = ['pending' => 'Belum diverifikasi', 'verified' => 'Utuh', 'compromised' => 'HASH BERBEDA'];

    protected $table = 'evidences';

    protected $guarded = ['id'];

    protected $casts = ['received_at' => 'datetime', 'verified_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ForensicCase::class, 'case_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id')->withTrashed();
    }

    public function hashes(): HasMany
    {
        return $this->hasMany(EvidenceHash::class);
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(AnalysisJob::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ForensicReport::class);
    }

    public function custody(): HasMany
    {
        return $this->hasMany(CustodyEntry::class);
    }

    public function metadata(): HasOne
    {
        return $this->hasOne(VideoMetadata::class)->whereNull('analysis_job_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('cases.view_all') ? $query : $query->whereHas('case', fn ($q) => $q->visibleTo($user));
    }

    /** Direktori turunan (poster, pratinjau, cache frame) milik barang bukti ini. */
    public function derivedDir(): string
    {
        return 'evidence/derived/'.$this->uuid;
    }
}
