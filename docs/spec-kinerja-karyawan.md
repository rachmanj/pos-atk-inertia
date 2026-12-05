# Spec — Dashboard Kinerja Karyawan (POS VASIA)

Status: **SELESAI & LIVE (5 Des 2026)** — fase 1–4 terpasang; target bulanan masih NULL untuk semua
karyawan sampai admin mengisinya di Pengguna → Edit.
Keputusan Iwan (5 Des 2026): jam kehadiran = **durasi shift** (tanpa tabel absensi baru);
filter = bulanan + mingguan (Senin–Minggu) + rentang bebas; metrik = omzet toko, omzet PPOB,
jumlah transaksi, rata-rata per transaksi, laba kotor, jam kerja, jumlah shift, selisih kas,
leaderboard + target bulanan per karyawan; tampilan = kartu ringkas + tabel + grafik tren harian.

## 1. Yang sudah ada (jangan dibuat ulang)

- `cashier_shifts`: `user_id`, `opened_at`, `closed_at`, `status`, `total_transactions`,
  `expected_cash`, `actual_cash`, `difference`, `cash_overage`.
- `transactions`: `cashier_id`, `payment_status`, `status`, `paid_at`, `created_at`, `grand_total`.
- `transaction_details`: `subtotal` (net setelah diskon baris), `product_id`.
- `profits`: `transaction_id`, `total_revenue`, `total_cost`, `profit_amount`.
- `Laporan Penjualan per Shift` (`/account/reports/shift-sales`, `reports.sales`) = view satu
  baris per shift. Dashboard baru ini **agregasi per karyawan**, bukan pengganti laporan itu.

## 2. Definisi metrik (mengikat — jangan diubah tanpa keputusan baru)

Filter transaksi yang dipakai SEMUA metrik penjualan:

```
t.payment_status = 'paid' AND t.status <> 'voided'
AND COALESCE(t.paid_at, t.created_at) BETWEEN :start AND :end
```

| Metrik | Rumus |
|---|---|
| Omzet Toko | `SUM(d.subtotal)` untuk `products.product_type <> 'ppob'` |
| Omzet PPOB | `SUM(d.subtotal)` untuk `products.product_type = 'ppob'` (termasuk admin fee) |
| Jumlah Transaksi | `COUNT(DISTINCT t.id)` |
| Rata-rata / Transaksi | (Omzet Toko + Omzet PPOB) / Jumlah Transaksi |
| Laba Kotor | `SUM(profits.profit_amount)` transaksi terfilter |
| Jumlah Shift | `COUNT(cashier_shifts.id)` dengan `opened_at` di rentang |
| Jam Kerja | `SUM(closed_at − opened_at)`; shift `open` dihitung sampai waktu sekarang |
| Selisih Kas | `SUM(difference)` shift terfilter (void bila NULL → dianggap 0) |

Aturan teknis:

- **Jam kerja dihitung di PHP (`Carbon::diffInMinutes`), bukan `TIMESTAMPDIFF` + `NOW()` MySQL** —
  `NOW()` MySQL = UTC sedangkan data = WITA (+8), hasilnya negatif (terbukti pada shift #237:
  −452 menit). Shift `open`: pakai `now()` PHP, diberi label "berjalan".
- Selisih kas **bukan** penilaian kinerja penjualan; ditampilkan sebagai kolom informasi
  (merah bila ≠ 0), tidak memengaruhi peringkat.
- Pengurutan peringkat: **omzet total (toko + PPOB) desc**, tie-break jumlah transaksi desc.

## 3. Target bulanan

- Kolom baru `users.monthly_sales_target` (bigint, nullable, default NULL) = target omzet
  total (toko + PPOB) **per bulan**.
- Diisi admin di halaman **Pengguna → Edit** (field "Target Omzet Bulanan", boleh kosong).
- Pencapaian (%) = omzet total periode / target. **Hanya ditampilkan pada mode periode
  "Bulanan"**; pada mode mingguan/rentang bebas tampil "—" (target tidak diprorata).
- Tanpa target → pencapaian "—" dan peringkat tetap dari omzet.

## 4. Periode & filter

| Mode | Input | Rentang |
|---|---|---|
| Bulanan (default) | pilih bulan (default bulan berjalan) | awal bulan s/d akhir bulan |
| Mingguan | pilih tanggal di minggu itu (default minggu berjalan) | Senin 00:00 s/d Minggu 23:59:59 |
| Rentang bebas | `start_date`, `end_date` | apa adanya |

Batas hari memakai zona aplikasi (WITA), mengikuti helper tanggal yang sudah dipakai laporan lain.

## 5. Data yang dikirim ke halaman

```
filters: { mode, bulan, tanggal, start_date, end_date, label_periode }
ringkasan: {
  omzet_toko, omzet_ppob, omzet_total, transaksi, rata_rata, laba,
  jam_kerja_menit, shift, selisih_kas, jumlah_karyawan
}
karyawan: [{
  user_id, name, role,
  omzet_toko, omzet_ppob, omzet_total, transaksi, rata_rata, laba,
  jam_kerja_menit, shift, selisih_kas, target, pencapaian_persen, peringkat
}]
tren_harian: [{ tanggal, omzet_toko, omzet_ppob, transaksi }]   // panjang = jumlah hari periode
```

Karyawan tanpa transaksi/shift dalam periode **tetap muncul** dengan nilai 0 (supaya jelas
siapa yang tidak berkontribusi), kecuali `users` non-aktif.

## 6. UI

- Halaman `/account/reports/employee-performance`, menu **Laporan → Kinerja Karyawan**.
- Kartu ringkas: Omzet Total, Omzet Toko, Omzet PPOB, Laba Kotor, Transaksi, Jam Kerja.
- Leaderboard: 3 teratas (nama, omzet, pencapaian) — kartu, bukan tabel.
- Tabel per karyawan: peringkat, nama, shift, jam kerja, trx, rata-rata, omzet toko,
  omzet PPOB, total, laba, selisih kas, target/pencapaian. Mobile → kartu.
- Grafik tren harian: stacked bar/area Toko vs PPOB (label sumbu `jt`/`rb`).
- Tema finance-professional (teal/emerald), angka ringkas (jt/rb), tanpa teks Mandarin,
  tanpa hex hardcoded (pakai var CSS).

## 7. Backend

- `app/Http/Controllers/Account/EmployeePerformanceController.php` → `index(Request)`.
- Route: `GET /account/reports/employee-performance`, middleware
  `permission:reports.employee_performance` (admin saja).
- Migrasi data: permission `reports.employee_performance` + grant ke role `admin`
  (idempotent, ikut aturan skill: baris `permissions` + `role_has_permissions`, bukan seeder saja).
- Migrasi skema: `users.monthly_sales_target` (nullable bigint).

## 8. Fase implementasi

1. Migrasi skema + permission (uji up/down di DB scratch, backup, baru live).
2. Controller + route + verifikasi angka versus SQL manual.
3. Halaman React (filter, kartu, leaderboard, tabel, grafik) + `npm run build`.
4. Field target di halaman Pengguna (edit) + validasi.
5. Uji akhir: angka 3 mode periode dibandingkan SQL mandiri; ukur mobile 390/1440.

## 9. Di luar lingkup

- Tabel absensi/kehadiran terpisah, lembur, keterlambatan (belum ada jadwal shift).
- Export Excel (bisa ditambah kemudian bila diminta).
- Penilaian non-penjualan (kedisiplinan, insentif).
