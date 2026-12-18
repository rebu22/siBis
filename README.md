# siBis — Sistem Informasi Konsultasi Hukum Bisnis Berbasis AI

Aplikasi web untuk pelaku usaha di Indonesia: konsultasi hukum bisnis awal
(perpajakan, perizinan berusaha, pendirian badan usaha) dengan jawaban AI yang
menyertakan rujukan regulasi untuk pertanyaan hukum bisnis, ditambah perpustakaan kebijakan PDF,
riwayat konsultasi, langganan premium, dan kanal bantuan.

> Jawaban AI bukan pengganti advokat. Jawaban untuk pertanyaan hukum bisnis menyertakan sumber dan
> peringatan bahwa pengguna tetap perlu berkonsultasi dengan ahli hukum.

## Tumpukan

| Bagian | Teknologi |
|---|---|
| `backend/` | Laravel 13, Inertia, session auth, SQLite/MySQL |
| `frontend/` | Vue 3, Vite, Tailwind CSS, Plus Jakarta Sans |
| `ai-service/` | FastAPI legacy (tidak dipakai lagi; ekstraksi PDF & LLM kini di backend) |
| Pembayaran | Midtrans Snap (sandbox default) |
| Pengujian | PHPUnit |

## Struktur repositori

```
siBis/
├── backend/        Laravel: app, routes, database, tests, public
├── frontend/       Vue + Vite: src/Pages, src/Layouts, src/Components, src/css
├── ai-service/     FastAPI: app.py, chroma/, kb.sqlite3, run.sh
├── docs/           SRS baru, gap analysis, DFD, panduan operasional
├── start.sh        menyalakan backend
├── README.md
└── ROADMAP.md
```

## Menjalankan di komputer sendiri

Butuh PHP 8.3, Composer, Node.js 20+, dan database (SQLite lokal atau
PostgreSQL/Supabase).

### 1. Backend

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Buka <http://localhost:8000>.

### 2. Frontend

```sh
cd frontend
npm install
npm run build     # produksi
# atau: npm run dev   (hot reload, jalankan bersamaan dengan php artisan serve)
```

Hasil build masuk ke `backend/public/build`; Laravel membacanya otomatis.

### 3. Model AI

Tidak ada layanan Python yang perlu dijalankan. PDF kebijakan diekstrak di
Laravel (`smalot/pdfparser`) dan potongannya disimpan di tabel
`regulation_chunks`; chatbot mencari konteks dari tabel itu lalu memanggil
penyedia LLM kompatibel OpenAI langsung dari backend.

Isi `LLM_BASE_URL`, `LLM_MODEL`, dan `LLM_API_KEY` di `backend/.env`. Isi
`LLM_FALLBACK_MODEL` (opsional) untuk model cadangan saat penyedia utama
membalas 429/503; `LLM_FALLBACK_BASE_URL` + `LLM_FALLBACK_API_KEY` bila
cadangannya penyedia lain. Tanpa LLM yang hidup, aplikasi tetap berjalan dan
menampilkan pesan fallback `Layanan konsultasi sementara tidak tersedia.`

Alternatif satu perintah dari akar repo: `./start.sh`.

### Akun demo

Dibuat oleh `php artisan migrate --seed`. Password `password` —
**ganti sebelum dipakai di luar lokal**.

| Peran | Email | Password |
|---|---|---|
| Pengguna | `usaha@sibis.test` | `password` |

Akun admin tidak di-seed karena verifikasi 2FA mengirim OTP ke email. Daftarkan
akun dengan email asli, lalu promosikan lewat perintah `tinker` di bawah.

### Email

Pendaftaran mengirim email verifikasi. Isi `MAIL_*` di `backend/.env`; contoh
Gmail ada di `.env.example` (butuh App Password 16 karakter). Bawaan
`MAIL_MAILER=failover`: kalau SMTP gagal, pesan jatuh ke
`backend/storage/logs/laravel.log` dan pendaftaran tetap berhasil.

## Alur pengguna

1. **Beranda** `/` — profil perusahaan (visi, misi, layanan, kontak) dan
   kebijakan terbaru.
2. **Kebijakan** `/kebijakan` — daftar regulasi PDF, cari lewat `q`, saring
   kategori; detail di `/kebijakan/{slug}`.
3. **Daftar & verifikasi** `/register` → tautan verifikasi email.
4. **Masuk** `/login`, lupa password `/forgot-password`.
5. **Konsultasi** `/konsultasi` — bisa dicoba tanpa akun. Tamu dikenali dari
   cookie 30 hari: kuota 5 pertanyaan/hari, riwayat tersimpan di browser itu.
   Pengguna login memakai kuota akun; jawaban menyertakan sumber dan kuota
   tidak dipotong bila layanan AI mati.
6. **Riwayat** `/riwayat` — buka, hapus satu, atau hapus semua percakapan
   milik akun/cookie sendiri. Setiap jawaban bisa dinilai (1–5) atau
   dilaporkan tidak akurat.
7. **Premium** `/premium` — 100 pertanyaan/hari selama 30 hari. Halaman paket
   terbuka untuk tamu; pembelian tetap butuh akun agar masa aktif tersimpan.
   Bayar lewat Midtrans (QRIS/VA/e-wallet), aktif otomatis setelah lunas.
8. **Bantuan** — `/lapor-bug` dan `/hubungi-admin` terbuka tanpa akun. Tamu
   mengisi nama+email agar admin bisa membalas lewat email.
9. **Profil** `/profile` — ubah data, ganti password, atau hapus akun beserta
   seluruh datanya.

## Alur admin

1. Login dengan akun berperan `admin`, lalu buka `/admin`.
2. Verifikasi OTP: kode 6 digit berlaku 5 menit, maksimal 5 percobaan; sesi
   admin berlaku 30 menit sebelum diminta lagi.
3. Menu admin:
   - `/admin/pengguna` — paket, kuota hari ini, status verifikasi.
   - `/admin/kebijakan` — unggah/ubah/hapus PDF, indeks ulang ke basis
     pengetahuan chatbot.
   - `/admin/profil` — edit visi, misi, layanan, dan kontak publik.
   - `/admin/laporan` — tindak lanjut laporan jawaban AI.
   - `/admin/laporan-bug` — laporan bug + screenshot.
   - `/admin/pesan` — kotak masuk pesan pengguna.
   - `/admin/pembayaran` — transaksi Midtrans & pendapatan lunas.
   - `/admin/audit` — jejak perubahan konten (metadata saja).

Menjadikan akun lain admin:

```sh
cd backend
php artisan tinker --execute='\App\Models\User::where("email","alamat@contoh.com")->first()->forceFill(["role"=>"admin"])->save();'
```

## Midtrans

```env
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxx
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_PREMIUM_PRICE=49000
MIDTRANS_PREMIUM_DAYS=30
```

Tanpa `MIDTRANS_SERVER_KEY`, tombol bayar otomatis nonaktif dan tidak ada
transaksi yang dibuat. Webhook pembayaran dilayani di
`POST /midtrans/notification` dan diverifikasi lewat signature SHA-512.

## Operasional

Panduan lengkap: [`docs/OPERASIONAL.md`](docs/OPERASIONAL.md).

```sh
cd backend
php artisan sibis:backup        # snapshot DB + prune retensi 30 hari
php artisan sibis:health        # cek DB dan penyedia LLM
php artisan sibis:purge-guests  # hapus percakapan tamu > 30 hari
```

Scheduler (cron server):

```cron
* * * * * cd /path/ke/siBis/backend && php artisan schedule:run >> /dev/null 2>&1
```

Backup harian 02:30, health check tiap 5 menit, pembersihan data tamu 03:00.
Metrik LLM ditulis ke `backend/storage/logs/metrics-*.log` (tanpa isi
pertanyaan).

## Pengujian

```sh
cd backend
php artisan test
```

Test mencakup auth, kuota tamu/akun, isolasi riwayat per cookie, IDOR,
injeksi pencarian, CMS, ekstraksi PDF, retrieval `regulation_chunks`, premium,
webhook pembayaran, bug/pesan, audit log, backup, retensi tamu, PII, dan
health check.

## Dokumentasi

| Berkas | Isi |
|---|---|
| `docs/SRS_siBis.md` | SRS baru sesuai implementasi final |
| `docs/GAP_ANALYSIS.md` | Riwayat audit SRS lama vs kode, checklist RF/UC/NFR |
| `docs/DFD.md` | DFD Level 0–2 (Mermaid) |
| `docs/OPERASIONAL.md` | Backup, metrik, health check, PII |
| `SRS_11241029.pdf` | SRS lama (arsip) |
