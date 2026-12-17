# VIDEO FORENSICS AI

Laboratorium forensik video digital berbasis web yang berjalan lokal di XAMPP. [English version](README.en.md)

![Ruang kerja analisis](documentation/images/analysis.jpg)

Aplikasi ini menerima video sebagai barang bukti, menghitung dan memverifikasi SHA-256, memeriksa metadata, frame, kompresi, noise, dan audio, mencatat chain of custody, lalu menghasilkan laporan PDF yang ditinjau reviewer dan dapat diverifikasi lewat QR Code. Seluruh pemeriksaan berjalan di komputer sendiri tanpa API berbayar dan tanpa koneksi internet.

## Batas yang harus dipahami

Tidak ada algoritma yang dapat menjamin autentisitas video dalam semua kondisi. Anomali bukan bukti manipulasi yang disengaja, dan ketiadaan anomali bukan bukti video asli. Ambang deteksi diuji pada video sintetis yang manipulasinya diketahui persis, dan belum divalidasi pada dataset forensik berskala besar; karena itu proyek ini tidak mengklaim angka akurasi. Baca [metodologi](documentation/METHODOLOGY.md) sebelum memakai hasilnya dalam perkara.

Model deteksi deepfake tidak disertakan. Sebelum administrator memasang model ONNX, aplikasi menampilkan `MODEL NOT CONFIGURED` dan tidak memberi penilaian apa pun mengenai deepfake.

## Kemampuan

| Bagian | Isi |
|---|---|
| Barang bukti | Unggah bertahap yang dapat dilanjutkan, MP4/M4V/MOV/AVI/MKV/WebM/WMV/FLV/MPEG, penyimpanan privat read-only, salinan kerja, verifikasi hash |
| Analisis visual | Frame beku dan segmen berulang, sisipan, penghapusan, splicing, kompresi dan GOP, noise, optical flow, warna dan cahaya, ELA sebagai alat bantu, deteksi adegan |
| Analisis audio | Waveform, spektrogram, bagian senyap, diskontinuitas, pergeseran noise latar, sinkronisasi stream |
| Pelaporan | PDF sembilan bab dan lampiran, versi beku, review dan persetujuan, QR Code dan hash PDF final |
| Tata kelola | Empat peran dengan matriks izin, chain of custody dan audit log append-only berantai HMAC, cadangan dan pemulihan |
| Asisten | Mode berbasis aturan (bawaan), LLM lokal lewat Ollama, atau API eksternal yang harus diaktifkan secara sadar |

## Pemasangan singkat (Windows 10/11)

Siapkan XAMPP 8.2, Composer, Python 3.11 sampai 3.13 (64-bit), dan FFmpeg 5.1 atau lebih baru. Letakkan proyek di luar `htdocs`, misalnya dengan `git clone https://github.com/bomoioi-hub/video_forensic.git C:\video-forensics-ai`, nyalakan MySQL dari XAMPP Control Panel, lalu jalankan `install.bat`. Setelah selesai, mulai ulang Apache dan jalankan `start.bat`. Alamat bawaannya `http://localhost:8088`. Langkah lengkap dan pemecahan masalah ada di [panduan instalasi](documentation/INSTALLATION.md).

## Dokumentasi

[Instalasi](documentation/INSTALLATION.md) · [Panduan pengguna](documentation/USER_MANUAL.md) · [Panduan administrator](documentation/ADMIN_MANUAL.md) · [Metodologi](documentation/METHODOLOGY.md) · [Model deepfake](documentation/MODELS.md) · [API](documentation/API.md) · [Database](documentation/DATABASE.md) · [Pengujian](documentation/TESTING.md) · [Lisensi pihak ketiga](documentation/THIRD_PARTY.md)

## Teknologi

Laravel 12 (PHP 8.2), MySQL/MariaDB, Bootstrap 5, Chart.js, DataTables, SweetAlert2, dompdf, dan mesin Python terpisah (FastAPI, FFmpeg, OpenCV, PySceneDetect, librosa, SciPy, ONNX Runtime). Laravel 12 dipilih karena XAMPP terbaru membawa PHP 8.2, sedangkan Laravel 13 membutuhkan PHP 8.3.

## Lisensi

Kode proyek ini berlisensi [MIT](LICENSE). Dependency dan model AI tunduk pada lisensinya masing-masing.
