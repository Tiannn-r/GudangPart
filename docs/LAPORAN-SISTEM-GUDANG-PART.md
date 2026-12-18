# Laporan Teknis & Panduan Operasional — Sistem Gudang Part

**Tanggal:** 18 Desember 2026  
**Status Aplikasi:** Siap Produksi (Branch `main` @ `887bfa3`)  
**Hasil Pengujian Otomatis:** 11/11 Passed (108 Assertions, PHPUnit 12.5)  

---

## 1. Ringkasan Eksekutif

**Gudang Part** adalah aplikasi audit dan pelacakan part terpusat yang dirancang khusus untuk **Direktur** dan **Admin** agar dapat menjawab dua pertanyaan utama secara instan:
1. **Siapa pembuat (*maker*) setiap unit part beserta komponen penyusunnya** (berbasis nama perorangan, bukan nama perusahaan).
2. **Di tahap produksi mana setiap unit berada saat ini**, lengkap dengan **Kondisi** (`Good`, `Hold`, `Scrap`), nomor **Set**, dan nomor **WO**.

### Prinsip Arsitektur (Batas Ketat)
- **Gudang Part sebagai Pusat Pengolah Data Audit:** Sistem produksi yang sudah berjalan (*Final Assembly* & *Google Script Machining*) tetap beroperasi sesuai alurnya masing-masing dan hanya menyediakan data mentah. Seluruh penyatuan data maker, pemetaan 8 tahap, propagasi set, pencatatan riwayat, dan penyaringan anomali diolah di dalam database Gudang Part sendiri.
- **Nol Modifikasi & Nol Gangguan ke Sistem Eksisting:**
  - Tidak ada satu pun file kode atau struktur tabel yang diubah pada sistem **Final Assembly (FA)**.
  - Pembacaan database FA menggunakan user MySQL khusus **`SELECT` saja** melalui **5 VIEW datar** dengan batas waktu query 5 detik dan cicilan 500 baris.
  - Tidak ada penulisan balik ke FA maupun Google Sheet/Script.

---

## 2. Stack Teknologi

| Lapisan | Teknologi & Versi (`composer.json` / `package.json`) |
|---|---|
| **Backend** | PHP `^8.3` (lokal `8.5.11`), Laravel Framework `^13.17`, Laravel Sanctum `^4.0` |
| **Database & Cache** | MySQL / MariaDB (`InnoDB`), File Cache (`CACHE_STORE=file`), Scheduler via Cron cPanel |
| **Frontend** | Blade, Tailwind CSS `^4.0.0`, Alpine.js `^3.17.5`, Vite `^8.0.0` |
| **Tipografi** | Roboto (`@fontsource/roboto`, self-hosted offline) |
| **Excel / CSV** | Native PHP `ZipArchive` + `XMLReader` (`SimpleXlsxService`) & CSV Streaming |
| **Testing** | PHPUnit `^12.5.12` (`11 passed, 108 assertions`) |

---

## 3. Arsitektur Integrasi & Alur Data

```
+-----------------------------+          +----------------------------------+
| Google Script (Machining)   |          | Final Assembly P9 (wwwnangg_fa)  |
| - Input SN awal & Operator  |          | - 5 Flat VIEW (v_gp_*)           |
+--------------+--------------+          +----------------+-----------------+
               |                                          |
   (Excel/CSV atau API opsional)             (Read-Only SELECT via fa_p9,
    Satu arah -> isi Maker                   500 baris/chunk, timeout 5 dtk)
               |                                          |
               v                                          v
+---------------------------------------------------------------------------+
|                         GUDANG PART (InnoDB Sendiri)                      |
|  1. P9SnapshotAssembler -> merakit Set, WO, DO, Standalone PL             |
|  2. P9StageMapper       -> memetakan 8 Tahap & 3 Kondisi (Good/Hold/Scrap)|
|  3. FaPullService       -> simpan unit (jaga maker_id) + logs + anomali   |
+------------------------------------+--------------------------------------+
                                     |
             +-----------------------+-----------------------+
             v                                               v
  Dashboard Direktur (/)                           Portal Admin (/admin)
  - Read-Only, Cross-Filter                        - Kelola Maker & Import Excel
  - Detail Part & Timeline SN                      - Katalog, Produk, Token, User
```

### Keamanan terhadap Database Final Assembly
1. **Zero Table/Row Lock:** Menggunakan `SELECT` biasa (InnoDB MVCC), tidak pernah menahan proses scan operator FA.
2. **Hak Akses Terisolasi:** User MySQL `wwwnangg_gp_ro` hanya diberi izin `SELECT` pada 5 VIEW datar.
3. **Tanpa JOIN Berat:** 5 VIEW membaca tabel FA secara terpisah lalu digabung di PHP Gudang Part.
4. **Pacing & Timeout:** Cicilan `500` baris via `id`, jeda `150 ms` antar chunk, `SET SESSION max_statement_time = 5`.
5. **Mass-Reset Circuit Breaker:** Jika perubahan non-initial melebihi `500` unit atau `10%` total unit produk, transaksi dibatalkan otomatis dan dicatat ke `fa_sync_runs`.
6. **Karantina Anomali:** Status FA yang tidak dikenal dikarantina per baris ke `fa_sync_anomalies` tanpa menghentikan sinkronisasi unit lain.

---

## 4. Pengolahan Status: 8 Tahap & 3 Kondisi

### A. Urutan Evaluasi 8 Tahap (`P9StageMapper`)
Dievaluasi dari tahap paling akhir ke paling awal (berhenti di kondisi pertama yang cocok):

| Urutan | Tahap | Titik Henti di Final Assembly | Kondisi Data FA |
|:---:|---|---|---|
| **1** | **Dikirim** | Sudah masuk Packing List aktif / Delivery Order | Part 15 SN ada di `v_gp_do_items` atau `v_gp_standalone_pl_active` |
| **2** | **Siap Kirim** | Sudah diterima di Gudang (`WH/GR`) | `warehouse_receipt_status` ∈ `{ACCEPTED, ACC}` |
| **3** | **Receipts** | Lulus QC / TF2, menunggu Good Receipts | `qc_status` ∈ `{GOOD, GOOD_QC, PASS, ACC}` |
| **4** | **TF2** | Lulus TF1, menunggu hasil QC / TF2 | `assy_test_status = GOOD` |
| **5** | **TF1** | Selesai dirakit, antre atau gagal di TF1 | Baris aktif `assemblies` dengan `finished_at IS NOT NULL` |
| **6** | **Dirakit** | Sedang proses perakitan set (belum selesai) | Baris aktif `assemblies` dengan `finished_at IS NULL` |
| **7** | **Di Tray** | Sudah di-supply ke Tray/WO, belum dirakit | `allocated_tray_id IS NOT NULL`, belum ada di `assemblies` |
| **8** | **Tersedia** | Masih di stok gudang FA, belum masuk tray | `allocated_tray_id IS NULL` |

*(Tahap `TF1` hingga `Dikirim` pada `Part 15` otomatis dipropagasikan ke pasangan `Part 12` dan `Part 1` dalam set aktif yang sama.)*

### B. 3 Kondisi Unit (`Good`, `Hold`, `Scrap`)
Disimpan terpisah dari `tahap` agar posisi proses terakhir tetap terlihat:
- **`Good`:** Kondisi normal (`penanda = NULL`).
- **`Hold`:** Mencakup `Hold`, `Pending Verif Admin`, `Decline`/`Declined`, gagal TF1 (`HOLD` / `NOT GOOD` / `FAIL`), `HOLD_QC`, serta status `Rework` lama yang kini dipetakan ke `Hold`.
- **`Scrap`:** `master_stocks.status = Scrap` atau `assemblies.status = Scrap`.

---

## 5. Fitur Web & API

### Halaman Direktur (`/` — Read-Only)
- **Toolbar & Pencarian Universal:** Cari `SN`, `Set`, `WO`, atau `Maker`; filter dropdown `Produk`; tombol `Perbarui Data` (dengan lock & cooldown 90 detik); tombol `Ekspor CSV` (streaming `cursor()`).
- **URL Filter Ter-Hash (`?f=<hash>`):** Seluruh filter URL diringkas menjadi token HMAC 12 karakter (disimpan di file cache 24 jam) sehingga parameter mentah tidak tampil di address bar.
- **Cross-Filter KPI:** Mengklik 1 dari **8 Tahap** otomatis memperbarui hitungan **3 Kondisi (`Good` / `Hold` / `Scrap`)**, dan sebaliknya mengklik `Kondisi` otomatis memperbarui hitungan **8 Tahap**.
- **Grid Kartu Part & Slide Panel:** Setiap kartu menampilkan `Total Part`, `Masuk Set`, progress bar, dan grid 4×2 tahapan. Klik kartu/tombol `Lihat` membuka slide kanan (dengan backdrop blur & paginasi 25 baris/halaman), dan klik SN membuka modal detail lengkap dengan **Penyusun**, **Pasangan Set**, dan **Riwayat Tahap**.

### Portal Admin (`/admin` — Login Diperlukan)
- **Sidebar Navigasi Ala Final Assembly:** Kelompok menu `Operasional` (`Dashboard`, `Anomali FA`, `Lihat`) dan `Administrator` (`User`, `Pengaturan`), plus kartu user & tombol `Keluar`.
- **Operasional Maker & Part:** Isi maker massal via checkbox, **Export Excel Belum Ada Maker (`.xlsx`)**, **Import Maker (`.xlsx`/`.csv`)** (aman, default tidak menimpa maker eksisting), serta **Import Part** dengan template standar `.xlsx`.
- **Pengaturan Master:** CRUD **Maker** perorangan, **Produk & Token API** (tambah/edit/hapus produk, buat/cabut token Sanctum), **Katalog Part & Resep Gabungan** (penyusun tersaring otomatis per produk), serta **Manajemen User Admin**.

### REST API v1 (`/api/v1/*`, Sanctum Token)
- `GET /api/v1/stock/available` — daftar stok `Tersedia` yang belum dialokasikan.
- `POST /api/v1/sync/batch` & `POST /api/v1/stock/allocate` — aktif untuk produk mode `manual_api`; otomatis mengembalikan **`409 Conflict`** untuk produk mode `fa_pull` (`P9`/`S01`) agar tidak bentrok dengan data FA.

---

## 6. Panduan Pemasangan & Konfigurasi (cPanel Tanpa Terminal)

### A. Menghubungkan ke Final Assembly (FA P9)
1. **Buat 5 Flat VIEW di phpMyAdmin database FA:** `v_gp_master_stocks`, `v_gp_trays`, `v_gp_assemblies`, `v_gp_do_items`, `v_gp_standalone_pl_active`.
2. **Buat User MySQL Read-Only (`wwwnangg_gp_ro`):** beri hak **`SELECT` saja** ke 5 VIEW tersebut.
3. **Isi `.env` Gudang Part:**
   ```env
   FA_PULL_ENABLED=true
   FA_P9_DB_HOST=127.0.0.1
   FA_P9_DB_PORT=3306
   FA_P9_DB_DATABASE=wwwnangg_finalassy
   FA_P9_DB_USERNAME=wwwnangg_gp_ro
   FA_P9_DB_PASSWORD=PASSWORD_RO
   ```
4. **Tarik Data Awal Tanpa Terminal (via Cron Jobs cPanel):**
   - Tambahkan Cron Job sementara (`* * * * *`):  
     `cd /home/USER_CPANEL/folder-gudang-part && php artisan gudang:pull-fa P9 --mode=full --initial >> storage/logs/initial-pull.log 2>&1`
   - Tunggu 1–2 menit, verifikasi hasil di `/admin` → **Anomali FA** (tabel Riwayat Sinkronisasi) atau cek `storage/logs/initial-pull.log`, lalu **hapus** Cron Job sementara tersebut.
5. **Pasang Cron Job Permanen (`* * * * *`):**
   `cd /home/USER_CPANEL/folder-gudang-part && php artisan schedule:run >> /dev/null 2>&1`  
   *(Otomatis menjalankan delta sync tiap 5 menit & full reconciliation tiap 01:30 WIB.)*

### B. Menghubungkan ke Google Script (Machining Part 1)
- **Cara 1 (Tanpa ubah Google Script):** Minta admin Google Sheet mengekspor hasil input operator (`.xlsx`/`.csv`) secara berkala, lalu upload melalui menu **Import Maker** di `/admin`.
- **Cara 2 (Otomatis Real-Time — Opsional):** Tambahkan 1 endpoint penerima maker di `routes/api.php` (mis. `POST /api/v1/makers/sync`), buat token Sanctum produk `P9` di `/admin/pengaturan`, lalu minta pemilik Google Script memanggil endpoint tersebut dari `submitSN()` dengan data `product_code ("P9")`, `part_code ("1")`, `serial_number (res.sn)`, dan `maker_name (op)`.
