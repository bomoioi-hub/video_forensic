<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForensicCase extends Model
{
    public const STATUSES = ['open' => 'Dibuka', 'in_progress' => 'Dalam pemeriksaan', 'completed' => 'Selesai', 'archived' => 'Diarsipkan'];

    protected $table = 'cases';

    protected $guarded = ['id'];

    protected $casts = ['case_date' => 'date', 'archived_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function investigator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investigator_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class, 'case_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ForensicReport::class, 'case_id');
    }

    /** Tanpa izin melihat semua, pengguna hanya menjangkau kasus yang ia tangani, buat, atau pegang barang buktinya. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('cases.view_all') ? $query : $query->where(fn ($q) => $q
            ->where('investigator_id', $user->id)->orWhere('created_by', $user->id)
            ->orWhereHas('evidences', fn ($e) => $e->where('custodian_id', $user->id)));
    }

    public function isVisibleTo(User $user): bool
    {
        return static::visibleTo($user)->whereKey($this->id)->exists();
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }
}
