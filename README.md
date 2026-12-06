# Pengumpulan UTS Pemrograman Web Dasar

## Identitas Mahasiswa

- Nama: Bhakti Saputra
- NIM: 2405101090
- Kelas: 5E
- Program Studi: Teknik Informatika
- Mata Kuliah: Pemrograman Web Dasar
- Tahun Akademik: 2026/2027

## Deskripsi

Repository ini berisi source code, dokumentasi hasil pengerjaan Ujian Tengah Semester (UTS)
mata kuliah Pemrograman Web Dasar.

## Deskripsi Pengerjaan UTS

Untuk UTS ini saya membuat website bernama GameVault, yaitu toko online untuk top up game (Roblox, Mobile Legends, Valorant) dan isi pulsa (Telkomsel, Indosat, XL, Tri).

Saya membuatnya karena jual beli item game di toko kecil atau komunitas biasanya masih lewat WhatsApp atau Discord. Pembeli mengetik ID game di chat, jadi gampang salah. Harga dan stok harus ditanyakan satu-satu, catatan penjualan tercecer di riwayat chat, dan pembeli tidak tahu pesanannya sudah diproses atau belum. Dengan website ini pembeli bisa pesan sendiri, dan penjual bisa melihat semua pesanan di satu tempat. Isi pulsa saya tambahkan atas permintaan dosen.

Website ini dibuat dengan HTML, CSS, JavaScript, dan PHP. Atas permintaan dosen, datanya disimpan di database PostgreSQL yang dikelola lewat pgAdmin 4, sedangkan PHP dijalankan lewat Apache di XAMPP. Halaman admin (`admin.php`) terpisah dari halaman pembeli (`index.php`), dan login memakai session PHP.

Harga item game saya ambil dari beberapa situs top up sebagai acuan, sebagian hanya perkiraan. QR dan nomor pembayaran di nota juga hanya contoh.

## Fitur yang Diimplementasikan

1. Landing page yang menjelaskan GameVault
2. Daftar akun, login, dan logout dengan session PHP, kata sandi disimpan dalam bentuk hash
3. Halaman terpisah untuk pembeli (`index.php`) dan admin (`admin.php`)
4. Katalog item dengan pencarian dan filter per game atau provider
5. Form pesan dengan pengecekan ID, Zone ID, dan nomor HP, total harga otomatis, dan konfirmasi sebelum pesanan dibuat
6. Rincian harga: harga dasar, biaya layanan 5%, dan PPN 11% (pulsa tanpa PPN), dihitung oleh server
7. Pilihan bayar QRIS, DANA, GoPay, OVO, dan transfer BCA, nota menampilkan QR atau nomor tujuan
8. Request jumlah top up yang tidak ada di katalog
9. Riwayat dan status pesanan (Pending, Diproses, Sukses, Batal)
10. Panel admin: antrean pesanan, kelola produk (tambah, ubah, hapus, harga, stok), dan daftar transaksi
11. Laporan transaksi dari query JOIN beberapa tabel (`laporan.php`)
12. Chat antara pembeli dan admin untuk tiap pesanan, bisa kirim gambar dan resi
13. Pusat bantuan berisi FAQ dan form pertanyaan ke admin
14. Tampilan gelap yang bisa dibuka di HP

## Struktur Folder

- `uts/`: Source code dan file pendukung UTS.
  - `index.php`: halaman pembeli
  - `admin.php`: panel admin
  - `laporan.php`: laporan transaksi untuk admin
  - `api.php`: proses data ke database (login, pesanan, produk, chat, bantuan)
  - `config.php`: koneksi database dan fungsi bantu
  - `config.local.example.php`: contoh file untuk mengisi password PostgreSQL
  - `database.sql`: struktur dan data awal database PostgreSQL
  - `css/style.css`: tampilan
  - `js/script.js`: logika tampilan
  - `js/qrcode.js`: library pembuat QR
  - `img/`: logo game dan provider (roblox, mobile-legends, valorant, telkomsel, indosat, xl, tri)
  - `fonts/`: font Poppins
- `uts/screenshots/`: Bukti visual hasil implementasi.
  - `01-beranda` sampai `12-tampilan-hp`: beranda, katalog, form order, konfirmasi, nota QR, riwayat, chat, bantuan, login admin, antrean admin, kelola produk, dan tampilan HP

## Database

Nama database `gamevault` (PostgreSQL) dengan tabel `users`, `kategori`, `produk`, `transaksi`, `pesan` (chat), `tiket` (pusat bantuan), dan `pengaturan`. Relasinya: satu kategori punya banyak produk, satu produk dan satu user bisa punya banyak transaksi, dan satu transaksi punya banyak pesan.

## Cara Menjalankan Aplikasi

Langkah menjalankan: 

1. Di pgAdmin 4, buat database kosong bernama `gamevault`.
2. Buka Query Tool pada database itu, buka file `uts/database.sql`, lalu klik Execute.
3. Di XAMPP, aktifkan `extension=pdo_pgsql` dan `extension=pgsql` di php.ini, lalu restart Apache.
4. Salin folder `uts` ke `C:\xampp\htdocs\` dan ganti namanya menjadi `gamevault`.
5. Salin `config.local.example.php` menjadi `config.local.php`, lalu isi password PostgreSQL.
6. Buka `http://localhost/gamevault/index.php` untuk toko dan `http://localhost/gamevault/admin.php` untuk admin.

Akun untuk mencoba:

- Admin: `admin` / `admin123`
- Pembeli: `pembeli` / `pembeli123` (atau daftar akun baru)

## Referensi

- qrcode-generator oleh Kazuhiko Arase (lisensi MIT): library pembuat QR pembayaran di `js/qrcode.js`
- Poppins (SIL Open Font License) di `uts/fonts/`, dari paket @fontsource/poppins
- telkomsel.com: daftar nominal pulsa
- Lapakgaming dan VCGamers: referensi harga item game
- pajak.go.id: ketentuan PPN pulsa dan voucer
- Logo game dan provider di `uts/img/`: milik masing-masing pemilik merek, dipakai hanya untuk keperluan tugas
