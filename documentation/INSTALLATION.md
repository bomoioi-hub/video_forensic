# Panduan instalasi Windows

## 1. Perangkat lunak yang dibutuhkan

| Perangkat | Versi | Cara memasang |
|---|---|---|
| XAMPP | 8.2 (64-bit) | https://www.apachefriends.org |
| Composer | 2.x | https://getcomposer.org/download/ |
| Python | 3.11, 3.12, atau 3.13, 64-bit | `winget install Python.Python.3.12` |
| FFmpeg | 5.1 atau lebih baru | `winget install Gyan.FFmpeg` |

Buka jendela Command Prompt baru setelah memasang FFmpeg agar PATH diperbarui. Internet hanya dibutuhkan selama pemasangan. RAM 8 GB adalah titik awal yang wajar, dan ruang disk minimal dua kali ukuran barang bukti karena setiap video memiliki salinan kerja.

## 2. Menempatkan proyek

Ekstrak atau klon proyek ke folder di **luar** `htdocs`, misalnya dengan `git clone https://github.com/bomoioi-hub/video_forensic.git C:\video-forensics-ai`. Dengan begitu Apache hanya melayani folder `public`. Bila proyek terpaksa berada di `htdocs`, berkas `.htaccess` di akar proyek mengalihkan semua permintaan ke `public`, tetapi penempatan di luar `htdocs` tetap lebih aman.

## 3. Menjalankan installer

Nyalakan MySQL dari XAMPP Control Panel, lalu jalankan `install.bat`. Bila `httpd.conf` tidak dapat ditulis, jalankan sebagai administrator. Installer melakukan delapan langkah berikut dan aman diulang bila berhenti di tengah jalan.

1. Mengaktifkan ekstensi PHP yang diperlukan pada `php.ini` (salinan lama disimpan sebagai `.bak`).
2. Memeriksa XAMPP, PHP, Composer, Python, FFmpeg, dan server database.
3. Memasang dependency PHP.
4. Membuat lingkungan Python di `python-engine\.venv` dan memasang dependency.
5. Membuat `.env` beserta tiga kunci acak, lalu menanyakan koneksi database dan alamat aplikasi.
6. Membuat database, menjalankan migration, dan mengisi data acuan.
7. Membuat akun Super Admin. Anda mengetik sendiri kata sandinya; tidak ada kata sandi bawaan.
8. Menambahkan virtual host Apache pada port 8088 dan memeriksa koneksi Laravel ke Python.

Mulai ulang Apache dari XAMPP Control Panel, kemudian jalankan `start.bat`.

**Salin `.env` ke tempat terpisah yang aman.** Tanpa `VFA_CHAIN_KEY`, rantai chain of custody lama tidak dapat diverifikasi.

## 4. Skrip sehari-hari

| Skrip | Kegunaan |
|---|---|
| `start.bat` | Menyalakan MySQL dan Apache bila belum hidup, mesin Python, dan queue worker, lalu membuka aplikasi |
| `stop.bat` | Menghentikan mesin Python dan queue worker |
| `start_python_engine.bat`, `start_queue.bat` | Menyalakan satu layanan saja |
| `check_environment.bat` | Memeriksa seluruh komponen |
| `setup_database.bat` | Membuat database dan menjalankan migration |
| `backup.bat`, `restore.bat` | Mencadangkan dan memulihkan |

## 5. Akses dari komputer lain dan QR Code

Secara bawaan aplikasi hanya dapat dibuka dari komputer tempat ia dipasang. Agar ponsel dapat memindai QR Code laporan, jalankan `php scripts\setup.php vhost --lan`, izinkan port 8088 pada Windows Firewall, lalu isi **Pengaturan sistem → Laporan → Alamat server untuk QR Code** dengan alamat jaringan, misalnya `http://192.168.1.10:8088`. Alamat ini harus diisi sebelum laporan dibuat karena tercetak di dalam PDF. Baca [SECURITY.md](../SECURITY.md) sebelum membuka akses jaringan.

## 6. Pemecahan masalah

| Gejala | Penyebab dan tindakan |
|---|---|
| Barang bukti terus berstatus "Diproses" | Queue worker atau mesin Python mati. Jalankan `start_queue.bat` dan `start_python_engine.bat`. |
| "Token internal tidak cocok" | Mesin Python dijalankan sebelum `.env` berubah. Jalankan `stop.bat`, lalu `start.bat`. |
| "Program tidak ditemukan: ffmpeg" | Isi `VFA_FFMPEG` dan `VFA_FFPROBE` pada `.env` dengan jalur lengkap, memakai garis miring `/`. |
| "Unrecognized option fps_mode" | FFmpeg lebih lama dari 5.1. Perbarui. |
| "Port 80 dipakai program lain" | Biasanya IIS. Hentikan "World Wide Web Publishing Service" dari `services.msc`, atau ubah `Listen 80` pada `httpd.conf`. Aplikasi ini sendiri memakai port 8088. |
| Port 8088 dipakai program lain | Ubah `APP_URL` pada `.env`, lalu jalankan `php scripts\setup.php vhost`. |
| Halaman 500 setelah mengubah `.env` | Jalankan `php artisan config:clear`, lalu lihat `storage\logs`. |
| XAMPP bukan di `C:` sampai `F:` | `set XAMPP_HOME=G:\xampp` sebelum menjalankan skrip. |
