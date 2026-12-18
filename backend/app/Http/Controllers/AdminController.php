<?php

// ============================================================
// File   : backend/app/Http/Controllers/AdminController.php
// Peran  : Mengatur seluruh halaman admin: dasbor, OTP, pengguna, konten, laporan, pesan, pembayaran, dan audit.
// Alur   : Area admin; termasuk monitoring pembayaran Midtrans dan kuota admin.
// ============================================================

namespace App\Http\Controllers;

use App\Models\AnswerReport;
use App\Models\AuditLog;
use App\Models\BugReport;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\CompanyProfile;
use App\Models\ContactMessage;
use App\Models\OtpCode;
use App\Models\Regulation;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EmailOtp;
use App\Services\RegulationIndexer;
use Aws\S3\S3Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

// ngatur semua halaman admin: dasbor, OTP, pantau user, kelola regulasi, laporan, pesan, bayar, & log audit //
class AdminController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $admin = $request->user();

        return Inertia::render('Admin/Dashboard', [
            'account' => [
                'role' => $admin->role,
                'plan' => $admin->effectivePlan(),
                'quota_remaining' => $admin->quotaRemaining(),
                'quota_limit' => $admin->dailyQuota(),
                'premium_until' => $admin->isAdmin() ? null : $admin->premium_until?->toDateTimeString(),
            ],
            'stats' => [
                'users' => User::query()->count(),
                'chats' => ChatSession::query()->count(),
                'messages' => ChatMessage::query()->count(),
                'reports_open' => AnswerReport::query()->where('status', 'baru')->count(),
                'regulations' => Regulation::query()->count(),
                'bugs_open' => BugReport::query()->where('status', 'baru')->count(),
                'messages_unread' => ContactMessage::query()->whereNull('read_at')->count(),
                'premium_users' => $this->premiumUsersQuery()->count(),
                'transactions_pending' => Transaction::query()->where('status', 'pending')->count(),
            ],
            'reports' => AnswerReport::query()->with('message:id,body')->latest('id')->take(10)->get(),
        ]);
    }

    private function premiumUsersQuery()
    {
        return User::query()->where(
            fn ($query) => $query
                ->where('role', 'admin')
                ->orWhere(fn ($premium) => $premium
                    ->where('plan', 'premium')
                    ->where(fn ($active) => $active->whereNull('premium_until')->orWhere('premium_until', '>', now())))
        );
    }

    public function showTwoFactor(Request $request): Response
    {
        return Inertia::render('Admin/TwoFactor', [
            'verified_at' => $request->user()->two_factor_at?->toDateTimeString(),
            'masked_email' => $this->mask((string) $request->user()->email),
        ]);
    }

    // kirim kode OTP sekali pake & langsung hangusin kode lama //
    public function sendOtp(Request $request, EmailOtp $otpService): RedirectResponse
    {
        $otpService->send($request->user(), OtpCode::PURPOSE_ADMIN);

        return back()->with('success', 'Kode verifikasi dikirim ke email admin.');
    }

    // cek kode OTP, maksimal 5x salah per kode //
    public function verifyOtp(Request $request, EmailOtp $otpService): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);

        $user = $request->user();

        $error = $otpService->verify(
            $user,
            OtpCode::PURPOSE_ADMIN,
            $request->string('code')->toString(),
        );

        if ($error !== null) {
            return back()->with('error', $error);
        }

        $user->forceFill(['two_factor_at' => now()])->save();

        return redirect()->route('admin.dashboard')->with('success', 'Verifikasi dua faktor berhasil.');
    }

    // pantau daftar user, paket aktif, pemakaian kuota hari ini, & total chat //
    public function users(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        // cari nama/email user tanpa bedain huruf besar kecil biar cocok di PostgreSQL //
        $users = User::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->whereLike('name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('email', "%{$search}%", caseSensitive: false)
            ))
            ->withCount('chatSessions')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'plan' => $user->effectivePlan(),
                'verified' => $user->email_verified_at?->toDateString(),
                'quota_used' => $user->quota_date?->isToday() ? $user->quota_used : 0,
                'quota_limit' => $user->dailyQuota(),
                'sessions' => $user->chat_sessions_count,
                'joined' => $user->created_at?->toDateString(),
            ]);

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'search' => $search,
            'summary' => [
                'total' => User::query()->count(),
                'verified' => User::query()->whereNotNull('email_verified_at')->count(),
                'premium' => $this->premiumUsersQuery()->count(),
                'asked_today' => (int) User::query()->whereDate('quota_date', now()->toDateString())->sum('quota_used'),
            ],
        ]);
    }

    // halaman edit profil perusahaan langsung dari panel admin //
    public function editProfile(): Response
    {
        return Inertia::render('Admin/Profile', [
            'profile' => CompanyProfile::current(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'vision' => ['nullable', 'string', 'max:1000'],
            'mission' => ['nullable', 'string', 'max:2000'],
            'services' => ['nullable', 'string', 'max:2000'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $profile = CompanyProfile::current() ?? new CompanyProfile;
        $profile->fill($data)->save();

        AuditLog::record('company_profile.update', $profile, ['fields' => array_keys($data)]);

        return back()->with('success', 'Profil perusahaan diperbarui dan langsung tampil di halaman publik.');
    }

    // tinjau laporan jawaban AI dari user & ubah status penanganannya //
    public function reports(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $status = in_array($status, AnswerReport::STATUSES, true) ? $status : '';

        $reports = AnswerReport::query()
            ->with(['message:id,chat_session_id,body', 'user:id,name,email'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AnswerReport $report) => [
                'id' => $report->id,
                'reason' => $report->reason,
                'note' => $report->note,
                'status' => $report->status,
                'created_at' => $report->created_at?->toDateTimeString(),
                'message' => $report->message?->body,
                'reporter' => $report->user ? [
                    'name' => $report->user->name,
                    'email' => $report->user->email,
                ] : ($report->guest_token ? ['name' => 'Tamu', 'email' => null] : null),
            ]);

        $summary = [];

        foreach (AnswerReport::STATUSES as $value) {
            $summary[$value] = AnswerReport::query()->where('status', $value)->count();
        }

        return Inertia::render('Admin/Reports', [
            'reports' => $reports,
            'filters' => ['status' => $status],
            'statuses' => AnswerReport::STATUSES,
            'summary' => $summary,
        ]);
    }

    public function updateReport(Request $request, AnswerReport $report): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', AnswerReport::STATUSES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $report->update($data);

        AuditLog::record('answer_report.update', $report, ['status' => $data['status']]);

        return back()->with('success', 'Laporan jawaban diperbarui.');
    }

    // tampilkan riwayat perubahan admin tanpa data sensitif //
    public function audit(Request $request): Response
    {
        $action = trim((string) $request->query('action', ''));

        // filter nama aksi tanpa bedain huruf besar kecil di PostgreSQL //
        $logs = AuditLog::query()
            ->with('actor:id,name')
            ->when($action !== '', fn ($query) => $query->whereLike('action', "%{$action}%", caseSensitive: false))
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->actor?->name,
                'subject' => $log->subject_type
                    ? class_basename($log->subject_type).' #'.$log->subject_id
                    : null,
                'meta' => $log->meta,
                'created_at' => $log->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/Audit', [
            'logs' => $logs,
            'filters' => ['action' => $action],
        ]);
    }

    // daftar laporan bug dari user, bisa difilter status & dikasih catatan admin //
    public function bugReports(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $status = in_array($status, BugReport::STATUSES, true) ? $status : '';

        $reports = BugReport::query()
            ->with('user:id,name')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (BugReport $report) => [
                'id' => $report->id,
                'name' => $report->name ?? $report->user?->name,
                'email' => $report->email,
                'description' => $report->description,
                'screenshot_url' => $report->screenshotUrl(),
                'status' => $report->status,
                'admin_note' => $report->admin_note,
                'created_at' => $report->created_at?->toDateTimeString(),
            ]);

        $summary = [];

        foreach (BugReport::STATUSES as $value) {
            $summary[$value] = BugReport::query()->where('status', $value)->count();
        }

        return Inertia::render('Admin/BugReports', [
            'reports' => $reports,
            'filters' => ['status' => $status],
            'statuses' => BugReport::STATUSES,
            'summary' => $summary,
        ]);
    }

    public function updateBugReport(Request $request, BugReport $bugReport): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', BugReport::STATUSES)],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $bugReport->update($data);

        AuditLog::record('bug_report.update', $bugReport, ['status' => $data['status']]);

        return back()->with('success', 'Laporan bug diperbarui.');
    }

    // kotak masuk pesan kontak dari user, bisa ditandain udah dibaca atau belum //
    public function messages(Request $request): Response
    {
        $filter = (string) $request->query('filter', '');
        $filter = in_array($filter, ['unread', 'read'], true) ? $filter : '';

        $messages = ContactMessage::query()
            ->with('user:id,name,email')
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($filter === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ContactMessage $message) => [
                'id' => $message->id,
                'subject' => $message->subject,
                'body' => $message->body,
                'read_at' => $message->read_at?->toDateTimeString(),
                'created_at' => $message->created_at?->toDateTimeString(),
                'sender' => $message->user ? [
                    'name' => $message->user->name,
                    'email' => $message->user->email,
                ] : ($message->email ? ['name' => $message->name, 'email' => $message->email] : null),
            ]);

        return Inertia::render('Admin/Messages', [
            'messages' => $messages,
            'filters' => ['filter' => $filter],
            'summary' => [
                'unread' => ContactMessage::query()->whereNull('read_at')->count(),
                'total' => ContactMessage::query()->count(),
            ],
        ]);
    }

    public function updateMessage(Request $request, ContactMessage $message): RedirectResponse
    {
        $data = $request->validate(['read' => ['required', 'boolean']]);

        $message->update([
            'read_at' => $data['read'] ? ($message->read_at ?? now()) : null,
        ]);

        return back()->with(
            'success',
            $data['read'] ? 'Pesan ditandai sudah dibaca.' : 'Pesan ditandai belum dibaca.',
        );
    }

    // pantau transaksi langganan premium & ringkasan pemasukan //
    public function transactions(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $status = in_array($status, Transaction::STATUSES, true) ? $status : '';

        $transactions = Transaction::query()
            ->with('user:id,name,email')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'order_id' => $transaction->order_id,
                'amount' => $transaction->amount,
                'days' => $transaction->days,
                'status' => $transaction->status,
                'payment_type' => $transaction->payment_type,
                'paid_at' => $transaction->paid_at?->toDateTimeString(),
                'created_at' => $transaction->created_at?->toDateTimeString(),
                'buyer' => $transaction->user ? [
                    'name' => $transaction->user->name,
                    'email' => $transaction->user->email,
                ] : null,
            ]);

        return Inertia::render('Admin/Transactions', [
            'transactions' => $transactions,
            'filters' => ['status' => $status],
            'statuses' => Transaction::STATUSES,
            'summary' => [
                'paid' => Transaction::query()->whereNotNull('paid_at')->count(),
                'revenue' => (int) Transaction::query()->whereNotNull('paid_at')->sum('amount'),
                'pending' => Transaction::query()->where('status', 'pending')->count(),
            ],
        ]);
    }

    // daftar dokumen regulasi di CMS lengkap sama pencarian & halaman //
    public function regulations(Request $request): Response
    {
        $filters = $request->only('q');

        $regulations = Regulation::query()
            ->search($filters['q'] ?? null)
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Regulation $regulation) => [
                'id' => $regulation->id,
                'title' => $regulation->title,
                'slug' => $regulation->slug,
                'category' => $regulation->category,
                'excerpt' => $regulation->excerpt,
                'status' => $regulation->status,
                'size_kb' => (int) round($regulation->file_size / 1024),
                'indexed' => $regulation->rag_doc_id !== null,
                'published_at' => $regulation->published_at?->toDateString(),
            ]);

        return Inertia::render('Admin/Regulations', ['regulations' => $regulations, 'filters' => $filters]);
    }

    // simpen PDF ke storage publik sekalian kirim ke RAG biar bisa dikutip chatbot //
    public function storeRegulation(Request $request, RegulationIndexer $indexer): RedirectResponse
    {
        $data = $this->validatedRegulation($request);

        $regulation = Regulation::create($data + [
            'user_id' => $request->user()->id,
            'published_at' => $data['status'] === 'published' ? now() : null,
        ]);

        AuditLog::record('regulation.create', $regulation, ['status' => $regulation->status]);

        $sebab = $this->storePdf($regulation, $request, $indexer);

        return $sebab === null
            ? back()->with('success', 'Kebijakan tersimpan dan PDF masuk basis pengetahuan.')
            : back()->with('error', 'Kebijakan tersimpan, tetapi PDF belum masuk basis pengetahuan: '.$sebab.' Pakai tombol "Indeks ulang" untuk mencoba lagi.');
    }

    public function updateRegulation(Request $request, Regulation $regulation, RegulationIndexer $indexer): RedirectResponse
    {
        $data = $this->validatedRegulation($request, $regulation);

        if ($data['status'] === 'published' && $regulation->published_at === null) {
            $data['published_at'] = now();
        }

        $regulation->update($data);

        AuditLog::record('regulation.update', $regulation, ['status' => $regulation->status]);

        // pake terus indeks lama kecuali kalo admin upload PDF baru //
        if (! $request->hasFile('file') && ! $request->filled('uploaded_path')) {
            return back()->with('success', 'Perubahan kebijakan tersimpan.');
        }

        $sebab = $this->storePdf($regulation, $request, $indexer);

        return $sebab === null
            ? back()->with('success', 'Perubahan tersimpan dan PDF baru sudah diindeks.')
            : back()->with('error', 'Perubahan tersimpan, tetapi PDF baru belum masuk basis pengetahuan: '.$sebab);
    }

    // kirim ulang PDF ke RAG kalo pas upload awal tadi layanan AI lagi mati //
    public function reindexRegulation(Regulation $regulation, RegulationIndexer $indexer): RedirectResponse
    {
        if (! $regulation->file_path) {
            return back()->with('error', 'Kebijakan ini belum punya PDF.');
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($regulation->file_path)) {
            return back()->with('error', 'Berkas PDF-nya tidak ada di penyimpanan. Unggah ulang lewat tombol Ubah.');
        }

        // ambil isi berkas dari disk (lokal atau Supabase Storage), lalu ekstrak ulang //
        $sebab = $this->index($regulation, (string) $disk->get($regulation->file_path), $indexer);

        if ($sebab === null) {
            AuditLog::record('regulation.reindex', $regulation);

            return back()->with('success', 'PDF diindeks ulang dan siap dikutip chatbot.');
        }

        return back()->with('error', 'Indeks ulang gagal: '.$sebab);
    }

    // hapus data regulasi, file PDF di storage, sekalian potongannya di RAG //
    public function destroyRegulation(Regulation $regulation, RegulationIndexer $indexer): RedirectResponse
    {
        AuditLog::record('regulation.delete', $regulation, ['title' => $regulation->title]);

        if ($regulation->rag_doc_id) {
            $indexer->delete($regulation->rag_doc_id);
        }

        if ($regulation->file_path) {
            Storage::disk('public')->delete($regulation->file_path);
        }

        $regulation->delete();

        return back()->with('success', 'Kebijakan dihapus.');
    }

    // bikin presigned URL supaya browser upload PDF langsung ke Supabase Storage (batas body Vercel 4,5 MB) //
    public function uploadUrl(Request $request): JsonResponse
    {
        $request->validate([
            'filename' => ['required', 'string', 'max:255'],
        ]);

        $config = config('filesystems.disks.public');

        if (($config['driver'] ?? '') !== 's3') {
            return response()->json(['fallback' => true]);
        }

        $client = new S3Client([
            'version' => 'latest',
            'region' => $config['region'],
            'endpoint' => $config['endpoint'],
            'use_path_style_endpoint' => (bool) ($config['use_path_style_endpoint'] ?? false),
            'credentials' => ['key' => $config['key'], 'secret' => $config['secret']],
        ]);

        try {
            $client->headBucket(['Bucket' => $config['bucket']]);
        } catch (\Throwable $e) {
            Log::warning('Bucket PDF tidak bisa diakses', ['bucket' => $config['bucket'], 'reason' => $e->getMessage()]);

            return response()->json([
                'message' => 'Bucket "'.$config['bucket'].'" belum bisa diakses. Pastikan bucket sudah dibuat di Supabase Storage, berstatus Public, dan kredensial S3 benar. Detail: '.$e->getMessage(),
            ], 422);
        }

        $path = 'kebijakan/'.Str::uuid().'.pdf';
        $command = $client->getCommand('PutObject', [
            'Bucket' => $config['bucket'],
            'Key' => $path,
            'ContentType' => 'application/pdf',
        ]);

        $url = (string) $client->createPresignedRequest($command, '+15 minutes')->getUri();

        return response()->json([
            'path' => $path,
            'url' => $url,
            'headers' => ['Content-Type' => 'application/pdf'],
        ]);
    }

    // simpen file PDF ke disk publik (langsung dari browser lewat presigned URL atau multipart biasa) //
    private function storePdf(Regulation $regulation, Request $request, RegulationIndexer $indexer): ?string
    {
        $file = $request->file('file');
        $uploaded = (string) $request->input('uploaded_path', '');

        if ($file === null && $uploaded === '') {
            return null;
        }

        $disk = Storage::disk('public');

        if ($file !== null) {
            if ($regulation->file_path) {
                $disk->delete($regulation->file_path);
            }

            $path = $file->storeAs('kebijakan', $regulation->slug.'.pdf', 'public');

            if ($path === false) {
                return 'Gagal menyimpan berkas PDF ke penyimpanan.';
            }

            $regulation->update(['file_path' => $path, 'file_size' => (int) $file->getSize()]);
            $content = (string) file_get_contents($file->getRealPath());
        } else {
            if (! $disk->exists($uploaded)) {
                return 'Berkas PDF belum terunggah ke penyimpanan.';
            }

            if ($regulation->file_path && $regulation->file_path !== $uploaded) {
                $disk->delete($regulation->file_path);
            }

            $regulation->update(['file_path' => $uploaded, 'file_size' => (int) ($disk->size($uploaded) ?? 0)]);
            $content = (string) $disk->get($uploaded);
        }

        return $this->index($regulation, $content, $indexer);
    }

    // balikin null kalo sukses diekstrak ke regulation_chunks, atau teks pesan errornya kalo gagal //
    private function index(Regulation $regulation, string $pdfContent, RegulationIndexer $indexer): ?string
    {
        try {
            $indexer->index(
                $regulation,
                $pdfContent,
                route('regulations.show', $regulation->slug),
            );
        } catch (\RuntimeException $e) {
            $regulation->update(['rag_doc_id' => null]);

            return $e->getMessage();
        }

        return null;
    }

    // bikin slug unik otomatis ("judul-sama", "judul-sama-2", dst) kalo dikosongin atau kembar //
    private function validatedRegulation(Request $request, ?Regulation $regulation = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:160', 'alpha_dash'],
            'category' => ['nullable', 'string', 'max:60'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'file' => [($regulation?->file_path !== null || $request->filled('uploaded_path')) ? 'nullable' : 'required', 'file', 'mimes:pdf', 'max:20480'],
            'uploaded_path' => ['nullable', 'string', 'regex:#^kebijakan/[A-Za-z0-9_-]+\.pdf$#'],
            'status' => ['required', 'in:draft,published'],
        ]);

        unset($data['file'], $data['uploaded_path']);

        // samain format huruf kategori biar "perizinan" & "Perizinan" ga kepecah jadi dua filter //
        if (array_key_exists('category', $data)) {
            $data['category'] = filled($data['category'])
                ? Str::ucfirst(Str::lower(trim($data['category'])))
                : null;
        }

        $base = ($data['slug'] ?? null) ?: Str::slug($data['title']);
        $base = $base !== '' ? $base : 'kebijakan';
        $slug = $base;
        $suffix = 2;

        while (Regulation::query()
            ->when($regulation !== null, fn ($query) => $query->whereKeyNot($regulation->id))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        $data['slug'] = $slug;

        return $data;
    }

    // sensor tampilan email jadi kayak ab***@domain.com biar alamat aslinya ga kebuka penuh di layar //
    private function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::of($name)->substr(0, 2).'***@'.$domain;
    }
}
