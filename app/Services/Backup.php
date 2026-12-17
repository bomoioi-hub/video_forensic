<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Cadangan berupa folder: database.sql, opsional files/, dan manifest.json berisi SHA-256 tiap berkas.
 * Kunci VFA_CHAIN_KEY sengaja tidak ikut disimpan; hanya sidik jarinya, untuk mengenali kunci yang salah saat pemulihan.
 */
class Backup
{
    private const FOLDERS = ['evidence/originals', 'analysis', 'reports', 'branding'];

    public function create(bool $withFiles, ?callable $say = null): string
    {
        $say ??= fn () => null;
        $dir = config('vfa.backup.path').DIRECTORY_SEPARATOR.now()->format('Y-m-d_His');
        if (! is_dir($dir) && ! mkdir($dir, 0750, true)) {
            throw new RuntimeException("Folder cadangan $dir tidak dapat dibuat.");
        }
        $sql = $dir.DIRECTORY_SEPARATOR.'database.sql';
        $say('Mencadangkan database...');
        // Sesi dan cache tidak perlu dipulihkan; struktur tabelnya tetap ikut.
        $db = config('database.connections.mysql.database');
        $this->client(config('vfa.backup.dump'), ['--single-transaction', '--triggers', '--hex-blob', '--default-character-set=utf8mb4', '--result-file='.$sql, $db]);
        if (! is_file($sql) || filesize($sql) < 1000) {
            throw new RuntimeException('Hasil mysqldump kosong.');
        }
        $manifest = ['app' => config('vfa.version'), 'created_at' => now()->toIso8601String(), 'database' => $db, 'chain_key_fingerprint' => $this->fingerprint(),
            'with_files' => $withFiles, 'files' => ['database.sql' => hash_file('sha256', $sql)]];
        if ($withFiles) {
            foreach (self::FOLDERS as $folder) {
                $say("Menyalin $folder...");
                foreach ($this->walk($this->root().DIRECTORY_SEPARATOR.$folder) as $path) {
                    $relative = 'files/'.str_replace('\\', '/', substr($path, strlen($this->root()) + 1));
                    $target = $dir.DIRECTORY_SEPARATOR.$relative;
                    @mkdir(dirname($target), 0750, true);
                    if (! copy($path, $target)) {
                        throw new RuntimeException("Gagal menyalin $relative. Periksa ruang disk.");
                    }
                    $manifest['files'][$relative] = hash_file('sha256', $target);
                }
            }
        }
        file_put_contents($dir.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $dir;
    }

    /** Pastikan cadangan utuh sebelum menyentuh apa pun. */
    public function inspect(string $dir): array
    {
        $manifest = json_decode((string) @file_get_contents($dir.DIRECTORY_SEPARATOR.'manifest.json'), true);
        if (! isset($manifest['files']['database.sql'])) {
            throw new RuntimeException('manifest.json tidak ditemukan atau rusak.');
        }
        foreach ($manifest['files'] as $relative => $hash) {
            if (str_contains($relative, '..') || ! is_file("$dir/$relative") || hash_file('sha256', "$dir/$relative") !== $hash) {
                throw new RuntimeException("Berkas cadangan $relative hilang atau berubah. Pemulihan dibatalkan.");
            }
        }
        if (($manifest['chain_key_fingerprint'] ?? null) !== $this->fingerprint()) {
            throw new RuntimeException('VFA_CHAIN_KEY pada .env berbeda dari kunci saat cadangan dibuat. Pulihkan kunci lama lebih dahulu, jika tidak rantai audit tidak dapat diverifikasi.');
        }

        return $manifest;
    }

    public function restore(string $dir, ?callable $say = null): void
    {
        $say ??= fn () => null;
        $manifest = $this->inspect($dir);
        $say('Memulihkan database...');
        $db = config('database.connections.mysql.database');
        DB::disconnect();
        $this->client(config('vfa.backup.client'), ['--default-character-set=utf8mb4', $db], fopen($dir.DIRECTORY_SEPARATOR.'database.sql', 'rb'));
        foreach (array_keys($manifest['files']) as $relative) {
            if (! str_starts_with($relative, 'files/')) {
                continue;
            }
            $target = $this->root().'/'.substr($relative, 6);
            if (is_file($target) && hash_file('sha256', $target) === $manifest['files'][$relative]) {
                continue;
            }
            @mkdir(dirname($target), 0755, true);
            if (is_file($target)) {
                @chmod($target, 0644);
            }
            if (! copy("$dir/$relative", $target)) {
                throw new RuntimeException("Gagal memulihkan $relative.");
            }
            if (str_contains($relative, 'originals/') || str_contains($relative, 'reports/')) {
                @chmod($target, 0444);
            }
        }
    }

    public function list(): array
    {
        $items = [];
        foreach (glob(config('vfa.backup.path').'/*/manifest.json') ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true) ?: [];
            $items[] = ['name' => basename(dirname($file)), 'created_at' => $m['created_at'] ?? null, 'with_files' => $m['with_files'] ?? false, 'count' => count($m['files'] ?? []),
                'size' => filesize(dirname($file).'/database.sql')];
        }

        return array_reverse($items);
    }

    /** Kata sandi dikirim lewat berkas opsi sementara agar tidak terlihat pada daftar proses. */
    private function client(string $binary, array $args, $input = null): void
    {
        $c = config('database.connections.mysql');
        $options = tempnam(sys_get_temp_dir(), 'vfa');
        @chmod($options, 0600);
        $quote = fn ($v) => '"'.addcslashes((string) $v, '"\\').'"';
        file_put_contents($options, "[client]\nhost={$quote($c['host'])}\nport={$quote($c['port'])}\nuser={$quote($c['username'])}\npassword={$quote($c['password'])}\n");
        try {
            $process = new Process([$binary, "--defaults-extra-file=$options", ...$args], null, null, $input, null);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException(basename($binary).' gagal: '.mb_substr(trim($process->getErrorOutput()), 0, 500));
            }
        } finally {
            @unlink($options);
        }
    }

    private function fingerprint(): string
    {
        return substr(hash('sha256', 'vfa-chain|'.config('vfa.chain_key')), 0, 16);
    }

    private function root(): string
    {
        return rtrim(config('filesystems.disks.local.root'), '/\\');
    }

    private function walk(string $dir): iterable
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                yield $file->getPathname();
            }
        }
    }
}
