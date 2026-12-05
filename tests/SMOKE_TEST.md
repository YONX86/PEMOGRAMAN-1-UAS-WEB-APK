# Pemeriksaan XAMPP

1. Backup SQL dan foto. Timpa kode terbaru sambil mempertahankan config/database.php dan storage/photos.
2. Aktifkan Apache/MySQL, buka login.php dari localhost. Pastikan tabel lama utuh dan tabel gjs_live_ tersedia.
3. Pastikan master memuat 1.364 EMP ID dari sumber (jumlah total dapat lebih besar jika sudah ada personel manual). Periksa ID/nama/unit/jabatan contoh terhadap Excel.
4. Periksa lima EMP ID Perlu konfirmasi unit dan tetapkan unit aktual. Muat ulang; pilihan admin harus tetap tersimpan.
5. Admin baru: email @gmail.com/password/konfirmasi → sukses → Login → dashboard. Password salah ditolak, pendaftaran admin dari LAN ditolak.
6. Anggota: Buat Akun → EMP ID asli → Cari EMP ID → nama/unit otomatis → buat password → login. ID tak dikenal dan akun duplikat ditolak. Menu hanya absensi/keluar.
7. Kalender tahunan masih 12 kartu bulan. Klik November: 30 tanggal, Senin–Minggu dan enam baris minggu untuk 2026. Februari 2028: 29 tanggal.
8. Klik rencana tim, ubah tanggal/jam/materi, simpan. Detail bulanan menunjukkan tanggal aktual; tampilan tahunan tetap tersedia.
9. Tombol + pada tanggal: buat jadwal, isi unit/trainer/lokasi/catatan, simpan, muat ulang. Pastikan data bertahan di MySQL.
10. Pilih sesi hari ini pada Barcode / Link. Scan QR dengan HP di Wi-Fi yang sama. Link harus absensi.php?token=…, bukan login.php. Jika perlu ubah alamat server ke IP LAN.
11. Sesi A dan B harus memberi link/token berbeda, dan form menampilkan materi/tanggal sesi yang dipilih. Link tidak valid harus ditolak.
12. Pilih unit/nama asli, isi jawaban, kirim TANPA foto. Periksa satu baris H di gjs_live_attendance, jawaban, dan rekap admin. Buka link saja tidak menandai hadir.
13. Kirim ulang orang/sesi yang sama; tidak menambah baris ganda. Sesi masa depan ditolak.
14. Pada form QR centang Nama tidak ada? Isi manual. Isi nama/unit tanpa EMP ID/foto; kirim. Pastikan ID MAN-…, personel, jawaban dan status H terlihat di admin serta perhitungan peserta sesi.
15. Uji input manual melalui admin, dengan EMP ID nyata yang belum ada dan dengan foto opsional. EMP ID milik nama/unit lain harus ditolak.
16. Uji nama/unit manual yang sama pada sesi lain: ID sementara sama. Jika dua orang berbeda punya nama/unit sama, isi EMP ID berbeda.
17. Uji foto valid, ekspor ZIP berfolder, Excel, cetak rekap, filter riwayat harian, persentase hadir/tidak hadir.
18. Biarkan dashboard terbuka: tidak berkedip ketika data tidak berubah. Kehadiran baru terlihat melalui polling atau Segarkan data.
19. Tutup browser/masuk kembali; data tetap dibaca dari MySQL. Uji backup/pemulihan di database uji sebelum pemakaian rutin.


## Tambahan tiga portal, reset dan sertifikat

20. Pada database uji dari versi lama, buka aplikasi: enum akun menambah training dan auth_version=1, akun serta absensi lama tetap utuh. Login admin/member lama tetap bekerja.
21. Admin buat akun Training; login Training hanya menampilkan kegiatan/pengumuman/riwayat. Permintaan API accounts, schedule-update, announcement dan certificate-create dari peran Training/Anggota harus 403.
22. Salah password → Lupa/Reset Password → ajukan ID/peran → permintaan muncul pada admin. Respons pengguna tidak mengungkap keberadaan akun lain.
23. Admin buat password pengganti; salin sekali, tutup dialog. Login lama/sesi lama ditolak setelah reset; password baru diterima. Pastikan account-list tidak membawa password/hash.
24. Link reset berlaku sekali dan maksimal 24 jam; token salah/kedaluwarsa/sudah dipakai ditolak. Konfirmasi password berbeda ditolak. Database token berisi hash token saja.
25. Admin buat pengumuman unit/sesi. Anggota terkait melihatnya, anggota unit lain tidak melihat pengumuman terarah. Sembunyikan pengumuman dan pastikan tidak tampil pada Training/Anggota.
26. Ubah jadwal melalui form status, lalu tunda/batalkan beserta alasan. Pengumuman otomatis tampil; form QR dan pengiriman absensi akun/manual ditolak; rekap tidak menambah TK akibat pembatalan. Riwayat lama tidak dihapus.
27. Training Mulai → catatan → Selesaikan; waktu server tercatat. Riwayat admin dan training serta status completed diperbarui. Sesi masa depan/tunda/batal tidak dapat dimulai.
28. Anggota: Beranda menampilkan training terakhir yang benar-benar dihadiri, training berikutnya, dan pengumuman; Riwayat hanya berisi kehadiran ID sendiri.
29. Admin terbitkan sertifikat untuk anggota Hadir; nomor unik, nama/unit/materi/tanggal benar, pratinjau A4 landscape, Cetak/Save PDF dan QR verifikasi bekerja. Anggota tanpa H, sesi masa depan/batal/tunda ditolak.
30. Cabut sertifikat: riwayat tetap ada dan QR menyatakan dicabut. Anggota/Training tidak dapat menerbitkan atau mencabut sertifikat.
31. Dari HP pada Wi-Fi sama, gunakan IP LAN untuk link reset dan verifikasi sertifikat. Periksa gambar transparan baru dan tidak ada animasi kedip pada admin.
