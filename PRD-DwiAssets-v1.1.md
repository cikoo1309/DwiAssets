# Product Requirements Document (PRD)

# DwiAssets v1.1 — Sistem Peminjaman Perangkat IT SMK TI Dwiguna

| Metadata | Nilai |
|---|---|
| Produk | DwiAssets |
| Dokumen | Product Requirements Document |
| Versi | 1.1 — Revisi hasil review PRD v1.0 |
| Tanggal | 31 Desember 2026 |
| Organisasi | SMK TI Dwiguna |
| Status | Draft revisi — siap ditinjau sebelum implementasi |
| Basis kebutuhan | Tugas UKK RPL 2025/2026, kode KM25.4.1.1, dan keputusan pemilik proyek |
| Platform | Aplikasi web |
| Backend | Laravel (versi proyek perlu dikunci saat setup) |
| Database | MySQL 8.x (versi minor perlu diverifikasi pada lingkungan implementasi) |

> **Catatan status:** Dokumen ini adalah spesifikasi rancangan. Semua KPI merupakan target pengujian, bukan hasil yang sudah dicapai. Kebijakan tarif denda dan batas maksimal durasi peminjaman belum diputuskan sehingga diberi status **TBD** (To Be Decided).

## Riwayat perubahan

| Versi | Perubahan |
|---|---|
| 1.0 | Draf awal Claude: inventaris per unit, QR code, tiga role, alur peminjaman dan pengembalian, serta rancangan Laravel dan MySQL. |
| 1.1 | Menegaskan kebijakan same-day handover, mendukung pengembalian parsial, memperjelas dua tahap scan, memisahkan riwayat pengembalian, menguatkan konsistensi unit dan stok, menambahkan snapshot tarif denda, serta memperluas user stories dan test cases. |

---

# 1. Executive Summary

## 1.1 Problem Statement

SMK TI Dwiguna membutuhkan sistem terpusat untuk mengelola peminjaman perangkat IT, terutama PC, monitor, keyboard, mouse, dan headset. Pencatatan manual atau pencatatan yang hanya berdasarkan jumlah stok menyulitkan sekolah untuk mengetahui unit fisik yang sedang dipinjam, siapa peminjamnya, unit mana yang telah dikembalikan, serta kondisi setiap perangkat setelah digunakan.

Proses pengembalian sebagian, keterlambatan, dan pembuatan laporan juga berisiko menimbulkan ketidaksesuaian data apabila tidak dicatat per unit dan tidak diverifikasi.

## 1.2 Proposed Solution

DwiAssets adalah aplikasi web berbasis Laravel dan MySQL untuk mengelola inventaris perangkat IT dan seluruh siklus peminjamannya. Setiap unit fisik memiliki kode inventaris dan QR code unik. QR dipindai saat petugas menyerahkan perangkat dan saat peminjam mengajukan pengembalian; petugas kemudian memindai ulang perangkat untuk memverifikasi identitas serta kondisinya.

Satu pengajuan dapat mencakup beberapa jenis alat. Sistem mencatat unit fisik yang diserahkan, memungkinkan peminjam mengembalikan sebagian unit dalam beberapa tahap, memperbarui ketersediaan secara transaksional, menyimpan jejak aktivitas, dan menyediakan laporan.

## 1.3 Success Criteria

Target berikut digunakan sebagai definisi keberhasilan MVP dan harus dibuktikan melalui pengujian:

| ID | KPI | Target penerimaan | Cara verifikasi |
|---|---|---|---|
| KPI-01 | Identifikasi unit | 100% unit aktif memiliki kode inventaris dan QR token unik yang terdaftar. | Audit seluruh data unit aktif dan uji pemindaian. |
| KPI-02 | Konsistensi stok | Tidak ada selisih antara stok tersedia yang ditampilkan dan jumlah unit berstatus `tersedia` serta berkondisi `baik`. | Bandingkan hasil fungsi stok dengan query agregasi unit. |
| KPI-03 | Pencegahan peminjaman ganda | 0 unit dapat tercatat pada dua peminjaman aktif secara bersamaan. | Uji dua persetujuan serentak terhadap unit yang sama. |
| KPI-04 | Akurasi proses | 100% skenario kritis peminjaman, scan, pengembalian parsial, penolakan, dan rollback lulus test case. | Jalankan test suite dan catat hasil aktual. |
| KPI-05 | Akuntabilitas | 100% perubahan status transaksi dan tindakan administratif penting menghasilkan catatan audit. | Cocokkan sampel perubahan data dengan `log_aktivitas`. |
| KPI-06 | Performa lokal | Untuk dataset uji sampai 1.000 unit dan 10 pengguna bersamaan pada perangkat uji yang dicatat, 95% permintaan daftar dan validasi QR selesai dalam ≤2 detik. | Pengujian performa lokal; catat spesifikasi perangkat dan jaringan. |

## 1.4 Product Principles

1. **Unit-first inventory:** perangkat dikelola per unit fisik, bukan hanya berdasarkan angka stok.
2. **QR sebagai identitas unit:** QR tidak menyimpan data pribadi atau status transaksi; server memvalidasi setiap token.
3. **Atomic transactions:** perubahan unit dan status transaksi berhasil seluruhnya atau dibatalkan seluruhnya.
4. **Auditability:** riwayat transaksi tidak dihapus untuk menyembunyikan koreksi atau pembatalan.
5. **School-operational first:** aplikasi harus dapat dijalankan secara lokal untuk demonstrasi UKK; koneksi internet bukan syarat operasi inti.

---

# 2. User Experience & Functionality

## 2.1 User Personas

### Admin
Pengelola sistem yang menyiapkan akun, kategori, data perangkat dan unit fisik, label QR, serta memantau dan mengoreksi data administrasi. Admin memiliki akses tertinggi, tetapi perubahan penting tetap harus tercatat dalam audit log.

### Petugas
Petugas sekolah/laboratorium yang menangani persetujuan peminjaman, pemindaian unit ketika serah terima, verifikasi pengembalian, pemantauan keterlambatan, dan pencetakan laporan.

### Peminjam
Pengguna sekolah yang diberi akun oleh Admin dan diizinkan meminjam perangkat. Jenis kelompok peminjam (misalnya siswa, guru, atau staf) mengikuti kebijakan sekolah. Peminjam hanya dapat melihat dan mengelola transaksi miliknya sendiri.

## 2.2 Role & Permission Matrix

| Fitur | Admin | Petugas | Peminjam |
|---|:---:|:---:|:---:|
| Login dan logout | Ya | Ya | Ya |
| CRUD pengguna | Ya | Tidak | Tidak |
| CRUD kategori | Ya | Tidak | Tidak |
| CRUD master alat dan unit | Ya | Tidak | Tidak |
| Membuat dan mencetak label QR | Ya | Tidak | Tidak |
| Melihat seluruh peminjaman | Ya | Ya | Tidak |
| Mengoreksi/mengelola data peminjaman | Ya | Tidak | Tidak |
| Mengajukan peminjaman | Dapat mewakili bila diperlukan | Tidak | Ya |
| Menyetujui/menolak peminjaman | Tidak | Ya | Tidak |
| Memindai QR serah terima | Tidak | Ya | Tidak |
| Mengajukan pengembalian parsial | Tidak | Tidak | Ya |
| Memindai QR verifikasi pengembalian | Tidak | Ya | Tidak |
| Memantau pengembalian | Ya | Ya | Transaksi sendiri |
| Mencetak laporan | Tidak | Ya | Tidak |
| Melihat log aktivitas | Ya | Tidak | Tidak |

Semua izin wajib diperiksa di sisi server melalui middleware/policy. Menyembunyikan menu pada antarmuka bukan mekanisme otorisasi.

## 2.3 User Stories & Acceptance Criteria

### US-01 — Login dan logout
**User story:** Sebagai pengguna, saya ingin masuk dan keluar dari akun agar hanya dapat menggunakan fitur sesuai hak akses saya.

**Acceptance criteria:**
- Pengguna masuk menggunakan username dan password yang valid serta akun berstatus aktif.
- Password disimpan menggunakan hashing yang disediakan Laravel; password asli tidak pernah dicatat ke log.
- Login berhasil mengarahkan pengguna ke dashboard sesuai role.
- Login gagal menampilkan pesan umum tanpa membocorkan apakah username atau password yang salah.
- Sesi diregenerasi setelah login dan dihancurkan saat logout.
- Halaman terlindungi memeriksa autentikasi dan role pada setiap request.
- Aktivitas login berhasil dan logout dicatat dalam audit log.

### US-02 — Pengelolaan pengguna
**User story:** Sebagai Admin, saya ingin mengelola akun agar hanya pengguna yang diizinkan dapat meminjam perangkat.

**Acceptance criteria:**
- Admin dapat membuat, melihat, mengubah, dan menonaktifkan akun.
- Username unik dan field wajib divalidasi.
- Password hanya diperbarui jika Admin mengisi password baru.
- Akun yang memiliki riwayat transaksi tidak dihapus secara permanen; akun dinonaktifkan.
- Role hanya dapat dipilih dari role yang ditentukan sistem.
- Setiap perubahan dicatat di `log_aktivitas`.

### US-03 — Pengelolaan kategori, alat, dan unit
**User story:** Sebagai Admin, saya ingin mencatat master alat dan setiap unit fisiknya agar ketersediaan perangkat dapat ditelusuri.

**Acceptance criteria:**
- Kategori memiliki nama unik.
- Master alat terhubung ke satu kategori.
- Setiap unit memiliki `kode_unit` unik dan QR token unik.
- Satu unit merepresentasikan satu benda fisik, misalnya satu PC atau satu mouse.
- Unit yang memiliki riwayat peminjaman tidak dihapus permanen; unit dinonaktifkan.
- Kategori yang masih digunakan oleh master alat tidak dapat dihapus.
- Stok tersedia dihitung dari unit yang berstatus `tersedia` dan berkondisi `baik`.
- Admin dapat memfilter dan mencari unit berdasarkan kategori, alat, status, kondisi, dan kode.

### US-04 — Membuat dan mencetak QR
**User story:** Sebagai Admin, saya ingin mencetak QR unik untuk setiap unit agar petugas dapat mengidentifikasinya melalui pemindaian.

**Acceptance criteria:**
- QR dibuat untuk satu unit tertentu dan tidak dipakai oleh unit lain.
- QR berisi token identitas acak/opaque yang dipetakan ke satu unit di database; label juga menampilkan kode inventaris yang mudah dibaca manusia.
- QR tidak memuat nama, username, atau informasi pribadi peminjam.
- QR yang tidak terdaftar, nonaktif, atau tidak valid ditolak oleh server.
- Admin dapat mencetak satu label atau sekumpulan label.
- Jika kamera tidak tersedia, kode inventaris/token dapat dimasukkan secara manual oleh pengguna yang berwenang.

### US-05 — Melihat ketersediaan alat
**User story:** Sebagai Peminjam, saya ingin melihat alat dan ketersediaan unitnya agar dapat memilih perangkat yang bisa diajukan.

**Acceptance criteria:**
- Daftar menampilkan nama alat, kategori, deskripsi/foto bila ada, dan stok tersedia.
- Peminjam dapat mencari nama alat dan memfilter kategori.
- Unit rusak, hilang, nonaktif, atau sedang dipinjam tidak dihitung sebagai stok tersedia.
- Daftar menggunakan pagination.
- Peminjam hanya memiliki akses baca.

### US-06 — Mengajukan peminjaman beberapa jenis alat
**User story:** Sebagai Peminjam, saya ingin mengajukan beberapa jenis alat dalam satu transaksi agar kebutuhan perangkat dapat diajukan sekaligus.

**Acceptance criteria:**
- Satu pengajuan dapat berisi beberapa baris alat, masing-masing dengan jumlah yang diminta.
- PC, monitor, keyboard, mouse, dan headset merupakan jenis alat terpisah. Meminjam PC tidak otomatis menambahkan monitor atau aksesori.
- Jumlah setiap baris harus bilangan bulat positif dan tidak melebihi ketersediaan yang ditampilkan saat pengajuan.
- Tanggal pinjam tidak dipilih pengguna; tanggal penyerahan/peminjaman ditetapkan oleh sistem pada hari Petugas menyetujui dan menyerahkan unit.
- Pengajuan hanya berlaku untuk hari kalender yang sama dengan hari penyerahan (kebijakan **same-day**). Pengajuan lama tidak dapat disetujui pada hari berikutnya.
- `tgl_rencana_kembali` tidak boleh lebih awal daripada tanggal pinjam.
- Batas maksimum durasi belum ditetapkan (**TBD**). Nilai 7 hari pada PRD v1.0 hanya usulan, bukan aturan yang sudah disetujui.
- Status awal pengajuan adalah `diajukan`; pengajuan tidak mengurangi stok dan tidak mereservasi unit.
- Server memvalidasi ulang ketersediaan ketika Petugas menyetujui pengajuan.

### US-07 — Menyetujui/menolak dan menyerahkan perangkat
**User story:** Sebagai Petugas, saya ingin memindai QR setiap unit saat serah terima agar unit yang diberikan sama dengan permintaan.

**Acceptance criteria:**
- Petugas hanya dapat memproses pengajuan berstatus `diajukan` dan yang masih berlaku pada hari berjalan.
- Petugas memindai unit satu per satu; sistem memeriksa QR, jenis alat, kondisi, status, dan duplikasi scan.
- Jumlah unit yang dipindai harus sama dengan jumlah yang diminta pada **setiap jenis alat**, bukan hanya sama pada total keseluruhan.
- Unit harus berkondisi `baik` dan berstatus `tersedia`.
- Jika satu unit tidak valid atau stok tidak lagi mencukupi, seluruh persetujuan dibatalkan dan tidak ada unit yang berubah status.
- Saat berhasil, sistem menyimpan hubungan peminjaman-unit, waktu penyerahan, Petugas, serta mengubah status unit menjadi `dipinjam` dalam satu transaksi database.
- `tgl_pinjam` diisi berdasarkan tanggal server pada saat penyerahan.
- Petugas dapat menolak pengajuan dengan alasan wajib.
- Pengajuan yang belum disetujui pada hari pengajuan menjadi `kedaluwarsa` dan tidak mengunci stok.

### US-08 — Mengajukan pengembalian sebagian atau seluruh unit
**User story:** Sebagai Peminjam, saya ingin mengembalikan satu atau beberapa unit dari transaksi yang masih berjalan agar saya tidak harus menunggu semua perangkat siap dikembalikan.

**Acceptance criteria:**
- Peminjam hanya dapat mengakses peminjaman miliknya sendiri.
- Peminjam dapat memilih satu atau beberapa unit berstatus `dipinjam` dari satu transaksi.
- Peminjam memindai QR setiap unit yang akan dikembalikan.
- Sistem menolak QR yang tidak termasuk dalam transaksi, bukan milik peminjam, duplikat dalam batch, sudah dikembalikan, atau sedang menunggu verifikasi.
- Satu pengajuan pengembalian hanya boleh memuat unit dari satu transaksi peminjaman.
- Setelah pengajuan dikirim, unit terkait berstatus internal `menunggu_verifikasi` pada hubungan peminjaman-unit, tetapi unit inventaris tetap berstatus `dipinjam` dan tidak dihitung sebagai stok tersedia.
- Satu transaksi peminjaman dapat memiliki beberapa batch pengembalian sepanjang masih ada unit yang belum dikembalikan.
- Pengajuan pengembalian belum dianggap selesai sampai Petugas memverifikasi.

### US-09 — Memverifikasi pengembalian dua pihak
**User story:** Sebagai Petugas, saya ingin memindai ulang setiap unit yang diajukan untuk dikembalikan serta memeriksa kondisinya agar penerimaan perangkat tercatat dengan benar.

**Acceptance criteria:**
- Petugas memindai ulang QR untuk setiap unit di batch pengembalian dan sistem mencocokkannya dengan scan Peminjam.
- Petugas wajib menentukan kondisi unit yang benar-benar diterima, minimal `baik` atau `rusak`.
- Waktu scan Peminjam dan Petugas, identitas Petugas, kondisi, dan waktu penerimaan disimpan terpisah.
- Batch hanya difinalisasi setelah seluruh unit di dalam batch cocok dan diperiksa.
- Unit yang diterima baik berubah menjadi `tersedia` dan tetap berkondisi `baik`.
- Unit yang diterima rusak berubah menjadi `nonaktif` dan berkondisi `rusak`; unit tidak dihitung sebagai stok tersedia sampai Admin memperbarui status setelah perbaikan.
- Jika verifikasi batch ditolak, alasan wajib dicatat; semua unit pada batch kembali ke status pinjaman `dipinjam`, inventaris tetap `dipinjam`, dan catatan percobaan tetap disimpan.
- Waktu penerimaan Petugas menjadi tanggal kembali aktual untuk perhitungan keterlambatan.

### US-10 — Memantau transaksi dan status parsial
**User story:** Sebagai Petugas, saya ingin melihat transaksi yang masih berjalan, menunggu verifikasi, sebagian dikembalikan, atau terlambat agar tindak lanjut dapat dilakukan.

**Acceptance criteria:**
- Daftar dapat difilter berdasarkan status, peminjam, dan rentang tanggal.
- Status `sebagian_dikembalikan` ditampilkan ketika setidaknya satu unit telah diverifikasi kembali tetapi masih ada unit lain yang belum selesai.
- Unit yang menunggu verifikasi tidak ditampilkan sebagai tersedia.
- Indikator terlambat dihitung berdasarkan unit yang belum diterima Petugas dan tanggal rencana kembali.
- Riwayat tiap batch pengembalian dapat dibuka dari detail peminjaman.

### US-11 — Laporan
**User story:** Sebagai Petugas, saya ingin mencetak laporan peminjaman dan pengembalian agar aktivitas inventaris dapat dievaluasi.

**Acceptance criteria:**
- Laporan dapat difilter berdasarkan periode, status, peminjam, dan kategori/alat.
- Laporan menampilkan peminjam, transaksi, jenis dan kode unit, tanggal pinjam, tanggal rencana kembali, waktu pengembalian aktual per unit, status, kondisi, hari terlambat, dan denda jika tarif telah dikonfigurasi.
- Pengembalian parsial tampil sebagai beberapa peristiwa pengembalian yang terkait dengan satu peminjaman.
- Laporan dapat dicetak melalui tampilan print browser; ekspor PDF boleh disediakan bila waktu memungkinkan.

### US-12 — Audit log
**User story:** Sebagai Admin, saya ingin melihat riwayat tindakan agar perubahan penting dapat ditelusuri.

**Acceptance criteria:**
- Log mencatat login/logout, CRUD penting, persetujuan/penolakan, pemindaian serah terima, pengajuan dan verifikasi pengembalian, koreksi, penonaktifan unit, dan perubahan kebijakan denda jika kelak diterapkan.
- Catatan berisi aktor, aksi, entitas terkait, waktu, serta keterangan yang relevan.
- Log diurutkan terbaru lebih dahulu dan menggunakan pagination.
- Log tidak menyimpan password, token sesi, atau data autentikasi rahasia.
- Catatan historis tidak dihapus melalui fitur CRUD biasa.

## 2.4 Business Rules

| ID | Aturan bisnis |
|---|---|
| BR-01 | Satu QR token mengidentifikasi tepat satu unit fisik. Kode inventaris yang dicetak harus unik. |
| BR-02 | Master alat menyatakan jenis/model perangkat; `alat_unit` menyatakan unit fisik individual. |
| BR-03 | PC, monitor, keyboard, mouse, dan headset dicatat sebagai jenis alat terpisah. Meminjam PC tidak otomatis meminjam perangkat lain. |
| BR-04 | Stok tersedia = jumlah `alat_unit` dengan `status = tersedia` dan `kondisi = baik`. |
| BR-05 | Pengajuan tidak mengunci stok. Stok berkurang dari sisi ketersediaan ketika unit benar-benar diserahkan dan persetujuan berhasil. |
| BR-06 | Tanggal pinjam ditetapkan sistem pada tanggal serah terima oleh Petugas; tidak ada pemesanan untuk tanggal mendatang pada MVP. |
| BR-07 | Pengajuan hanya dapat disetujui pada tanggal pengajuan yang sama. Pengajuan yang melewati hari tersebut kedaluwarsa. |
| BR-08 | Tanggal rencana kembali tidak boleh lebih awal daripada tanggal pinjam. Batas durasi maksimum masih TBD. |
| BR-09 | Persetujuan harus memenuhi jumlah setiap jenis alat dan semua unit harus tersedia, baik, serta unik dalam transaksi. |
| BR-10 | Pengembalian dapat dilakukan sebagian. Setiap batch berisi satu atau lebih unit dari satu transaksi peminjaman. |
| BR-11 | Unit belum tersedia lagi sampai Petugas menyelesaikan verifikasi. Scan oleh Peminjam saja tidak menambah stok. |
| BR-12 | Unit yang diterima baik menjadi tersedia; unit yang diterima rusak menjadi nonaktif sampai dinyatakan siap oleh Admin. |
| BR-13 | Unit yang dinyatakan hilang tidak dapat dipindai sebagai barang yang diterima. Penetapan kehilangan merupakan proses pengecualian oleh Petugas/Admin dan wajib memiliki alasan serta audit log; ketentuan penyelesaian tanggung jawab/kompensasi masih TBD. |
| BR-14 | Tanggal kembali aktual per unit adalah tanggal Petugas menerima dan memverifikasi unit, bukan tanggal Peminjam mengirim pengajuan pengembalian. |
| BR-15 | Hari terlambat = nilai maksimum antara 0 dan selisih hari kalender dari tanggal kembali aktual dengan tanggal rencana kembali. Hari libur ikut dihitung untuk perhitungan hari; aturan pengecualian hari libur dapat diubah setelah kebijakan sekolah ditetapkan. |
| BR-16 | Tarif denda belum ditetapkan. Nilai tarif tidak boleh di-hardcode; konfigurasi tarif dibuat nullable dan dapat diisi setelah keputusan sekolah. Jika tarif belum tersedia, hari terlambat tetap dapat dihitung tetapi nominal denda ditampilkan sebagai “Belum dikonfigurasi”, bukan Rp0. |
| BR-17 | Tarif yang digunakan pada saat verifikasi disalin sebagai snapshot ke detail pengembalian sehingga perubahan tarif di masa depan tidak mengubah transaksi lama. |
| BR-18 | Koreksi nominal denda, jika kelak diizinkan, harus berupa penyesuaian terpisah beserta alasan, aktor, waktu, dan nilai sebelum/sesudah; nominal hasil fungsi tidak boleh ditimpa diam-diam. |
| BR-19 | Unit dan transaksi yang memiliki riwayat tidak dihapus permanen melalui antarmuka normal. Gunakan penonaktifan atau pembatalan yang tercatat. |
| BR-20 | Semua perubahan status dan unit yang berkaitan dengan persetujuan/pengembalian dijalankan secara atomik di database. |

## 2.5 Transaction & Status Model

### Status peminjaman

| Status | Makna | Transisi yang diizinkan |
|---|---|---|
| `diajukan` | Pengajuan dibuat, belum ada unit diserahkan. | `dipinjam`, `ditolak`, `dibatalkan`, `kedaluwarsa` |
| `dipinjam` | Unit sudah diserahkan dan belum ada unit yang berhasil dikembalikan. | `sebagian_dikembalikan`, `dikembalikan`, atau `perlu_penyelesaian` bila ada unit hilang |
| `sebagian_dikembalikan` | Sebagian unit telah diverifikasi kembali, masih ada unit yang dipinjam/menunggu penyelesaian. | Tetap `sebagian_dikembalikan`, `dikembalikan`, atau `perlu_penyelesaian` |
| `dikembalikan` | Semua unit fisik dalam transaksi telah diterima dan diverifikasi. | Tidak ada transisi normal; koreksi melalui prosedur audit khusus. |
| `ditolak` | Pengajuan ditolak Petugas. | Status akhir untuk pengajuan tersebut. |
| `dibatalkan` | Pengajuan dibatalkan sebelum unit diserahkan. | Status akhir untuk pengajuan tersebut. |
| `kedaluwarsa` | Pengajuan belum disetujui sampai melewati tanggal pengajuan. | Status akhir; Peminjam harus mengajukan ulang. |
| `perlu_penyelesaian` | Ada unit yang dinyatakan hilang atau pengecualian lain yang belum diselesaikan. | Diselesaikan melalui proses Admin yang tercatat. |

Status `dikembalikan` hanya digunakan jika semua unit dalam transaksi telah diterima secara fisik. Unit hilang tidak boleh disamakan dengan unit yang berhasil dikembalikan.

### Status hubungan peminjaman-unit

- `dipinjam`: unit masih menjadi tanggung jawab peminjam.
- `menunggu_verifikasi`: Peminjam sudah mengajukan pengembalian unit tersebut, tetapi Petugas belum menerima/finalisasi.
- `dikembalikan`: Petugas telah menerima dan memverifikasi unit.
- `hilang`: unit ditetapkan hilang melalui proses pengecualian, bukan melalui scan pengembalian normal.

### Status batch pengembalian

- `menunggu_verifikasi`
- `diverifikasi`
- `ditolak`
- `dibatalkan` (hanya oleh proses administratif yang beralasan dan tercatat)

### Ringkasan alur peminjaman

1. Peminjam memilih beberapa jenis alat dan jumlah tiap jenis.
2. Sistem menyimpan pengajuan `diajukan`; stok belum dikurangi atau direservasi.
3. Pada hari yang sama, Petugas memindai unit yang akan diserahkan.
4. Server memvalidasi token, jenis alat, status, kondisi, duplikasi, dan kuantitas per jenis.
5. Stored procedure mengunci unit, mencatat hubungan unit-peminjaman, mengubah status inventaris, dan mengubah status transaksi dalam satu transaksi.
6. Bila validasi gagal, seluruh proses rollback.

### Ringkasan alur pengembalian parsial

1. Peminjam membuka salah satu peminjaman miliknya yang masih aktif.
2. Peminjam memilih subset unit berstatus `dipinjam` dan memindai QR unit tersebut.
3. Sistem membuat satu batch `menunggu_verifikasi` dan menandai hubungan unit sebagai `menunggu_verifikasi`; inventaris tetap `dipinjam`.
4. Petugas menerima barang, memindai ulang QR yang sama, dan memeriksa kondisi setiap unit.
5. Jika seluruh unit pada batch cocok, Petugas memfinalisasi batch. Unit baik menjadi tersedia; unit rusak menjadi nonaktif. Waktu verifikasi Petugas dicatat sebagai tanggal kembali aktual.
6. Jika batch ditolak, alasan dicatat dan unit kembali ke status `dipinjam`; riwayat scan tidak dihapus.
7. Sistem menghitung status induk: `sebagian_dikembalikan` jika masih ada unit aktif, atau `dikembalikan` jika seluruh unit fisik sudah diterima.

---

# 3. AI System Requirements

**Tidak berlaku untuk versi ini.** DwiAssets v1.1 tidak menggunakan model AI, machine learning, atau generative AI. Pemindaian QR, validasi inventaris, perhitungan tanggal, dan penghitungan denda merupakan proses aplikasi/database deterministik.

---

# 4. Technical Specifications

## 4.1 Architecture Overview

### Stack yang direncanakan

| Lapisan | Teknologi | Status |
|---|---|---|
| Backend | Laravel 13, PHP 8.3+ | Usulan dari draf v1.0; versi final dikunci saat setup dan diverifikasi dengan lingkungan sekolah. |
| Database | MySQL 8.x, InnoDB | Dipilih; versi minor perlu dikunci. |
| UI | Laravel Blade, Tailwind CSS, JavaScript | Usulan. |
| Authentication | Laravel Authentication menggunakan username | Usulan; gunakan mekanisme session Laravel. |
| QR generation | `endroid/qr-code` atau pustaka setara | Kandidat; versi dipatok di Composer. |
| QR scanning | `html5-qrcode` atau pustaka browser setara | Kandidat; lakukan proof-of-concept pada browser/perangkat demo. |
| Printing | Browser print; PDF sebagai tambahan | MVP menggunakan browser print. |

### Komponen aplikasi

- **Presentation:** halaman login, dashboard per role, formulir, tabel, halaman scan, dan laporan.
- **Controllers:** menerima request, melakukan validasi awal, dan meneruskan operasi ke service/procedure.
- **Middleware/Policies:** autentikasi, pemeriksaan role, kepemilikan transaksi, serta konteks aktor.
- **Services:** `QrService`, `LoanService`, `ReturnService`, `InventoryService`, dan `LogService`.
- **Database:** tabel master, transaksi, routines, triggers, constraints, dan indexes.

### Struktur folder usulan

```text
app/
  Http/
    Controllers/
      Auth/
      Admin/
      Petugas/
      Peminjam/
    Middleware/
    Requests/
  Models/
  Services/
    QrService.php
    LoanService.php
    ReturnService.php
    InventoryService.php
    LogService.php
resources/views/
  layouts/
  auth/
  admin/
  petugas/
  peminjam/
database/
  migrations/
  seeders/
  sql/
    dwiassets-routines.sql
routes/
  web.php
```

## 4.2 Data Model & Database Design

Seluruh tabel transaksi menggunakan InnoDB agar foreign key dan transaksi tersedia. Nama tabel/kolom akhir boleh mengikuti konvensi Laravel, tetapi relasi dan batasan bisnis berikut wajib dipertahankan.

### Tabel inti

#### `users`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_user` | BIGINT UNSIGNED | PK |
| `nama` | VARCHAR(100) | NOT NULL |
| `username` | VARCHAR(50) | NOT NULL, UNIQUE |
| `password` | VARCHAR(255) | NOT NULL, hash |
| `role` | ENUM | `admin`, `petugas`, `peminjam` |
| `kelompok` | VARCHAR(30) NULL | Opsional; kategori pengguna sesuai kebijakan sekolah |
| `status` | ENUM | `aktif`, `nonaktif` |
| `created_at`, `updated_at` | TIMESTAMP | Timestamp Laravel |

#### `kategori`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_kategori` | BIGINT UNSIGNED | PK |
| `nama_kategori` | VARCHAR(50) | NOT NULL, UNIQUE |
| `deskripsi` | TEXT NULL | Opsional |
| `tarif_denda_per_hari` | INT UNSIGNED NULL | Belum diisi sampai kebijakan tarif ditetapkan; tarif per unit per hari |
| `aktif` | BOOLEAN | Default TRUE |

> Jika sekolah membutuhkan tarif dengan masa berlaku yang berbeda, kolom tarif dapat dipindahkan ke tabel histori tarif. Untuk MVP, snapshot tarif tetap disimpan pada detail pengembalian.

#### `alat`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_alat` | BIGINT UNSIGNED | PK |
| `id_kategori` | BIGINT UNSIGNED | FK ke `kategori` |
| `nama_alat` | VARCHAR(100) | NOT NULL |
| `deskripsi` | TEXT NULL | Opsional |
| `foto` | VARCHAR(255) NULL | Path file, bukan blob |
| `aktif` | BOOLEAN | Default TRUE |

#### `alat_unit`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_unit` | BIGINT UNSIGNED | PK |
| `id_alat` | BIGINT UNSIGNED | FK ke `alat` |
| `kode_unit` | VARCHAR(30) | NOT NULL, UNIQUE; label manusia, misalnya `PC-001` |
| `qr_token` | CHAR(36) atau VARCHAR(64) | NOT NULL, UNIQUE; token acak/opaque yang disimpan pada QR |
| `kondisi` | ENUM | `baik`, `rusak`, `hilang` |
| `status` | ENUM | `tersedia`, `dipinjam`, `nonaktif` |
| `catatan` | TEXT NULL | Catatan kondisi/perawatan |
| `created_at`, `updated_at` | TIMESTAMP | Timestamp Laravel |

Kombinasi `status = tersedia` dan `kondisi = baik` adalah satu-satunya kondisi yang dihitung sebagai stok tersedia.

#### `peminjaman`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_peminjaman` | BIGINT UNSIGNED | PK |
| `id_user` | BIGINT UNSIGNED | FK peminjam |
| `id_petugas` | BIGINT UNSIGNED NULL | FK Petugas yang menyetujui/menyerahkan |
| `waktu_pengajuan` | DATETIME | NOT NULL |
| `tgl_pinjam` | DATE NULL | Diisi sistem ketika persetujuan/serah terima berhasil |
| `tgl_rencana_kembali` | DATE | NOT NULL |
| `status` | ENUM | Status transaksi sesuai bagian 2.5 |
| `alasan_tolak` | TEXT NULL | Wajib ketika ditolak |
| `approved_at` | DATETIME NULL | Waktu persetujuan/serah terima |
| `created_at`, `updated_at` | TIMESTAMP | Timestamp Laravel |

#### `detail_peminjaman`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_detail` | BIGINT UNSIGNED | PK |
| `id_peminjaman` | BIGINT UNSIGNED | FK ke `peminjaman` |
| `id_alat` | BIGINT UNSIGNED | FK ke `alat` |
| `jumlah_diminta` | INT UNSIGNED | Wajib > 0 |

Tambahkan UNIQUE (`id_peminjaman`, `id_alat`) agar satu jenis alat hanya memiliki satu baris kuantitas dalam satu transaksi.

#### `peminjaman_unit`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_peminjaman_unit` | BIGINT UNSIGNED | PK |
| `id_detail` | BIGINT UNSIGNED | FK ke `detail_peminjaman` |
| `id_unit` | BIGINT UNSIGNED | FK ke `alat_unit` |
| `status` | ENUM | `dipinjam`, `menunggu_verifikasi`, `dikembalikan`, `hilang` |
| `waktu_serah` | DATETIME | NOT NULL setelah unit diserahkan |

Tambahkan UNIQUE (`id_detail`, `id_unit`) untuk mencegah unit yang sama tercatat dua kali pada satu baris detail. Jangan membuat UNIQUE global pada `id_unit`, karena satu unit boleh memiliki banyak riwayat peminjaman sepanjang waktu. Pencegahan peminjaman bersamaan dijalankan melalui locking dan validasi status unit di stored procedure.

#### `pengembalian`

Satu baris merepresentasikan **satu batch** pengembalian. Karena pengembalian parsial diperbolehkan, satu peminjaman dapat memiliki banyak baris pada tabel ini; `id_peminjaman` tidak boleh UNIQUE.

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_pengembalian` | BIGINT UNSIGNED | PK |
| `id_peminjaman` | BIGINT UNSIGNED | FK ke `peminjaman` |
| `id_user_pengaju` | BIGINT UNSIGNED | FK peminjam yang mengajukan |
| `id_petugas_verifikasi` | BIGINT UNSIGNED NULL | FK Petugas yang memverifikasi |
| `status` | ENUM | `menunggu_verifikasi`, `diverifikasi`, `ditolak`, `dibatalkan` |
| `waktu_pengajuan` | DATETIME | NOT NULL |
| `waktu_verifikasi` | DATETIME NULL | Waktu finalisasi oleh Petugas |
| `alasan_penolakan` | TEXT NULL | Wajib jika ditolak |
| `created_at`, `updated_at` | TIMESTAMP | Timestamp Laravel |

#### `pengembalian_detail`

Satu baris merepresentasikan satu unit fisik dalam satu batch pengembalian.

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_pengembalian_detail` | BIGINT UNSIGNED | PK |
| `id_pengembalian` | BIGINT UNSIGNED | FK ke `pengembalian` |
| `id_peminjaman_unit` | BIGINT UNSIGNED | FK ke unit dalam transaksi peminjaman |
| `waktu_scan_peminjam` | DATETIME | NOT NULL |
| `waktu_scan_petugas` | DATETIME NULL | Diisi saat scan Petugas cocok |
| `kondisi_kembali` | ENUM NULL | `baik`, `rusak`; diisi Petugas |
| `tgl_kembali_aktual` | DATE NULL | Tanggal penerimaan Petugas |
| `hari_terlambat` | INT UNSIGNED NULL | Hasil perhitungan per unit |
| `tarif_denda_snapshot` | INT UNSIGNED NULL | NULL jika kebijakan belum tersedia |
| `denda` | INT UNSIGNED NULL | NULL jika tarif belum tersedia |
| `catatan` | TEXT NULL | Catatan pemeriksaan |

Tambahkan UNIQUE (`id_pengembalian`, `id_peminjaman_unit`). Jangan membuat UNIQUE global pada `id_peminjaman_unit`, karena percobaan yang ditolak perlu tetap tersimpan sebagai riwayat; stored procedure harus mencegah lebih dari satu batch aktif (`menunggu_verifikasi`) untuk unit yang sama.

#### `log_aktivitas`

| Kolom | Tipe usulan | Aturan |
|---|---|---|
| `id_log` | BIGINT UNSIGNED | PK |
| `id_user` | BIGINT UNSIGNED NULL | FK aktor; NULL untuk proses sistem |
| `aksi` | VARCHAR(50) | NOT NULL |
| `entitas` | VARCHAR(50) NULL | Jenis entitas terkait |
| `id_entitas` | BIGINT UNSIGNED NULL | ID entitas terkait |
| `keterangan` | TEXT NULL | Detail aman, tanpa rahasia autentikasi |
| `waktu` | DATETIME | NOT NULL, index |

### Relasi utama

- `kategori` 1 — N `alat`
- `alat` 1 — N `alat_unit`
- `users` 1 — N `peminjaman`
- `peminjaman` 1 — N `detail_peminjaman`
- `detail_peminjaman` 1 — N `peminjaman_unit`
- `alat_unit` 1 — N riwayat `peminjaman_unit` sepanjang waktu, tetapi maksimal satu peminjaman aktif pada satu waktu
- `peminjaman` 1 — N `pengembalian` (mendukung pengembalian parsial)
- `pengembalian` 1 — N `pengembalian_detail`
- `peminjaman_unit` 1 — N percobaan `pengembalian_detail` historis; maksimal satu batch aktif untuk satu unit pada satu waktu
- `users` 1 — N `log_aktivitas`

### Index dan constraint minimum

- UNIQUE: `users.username`, `kategori.nama_kategori`, `alat_unit.kode_unit`, `alat_unit.qr_token`.
- Index: `peminjaman(status, tgl_rencana_kembali)`, `peminjaman(id_user, status)`, `alat_unit(id_alat, status, kondisi)`, `peminjaman_unit(id_unit, status)`, `pengembalian(id_peminjaman, status)`, `pengembalian_detail(id_peminjaman_unit)`, `log_aktivitas(waktu)`.
- CHECK: jumlah diminta > 0; tanggal rencana kembali tidak lebih awal dari tanggal pinjam ketika `tgl_pinjam` sudah terisi; nominal tarif/denda tidak negatif.
- FK menggunakan kebijakan RESTRICT untuk data historis yang tidak boleh terhapus. Gunakan penonaktifan, bukan cascade delete, untuk entitas inventaris/transaksi.
- Pastikan seluruh tabel yang ikut transaksi menggunakan InnoDB.

## 4.3 Database Functions, Stored Procedures & Triggers

Routine berikut merupakan rancangan tanggung jawab. Nama/parameter final dapat disesuaikan setelah ERD dan SQL diuji.

### Functions

| Nama | Input | Output/aturan |
|---|---|---|
| `fn_stok_tersedia(id_alat)` | ID master alat | Menghitung unit dengan status `tersedia` dan kondisi `baik`. |
| `fn_hari_terlambat(tgl_rencana, tgl_aktual)` | Dua tanggal | `GREATEST(0, DATEDIFF(tgl_aktual, tgl_rencana))`. |
| `fn_hitung_denda(hari_terlambat, tarif_per_hari)` | Hari terlambat dan tarif | Menghasilkan hari × tarif; menghasilkan NULL jika tarif belum ditentukan. |

### Stored procedures

| Nama | Tanggung jawab |
|---|---|
| `sp_setujui_peminjaman` | Memvalidasi pengajuan dan daftar unit hasil scan; mengunci baris unit dengan `SELECT ... FOR UPDATE`; memvalidasi kuantitas per jenis alat; menulis `peminjaman_unit`; mengubah status unit dan peminjaman; menjalankan transaksi atomik. |
| `sp_tolak_peminjaman` | Memvalidasi status pengajuan, menyimpan alasan, mengubah status menjadi `ditolak`, dan mencatat audit. |
| `sp_ajukan_pengembalian` | Memastikan peminjam adalah pemilik transaksi; memastikan unit termasuk transaksi dan berstatus `dipinjam`; menolak duplikasi/permintaan aktif; membuat batch dan detail scan; menandai hubungan unit `menunggu_verifikasi` tanpa membuat inventaris tersedia. |
| `sp_proses_pengembalian` | Mengunci batch dan unit terkait; mencocokkan hasil scan Petugas; menyimpan kondisi dan waktu penerimaan; menghitung keterlambatan/denda per unit; mengubah status unit; memperbarui status induk; commit/rollback seluruh batch. |
| `sp_tolak_pengembalian` | Menyimpan alasan penolakan, mengubah batch menjadi `ditolak`, mengembalikan hubungan unit ke `dipinjam`, mempertahankan riwayat scan, dan tidak menambah stok. |
| `sp_tetapkan_unit_hilang` | Proses pengecualian Petugas/Admin untuk menandai unit hilang tanpa QR fisik; wajib alasan dan audit; tidak boleh menyamar sebagai pengembalian normal. Detail konsekuensi/penyelesaian tetap mengikuti kebijakan sekolah yang belum diputuskan. |
| `sp_koreksi_unit` | Perubahan administratif kondisi/status unit setelah pemeriksaan/perbaikan; hanya role berwenang, dengan alasan dan audit. |

### Triggers

- `trg_peminjaman_ai`: mencatat pembuatan pengajuan atau memanggil mekanisme audit yang konsisten.
- `trg_peminjaman_au`: mencatat perubahan status peminjaman.
- `trg_pengembalian_au`: mencatat perubahan status batch pengembalian.
- Trigger tambahan untuk perubahan inventaris dapat digunakan bila diperlukan, tetapi harus dipastikan tidak menggandakan log yang sudah ditulis service/procedure.

### Transaction ownership

- Hanya satu lapisan yang bertanggung jawab mengubah status/ketersediaan unit untuk satu operasi.
- Untuk operasi persetujuan/pengembalian di atas, stored procedure menjadi pemilik transaksi (`START TRANSACTION`, `COMMIT`, `ROLLBACK`). Laravel memanggil procedure tersebut tanpa membungkusnya dalam `DB::transaction` yang terpisah.
- Handler procedure harus melakukan `ROLLBACK` lalu `RESIGNAL` ketika gagal.
- Unit dikunci menggunakan `SELECT ... FOR UPDATE`; proses mengunci ID unit dalam urutan konsisten untuk mengurangi risiko deadlock.
- Jangan mengurangi/menambah angka stok manual jika stok dihitung dari `alat_unit`.

### Audit actor context

Jika trigger memerlukan identitas pelaku melalui variabel sesi MySQL seperti `@actor_id`, Laravel wajib menetapkan variabel tersebut pada koneksi yang sama sebelum operasi dan menghapus/reset nilainya setelah operasi, termasuk ketika terjadi exception. Jangan mengandalkan state koneksi yang mungkin tertinggal dari request sebelumnya. Alternatif yang lebih sederhana adalah menulis log dari service/procedure dengan actor ID eksplisit dan membatasi trigger untuk perubahan yang tidak menimbulkan duplikasi.

## 4.4 QR Code Specification

- Satu QR token hanya terhubung ke satu `alat_unit`.
- QR membawa token acak/opaque; kode inventaris seperti `PC-001` ditampilkan sebagai teks pada label untuk identifikasi manual.
- QR tidak memuat identitas peminjam, nomor transaksi, atau informasi pribadi.
- Server selalu memvalidasi token, status unit, hubungan dengan transaksi, dan hak akses aktor. Hasil scan di browser tidak dianggap sebagai bukti otorisasi.
- Duplikasi scan dalam satu sesi/batch ditolak.
- Kamera browser membutuhkan HTTPS atau `localhost` pada browser yang menerapkan secure context. Mode input manual disediakan sebagai fallback untuk demo/lab.
- Scanner QR USB yang berperilaku seperti keyboard dapat mengisi field input manual.
- Halaman scan harus menampilkan hasil yang jelas: valid, sudah dipindai, tidak terdaftar, jenis tidak cocok, tidak tersedia, atau tidak sesuai transaksi.
- QR yang dicetak ulang untuk unit yang sama harus menggunakan token aktif yang sama atau melalui proses regenerasi yang menonaktifkan token lama dan tercatat di audit log.

## 4.5 Application Routes & Pages

### Umum

- `/login`, `/logout`, halaman akses ditolak.

### Admin

- Dashboard.
- Pengguna.
- Kategori.
- Master alat.
- Unit alat.
- Cetak/generasi label QR.
- Seluruh peminjaman dan batch pengembalian untuk administrasi/koreksi.
- Log aktivitas.
- Pengaturan tarif denda hanya setelah kebijakan nominal ditetapkan.

### Petugas

- Dashboard.
- Daftar pengajuan.
- Detail pengajuan dan scan QR serah terima.
- Daftar peminjaman aktif/terlambat.
- Daftar pengajuan pengembalian.
- Scan QR verifikasi pengembalian dan pemeriksaan kondisi.
- Laporan dan print view.

### Peminjam

- Daftar alat dan stok.
- Form pengajuan multi-alat.
- Peminjaman saya.
- Detail transaksi dan unit yang sedang dipinjam.
- Form scan pengembalian parsial.
- Riwayat batch pengembalian.

## 4.6 Security & Privacy

- Password di-hash menggunakan fasilitas Laravel; tidak ada plaintext password.
- Gunakan CSRF protection, validasi request, parameter binding/Eloquent, dan escaping output Blade.
- Otorisasi role dan kepemilikan data dilakukan di server pada setiap endpoint.
- Peminjam tidak boleh mengakses ID transaksi milik pengguna lain dengan mengganti URL atau parameter.
- QR hanya identifier; operasi scan tetap memerlukan sesi login dan pemeriksaan izin.
- Terapkan regenerasi session ID setelah login, logout yang benar, cookie session yang aman sesuai lingkungan, dan no-cache untuk halaman sensitif.
- Hindari menampilkan detail internal database atau stack trace kepada pengguna.
- Audit log tidak boleh menyimpan password, token sesi, atau QR token rahasia jika tidak diperlukan.
- Akun default seeder hanya untuk pengembangan/demo lokal; ganti kredensial sebelum digunakan di lingkungan sekolah.
- Backup database secara berkala sesuai prosedur sekolah; file backup tidak disimpan pada direktori publik aplikasi.

## 4.7 Non-Functional Requirements

| Area | Requirement |
|---|---|
| Reliability | Operasi persetujuan dan verifikasi pengembalian bersifat atomik; kegagalan harus rollback seluruh perubahan batch. |
| Data integrity | Foreign key, unique constraints, check constraints, dan row locking menjaga konsistensi data. |
| Performance | Pagination, eager loading, index yang sesuai, pemilihan kolom seperlunya, dan tanpa query berulang dalam loop. |
| Usability | Halaman scan memiliki tombol/indikator yang jelas, dukungan layar ponsel, serta fallback input manual. |
| Accessibility | Status tidak dibedakan berdasarkan warna saja; gunakan teks/ikon yang memiliki label. |
| Compatibility | Uji pada browser desktop dan ponsel yang tersedia saat demo; kamera diuji di secure context. |
| Availability | Fitur inti berjalan di localhost atau jaringan lokal sekolah tanpa ketergantungan layanan eksternal. |
| Maintainability | Pisahkan controller, service, model, middleware, migration, seeder, dan SQL routines. |
| Auditability | Perubahan penting menyimpan pelaku, waktu, jenis tindakan, dan entitas terkait. |

## 4.8 Test Strategy & Acceptance Test Cases

Seluruh test case harus memiliki kolom **data uji**, **hasil yang diharapkan**, **hasil aktual**, **status**, dan **bukti screenshot/log**. Test data dibuat pada database pengujian, bukan data inventaris produksi.

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| T-01 | Login dengan password salah | Login ditolak dan pesan gagal ditampilkan. |
| T-02 | Login akun nonaktif | Login ditolak. |
| T-03 | Admin membuat alat dan unit | Data tersimpan; kode unit dan QR token unik. |
| T-04 | Membuat dua unit dengan QR token sama | Database menolak duplikasi. |
| T-05 | Mengajukan jumlah melebihi stok | Validasi menolak pengajuan. |
| T-06 | Tanggal rencana kembali lebih awal dari tanggal pinjam | Validasi menolak input. |
| T-07 | Pengajuan hari sebelumnya disetujui hari ini | Persetujuan ditolak/kedaluwarsa; stok tidak berubah. |
| T-08 | Scan QR unit yang tidak terdaftar | Scan ditolak. |
| T-09 | Scan QR unit dari jenis alat yang salah | Scan ditolak dan unit tidak terhubung ke transaksi. |
| T-10 | Scan unit yang sama dua kali dalam satu persetujuan | Scan kedua ditolak. |
| T-11 | Jumlah scan benar secara total tetapi salah per jenis alat | Persetujuan ditolak. |
| T-12 | Persetujuan lengkap dengan semua unit valid | Semua unit tercatat dan berubah menjadi dipinjam dalam satu transaksi. |
| T-13 | Satu unit tidak tersedia di tengah proses persetujuan | Seluruh persetujuan rollback; tidak ada unit lain yang berubah. |
| T-14 | Dua petugas menyetujui dua pengajuan yang memakai unit sama secara bersamaan | Maksimal satu transaksi berhasil. |
| T-15 | Peminjam mengakses transaksi milik orang lain | Akses ditolak. |
| T-16 | Peminjam mengajukan pengembalian satu dari beberapa unit | Batch tercatat; unit menunggu verifikasi dan stok belum bertambah. |
| T-17 | Peminjam mengembalikan sisa unit pada waktu berbeda | Sistem membuat batch kedua yang terkait dengan peminjaman yang sama. |
| T-18 | Peminjam scan QR yang tidak termasuk transaksi | Pengajuan pengembalian ditolak. |
| T-19 | Peminjam scan unit yang sama dua kali atau sudah menunggu verifikasi | Scan duplikat ditolak. |
| T-20 | Petugas scan ulang unit yang sesuai dan kondisi baik | Batch diverifikasi; unit menjadi tersedia dan baik. |
| T-21 | Petugas scan ulang unit yang sesuai dan kondisi rusak | Batch diverifikasi; unit menjadi nonaktif dan rusak, tidak menambah stok tersedia. |
| T-22 | Petugas scan QR unit yang berbeda | Verifikasi batch ditolak; unit tetap dipinjam. |
| T-23 | Petugas menolak satu batch | Alasan tersimpan; seluruh unit batch kembali berstatus dipinjam; riwayat tidak dihapus. |
| T-24 | Pengembalian parsial telah selesai tetapi unit lain masih dipinjam | Status peminjaman menjadi `sebagian_dikembalikan`. |
| T-25 | Semua unit dalam peminjaman telah diverifikasi kembali | Status peminjaman menjadi `dikembalikan`. |
| T-26 | Pengembalian terlambat sementara tarif belum dikonfigurasi | Hari terlambat tampil; nominal denda tampil “Belum dikonfigurasi”, bukan nol. |
| T-27 | Tarif denda diubah setelah transaksi lama selesai | Snapshot tarif dan nominal transaksi lama tidak berubah. |
| T-28 | Peminjam membuka URL Admin | Akses ditolak. |
| T-29 | Admin menonaktifkan unit yang memiliki riwayat | Unit tidak bisa dipakai dalam transaksi baru; riwayat tetap tersedia. |
| T-30 | Perubahan status transaksi berhasil | Audit log memiliki aktor, aksi, waktu, dan entitas yang sesuai tanpa duplikasi. |

---

# 5. Risks & Roadmap

## 5.1 Phased Rollout

### MVP — Fitur inti UKK dan inventaris per unit

**Prioritas tertinggi:**
- Autentikasi, logout, dan tiga role.
- CRUD pengguna, kategori, master alat, serta unit.
- QR generation dan scan dengan input manual sebagai fallback.
- Pengajuan multi-alat dan persetujuan dengan scan unit.
- Pengembalian parsial dengan scan Peminjam dan verifikasi scan Petugas.
- Stored procedure, function, trigger, transaksi, foreign key, dan index.
- Dashboard pemantauan, laporan cetak, dan audit log.
- Test cases, ERD, flowchart/pseudocode, dokumentasi, debugging log, dan laporan evaluasi UKK.

### v1.1 — Penyempurnaan operasional

- Penyempurnaan filter dan ringkasan laporan.
- Histori perubahan kondisi/perawatan unit.
- Pengaturan tarif denda setelah nominal dan kebijakan sekolah disetujui.
- Ekspor PDF dan peningkatan tampilan print.
- Pengujian performa dan usability lebih luas.

### v2.0 — Pengembangan lanjutan

- Notifikasi keterlambatan melalui kanal yang disetujui sekolah.
- Riwayat perawatan dan jadwal inspeksi perangkat.
- Dashboard analitik penggunaan inventaris.
- Integrasi sistem sekolah bila tersedia dan disetujui.
- Fitur lanjutan lain berdasarkan evaluasi penggunaan nyata.

## 5.2 Implementation Priority Within the 23-Hour UKK Window

Rencana berikut mempertahankan estimasi waktu UKK dari dokumen tugas. Apabila implementasi melampaui waktu, prioritaskan fungsi yang dinilai wajib UKK sebelum penyempurnaan UI.

| Tahap | Alokasi | Hasil |
|---|---:|---|
| Analisis dan desain | 3 jam | Finalisasi aturan, ERD, flowchart/pseudocode |
| Database | 3 jam | Tabel, FK, index, function, procedure, trigger, file SQL |
| Auth dan data master | 4 jam | Login, role, CRUD user/kategori/alat/unit, QR label |
| Peminjaman dan persetujuan | 3 jam | Multi-alat, same-day, scan serah terima, transaksi |
| Pengembalian parsial | 2 jam | Batch pengembalian, scan peminjam dan petugas, status unit |
| Laporan, log, dan UI scan | 2 jam | Monitor, print, audit log, fallback scan manual |
| Testing dan debugging | 2 jam | Test case kritis, screenshot, catatan bug |
| Dokumentasi dan evaluasi | 2 jam | Dokumentasi modul, SQL, ERD, laporan evaluasi |
| **Total** | **21 jam** | **Sisa 2 jam sebagai buffer** |

> Estimasi adalah rencana kerja, bukan jaminan durasi. Pengembalian parsial dan stored procedure bertransaksi merupakan bagian berisiko tinggi; validasi database harus didahulukan daripada animasi atau dekorasi UI.

## 5.3 Risks & Mitigations

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Kamera tidak bekerja pada browser/perangkat demo | Proses scan terhambat | Sediakan input manual dan uji kamera pada `localhost`/HTTPS sebelum demo. |
| QR label rusak atau sulit dibaca | Unit tidak dapat diidentifikasi | Cetak kode inventaris terbaca manusia; sediakan pencetakan ulang yang tercatat. |
| Dua petugas memproses unit yang sama | Peminjaman ganda dan stok salah | `SELECT ... FOR UPDATE`, validasi status di stored procedure, dan uji concurrency. |
| Pengembalian parsial membuat status transaksi tidak konsisten | Unit yang sudah kembali tetap dianggap dipinjam atau sebaliknya | Status per unit menjadi sumber kebenaran; status induk dihitung ulang dari unit-unitnya. |
| Scan Peminjam dianggap langsung menambah stok | Unit dapat dipinjam sebelum diperiksa | Stok hanya berubah setelah verifikasi Petugas berhasil. |
| Batch pengembalian ditolak setelah beberapa scan | Riwayat dan status unit tidak sinkron | Pertahankan detail percobaan; rollback status unit ke dipinjam tanpa menghapus audit. |
| Tarif denda belum diputuskan | Nominal denda tidak dapat ditetapkan | Simpan tarif nullable; hitung hari terlambat; tampilkan status belum dikonfigurasi sampai keputusan dibuat. |
| Batas durasi dan penanganan kehilangan belum ditetapkan | Perbedaan interpretasi kebijakan | Catat sebagai TBD dan minta keputusan sekolah sebelum dipakai operasional. |
| Trigger dan aplikasi menulis log ganda | Audit log membingungkan | Tetapkan pemilik pencatatan per event; uji bahwa satu event menghasilkan satu catatan yang diharapkan. |
| Ruang lingkup melebihi waktu UKK | Fitur wajib tidak selesai | Dahulukan autentikasi, role, CRUD, transaksi DB, peminjaman/pengembalian, laporan, dan dokumentasi wajib. |
| Versi library tidak kompatibel | Build atau scan gagal | Kunci versi dependency dan lakukan proof-of-concept pada lingkungan lokal lebih awal. |

## 5.4 Open Decisions (TBD)

Hal berikut sengaja belum diasumsikan menjadi kebijakan final:

| ID | Keputusan yang belum ditetapkan | Catatan |
|---|---|---|
| TBD-01 | Tarif denda per kategori | Tidak ada angka yang di-hardcode. Kolom tarif nullable sampai sekolah menetapkan nominal. |
| TBD-02 | Batas maksimal durasi peminjaman | Usulan 7 hari pada v1.0 belum disetujui. |
| TBD-03 | Penanganan hari libur | Rancangan saat ini menghitung hari kalender termasuk hari libur; sekolah dapat menetapkan pengecualian. |
| TBD-04 | Penanganan unit hilang dan tanggung jawab/kompensasi | Petugas/Admin dapat mencatat insiden hilang; aturan penyelesaian dan denda kehilangan belum ditentukan. |
| TBD-05 | Kebijakan koreksi/penyesuaian denda | Jika diizinkan, harus melalui adjustment tercatat, bukan mengubah hasil perhitungan tanpa jejak. |
| TBD-06 | Jenis kelompok peminjam yang diizinkan | Akun dibuat Admin; daftar kelompok mengikuti keputusan sekolah. |
| TBD-07 | Versi minor MySQL, PHP, Laravel, dan library QR | Harus dikunci berdasarkan perangkat dan lingkungan sekolah sebelum implementasi. |

## 5.5 Definition of Done

Rilis MVP DwiAssets dinyatakan siap untuk demonstrasi UKK apabila:

- [ ] Tiga role dapat login dan hanya mengakses fitur yang diizinkan.
- [ ] Admin dapat mengelola pengguna, kategori, master alat, dan unit fisik.
- [ ] Setiap unit aktif mempunyai kode inventaris dan QR unik.
- [ ] Peminjam dapat mengajukan beberapa jenis alat dalam satu transaksi.
- [ ] Pengajuan hanya dapat diserahkan pada hari yang sama.
- [ ] Petugas dapat memindai dan menyetujui unit dengan validasi jumlah per jenis alat.
- [ ] Sistem mencegah satu unit dipinjam pada dua transaksi aktif.
- [ ] Peminjam dapat mengajukan pengembalian sebagian.
- [ ] Petugas dapat memindai ulang, memeriksa kondisi, menerima atau menolak batch.
- [ ] Stok hanya bertambah setelah verifikasi Petugas berhasil.
- [ ] Function, stored procedure, trigger, transaksi, dan operasi JOIN/relasional tersedia serta diuji.
- [ ] Laporan dan audit log dapat digunakan.
- [ ] Test case kritis memiliki hasil aktual dan bukti.
- [ ] ERD, flowchart/pseudocode, file SQL, dokumentasi fungsi/procedure, catatan debugging, dan laporan evaluasi disiapkan.
- [ ] Nilai TBD tidak ditampilkan sebagai kebijakan final atau nominal denda yang sudah disepakati.

---

## Lampiran A — Keputusan produk yang telah dikonfirmasi

| Area | Keputusan |
|---|---|
| Nama aplikasi | DwiAssets |
| Lokasi penggunaan | SMK TI Dwiguna |
| Perangkat | PC, monitor, keyboard, mouse, headset |
| Database | MySQL |
| Backend yang direncanakan | Laravel |
| Role | Admin, Petugas, Peminjam |
| Model peminjaman | Multiple: beberapa jenis alat dalam satu transaksi |
| Inventaris | Unit fisik terpisah; PC tidak otomatis mencakup monitor/aksesori |
| Identifikasi | QR unik untuk setiap unit |
| Serah terima | Petugas scan unit saat penyerahan |
| Pengembalian | Peminjam scan dahulu, Petugas scan ulang dan memeriksa kondisi |
| Tanggal peminjaman | Same-day: tanggal pinjam diisi saat unit diserahkan pada hari pengajuan |
| Pengembalian | Partial: satu peminjaman boleh memiliki beberapa batch pengembalian |
| Kebijakan denda | Belum ditentukan; konfigurasi disiapkan dan tidak mengarang nominal |

## Lampiran B — Traceability ke tugas UKK

| Ketentuan tugas UKK | Bagian PRD |
|---|---|
| Tiga role dan hak akses | 2.1–2.2 |
| CRUD user, alat, kategori | US-02, US-03 |
| CRUD peminjaman dan pengembalian | US-06–US-10 serta 4.2 |
| Persetujuan petugas | US-07 |
| Pemantauan pengembalian | US-10 |
| Laporan | US-11 |
| Log aktivitas | US-12 |
| Daftar alat dan pengajuan peminjam | US-05–US-06 |
| ERD dan database | 4.2 |
| JOIN/operasi relasional | 4.2 dan 4.8; digunakan dalam daftar serta laporan |
| Stored procedure | 4.3 |
| Function | 4.3 |
| Trigger | 4.3 |
| Transaksi COMMIT/ROLLBACK | 4.3 |
| Pengujian dan screenshot | 4.8 |
| Dokumentasi dan evaluasi | 5.5 |

---

**Akhir dokumen — PRD DwiAssets v1.1**
