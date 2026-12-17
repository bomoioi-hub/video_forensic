<?php

/**
 * Logika installer. Berkas .bat hanya memanggil skrip ini agar perilakunya dapat diuji di sistem operasi mana pun.
 * Pemakaian: php scripts/setup.php check | phpini | env | database | vhost | stop-engine
 * Opsi tanpa tanya jawab: --yes, --db-host=, --db-port=, --db-user=, --db-pass=, --db-name=, --url=, --lan
 */
const ROOT = __DIR__.'/..';
$windows = PHP_OS_FAMILY === 'Windows';
$options = [];
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/s', $arg, $m)) {
        $options[$m[1]] = $m[2] ?? true;
    }
}

function out(string $state, string $text): void
{
    echo str_pad("[$state]", 10).$text.PHP_EOL;
}

function ask(string $question, string $default, string $option): string
{
    global $options;
    if (isset($options[$option])) {
        return (string) $options[$option];
    }
    if (isset($options['yes'])) {
        return $default;
    }
    echo $question.($default !== '' ? " [$default]" : '').': ';
    $answer = fgets(STDIN);

    return $answer === false || trim($answer) === '' ? $default : trim($answer);
}

/** Keluaran gabungan program, atau null bila gagal. Larik dijalankan tanpa shell; teks hanya untuk perintah tetap. */
function capture(array|string $command): ?string
{
    $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => is_array($command)]);
    if (! is_resource($process)) {
        return null;
    }
    $text = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

    $code = proc_close($process);
    if (getenv('VFA_DEBUG')) {
        fwrite(STDERR, json_encode([$command, $code, substr($text, 0, 400)]).PHP_EOL);
    }

    return $code === 0 ? $text : null;
}

function env_read(): array
{
    $values = [];
    foreach (is_file(ROOT.'/.env') ? file(ROOT.'/.env', FILE_IGNORE_NEW_LINES) : [] as $line) {
        if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $line, $m)) {
            $v = trim($m[2]);
            $values[$m[1]] = strlen($v) > 1 && $v[0] === '"' && $v[-1] === '"' ? stripcslashes(substr($v, 1, -1)) : $v;
        }
    }

    return $values;
}

function env_write(array $changes): void
{
    $text = file_get_contents(ROOT.'/.env');
    foreach ($changes as $key => $value) {
        $safe = preg_match('/^[A-Za-z0-9_.:\/\-+=]*$/', $value) ? $value : '"'.addcslashes($value, '"\\$').'"';
        $line = "$key=$safe";
        $text = preg_match("/^$key=.*$/m", $text) ? preg_replace_callback("/^$key=.*$/m", fn () => $line, $text) : rtrim($text).PHP_EOL.$line.PHP_EOL;
    }
    file_put_contents(ROOT.'/.env', $text);
}

/** Cari program: nilai .env, PATH, lalu lokasi lazim. */
function find_tool(string $name, array $candidates, string $flag = '-version'): ?string
{
    foreach (array_filter($candidates) as $c) {
        foreach (str_contains($c, '*') ? (glob($c) ?: []) : [$c] as $path) {
            if (capture([$path, $flag]) !== null) {
                return $path;
            }
        }
    }

    return null;
}

function xampp(): string
{
    $php = str_replace('\\', '/', dirname(PHP_BINARY));

    return basename($php) === 'php' ? dirname($php) : 'C:/xampp';
}

function tools(array $env): array
{
    $local = str_replace('\\', '/', (string) getenv('LOCALAPPDATA'));
    $ff = fn (string $n) => find_tool($n, [$env['VFA_'.strtoupper($n)] ?? '', $n, "C:/ffmpeg/bin/$n.exe", "$local/Microsoft/WinGet/Links/$n.exe", "$local/Microsoft/WinGet/Packages/Gyan.FFmpeg*/*/bin/$n.exe"]);
    // Klien bawaan XAMPP didahulukan: mysqldump milik MySQL lain di PATH belum tentu cocok dengan MariaDB.
    $my = fn (string $n, string $key) => find_tool($n, [($env[$key] ?? $n) === $n ? '' : $env[$key], xampp()."/mysql/bin/$n.exe", $n], '--version');

    return ['ffmpeg' => $ff('ffmpeg'), 'ffprobe' => $ff('ffprobe'), 'mysqldump' => $my('mysqldump', 'VFA_MYSQLDUMP'), 'mysql' => $my('mysql', 'VFA_MYSQL')];
}

function connect(array $e, bool $withDatabase): PDO
{
    return new PDO("mysql:host={$e['DB_HOST']};port={$e['DB_PORT']};charset=utf8mb4".($withDatabase ? ";dbname={$e['DB_DATABASE']}" : ''), $e['DB_USERNAME'], $e['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
}

if (getenv('VFA_UNATTENDED')) {
    $options['yes'] = true;
}
$command = $argv[1] ?? '';

if ($command === 'check') {
    $bad = 0;
    $need = function (bool $ok, string $text, string $fix = '') use (&$bad) {
        out($ok ? 'OK' : 'KURANG', $text.($ok || $fix === '' ? '' : "\n          -> $fix"));
        $bad += ! $ok;
    };
    if ($windows) {
        $need(is_dir(xampp().'/apache'), 'XAMPP: '.xampp(), 'Pasang XAMPP 8.2 dari https://www.apachefriends.org');
    }
    $need(version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP '.PHP_VERSION.' ('.PHP_BINARY.')', 'Dibutuhkan PHP 8.2 atau lebih baru.');
    $need(PHP_INT_SIZE === 8, 'PHP 64-bit', 'PHP 32-bit tidak dapat menangani berkas di atas 2 GB.');
    foreach (['pdo_mysql', 'gd', 'fileinfo', 'mbstring', 'openssl', 'curl', 'dom', 'zip'] as $ext) {
        $need(extension_loaded($ext), "Ekstensi PHP $ext", 'Jalankan install.bat, atau hapus tanda ; di depan extension='.$ext.' pada php.ini.');
    }
    // Sengaja berupa teks tetap tanpa tanda kutip: bila cmd menerima "composer" berkutip, %~dp0 di dalam composer.bat
    // menunjuk folder kerja, bukan folder Composer.
    $composer = capture('composer --version');
    $need($composer !== null || is_file(ROOT.'/composer.phar'), 'Composer '.(preg_match('/version (\S+)/', (string) $composer, $m) ? $m[1] : ''), 'Pasang dari https://getcomposer.org/download/');
    $python = null;
    foreach ([[ROOT.'/python-engine/.venv/Scripts/python.exe', '--version'], ['py', '-3.12', '--version'], ['py', '-3.13', '--version'], ['py', '-3.11', '--version'], ['python', '--version'], ['python3', '--version']] as $c) {
        $v = capture($c);
        if ($v && preg_match('/3\.(11|12|13)\.\d+/', $v, $m)) {
            $python = $m[0];
            break;
        }
    }
    $need($python !== null, 'Python '.$python, 'Pasang Python 3.12 64-bit: winget install Python.Python.3.12');
    $tools = tools(env_read());
    foreach (['ffmpeg', 'ffprobe'] as $t) {
        preg_match('/version n?(\d+)\.?(\d+)?/', (string) ($tools[$t] ? capture([$tools[$t], '-version']) : ''), $m);
        $old = isset($m[1]) && version_compare($m[1].'.'.($m[2] ?? 0), '5.1', '<');
        $need($tools[$t] !== null && ! $old, "$t ".($m[1] ?? '').(isset($m[2]) ? ".$m[2]" : '').($old ? ' (terlalu lama, minimal 5.1)' : ''), 'Pasang dengan: winget install Gyan.FFmpeg, lalu buka jendela baru.');
    }
    out($tools['mysqldump'] ? 'OK' : 'INFO', 'mysqldump (untuk cadangan): '.($tools['mysqldump'] ?? 'tidak ditemukan'));
    $e = env_read() + ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_USERNAME' => 'root', 'DB_PASSWORD' => ''];
    $socket = @fsockopen($e['DB_HOST'], (int) $e['DB_PORT'], $n, $s, 3);
    $need((bool) $socket, "Server database di {$e['DB_HOST']}:{$e['DB_PORT']}", 'Nyalakan MySQL dari XAMPP Control Panel.');
    exit($bad ? 1 : 0);
}

if ($command === 'phpini') {
    $ini = php_ini_loaded_file();
    if (! $ini) {
        out('INFO', 'Tidak ada php.ini yang dimuat.');
        exit(0);
    }
    $text = file_get_contents($ini);
    $new = $text;
    foreach (['gd', 'zip', 'fileinfo', 'pdo_mysql', 'mbstring', 'openssl', 'curl'] as $ext) {
        if (! extension_loaded($ext)) {
            $new = preg_replace("/^;\s*extension\s*=\s*$ext\s*$/m", "extension=$ext", $new);
        }
    }
    if ($new === $text) {
        out('OK', 'php.ini tidak perlu diubah.');
        exit(0);
    }
    copy($ini, $ini.'.vfa-'.date('YmdHis').'.bak');
    file_put_contents($ini, $new);
    out('OK', "Ekstensi diaktifkan pada $ini (salinan lama disimpan sebagai .bak). Mulai ulang Apache.");
    exit(0);
}

if ($command === 'env') {
    if (! is_file(ROOT.'/.env')) {
        copy(ROOT.'/.env.example', ROOT.'/.env');
        out('OK', 'Berkas .env dibuat.');
    }
    $e = env_read();
    $changes = [];
    // Kunci yang sudah ada tidak pernah diganti: menggantinya merusak sesi dan rantai audit.
    foreach (['APP_KEY' => fn () => 'base64:'.base64_encode(random_bytes(32)), 'VFA_ENGINE_TOKEN' => fn () => bin2hex(random_bytes(32)), 'VFA_CHAIN_KEY' => fn () => bin2hex(random_bytes(32))] as $key => $make) {
        if (($e[$key] ?? '') === '') {
            $changes[$key] = $make();
            out('OK', "$key dibuat secara acak.");
        }
    }
    foreach (tools($e) as $name => $path) {
        if ($path) {
            $changes[['ffmpeg' => 'VFA_FFMPEG', 'ffprobe' => 'VFA_FFPROBE', 'mysqldump' => 'VFA_MYSQLDUMP', 'mysql' => 'VFA_MYSQL'][$name]] = $path;
        }
    }
    $changes['DB_HOST'] = ask('Alamat server database', $e['DB_HOST'] ?? '127.0.0.1', 'db-host');
    $changes['DB_PORT'] = ask('Port database', $e['DB_PORT'] ?? '3306', 'db-port');
    $changes['DB_USERNAME'] = ask('Pengguna database', $e['DB_USERNAME'] ?? 'root', 'db-user');
    $changes['DB_PASSWORD'] = ask('Kata sandi database (kosong pada XAMPP bawaan)', $e['DB_PASSWORD'] ?? '', 'db-pass');
    $changes['DB_DATABASE'] = ask('Nama database', $e['DB_DATABASE'] ?? 'video_forensics_ai', 'db-name');
    $changes['APP_URL'] = rtrim(ask('Alamat aplikasi', $e['APP_URL'] ?? 'http://localhost:8088', 'url'), '/');
    if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $changes['DB_DATABASE'])) {
        out('GAGAL', 'Nama database hanya boleh memuat huruf, angka, dan garis bawah.');
        exit(1);
    }
    env_write($changes);
    out('OK', 'Pengaturan .env disimpan.');
    exit(0);
}

if ($command === 'database') {
    $e = env_read();
    try {
        $pdo = connect($e, false);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$e['DB_DATABASE']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        connect($e, true);
        out('OK', "Database {$e['DB_DATABASE']} siap pada server ".$pdo->getAttribute(PDO::ATTR_SERVER_VERSION).'.');
        exit(0);
    } catch (PDOException $x) {
        out('GAGAL', 'Database: '.$x->getMessage());
        exit(1);
    }
}

if ($command === 'vhost') {
    $e = env_read();
    $port = (int) (parse_url($e['APP_URL'] ?? '', PHP_URL_PORT) ?: 8088);
    $public = str_replace('\\', '/', realpath(ROOT.'/public'));
    $lan = isset($options['lan']) || (! isset($options['yes']) && strtolower(ask('Izinkan komputer lain di jaringan membuka aplikasi? (y/t)', 't', 'lan-answer')) === 'y');
    $access = $lan ? 'Require all granted' : 'Require local';
    $conf = "# Dibuat oleh installer VIDEO FORENSICS AI. Hanya folder public yang dilayani.\nListen $port\n<VirtualHost *:$port>\n    DocumentRoot \"$public\"\n    <Directory \"$public\">\n        AllowOverride All\n        Options -Indexes +FollowSymLinks\n        $access\n    </Directory>\n"
        ."    <IfModule php_module>\n        php_value upload_max_filesize 128M\n        php_value post_max_size 130M\n        php_value memory_limit 512M\n        php_value max_execution_time 600\n        php_flag expose_php off\n    </IfModule>\n</VirtualHost>\n";
    $apache = $options['apache'] ?? xampp().'/apache';
    $main = "$apache/conf/httpd.conf";
    if (! is_file($main)) {
        file_put_contents(ROOT.'/storage/app/vfa-apache.conf', $conf);
        out('INFO', "httpd.conf tidak ditemukan di $apache. Contoh konfigurasi ditulis ke storage/app/vfa-apache.conf.");
        exit(0);
    }
    file_put_contents("$apache/conf/extra/vfa.conf", $conf);
    $text = file_get_contents($main);
    if (! str_contains($text, 'conf/extra/vfa.conf')) {
        copy($main, $main.'.vfa-'.date('YmdHis').'.bak');
        file_put_contents($main, rtrim($text)."\n\n# VIDEO FORENSICS AI\nInclude conf/extra/vfa.conf\n");
    }
    $test = find_tool('httpd', ["$apache/bin/httpd.exe"], '-t');
    out(! $windows || $test ? 'OK' : 'PERIKSA', "Apache melayani aplikasi pada port $port (".($lan ? 'dapat diakses jaringan' : 'hanya komputer ini').'). Mulai ulang Apache dari XAMPP.');
    exit(0);
}

if ($command === 'stop-engine') {
    $e = env_read();
    $root = ($e['VFA_STORAGE_ROOT'] ?? '') ?: ROOT.'/storage/app/private';
    $file = "$root/tmp/engine.pid";
    $pid = is_file($file) ? (int) file_get_contents($file) : 0;
    // PID dapat dipakai ulang sistem operasi: pastikan prosesnya memang Python.
    $name = $pid ? ($windows ? capture(['tasklist', '/FI', "PID eq $pid", '/FO', 'CSV', '/NH']) : @file_get_contents("/proc/$pid/cmdline")) : '';
    if ($pid && str_contains(strtolower((string) $name), 'python')) {
        capture($windows ? ['taskkill', '/PID', (string) $pid, '/T', '/F'] : ['kill', (string) $pid]);
        out('OK', 'Mesin analisis dihentikan.');
    } else {
        out('INFO', 'Mesin analisis tidak sedang berjalan.');
    }
    @unlink($file);
    exit(0);
}

// Perintah kecil untuk berkas batch: menghindari PHP sebaris di dalam berkas batch.
if ($command === 'url') {
    echo env_read()['APP_URL'] ?? 'http://localhost:8088';
    exit(0);
}
if ($command === 'port-open') {
    $target = $argv[2] ?? '';
    $port = match (true) {
        ctype_digit($target) => (int) $target,
        $target === 'db' => (int) (env_read()['DB_PORT'] ?? 3306),
        $target === 'engine' => (int) (env_read()['VFA_ENGINE_PORT'] ?? 8077),
        default => (int) (parse_url(env_read()['APP_URL'] ?? '', PHP_URL_PORT) ?: 80),
    };
    // Opsi --wait=N: tunggu sampai port terbuka, paling lama N detik. Lebih andal daripada jeda tetap.
    $until = microtime(true) + (int) ($options['wait'] ?? 0);
    do {
        if ($socket = @fsockopen('127.0.0.1', $port, $n, $s, 2)) {
            fclose($socket);
            exit(0);
        }
        usleep(500000);
    } while (microtime(true) < $until);
    exit(1);
}

// Dipanggil saat Apache tidak kunjung melayani aplikasi: jelaskan penyebab yang paling umum.
if ($command === 'apache-help') {
    $busy = array_filter([80, 443], fn ($port) => @fsockopen('127.0.0.1', $port, $n, $s, 1) !== false);
    foreach ($busy as $port) {
        out('PERIKSA', "Port $port dipakai program lain (sering kali IIS, \"World Wide Web Publishing Service\"), sehingga Apache tidak dapat menyala.");
    }
    if ($busy) {
        echo '          -> Hentikan layanan itu dari services.msc, atau ubah baris Listen pada '.xampp().'/apache/conf/httpd.conf'.PHP_EOL
            .'             (port 443: conf/extra/httpd-ssl.conf), lalu jalankan start.bat lagi.'.PHP_EOL;
    } else {
        out('PERIKSA', 'Apache belum melayani aplikasi. Nyalakan dari XAMPP Control Panel dan baca pesan galatnya, atau '.xampp().'/apache/logs/error.log.');
    }
    exit(1);
}

fwrite(STDERR, "Perintah tidak dikenal. Pilihan: check, phpini, env, database, vhost, stop-engine, url, port-open, apache-help\n");
exit(2);
