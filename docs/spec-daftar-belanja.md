Status: fase 1 & fase 2 SELESAI & terverifikasi + LIVE di vasia.sbs (12 Des 2026) — commit 0a45cb1 (fase 1), cacc48a (fase 2); build aset sudah dijalankan. Fase 3 (riwayat + CSV) belum dikerjakan, menunggu perintah. Default terpakai: menu "Daftar Belanja", batas stok menipis = setting stock_alert.threshold (10).

# Spec: Daftar Belanja (catatan barang yang akan dibeli)

## 1. Goal

Kasir bisa mencatat barang yang perlu dibeli (mis. stok METERAI habis, lem habis, kertas A4 tipis) ke satu daftar harian bersama; petugas/admin membeli barang itu di luar aplikasi, lalu mencentang item yang sudah dibeli. Daftar ini **catatan belanja**, bukan dokumen pembelian: stok dan HPP tetap hanya berubah lewat modul Pembelian (`purchases`) seperti sekarang.

## 2. Scope

**In scope**
- Satu daftar berjalan per tanggal, dipakai bersama semua kasir (shift bergantian menambah item).
- Kasir menambah item: pilih produk master bila ada, atau ketik bebas (nama + satuan) bila barang belum ada di master.
- Tombol "Tambah dari stok menipis" (produk terpantau dengan stok ≤ batas alert) untuk mengisi daftar sekaligus.
- Admin mencentang item: **Dibeli** atau **Tidak ada**; admin menutup daftar.

**Out of scope (diputuskan Iwan)**
- Tidak membuat/menyentuh dokumen `purchases` (tidak ada tombol "jadikan PUR").
- Tidak mengubah stok, `avg_cost`, atau HPP.
- Tidak ada status berjenjang (diajukan/diproses) dan tidak ada notifikasi Telegram.
- Tidak ada harga/harga estimasi per item; uang belanja dicatat terpisah di modul Pengeluaran.
- Tidak ada cetak/PDF dan tidak ada aplikasi mobile terpisah.

## 3. Tech decisions

- Laravel 12 + Inertia/React (pola modul yang sudah ada: `ExpenseController`, `ConsignmentController`).
- Izin baru via Spatie Permission, dibuat di migrasi `grant_restock_list_permissions` (pola `2026_11_21_100005_grant_consignment_permissions.php`: `firstOrCreate` + `givePermissionTo`).
- Ambil data "stok menipis" dari `App\Services\StockAlertService::alertProductIds()` + `threshold()` — **jangan** bikin logika batas baru; setting `stock_alert.*` tetap satu sumber.
- Produk master dicari lewat query langsung ke `products` (is_active), tanpa endpoint pencarian baru (pola pencarian di `ProductController@index`).

## 4. DB changes (tabel baru; belum ada di DB — 0 baris, tidak ada migrasi riwayat)

`restock_lists`
| kolom | tipe | catatan |
|---|---|---|
| id | bigint PK | |
| list_date | date, **unique** | satu daftar per tanggal |
| status | enum('open','closed') default 'open' | |
| note | text null | catatan daftar |
| closed_at | timestamp null | |
| closed_by | bigint null FK users | |
| created_at/updated_at | timestamp | |

`restock_list_items`
| kolom | tipe | catatan |
|---|---|---|
| id | bigint PK | |
| restock_list_id | bigint FK restock_lists (cascade) | |
| product_id | bigint null FK products (nullOnDelete) | null = barang ketik bebas |
| name | varchar(150) null | wajib bila product_id null |
| unit | varchar(30) null | satuan teks bebas, mis. "pcs", "rim" |
| qty | int default 1 | |
| note | varchar(255) null | |
| state | enum('pending','bought','unavailable') default 'pending' | |
| state_changed_at | timestamp null | |
| state_changed_by | bigint null FK users | |
| created_by | bigint FK users | |
| created_at/updated_at | timestamp | |

Index: `(restock_list_id, state)`, unique `(restock_list_id, product_id)` — satu produk cukup sekali per daftar (produk yang sama dua kali digabung qty-nya saat menambah).

## 5. Izin

| izin | admin | cashier |
|---|---|---|
| `restock_lists.index` | ✓ | ✓ |
| `restock_lists.create` (tambah item + hapus item sendiri yang masih `pending`) | ✓ | ✓ |
| `restock_lists.check` (centang dibeli/tidak ada) | ✓ | ✗ |
| `restock_lists.close` (tutup daftar) | ✓ | ✗ |

Daftar pelaku nyata: pengaju = user 2 (Kasir), 4 (Ririn), 5 (Nabila) + admin 1/3/6; pembeli = admin 1 (Administrator), 3 (Sofie), 6 (Rachman).

## 6. UI/UX

Menu: grup **Penjualan**, label **"Daftar Belanja"**, ikon `shopping-cart`-style SVG di `MENU_ICONS`, entri di `resources/js/Utils/navMenu.js` dengan `permission: 'restock_lists.index'`, href `/account/restock-list`.

Halaman `resources/js/Pages/Account/RestockList/Index.jsx`:
- Header: tanggal + status daftar (Buka/Selesai) + tombol **Tambah Barang** dan **Tambah dari Stok Menipis** (admin & kasir), serta **Tutup Daftar** (admin, konfirmasi).
- Modal tambah barang: kotak cari produk master (tampil 8 hasil: nama + stok) **atau** kolom "Nama barang (kalau belum ada di master)" + satuan + qty + catatan. Validasi: minimal salah satu (produk atau nama) terisi, qty ≥ 1.
- Tiga kelompok item: **Belum dibeli** (pending), **Sudah dibeli**, **Tidak ada**. Admin melihat tombol centang di tiap baris; kasir hanya melihat status.
- Baris produk master menampilkan stok sekarang (badge merah bila ≤ batas alert) supaya petugas tahu urgensinya.
- Daftar `closed`: read-only (tombol tambah/centang disembunyikan).
- Gaya: ikut komponen/tema halaman yang ada (AdminLTE/Inertia existing), tanpa pustaka UI baru; mobile-friendly karena kasir memakai HP.

## 7. API endpoints (routes/web.php, grup `account`)

| method | path | nama | izin |
|---|---|---|---|
| GET | `/account/restock-list` | `restock-lists.index` | `restock_lists.index` |
| POST | `/account/restock-list/items` | `restock-lists.items.store` | `restock_lists.create` |
| DELETE | `/account/restock-list/items/{item}` | `restock-lists.items.destroy` | `restock_lists.create` (hanya item sendiri & `pending`) |
| POST | `/account/restock-list/low-stock` | `restock-lists.low-stock` | `restock_lists.create` |
| PATCH | `/account/restock-list/items/{item}/state` | `restock-lists.items.state` | `restock_lists.check` |
| POST | `/account/restock-list/close` | `restock-lists.close` | `restock_lists.close` |

Daftar hari ini dibuat otomatis (`firstOrCreate` by `list_date`) saat ada aksi tulis pertama; halaman GET tidak membuat baris.

## 8. Risks

- **Dua tempat mencatat belanja**: kasir mengisi daftar, lalu pembelian nyata dicatat di modul Pembelian oleh admin. Risiko daftar dianggap "stok sudah masuk" padahal belum. Mitigasi: teks tetap di header halaman — "Daftar ini tidak menambah stok; catat pembelian di menu Pembelian Supplier."
- **Barang ketik bebas** menumpuk varian ("lem korea"/"LEM KOREA") karena tidak ada master. Mitigasi: hasil pencarian master diutamakan; saat petugas membeli, dia tetap bisa membuat produk master lewat menu Produk.
- **Produk terpantau masih default METERAI** (setting `stock_alert.product_ids`/`keyword`), jadi tombol "Tambah dari stok menipis" bisa kosong untuk barang lain. Bukan bug fitur ini; perluasan daftar produk terpantau adalah pekerjaan setting.
- Halaman baru butuh ikon & entri menu; kalau lupa `MENU_ICONS`, menu tampil tanpa ikon (pernah terjadi pada menu Konsinyasi).

## 9. Fase pekerjaan

- **Fase 1 — skema + izin + halaman tulis.** Migrasi 2 tabel, migrasi izin, model `RestockList`/`RestockListItem`, `RestockListController@index/storeItem/destroyItem`, route + entri menu + ikon, halaman React dengan modal tambah barang (master & bebas) + hapus item. Bukti: kasir bisa menambah 1 item master + 1 item bebas, baris DB benar.
- **Fase 2 — alur petugas.** `@state` (dibeli/tidak ada) + `@close`, tombol **Tambah dari Stok Menipis** memakai `StockAlertService`, tampilan tiga kelompok + badge stok, read-only saat `closed`. Bukti: admin mencentang, daftar tertutup, kasir tidak bisa menulis lagi (403), item low-stock masuk sekali (idempoten).
- **Fase 3 — laporan ringan (opsional, hanya bila Iwan minta).** Riwayat daftar per tanggal (filter rentang) + ekspor CSV. Tidak dikerjakan tanpa perintah baru.

## 10. Kriteria diterima (bukti nyata, bukan "build sukses")

1. `SHOW TABLES` memuat `restock_lists` & `restock_list_items`; `role_has_permissions` menunjukkan 4 izin di atas untuk `admin`, dan 2 izin (`index`, `create`) untuk `cashier`.
2. Uji HTTP per role: kasir (Ririn) GET `/account/restock-list` → **200**; POST `items/state` → **403**; admin (Rachman) POST state → **302/200** dan baris `state='bought'` + `state_changed_by=6`.
3. Query DB setelah uji: 1 daftar `list_date = hari ini`, ≥2 item (1 `product_id` terisi, 1 `name` bebas), `unique (restock_list_id, product_id)` menolak duplikat (uji: tambah produk yang sama dua kali → qty bertambah, bukan baris baru).
4. Tombol "Tambah dari stok menipis" dijalankan dua kali berturut-turut → jumlah item tidak bertambah pada klik kedua (idempoten), dan jumlah item = jumlah produk ber-stok ≤ threshold yang belum ada di daftar (angka dibuktikan dari query `products` + `Setting stock_alert.*`).
5. Halaman daftar `closed`: tombol tambah/centang tidak tampil, dan POST `items` ke daftar tertutup ditolak (422/403) — dibuktikan dari respons HTTP.
6. Menu "Daftar Belanja" tampil di sidebar untuk kasir & admin, dengan ikon (cek di DOM halaman).

## 11. Prasyarat dari Iwan

- Tidak ada data/contoh yang perlu disiapkan (fitur baru, 0 baris lama).
- Konfirmasi: nama menu **"Daftar Belanja"** (boleh diganti sebelum fase 1 mulai).
- Konfirmasi: batas "stok menipis" memakai setting alert yang ada (`stock_alert.threshold` = 10). Kalau dia ingin batas lain (mis. 5) atau daftar produk terpantau diperluas, itu perubahan setting, bukan kode.

## 12. Tabel keputusan (hasil grill 11 Des 2026)

| # | Pertanyaan | Jawaban Iwan |
|---|---|---|
| K1 | Bentuk item yang dicatat kasir | Pilih produk master bila ada; kalau belum ada, boleh ketik bebas (nama + satuan), dipetakan ke produk saat dibeli |
| K2 | Siapa mengajukan / membeli | Pengaju: semua kasir + admin. Pembeli/penyetuju: admin (Rachman, Sofie, Administrator) |
| K3 | Sambungan ke modul Pembelian | **Berdiri sendiri** — petugas hanya menandai "sudah dibeli"; stok/HPP tidak berubah |
| K4 | Status & notifikasi | **Tanpa status berjenjang & tanpa notifikasi Telegram** — cukup centang per item |
| K5 | Bantuan isi daftar | Ada tombol **"Tambah dari stok menipis"** (stok ≤ batas alert) |
| L1 | Bagaimana stok diperbarui | Tetap lewat modul Pembelian (terpisah); daftar ini murni catatan belanja |
| L2 | Wadah daftar | **Satu daftar berjalan per hari**, dipakai bersama semua kasir; admin menutup saat selesai |
| L3 | Harga belanja | Tidak diisi di daftar; uang belanja dicatat di modul Pengeluaran |
| L4 | Kapan daftar selesai | Admin menutup manual; item yang tidak terbeli ditandai **"Tidak ada"** |
