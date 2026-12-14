# Kontrak implementasi checkpoint naik–turun TNKS 

Dokumen kontrak implementasi. Dibuat 16 Oktober 2026 dari spesifikasi
`Rencana implementasi checkpoint naik–turun TNKS` setelah audit workspace.
Dokumen ini mendefinisikan kontrak API, pemetaan segmen, aturan fase, dan
inventaris file/risiko aktual. Implementasi mengikuti tahap A–G.

## 1. Keputusan URI dan grup route

Route hidup di bawah prefix `api/tracking`. Semua endpoint dilindungi `auth:sanctum`.

| Metode | URI | Aksi |
|---|---|---|
| GET | `/api/tracking/posts/{gate_id}` | Konfigurasi pos + `is_summit` + durasi turun |
| POST | `/api/tracking/checkpoint/qr` | Check-in QR (naik/turun) |
| POST | `/api/tracking/checkpoint/manual` | Check-in manual (naik/turun) |
| POST | `/api/tracking/member-note` | Simpan catatan anggota sebelum check-in |
| GET | `/api/tracking/progress/{booking_id}` | Itinerary + progres per pendaki |
| DELETE | `/api/tracking/checkpoint/{checkpoint_log_id}` | Pembatalan dengan aturan baru |

GPS detection (`POST /api/tracking/checkpoint/gps`) dipakai ulang: responsnya
tentang pos fisik, tidak bergantung fase.

## 2. Model data & identitas kunjungan

- `visit_key = phase + ':' + post_id`, contoh `naik:8` / `turun:8`.
- `visit_order` = urutan itinerary penuh (1..2N-1), bukan `urutan` pos fisik.
- Puncak hanya memakai `visit_key` fase `naik`; tidak ada `turun:<puncak>`.
- Identitas lintas pendaki (log/DB): `booking_id + id_pendaki + id_post + phase`.
- `id_client_event` (UUID) dibuat sekali di mobile saat menyimpan event, dipakai
  ulang pada semua retry; unik untuk nilai terisi.

### GPS pendamping checkpoint — 25 Oktober 2026

QR/manual menyimpan koordinat diri ke `gk_tracking` dalam transaksi yang sama
dengan checkpoint. Jika salah satu penyimpanan gagal, keduanya dibatalkan. Replay
`id_client_event` yang sama mengembalikan hasil canonical tanpa titik GPS baru.
Hanya check-in diri dengan latitude dan longitude lengkap yang menghasilkan titik;
kehadiran anggota yang diwakili ketua tidak membuat lokasi anggota dari GPS ketua.

Field opsional tambahan: `altitude` (-99999.99..99999.99), `accuracy`
(0..9999.99 meter), dan `battery_level` (integer 0..100). `position_recorded_at`
opsional menyimpan waktu pengukuran GPS; jika kosong (klien/antrean lama),
`recorded_at` checkpoint menjadi fallback waktu titik pendamping. Waktu upload
antrean tidak menggantikan kedua waktu kejadian tersebut. Format respons tetap.
Broadcast lokasi dijadwalkan setelah commit.

Mobile mengirim metadata tersebut langsung melalui request checkpoint, termasuk
worker offline. Tidak ada lagi request GPS terpisah setelah check-in atau batch
GPS pendamping sesudah status SENT. Kegagalan jaringan/HTTP 408, 429, dan 5xx
masuk antrean checkpoint dengan event ID yang sama. Transaksi ini tidak memerlukan
migrasi Backend. Pembaruan usia GPS memakai Room 17 → 18 untuk menyimpan waktu
pengukuran terpisah; tidak memerlukan migrasi database Backend.
Backend ini harus tersedia sebelum memakai APK baru. Log lama yang sudah SENT
tidak di-backfill; endpoint GPS mandiri/batch tetap tersedia untuk caller lain.

### Timeline

Pos naik `P1..PN` (PN puncak). Itinerary = `naik:P1..naik:PN` lalu
`turun:P(N-1)..turun:P1`. Jumlah kunjungan `2N-1`.

### Status kunjungan (fitur pos dilewati)

Setiap item `visits[]` pada respons progress memiliki field tambahan:

| Status | Arti | Warna mobile |
|---|---|---|
| `completed` | Kunjungan punya catatan check-in. `completed = true` tetap dipertahankan. | Hijau |
| `skipped` | Belum check-in, tetapi ada catatan pada kunjungan yang lebih jauh. | Merah (peringatan, bukan larangan) |
| `upcoming` | Belum check-in dan belum ada catatan yang lebih jauh. | Abu-abu |

Status diturunkan saat baca dari urutan itinerary naik–turun; tidak ada kolom
database baru dan tidak ada log untuk pos yang dilewati. Setiap item juga
mengirim `is_next` (kunjungan tepat setelah posisi terjauh yang tercatat).

`next_visit_key` = kunjungan dengan `is_next = true`, yaitu kunjungan tepat
setelah posisi terjauh yang sudah tercatat — bukan pos kosong pertama. Check-in
susulan pada pos yang dilewati mengubah statusnya menjadi hijau tanpa
memundurkan tujuan. Pembatalan kunjungan terjauh menghitung ulang status dan
tujuan. Pos `skipped` tidak menambah angka `completed` pada progres.

### Pemetaan segmen (arah ternormalisasi)

- Naik `Pi → P(i+1)`: jarak `Pi.distance_to_next_m`, durasi `Pi.estimated_time_minutes`.
- Turun `Pi → P(i-1)`: jarak `P(i-1).distance_to_next_m`, durasi `Pi.estimated_descent_time_minutes`.
- Puncak → pos sebelumnya: jarak milik `P(N-1).distance_to_next_m`, durasi `PN.estimated_descent_time_minutes`.
- `estimated_descent_time_minutes` null = belum tersedia; angka nol valid (≠ null).

## 3. Kode error mesin (dikembalikan di `errors`)

| Kode | HTTP | Arti |
|---|---|---|
| `CHECKPOINT_ALREADY_RECORDED` | 409 | Tuple kunjungan sudah ada |
| `DESCENT_REQUIRES_SUMMIT` | 409 | Summit naik target belum tercatat |
| `CHECKPOINT_PHASE_CONFLICT` | 409 | Fase/waktu kejadian tidak cocok |
| `SUMMIT_HAS_DESCENT_CHECKINS` | 409 | Summit tidak boleh dibatalkan |
| `CLIENT_EVENT_CONFLICT` | 409 | UUID dipakai payload berbeda |
| `ROUTE_CONFIGURATION_INVALID` | 422 | Jalur/puncak tidak valid |

Replay `id_client_event` identik → 200 + record canonical + `idempotent=true`.

## 4. Penerapan dan rilis

QR dan manual mewajibkan `phase` (`naik` atau `turun`), `id_client_event` UUID,
dan `recorded_at` ISO-8601. QR membutuhkan `qr_code_value`; manual membutuhkan
`post_id`, `latitude`, dan `longitude`. Kirim `pendaki_id` untuk memilih anggota.
Catatan memakai `id_pendaki`, `id_post`, `phase`, dan `note`.

Backend dan APK baru harus dirilis terkoordinasi: alamat berprefix `/api/tracking/v2`
tidak lagi tersedia. Data dan antrean lama tetap mempertahankan identitas event.
Konfigurasi jalur harus memiliki tepat satu puncak aktif di urutan terakhir.
Rollback setelah mencatat fase turun memerlukan penanganan data yang hati-hati.
