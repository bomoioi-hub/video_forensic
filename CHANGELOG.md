# Catatan perubahan

## Belum dirilis

Tampilan dirapikan tanpa mengubah rute, izin, atau logika analisis.

- Timeline forensik menjadi pusat halaman analisis: latar gelap, penggaris waktu yang tepat posisi, baris cuplikan, dan kepala putar berkode waktu.
- "No Significant Anomaly Detected" tidak lagi hijau, agar tidak terbaca sebagai pernyataan bahwa video asli.
- Dasbor menonjolkan pekerjaan yang menunggu; tiga grafik batang diganti daftar ringkas.
- Riwayat analisis pada halaman barang bukti tidak lagi terpotong.
- Menu, tombol, dan penomoran halaman memakai bahasa Indonesia. Istilah klasifikasi dan status laporan tetap.
- CSS dan JS dimuat ulang otomatis oleh browser setelah berkasnya berubah.

Perbaikan: permintaan bersamaan pada Apache di Windows tidak lagi sesekali gagal dengan galat 500 karena isi `.env` hilang sesaat.

## 1.0.2 – 2026-12-17

Installer dan seluruh skrip Windows kini diuji otomatis pada Windows dengan XAMPP 8.2.12 sungguhan. Perbaikan yang lahir dari uji itu:

- Composer yang terpasang benar tidak lagi dilaporkan hilang.
- Klien `mysqldump` dan `mysql` milik XAMPP didahulukan dari versi lain di PATH.
- Bentrokan port 80 atau 443 dijelaskan beserta cara mengatasinya.
- Jeda tetap diganti dengan menunggu layanan benar-benar siap.
- `install.bat` yang diulang tidak meminta akun Super Admin lagi, dan salah ketik kata sandi dapat diulang.
- Menjalankan `start.bat` dua kali tidak lagi merusak catatan PID mesin Python.

## 1.0.1 – 2026-12-17

Posisi pergeseran noise kini ditentukan sampai tingkat frame, sehingga kandidat penyambungan tidak lagi bergantung pada skor lompatan visual yang berada di sekitar ambang dan berbeda antar-mesin. Selisih noise minimum turun dari 0,5 menjadi 0,3 agar perubahan yang lebih lemah tetap terbaca, dan video acuan uji kini tetap.

## 1.0.0 – 2026-12-17

Rilis pertama: manajemen kasus dan barang bukti, mesin analisis video dan audio, adapter model deepfake ONNX, asisten pembaca hasil, timeline forensik, laporan PDF dengan review dan QR Code, chain of custody berantai HMAC, installer Windows, serta cadangan dan pemulihan.
