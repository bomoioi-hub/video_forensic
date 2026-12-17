<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Catatan append-only; hanya App\Services\Ledger yang boleh menulisnya. */
class CustodyEntry extends Model
{
    public const ACTIVITIES = ['received' => 'Penerimaan', 'uploaded' => 'Pengunggahan', 'hash_verified' => 'Verifikasi hash', 'hash_mismatch' => 'HASH BERBEDA',
        'copied' => 'Penyalinan', 'examined' => 'Pemeriksaan', 'accessed' => 'Akses', 'transferred' => 'Pemindahan tanggung jawab', 'reviewed' => 'Review',
        'report_published' => 'Penerbitan laporan', 'archived' => 'Pengarsipan', 'reopened' => 'Pembukaan arsip', 'exported' => 'Ekspor'];

    public $timestamps = false;

    protected $table = 'chain_of_custody';

    protected $guarded = ['id'];

    protected $casts = ['occurred_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Catatan append-only tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Catatan append-only tidak dapat dihapus.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }
}
