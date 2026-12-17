<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReportVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['snapshot' => 'array', 'generated_at' => 'datetime'];

    /** Setelah PDF jadi, isi versi tidak boleh berubah lagi. Perubahan harus lahir sebagai versi baru. */
    protected static function booted(): void
    {
        static::updating(function (self $version) {
            if ($version->getOriginal('status') === 'ready') {
                throw new LogicException('Versi laporan yang sudah jadi tidak dapat diubah.');
            }
        });
        static::deleting(fn () => throw new LogicException('Versi laporan tidak dapat dihapus.'));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ForensicReport::class, 'forensic_report_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
