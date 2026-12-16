<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finance\FinanceSettingsRequest;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceSettingController extends Controller
{
    public function edit(Request $request): View
    {
        $this->authorizeOwner($request);

        $lockedUntil = Setting::get('finance.locked_until');

        return view('admin.finance.settings', [
            'lockedUntil' => ($lockedUntil !== null && $lockedUntil !== '') ? (string) $lockedUntil : '',
            'allowNegativeBalance' => (bool) Setting::get('finance.allow_negative_balance', false),
            'requireProofExpense' => (bool) Setting::get('finance.require_proof_expense', false),
        ]);
    }

    public function update(FinanceSettingsRequest $request): RedirectResponse
    {
        $this->authorizeOwner($request);
        $data = $request->validated();

        $locked = $data['locked_until'] ?? null;
        Setting::set('finance.locked_until', $locked !== null && $locked !== '' ? CarbonImmutable::parse($locked)->toDateString() : null);
        Setting::set('finance.allow_negative_balance', (bool) ($data['allow_negative_balance'] ?? false));
        Setting::set('finance.require_proof_expense', (bool) ($data['require_proof_expense'] ?? false));

        return redirect()->route('admin.finance.settings.edit')
            ->with('success', 'Pengaturan keuangan berhasil disimpan.');
    }

    private function authorizeOwner(Request $request): void
    {
        $user = $request->user();

        abort_unless($user && $user->can('settings.manage') && $user->hasRole('owner'), 403, 'Hanya owner yang dapat mengelola pengaturan keuangan.');
    }
}
