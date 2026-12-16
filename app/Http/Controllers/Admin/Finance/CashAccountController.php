<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\CashAccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finance\StoreCashAccountRequest;
use App\Http\Requests\Admin\Finance\UpdateCashAccountRequest;
use App\Models\CashAccount;
use App\Services\CashAccountService;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CashAccountController extends Controller
{
    public function __construct(
        private CashAccountService $accounts,
        private FinanceService $finance,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', CashAccount::class);

        $user = $request->user();
        $accounts = CashAccount::query()->orderByDesc('is_active')->orderBy('name')->get();

        $rows = $accounts->map(fn (CashAccount $account): array => [
            'account' => $account,
            'balance' => $this->finance->accountBalance($account),
            'display_number' => $this->accounts->displayNumber($account, $user),
        ]);

        return view('admin.finance.accounts.index', [
            'rows' => $rows,
            'total' => $accounts->where('is_active', true)->sum(fn (CashAccount $account): int => $this->finance->accountBalance($account)),
            'isOwner' => $user->hasRole('owner'),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', CashAccount::class);

        return view('admin.finance.accounts.form', [
            'account' => new CashAccount(['is_active' => true, 'opening_balance' => 0]),
            'types' => CashAccountType::cases(),
            'isOwner' => request()->user()?->hasRole('owner') ?? false,
            'mode' => 'create',
            'formAction' => route('admin.finance.accounts.store'),
            'method' => 'POST',
        ]);
    }

    public function store(StoreCashAccountRequest $request): RedirectResponse
    {
        Gate::authorize('create', CashAccount::class);

        $data = $request->validated();
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $account = $this->accounts->create($data);

        return redirect()->route('admin.finance.accounts.index')
            ->with('success', "Akun kas {$account->name} berhasil dibuat.");
    }

    public function edit(CashAccount $cashAccount): View
    {
        Gate::authorize('update', $cashAccount);

        return view('admin.finance.accounts.form', [
            'account' => $cashAccount,
            'types' => CashAccountType::cases(),
            'isOwner' => request()->user()?->hasRole('owner') ?? false,
            'balance' => $this->finance->accountBalance($cashAccount),
            'mode' => 'edit',
            'formAction' => route('admin.finance.accounts.update', $cashAccount),
            'method' => 'PUT',
        ]);
    }

    public function update(UpdateCashAccountRequest $request, CashAccount $cashAccount): RedirectResponse
    {
        Gate::authorize('update', $cashAccount);

        $data = $request->validated();
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $account = $this->accounts->update($cashAccount, $data, $request->user());

        return redirect()->route('admin.finance.accounts.index')
            ->with('success', "Akun kas {$account->name} berhasil diperbarui.");
    }

    public function destroy(CashAccount $cashAccount): RedirectResponse
    {
        Gate::authorize('delete', $cashAccount);

        $name = $cashAccount->name;
        $this->accounts->delete($cashAccount);

        return redirect()->route('admin.finance.accounts.index')
            ->with('success', "Akun kas {$name} berhasil dihapus.");
    }
}
