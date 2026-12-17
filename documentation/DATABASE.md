# Dokumentasi database

Skema dibuat lewat migration di `database/migrations` dan diuji pada MariaDB 10.11 serta SQLite. XAMPP 8.2.12 membawa MariaDB 10.4.

| Kelompok | Tabel |
|---|---|
| Akses | `users`, `roles`, `permissions`, `role_user`, `permission_role`, `sessions`, `personal_access_tokens` |
| Perkara | `cases`, `evidences`, `evidence_hashes`, `upload_sessions` |
| Analisis | `analysis_jobs`, `analysis_methods`, `analysis_results`, `video_metadata`, `extracted_frames`, `detected_scenes`, `audio_analysis`, `manipulation_indicators`, `deepfake_analysis`, `forensic_timeline`, `ai_models`, `assistant_messages` |
| Laporan | `forensic_reports`, `report_versions`, `report_reviews` |
| Catatan | `chain_of_custody`, `audit_logs`, `application_logs` |
| Sistem | `system_settings`, `counters`, `jobs`, `failed_jobs`, `cache` |

Satu kasus memiliki banyak barang bukti, satu barang bukti banyak analisis, satu analisis banyak temuan dan frame, satu analisis banyak laporan, dan satu laporan banyak versi. Foreign key ke kasus, barang bukti, dan analisis tidak memakai penghapusan berantai, sehingga data yang dirujuk tidak dapat terhapus. `manipulation_indicators` menampung temuan dari semua ranah (visual, audio, metadata, deepfake), dibedakan kolom `domain`.

`chain_of_custody` dan `audit_logs` memiliki trigger yang menolak `UPDATE` dan `DELETE`. `current_hash` adalah HMAC-SHA256 atas `previous_hash` dan isi baris, sedangkan `counters` menyimpan jumlah dan ujung rantai agar penghapusan catatan terakhir pun terdeteksi. `report_versions.snapshot` menyimpan seluruh data yang dicetak pada PDF. `users` memakai soft delete; tabel perkara tidak menyediakan penghapusan.
