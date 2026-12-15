<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user = request()->user();

        return view('admin.dashboard', [
            'user' => $user,
            'roleLabel' => $user->getRoleNames()->first() ?? 'Pengguna',
        ]);
    }
}
