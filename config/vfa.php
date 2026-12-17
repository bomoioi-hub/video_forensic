<?php

return [
    'version' => '1.0.2',

    'engine' => [
        'url' => rtrim(env('VFA_ENGINE_URL', 'http://127.0.0.1:8077'), '/'),
        'token' => env('VFA_ENGINE_TOKEN', ''),
    ],

    // Kunci HMAC untuk rantai audit dan chain of custody. Simpan salinannya terpisah dari database.
    'chain_key' => env('VFA_CHAIN_KEY', ''),

    'upload' => [
        'max_bytes' => (int) env('VFA_MAX_UPLOAD_MB', 20480) * 1048576,
        'chunk_bytes' => 5 * 1048576,
        // Ekstensi => MIME yang dapat diterima dari pemeriksaan isi berkas (bukan dari browser).
        'formats' => [
            'mp4' => ['video/mp4', 'video/quicktime', 'video/x-m4v', 'video/3gpp'],
            'm4v' => ['video/mp4', 'video/x-m4v', 'video/quicktime'],
            'mov' => ['video/quicktime', 'video/mp4'],
            'avi' => ['video/x-msvideo', 'video/avi'],
            'mkv' => ['video/x-matroska', 'application/x-matroska', 'video/webm'],
            'webm' => ['video/webm', 'video/x-matroska', 'application/x-matroska'],
            'wmv' => ['video/x-ms-asf', 'video/x-ms-wmv', 'application/vnd.ms-asf'],
            'flv' => ['video/x-flv'],
            'mpeg' => ['video/mpeg', 'video/mp2p', 'video/mpv', 'video/mp2t', 'application/octet-stream'],
            'mpg' => ['video/mpeg', 'video/mp2p', 'video/mpv', 'video/mp2t', 'application/octet-stream'],
        ],
    ],

    'analysis' => [
        'timeout' => (int) env('VFA_ANALYSIS_TIMEOUT', 4 * 3600),
        'poll_seconds' => 2,
        'temp_days' => (int) env('VFA_TEMP_DAYS', 7),
    ],

    'backup' => [
        'dump' => env('VFA_MYSQLDUMP', 'mysqldump'),
        'client' => env('VFA_MYSQL', 'mysql'),
        'path' => env('VFA_BACKUP_PATH', storage_path('app/private/backups')),
    ],

    'llm' => ['key' => env('VFA_EXTERNAL_AI_KEY', '')],

    // Peran bawaan. Super Admin selalu memiliki seluruh izin dan tidak dapat dikurangi.
    'permissions' => [
        'cases.view' => 'Melihat kasus', 'cases.view_all' => 'Melihat kasus milik semua orang', 'cases.create' => 'Membuat kasus',
        'cases.update' => 'Mengubah kasus', 'cases.archive' => 'Mengarsipkan kasus',
        'evidence.view' => 'Melihat barang bukti', 'evidence.upload' => 'Menerima dan mengunggah barang bukti',
        'evidence.transfer' => 'Memindahkan tanggung jawab barang bukti', 'evidence.verify' => 'Memverifikasi integritas',
        'analysis.view' => 'Melihat hasil analisis', 'analysis.run' => 'Menjalankan analisis',
        'reports.view' => 'Melihat laporan', 'reports.create' => 'Menyusun laporan', 'reports.review' => 'Meninjau dan menyetujui laporan',
        'reports.publish' => 'Menerbitkan laporan', 'custody.view' => 'Melihat chain of custody',
        'users.investigators' => 'Mengelola investigator dan reviewer', 'users.manage' => 'Mengelola semua pengguna', 'roles.manage' => 'Mengelola peran',
        'settings.manage' => 'Mengatur sistem', 'models.manage' => 'Mengatur model AI', 'database.manage' => 'Mengelola database dan cadangan',
        'audit.view' => 'Melihat audit log',
    ],
    'roles' => [
        'super_admin' => ['Super Admin', ['*']],
        'administrator' => ['Administrator', ['cases.view', 'cases.view_all', 'cases.create', 'cases.update', 'cases.archive', 'evidence.view', 'evidence.upload',
            'evidence.transfer', 'evidence.verify', 'analysis.view', 'analysis.run', 'reports.view', 'reports.publish', 'custody.view', 'users.investigators']],
        'investigator' => ['Investigator', ['cases.view', 'cases.create', 'cases.update', 'evidence.view', 'evidence.upload', 'evidence.transfer', 'evidence.verify',
            'analysis.view', 'analysis.run', 'reports.view', 'reports.create', 'custody.view']],
        'reviewer' => ['Reviewer', ['cases.view', 'cases.view_all', 'evidence.view', 'evidence.verify', 'analysis.view', 'reports.view', 'reports.review',
            'reports.publish', 'custody.view']],
    ],

    // Pengaturan yang dapat diubah Super Admin beserta nilai awalnya.
    'settings' => [
        'app_name' => 'VIDEO FORENSICS AI', 'institution_name' => '', 'institution_address' => '', 'institution_contact' => '',
        'lab_name' => 'Laboratorium Forensik Video Digital', 'logo_path' => '',
        'report_header' => '', 'report_footer' => 'Dokumen ini hanya sah bila hash SHA-256-nya sesuai dengan halaman verifikasi.',
        'report_watermark' => 'CONFIDENTIAL', 'report_prefix' => 'VFA-LAB', 'verification_url' => '',
        'analysis_width' => '480', 'frame_step' => '1', 'max_frames' => '60000', 'extract_interval' => '1', 'scene_threshold' => '27',
        'silence_db' => '-50', 'deepfake_interval' => '1', 'deepfake_max_frames' => '120', 'max_upload_mb' => '20480',
        'assistant_mode' => 'rules', 'local_ai_url' => 'http://127.0.0.1:11434', 'local_ai_model' => '',
        'external_ai_url' => '', 'external_ai_model' => '', 'external_ai_consent' => '0',
    ],
];
