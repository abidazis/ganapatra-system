<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function home(): View
    {
        return view('landing.home', [
            'companyName' => Setting::get('company.name', 'Ganapatra'),
            'whatsapp' => Setting::get('company.whatsapp', '6281234567890'),
            'address' => Setting::get('company.address', 'Jl. Contoh No. 1, Yogyakarta'),
            'email' => Setting::get('company.email', 'halo@ganapatra.id'),
        ]);
    }
}
