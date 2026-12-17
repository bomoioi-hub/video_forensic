# Metodologi dan keterbatasan

## Prinsip

Sistem memisahkan empat lapisan: **observed facts** (pengukuran), **anomalies** (pengukuran yang melampaui ambang), **interpretation** (penjelasan teknis beserta alternatif wajarnya), dan **conclusion** (klasifikasi menurut aturan terbuka). Analisis hanya membaca salinan kerja yang hash-nya sama dengan barang bukti. Parameter, versi perangkat lunak, dan nilai per-frame (`frames.csv`) disimpan sehingga pemeriksaan dapat diulang; pengujian memastikan dua kali analisis menghasilkan temuan yang sama.

## Metode

| Metode | Cara kerja | Ambang utama |
|---|---|---|
| Frame beku | Beda rata-rata, SSIM (Wang dkk., 2004), jarak histogram Bhattacharyya, dan pHash terhadap frame sebelumnya, hanya bila sekitarnya bergerak | MAD ≤ 0,12; SSIM ≥ 0,998; pHash ≤ 2 bit |
| Segmen berulang | Pencarian kandidat dengan LSH pada pHash, diverifikasi sidik luma 32×32. Kecocokan harus jauh lebih baik daripada saat digeser ±3 frame, sehingga adegan diam gugur | ≥ 8 frame; beda ≤ 2,5 |
| Sisipan | Dua perubahan tajam berdekatan, sedangkan frame di luar keduanya menyambung | Beda luar < 25% beda dalam dan < 6 |
| Penghapusan | Celah timestamp pada video ber-frame rate tetap; lompatan satu frame dalam satu adegan | Celah > 1,8 interval; skor lokal > 8; SSIM turun ≥ 0,05 |
| Optical flow | Farnebäck (2003), lonjakan terhadap median lokal | Skor > 8 |
| Kompresi | Keteraturan GOP, jejak blok 8×8, periodisitas ukuran P-frame yang terinspirasi gagasan kompresi ganda Wang dan Farid (2006) | Puncak > 120 × median spektrum |
| Noise | Penduga Immerkær (1996) per blok pada resolusi asli | Rasio > 1,6; selisih > 0,3; skor > 8 |
| Splicing | Enam ciri bebas di tiap batas adegan dan titik anomali: noise, kompresi, bitrate, struktur stream, temporal, audio | ≥ 2 ciri serentak |
| Audio | Nol digital di tengah audio aktif, pergeseran lantai noise pada pita mel, lompatan gelombang, celah paket | ≥ 50 ms; ≥ 8 dB pada ≥ 60% pita |
| ELA | Hanya peta panas untuk mata pemeriksa | Tidak menghasilkan temuan |

Ambang ditetapkan secara empiris dari video sintetis dan beberapa rekaman terbuka, bukan dari kalibrasi statistik. Implementasi periodisitas P-frame adalah versi sederhana dan bukan replikasi makalah aslinya.

## Aturan klasifikasi

*Inconclusive* bila video kurang dari 16 frame atau metode wajib tidak selesai. *Potential Manipulation Indicators Detected* bila ada temuan tinggi atau temuan sedang dari minimal dua metode. *Further Examination Required* bila temuan sedang hanya dari satu metode atau pemeriksaan memakai sampling. *No Significant Anomaly Detected* untuk sisanya. Lompatan pada tepi segmen duplikat adalah akibat peristiwa yang sama, sehingga diturunkan menjadi rendah dan tidak dihitung sebagai bukti kedua.

## Yang belum dapat dilakukan

Sistem tidak memeriksa manipulasi lokal di dalam frame (penghapusan atau penambahan objek), identifikasi kamera lewat PRNU, Electric Network Frequency, kesesuaian gerak bibir, maupun keaslian tanda tangan C2PA. Penghapusan pada adegan diam tidak terdeteksi. Perbedaan noise juga memudar bila hasil suntingan dikompresi ulang dengan kuat: pada video uji, ciri noise masih terbaca pada CRF 21 tetapi hilang mulai CRF 24. Film, video musik, dan materi yang disunting secara sah akan menghasilkan banyak temuan karena memang disunting.

## Rujukan

Farnebäck, G. (2003). Two-frame motion estimation based on polynomial expansion. In J. Bigun & T. Gustavsson (Eds.), *Image Analysis (SCIA 2003)*, Lecture Notes in Computer Science, vol. 2749 (pp. 363–370). Springer. https://doi.org/10.1007/3-540-45103-X_50

Immerkær, J. (1996). Fast noise variance estimation. *Computer Vision and Image Understanding, 64*(2), 300–302. https://doi.org/10.1006/cviu.1996.0060

Wang, W., & Farid, H. (2006). Exposing digital forgeries in video by detecting double MPEG compression. In *Proceedings of the 8th Workshop on Multimedia and Security* (pp. 37–47). ACM. https://doi.org/10.1145/1161366.1161375

Wang, Z., Bovik, A. C., Sheikh, H. R., & Simoncelli, E. P. (2004). Image quality assessment: From error visibility to structural similarity. *IEEE Transactions on Image Processing, 13*(4), 600–612. https://doi.org/10.1109/TIP.2003.819861
