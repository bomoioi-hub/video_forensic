<?php

namespace App\Services;

use App\Jobs\ProcessEvidenceIntake;
use App\Models\Evidence;
use App\Models\EvidenceHash;
use App\Models\ForensicCase;
use App\Models\UploadSession;
use App\Models\User;
use HashContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EvidenceService
{
    public function __construct(private Ledger $ledger) {}

    public function open(User $user, ForensicCase $case, string $name, int $size, array $meta): UploadSession
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! array_key_exists($extension, config('vfa.upload.formats'))) {
            throw ValidationException::withMessages(['name' => "Format .$extension tidak didukung."]);
        }
        $limit = (int) setting('max_upload_mb') * 1048576;
        if ($size < 1 || $size > $limit) {
            throw ValidationException::withMessages(['size' => 'Ukuran berkas harus antara 1 byte dan '.filesize_label($limit).'.']);
        }
        $free = @disk_free_space(Storage::path(''));
        if ($free !== false && $free < $size * 2.2) {
            throw ValidationException::withMessages(['size' => 'Ruang disk tidak cukup untuk berkas asli dan salinan kerja.']);
        }
        $session = UploadSession::create(['uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'case_id' => $case->id, 'original_name' => $this->cleanName($name),
            'extension' => $extension, 'size' => $size, 'meta' => $meta, 'hash_state' => base64_encode(serialize(hash_init('sha256')))]);
        Storage::put($session->path(), '');

        return $session;
    }

    /** Nama asli disimpan sebagai data saja dan tidak pernah dipakai sebagai jalur berkas. */
    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));

        return mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'tanpa-nama', 0, 250);
    }

    /** Tambahkan satu potongan. Hash dihitung atas aliran byte yang diterima, sebelum berkas dibaca kembali dari disk. */
    public function append(UploadSession $session, int $offset, string $bytes): UploadSession
    {
        return DB::transaction(function () use ($session, $offset, $bytes) {
            $session = UploadSession::lockForUpdate()->findOrFail($session->id);
            if ($session->status !== 'open' || $offset !== $session->received || strlen($bytes) < 1 || $session->received + strlen($bytes) > $session->size) {
                return $session; // klien membaca 'received' dan melanjutkan dari sana
            }
            $handle = fopen(Storage::path($session->path()), 'c+b');
            fseek($handle, $session->received);
            $written = fwrite($handle, $bytes);
            fclose($handle);
            if ($written !== strlen($bytes)) {
                abort(507, 'Gagal menulis ke disk. Periksa ruang kosong.');
            }
            $state = unserialize(base64_decode($session->hash_state), ['allowed_classes' => [HashContext::class]]);
            hash_update($state, $bytes);
            $session->update(['received' => $session->received + $written, 'hash_state' => base64_encode(serialize($state))]);

            return $session;
        });
    }

    public function complete(UploadSession $session, User $user): Evidence
    {
        $evidence = DB::transaction(function () use ($session, $user) {
            $session = UploadSession::lockForUpdate()->findOrFail($session->id);
            if ($session->status !== 'open' || $session->received !== $session->size) {
                throw ValidationException::withMessages(['file' => 'Unggahan belum lengkap.']);
            }
            $temp = Storage::path($session->path());
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($temp);
            if (! in_array($mime, config("vfa.upload.formats.{$session->extension}"), true)) {
                $session->update(['status' => 'rejected']);
                Storage::delete($session->path());
                $this->ledger->audit('evidence.rejected', "Berkas {$session->original_name} ditolak: isi $mime tidak sesuai ekstensi .{$session->extension}", $session, [], $user);

                return $mime;
            }
            $sha256 = hash_final(unserialize(base64_decode($session->hash_state), ['allowed_classes' => [HashContext::class]]));
            $uuid = (string) Str::uuid();
            $stored = 'evidence/originals/'.now()->format('Y/m')."/$uuid.{$session->extension}";
            Storage::makeDirectory(dirname($stored));
            if (! rename($temp, Storage::path($stored))) {
                abort(500, 'Berkas tidak dapat dipindahkan ke penyimpanan barang bukti.');
            }
            @chmod(Storage::path($stored), 0444);

            $meta = $session->meta;
            $source = $meta['source_sha256'] ?? null;
            $number = $meta['evidence_number'] ?? null ?: $this->nextNumber();
            $evidence = Evidence::create([
                'uuid' => $uuid, 'case_id' => $session->case_id, 'evidence_number' => $number, 'description' => $meta['description'] ?? null,
                'received_at' => $meta['received_at'], 'received_from' => $meta['received_from'] ?? null, 'received_by' => $meta['received_by'],
                'original_name' => $session->original_name, 'stored_path' => $stored, 'size' => $session->size, 'extension' => $session->extension,
                'mime_type' => $mime, 'sha256' => $sha256, 'source_sha256' => $source, 'uploaded_by' => $user->id, 'custodian_id' => $user->id,
            ]);
            $this->recordHash($evidence, $sha256, 'reception', true, $user);
            $this->ledger->custody($evidence, 'received', "Diterima oleh {$evidence->received_by}".($evidence->received_from ? " dari {$evidence->received_from}" : ''),
                ['received_at' => $evidence->received_at->format('Y-m-d H:i:s')], $user);
            $this->ledger->custody($evidence, 'uploaded', "Berkas {$evidence->original_name} diunggah (".number_format($evidence->size, 0, ',', '.').' byte)', ['mime' => $mime], $user);
            if ($source) {
                $same = hash_equals(strtolower($source), $sha256);
                $this->recordHash($evidence, $source, 'source_claim', $same, $user);
                $this->ledger->custody($evidence, $same ? 'hash_verified' : 'hash_mismatch', $same ? 'Hash sesuai dengan hash dari pihak penyerah.'
                    : "Hash yang diterima berbeda dari hash pihak penyerah ($source).", [], $user);
            }
            $session->update(['status' => 'completed', 'hash_state' => null]);
            $case = $evidence->case;
            if ($case->status === 'open') {
                $case->update(['status' => 'in_progress']);
            }

            return $evidence;
        });
        if (is_string($evidence)) {
            throw ValidationException::withMessages(['file' => "Isi berkas terbaca sebagai $evidence, tidak sesuai dengan ekstensinya."]);
        }
        ProcessEvidenceIntake::dispatch($evidence->id);

        return $evidence;
    }

    private function nextNumber(): string
    {
        do {
            $number = sprintf('BB-%d-%05d', now()->year, $this->ledger->next('evidence-'.now()->year));
        } while (Evidence::where('evidence_number', $number)->exists());

        return $number;
    }

    public function recordHash(Evidence $evidence, string $hash, string $context, bool $matches, ?User $user = null): void
    {
        EvidenceHash::create(['evidence_id' => $evidence->id, 'hash' => strtolower($hash), 'context' => $context, 'matches' => $matches, 'user_id' => $user?->id, 'computed_at' => now()]);
    }

    /** Hitung ulang SHA-256 berkas asli dan bandingkan dengan hash penerimaan. */
    public function verify(Evidence $evidence, ?User $user = null, string $context = 'manual'): bool
    {
        @set_time_limit(0);
        $path = Storage::path($evidence->stored_path);
        $hash = is_file($path) ? hash_file('sha256', $path) : null;
        $ok = $hash !== null && hash_equals($evidence->sha256, $hash);
        DB::transaction(function () use ($evidence, $user, $context, $hash, $ok) {
            $this->recordHash($evidence, $hash ?? str_repeat('0', 64), $context, $ok, $user);
            $evidence->update(['integrity' => $ok ? 'verified' : 'compromised', 'verified_at' => now()]);
            $message = $ok ? 'SHA-256 berkas asli sama dengan hash penerimaan.'
                : ($hash ? "PERINGATAN: SHA-256 berkas asli berbeda. Seharusnya {$evidence->sha256}, terhitung $hash." : 'PERINGATAN: berkas asli tidak ditemukan di penyimpanan.');
            $this->ledger->custody($evidence, $ok ? 'hash_verified' : 'hash_mismatch', $message, ['context' => $context], $user, $hash);
            if (! $ok) {
                $this->ledger->audit('evidence.integrity_failure', $message, $evidence, [], $user);
            }
        });
        if (! $ok) {
            AppLog::write('critical', 'integrity', "Integritas {$evidence->evidence_number} gagal diverifikasi.");
        }

        return $ok;
    }

    /** Salinan kerja: satu-satunya berkas yang dibaca mesin analisis. Dibuat ulang bila isinya menyimpang. */
    public function ensureWorkingCopy(Evidence $evidence, ?User $user = null): string
    {
        $target = $evidence->working_path ?: "evidence/working/{$evidence->uuid}.{$evidence->extension}";
        $path = Storage::path($target);
        if (is_file($path) && hash_equals($evidence->sha256, hash_file('sha256', $path))) {
            return $target;
        }
        Storage::makeDirectory(dirname($target));
        if (is_file($path)) {
            @chmod($path, 0644);
        }
        if (! copy(Storage::path($evidence->stored_path), $path)) {
            throw new EngineException('Salinan kerja tidak dapat dibuat. Periksa ruang disk.');
        }
        @chmod($path, 0644);
        $hash = hash_file('sha256', $path);
        $same = hash_equals($evidence->sha256, $hash);
        $this->recordHash($evidence, $hash, 'working_copy', $same, $user);
        if (! $same) {
            throw new EngineException('SHA-256 salinan kerja berbeda dari barang bukti asli.');
        }
        $evidence->update(['working_path' => $target]);
        $this->ledger->custody($evidence, 'copied', 'Salinan kerja dibuat dan hash-nya sama dengan berkas asli.', [], $user, $hash);

        return $target;
    }
}
