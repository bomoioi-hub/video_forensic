# Panduan administrator

## Peran

| Peran | Kewenangan bawaan |
|---|---|
| Super Admin | Seluruh fungsi. Izinnya tidak dapat dikurangi. |
| Administrator | Semua kasus, barang bukti, dan analisis; penerbitan laporan; pengelolaan investigator dan reviewer |
| Investigator | Kasus yang ia tangani, buat, atau pegang barang buktinya; analisis; laporan |
| Reviewer | Membaca semua kasus; meninjau, menyetujui, dan menerbitkan laporan |

Super Admin dapat mengubah izin tiga peran lain pada **Manajemen pengguna**. Pengguna tidak dihapus, melainkan dinonaktifkan, agar namanya tetap terbaca pada riwayat.

## Pengaturan

**Pengaturan sistem** memuat identitas aplikasi dan institusi, logo, kop, footer, watermark, awalan nomor laporan, alamat QR Code, nilai bawaan analisis, dan mode asisten. Pengaturan rahasia (kata sandi database, token, kunci API) hanya berada di `.env`. Perubahan identitas tidak mengubah laporan yang sudah dibuat.

## Asisten AI

Mode bawaan tidak memakai model bahasa. Untuk **AI lokal**, pasang Ollama, unduh model dengan `ollama pull`, lalu isi nama modelnya. Untuk **AI eksternal**, isi `VFA_EXTERNAL_AI_KEY` pada `.env`, alamat API HTTPS, dan centang persetujuan; mode ini mengirim metadata dan temuan ke luar laboratorium. Nama berkas, nama orang, dan nama kasus tidak ikut dikirim, tetapi tag metadata encoder dapat terbawa. Jawaban diperiksa terhadap data: timestamp dan nomor frame yang tidak ada dalam hasil, serta pernyataan kepastian, ditandai merah.

## Cadangan dan pemulihan

`backup.bat` atau **Database dan cadangan** menulis folder berisi `database.sql`, `manifest.json` dengan SHA-256 tiap berkas, dan bila dipilih seluruh barang bukti asli, hasil, dan laporan. Folder bawaannya berada di dalam penyimpanan privat, jadi atur `VFA_BACKUP_PATH` ke disk lain. `restore.bat` memeriksa seluruh hash dan kecocokan `VFA_CHAIN_KEY` sebelum mengubah apa pun, lalu memverifikasi rantai sesudahnya.

## Pemeliharaan

`start_queue.bat` menjalankan `php artisan vfa:maintenance` saat mulai: menandai analisis yang terputus dan menghapus unggahan terbengkalai serta cache frame yang lebih tua dari `VFA_TEMP_DAYS`. Agar berjalan tiap jam, daftarkan `php artisan schedule:run` setiap menit pada Windows Task Scheduler. Barang bukti, hasil, dan laporan tidak pernah dihapus otomatis.

Audit log dan log aplikasi berada di **Pengaturan sistem**. Tekan **Periksa rantai** secara berkala, atau jalankan `php artisan vfa:check`.

## Kinerja

Pada mesin uji 2 inti CPU tanpa GPU, video 1080p 30 fps berdurasi 3 menit (358 MB) selesai dalam 155 detik dengan memori puncak 515 MiB. Untuk video panjang, perkecil lebar frame kerja atau naikkan langkah frame. `VFA_ENGINE_MAX_JOBS` menentukan jumlah analisis bersamaan; jumlah queue worker `analysis` perlu ditambah dengan angka yang sama.
