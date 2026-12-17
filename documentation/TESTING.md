# Pengujian

## Menjalankan

```
php vendor/bin/phpunit --testsuite Feature
python -m pip install -r python-engine/requirements-dev.txt
python -m pytest python-engine/tests
```

Uji integrasi menyalakan mesin Python yang sesungguhnya dan menjalankan alur dari unggah sampai PDF. Atur `VFA_TEST_PYTHON` ke Python yang memiliki dependency mesin, lalu jalankan `php vendor/bin/phpunit --testsuite Integration`. Dependency pengembangan PHP dipasang dengan `composer install` tanpa `--no-dev`.

## Pengujian di Windows dan XAMPP

Setiap push menjalankan dua alur GitHub Actions. `tests.yml` menguji kode Laravel (PHP 8.2 dan 8.3) serta mesin Python (3.12 dan 3.13) di Ubuntu dan Windows. `windows-install.yml` mengekstrak XAMPP portabel 8.2.12 di Windows Server, lalu `tests/e2e/windows.cmd` menjalankan `install.bat` dua kali, `start.bat` ketika port 80 bentrok dan ketika bebas, memastikan `.env` dan log tidak dapat diunduh, menjalankan alur penuh lewat Chrome (`tests/e2e/flow.py`), mencadangkan dan memulihkan, lalu menjalankan `stop.bat`. Yang tidak tercakup: pemasangan interaktif dengan jawaban yang diketik, XAMPP versi installer, akses dari komputer lain, serta `backup.bat` dan `restore.bat` yang bertanya kepada pengguna (perintah `artisan` di baliknya diuji).

## Video uji

Folder `samples` berisi tujuh video yang gambarnya dihitung seluruhnya oleh `python-engine/tests/synth.py`, tanpa materi pihak ketiga, dan dirilis sebagai CC0. Semuanya 640×360 pada 25 fps. Uji kebenaran membaca berkas ini apa adanya dan tidak meng-encode ulang, karena versi FFmpeg yang berbeda menghasilkan piksel yang berbeda.

| Berkas | Manipulasi yang diketahui | Hasil yang disyaratkan uji |
|---|---|---|
| `01_normal.mp4` | Tidak ada | Tidak ada anomali |
| `02_frame_duplikat.mp4` | Frame 60–69 beku; frame 120–159 salinan frame 20–59 | Beku tepat 60–69; salinan dalam toleransi 2 frame |
| `03_pergantian_adegan.mp4` | Pergantian adegan di frame 75 dan 150 | Batas adegan tepat; tidak ada temuan splicing |
| `04_audio_terpotong.mkv` | Nol digital 3,0–3,5 detik; latar akustik berganti di 5,5 detik | Toleransi 0,05 dan 0,2 detik |
| `05_kompresi_berbeda.mp4` | Mulai frame 100 berasal dari kompresi sangat kuat | Kandidat splicing dalam toleransi 2 frame |
| `06_sisipan_frame.mp4` | Frame asing 90–93 | Tepat 90–93 |
| `07_frame_dihapus.mp4` | 25 frame hilang setelah frame 99 | Lompatan tepat di frame 100 |

## Hasil pada 17 Desember 2026

Lingkungan: Ubuntu 24.04, PHP 8.3.6, Python 3.13, FFmpeg 6.1, MariaDB 10.11.

| Rangkaian | Hasil |
|---|---|
| Mesin Python (53 uji) | Lulus |
| Laravel Feature (34 uji, 250 pemeriksaan) | Lulus |
| Integrasi Laravel–Python (3 uji, 51 pemeriksaan) | Lulus |
| Alur penuh lewat Chrome dengan tiga peran di MariaDB | Lulus, tanpa galat konsol |
| Cadangan, pemulihan, dan penolakan cadangan yang diubah | Lulus, diperiksa manual |

Uji mencakup sembilan format video, ketepatan nomor frame, jalur berkas berbahaya, playlist yang menyamar sebagai video, batas antar-peran, perusakan barang bukti, dan perusakan rantai audit.

Pada rekaman nyata tanpa penyuntingan yang tersedia saat pengembangan (CCTV `vtest.avi` milik OpenCV, 795 frame), mesin tidak melaporkan anomali. Satu rekaman tentu tidak cukup untuk menyatakan tingkat false positive.

## Yang belum diuji

Tidak ada evaluasi akurasi pada dataset forensik, dan belum ada model deepfake sungguhan yang diuji; adapternya diuji dengan model buatan yang hanya menghitung rerata piksel.
