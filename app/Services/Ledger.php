<?php

namespace App\Services;

use App\Models\Evidence;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pencatatan append-only berantai. Tiap baris menyimpan HMAC-SHA256 atas isinya dan HMAC baris sebelumnya,
 * sehingga baris yang diubah, disisipkan, atau dihapus dapat ditemukan selama kunci HMAC tidak bocor.
 */
class Ledger
{
    private const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    private const FIELDS = [
        'chain_of_custody' => ['evidence_id', 'user_id', 'activity', 'occurred_at', 'evidence_sha256', 'description', 'details', 'ip_address'],
        'audit_logs' => ['user_id', 'activity', 'occurred_at', 'subject_type', 'subject_id', 'description', 'details', 'ip_address'],
    ];

    public function custody(Evidence $evidence, string $activity, string $description, array $details = [], ?User $user = null, ?string $hash = null): void
    {
        $this->append('chain_of_custody', [
            'evidence_id' => $evidence->id, 'user_id' => $user?->id ?? auth()->id(), 'activity' => $activity,
            'evidence_sha256' => $hash ?? $evidence->sha256, 'description' => $description, 'details' => $details,
        ]);
    }

    public function audit(string $activity, string $description, ?Model $subject = null, array $details = [], ?User $user = null): void
    {
        $this->append('audit_logs', [
            'user_id' => $user?->id ?? auth()->id(), 'activity' => $activity, 'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(), 'description' => $description, 'details' => $details,
        ]);
    }

    /** Akses berulang dalam 15 menit pada sesi yang sama dicatat sekali agar catatan tetap terbaca. */
    public function access(Evidence $evidence, string $what): void
    {
        $key = "vfa.access.{$evidence->id}.".md5($what);
        if ((int) session($key, 0) < time() - 900) {
            session([$key => time()]);
            $this->custody($evidence, 'accessed', $what);
        }
    }

    private function append(string $table, array $row): void
    {
        $row['details'] = empty($row['details']) ? null : json_encode($row['details'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $row['ip_address'] = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip();
        DB::transaction(function () use ($table, $row) {
            DB::table('counters')->insertOrIgnore(['name' => $table, 'value' => 0, 'hash' => self::GENESIS]);
            $head = DB::table('counters')->where('name', $table)->lockForUpdate()->first();
            $row['occurred_at'] = now()->format('Y-m-d H:i:s');
            $row['previous_hash'] = $head->hash;
            $row['current_hash'] = $this->seal($table, $row, $head->hash);
            DB::table($table)->insert($row);
            DB::table('counters')->where('name', $table)->update(['value' => $head->value + 1, 'hash' => $row['current_hash']]);
        });
    }

    private function seal(string $table, array $row, string $previous): string
    {
        $key = config('vfa.chain_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('VFA_CHAIN_KEY belum diatur. Jalankan installer terlebih dahulu.');
        }
        $canonical = array_map(fn ($field) => $row[$field] === null ? null : (string) $row[$field], self::FIELDS[$table]);

        return hash_hmac('sha256', $previous."\n".json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $key);
    }

    /** @return array{ok: bool, checked: int, problem: ?string, broken_id: ?int} */
    public function verify(string $table): array
    {
        $previous = self::GENESIS;
        $checked = 0;
        foreach (DB::table($table)->orderBy('id')->lazy(500) as $record) {
            $row = (array) $record;
            $row['occurred_at'] = substr((string) $row['occurred_at'], 0, 19);
            $checked++;
            if ($row['previous_hash'] !== $previous) {
                return ['ok' => false, 'checked' => $checked, 'broken_id' => $row['id'], 'problem' => 'Sambungan rantai terputus: ada baris yang dihapus atau disisipkan sebelum catatan ini.'];
            }
            if (! hash_equals($this->seal($table, $row, $previous), $row['current_hash'])) {
                return ['ok' => false, 'checked' => $checked, 'broken_id' => $row['id'], 'problem' => 'Isi catatan ini berubah setelah ditulis.'];
            }
            $previous = $row['current_hash'];
        }
        $head = DB::table('counters')->where('name', $table)->first();
        if ($head && ((int) $head->value !== $checked || $head->hash !== $previous)) {
            return ['ok' => false, 'checked' => $checked, 'broken_id' => null, 'problem' => 'Catatan terakhir hilang: jumlah atau ujung rantai tidak sesuai.'];
        }

        return ['ok' => true, 'checked' => $checked, 'broken_id' => null, 'problem' => null];
    }

    /** Nomor urut tanpa celah balapan, misalnya untuk nomor laporan. */
    public function next(string $name): int
    {
        return DB::transaction(function () use ($name) {
            DB::table('counters')->insertOrIgnore(['name' => 'seq:'.$name, 'value' => 0]);
            $value = (int) DB::table('counters')->where('name', 'seq:'.$name)->lockForUpdate()->value('value') + 1;
            DB::table('counters')->where('name', 'seq:'.$name)->update(['value' => $value]);

            return $value;
        });
    }
}
