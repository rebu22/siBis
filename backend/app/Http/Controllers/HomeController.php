<?php

namespace App\Http\Controllers;

use App\Models\Regulation;
use Inertia\Inertia;
use Inertia\Response;

// pengatur tampilan halaman beranda depan aplikasi yang bebas diakses pengunjung umum //
class HomeController extends Controller
{
    // fungsi index(): gunanya buat nampilin halaman depan berisi 3 dokumen kebijakan terbaru sama info harga paket premium Midtrans //
    public function index(): Response
    {
        return Inertia::render('Home', [
            'regulations' => Regulation::query()->published()->latest('published_at')->take(3)->get(),
            'premium' => [
                'price' => (int) config('services.midtrans.premium_price'),
                'days' => (int) config('services.midtrans.premium_days'),
            ],
        ]);
    }
}
