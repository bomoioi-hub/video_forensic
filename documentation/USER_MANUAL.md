# Panduan pengguna

## Alur kerja

Pemeriksaan bergerak dari kasus, ke barang bukti, ke analisis, ke laporan, lalu ke review. Super Admin atau Administrator membuatkan akun dengan kata sandi sementara yang wajib diganti saat masuk pertama.

## 1. Kasus dan barang bukti

Buat kasus dari menu **Kasus**, lalu pilih **Tambah barang bukti**. Isi data penerimaan, letakkan satu atau beberapa video, dan tekan **Mulai unggah**. Bila pihak penyerah memberi hash SHA-256, isikan di kolom berkas yang bersangkutan; perbedaan hash langsung ditandai merah dan dicatat. Unggahan yang terputus dilanjutkan dari potongan terakhir selama halaman belum ditutup.

Setelah diterima, berkas asli dikunci read-only. Sistem menghitung ulang hash dari disk, membuat salinan kerja, dan membaca video dengan FFprobe. Format yang tidak dapat diputar browser mendapat pratinjau MP4, yang tidak pernah dipakai sebagai bahan analisis.

Tombol **Verifikasi integritas** menghitung ulang SHA-256 berkas asli. Bila hasilnya berbeda, halaman menampilkan peringatan merah, peristiwa dicatat, dan analisis baru ditolak.

## 2. Menjalankan analisis

Pada halaman barang bukti, atur parameter lalu tekan **Mulai analisis**. Langkah frame 1 memeriksa seluruh frame; nilai lebih besar mempercepat pemeriksaan tetapi menurunkan cakupan, dan sistem tidak akan memberi kesimpulan "tanpa anomali" pada pemeriksaan sampling. Analisis berjalan di latar belakang dan halaman boleh ditutup.

## 3. Membaca hasil

![Ruang kerja](images/analysis.jpg)

Pemutar video, penampil frame, dan timeline selalu berada di atas. Klik tanda atau posisi mana pun pada timeline untuk membuka frame terkait; baris **Cuplikan** menampilkan frame tersimpan yang terdekat dengan posisi itu. Posisi video selalu ditulis sebagai kode waktu dan nomor frame, misalnya `00:00:04.800 f120`. Penampil frame menampilkan PNG lossless resolusi asli yang dapat diperbesar, diunduh, dan ditandai dengan catatan. Frame yang ditandai ikut dicetak pada laporan.

Setiap temuan memisahkan **fakta terukur** dari **interpretasi teknis**. Tingkat *tinggi* berarti polanya kuat dan sulit muncul kebetulan, *sedang* berarti perlu diperiksa, *rendah* berarti lazim terjadi secara wajar, dan *informasi* bukan anomali. Tingkat ini bukan probabilitas.

Warna hijau hanya dipakai untuk hal yang sudah diverifikasi atau disahkan, seperti hash yang cocok dan laporan yang disetujui. "No Significant Anomaly Detected" sengaja diberi penanda netral karena tidak adanya temuan tidak membuktikan bahwa video asli.

Tab **Frame** memuat galeri, adegan, dan perbandingan dua frame. Tab **Metode** memuat parameter, pengukuran, dan keterbatasan tiap metode. Tab **Asisten** menjelaskan hasil; jawabannya tidak ikut dicetak pada laporan.

## 4. Laporan

Tekan **Buat laporan**. Klasifikasi sistem sudah terpilih; bila Anda memilih klasifikasi lain, alasannya wajib ditulis dan ikut tercetak. Laporan membekukan data pada saat dibuat, jadi tandai frame dan tulis catatan temuan terlebih dahulu.

Ajukan laporan setelah PDF selesai. Reviewer dapat memberi komentar, meminta revisi, atau menyetujui. Pemeriksa tidak dapat meninjau laporannya sendiri. Setelah disetujui, **Terbitkan PDF final** membuat dokumen final dan mencatat hash-nya. Perubahan sesudah itu selalu menjadi versi baru yang harus ditinjau ulang; versi lama tetap tersimpan.

## 5. Verifikasi laporan

Pindai QR Code atau buka alamatnya, lalu unggah PDF yang diterima. Halaman itu menyatakan apakah berkas identik dengan PDF final, merupakan versi lama, atau tidak cocok sama sekali. Berkas yang diunggah tidak disimpan.
