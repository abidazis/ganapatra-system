<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finance\StoreTransactionRequest;
use App\Http\Requests\Admin\Finance\TransactionAttachmentRequest;
use App\Http\Requests\Admin\Finance\TransactionIndexRequest;
use App\Http\Requests\Admin\Finance\UpdateTransactionRequest;
use App\Http\Requests\Admin\Finance\VoidTransactionRequest;
use App\Models\CashAccount;
use App\Models\DepositMovement;
use App\Models\FinanceCategory;
use App\Models\Payment;
use App\Models\RentalRefund;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Services\TransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(private TransactionService $service) {}

    public function index(TransactionIndexRequest $request): View
    {
        Gate::authorize('viewAny', Transaction::class);

        $filters = $request->validated();
        $term = trim((string) ($filters['q'] ?? ''));

        $query = Transaction::query()
            ->with(['financeCategory:id,name', 'cashAccount:id,name', 'transferAccount:id,name'])
            ->withCount('attachments')
            ->when($term !== '', fn ($builder) => $builder->where(function ($inner) use ($term): void {
                $inner->where('code', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            }))
            ->when($filters['date_from'] ?? null, fn ($builder, string $date) => $builder->whereDate('date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($builder, string $date) => $builder->whereDate('date', '<=', $date))
            ->when($filters['account_id'] ?? null, fn ($builder, $accountId) => $builder->where(function ($inner) use ($accountId): void {
                $inner->where('cash_account_id', (int) $accountId)
                    ->orWhere('transfer_account_id', (int) $accountId);
            }))
            ->when($filters['category_id'] ?? null, fn ($builder, $categoryId) => $builder->where('finance_category_id', (int) $categoryId))
            ->when($filters['type'] ?? null, fn ($builder, string $type) => $builder->where('type', $type))
            ->when($filters['source'] ?? null, fn ($builder, string $source) => $builder->where('is_system', $source === 'system'));

        $totals = [
            'income' => (int) (clone $query)->whereNull('voided_at')->where('type', TransactionType::Income->value)->sum('amount'),
            'expense' => (int) (clone $query)->whereNull('voided_at')->where('type', TransactionType::Expense->value)->sum('amount'),
        ];
        $totals['net'] = $totals['income'] - $totals['expense'];

        $transactions = $query
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.finance.transactions.index', [
            'transactions' => $transactions,
            'totals' => $totals,
            'filters' => [
                'q' => $term,
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'account_id' => (string) ($filters['account_id'] ?? ''),
                'category_id' => (string) ($filters['category_id'] ?? ''),
                'type' => $filters['type'] ?? '',
                'source' => $filters['source'] ?? '',
            ],
            'accounts' => CashAccount::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'categories' => FinanceCategory::query()->orderBy('type')->orderBy('name')->get(['id', 'name', 'type']),
            'types' => TransactionType::cases(),
            'canManage' => $request->user()->can('transaction.manage'),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Transaction::class);

        return view('admin.finance.transactions.form', [
            'transaction' => new Transaction([
                'date' => now()->toDateString(),
                'type' => 'expense',
            ]),
            'accounts' => $this->activeAccounts(),
            'categories' => $this->manualCategories(),
            'types' => TransactionType::cases(),
            'mode' => 'create',
            'formAction' => route('admin.finance.transactions.store'),
            'method' => 'POST',
        ]);
    }

    public function store(StoreTransactionRequest $request): RedirectResponse
    {
        Gate::authorize('create', Transaction::class);

        $transaction = $this->service->createManual($request->validated(), (int) $request->user()->id);

        return redirect()->route('admin.finance.transactions.show', $transaction)
            ->with('success', "Transaksi {$transaction->code} berhasil dicatat.");
    }

    public function show(Transaction $transaction): View
    {
        Gate::authorize('view', $transaction);

        $transaction->load([
            'financeCategory',
            'cashAccount',
            'transferAccount',
            'attachments',
            'creator:id,name',
            'voidedBy:id,name',
        ]);

        $user = request()->user();

        return view('admin.finance.transactions.show', [
            'transaction' => $transaction,
            'reference' => $this->referenceInfo($transaction),
            'canManage' => ($user?->can('transaction.manage') ?? false) && ! $transaction->is_system && ! $transaction->isVoided(),
            'canManageAttachments' => ($user?->can('transaction.manage') ?? false) && ! $transaction->is_system && ! $transaction->isVoided(),
            'requireProofExpense' => (bool) Setting::get('finance.require_proof_expense', false),
        ]);
    }

    public function edit(Transaction $transaction): View|RedirectResponse
    {
        Gate::authorize('update', $transaction);

        if ($transaction->isVoided()) {
            return redirect()->route('admin.finance.transactions.show', $transaction)
                ->with('error', 'Transaksi yang sudah di-void tidak dapat diubah.');
        }

        return view('admin.finance.transactions.form', [
            'transaction' => $transaction,
            'accounts' => $this->activeAccounts(),
            'categories' => $this->manualCategories(),
            'types' => TransactionType::cases(),
            'mode' => 'edit',
            'formAction' => route('admin.finance.transactions.update', $transaction),
            'method' => 'PUT',
        ]);
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('update', $transaction);

        $transaction = $this->service->updateManual($transaction, $request->validated(), (int) $request->user()->id);

        return redirect()->route('admin.finance.transactions.show', $transaction)
            ->with('success', "Transaksi {$transaction->code} berhasil diperbarui.");
    }

    public function void(VoidTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('void', $transaction);

        $this->service->voidManual($transaction, (string) $request->validated('void_reason'), (int) $request->user()->id);

        return redirect()->route('admin.finance.transactions.show', $transaction)
            ->with('success', "Transaksi {$transaction->code} telah di-void.");
    }

    public function storeAttachments(TransactionAttachmentRequest $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('manageAttachments', $transaction);

        $this->service->addAttachments($transaction, $request->file('attachments', []), (int) $request->user()->id);

        return redirect()->route('admin.finance.transactions.show', $transaction)
            ->with('success', 'Lampiran bukti berhasil ditambahkan.');
    }

    public function destroyAttachment(Transaction $transaction, TransactionAttachment $attachment): RedirectResponse
    {
        Gate::authorize('manageAttachments', $transaction);

        $this->service->deleteAttachment($transaction, $attachment, (int) request()->user()->id);

        return redirect()->route('admin.finance.transactions.show', $transaction)
            ->with('success', 'Lampiran bukti berhasil dihapus.');
    }

    private function activeAccounts()
    {
        return CashAccount::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']);
    }

    private function manualCategories()
    {
        return FinanceCategory::query()
            ->where('allow_manual', true)
            ->where('is_active', true)
            ->orderBy('type')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'affects_profit']);
    }

    /**
     * @return array{label: string, url: ?string}
     */
    private function referenceInfo(Transaction $transaction): array
    {
        if (! $transaction->reference_type || ! $transaction->reference_id) {
            return ['label' => '-', 'url' => null];
        }

        $reference = $transaction->reference;

        if ($reference instanceof Payment) {
            $payment = Payment::query()->with(['receipt', 'invoice.rental'])->find($transaction->reference_id);
            $rental = $payment?->invoice?->rental;
            $label = 'Pembayaran'.($payment?->receipt ? ' '.$payment->receipt->number : '').($rental ? ' · '.$rental->code : '');

            return ['label' => $label, 'url' => $rental ? route('admin.rentals.show', $rental) : null];
        }

        if ($reference instanceof DepositMovement) {
            $movement = DepositMovement::query()->with('rental')->find($transaction->reference_id);
            $rental = $movement?->rental;

            return [
                'label' => 'Mutasi deposit'.($rental ? ' · '.$rental->code : ''),
                'url' => $rental ? route('admin.rentals.show', $rental) : null,
            ];
        }

        if ($reference instanceof RentalRefund) {
            $refund = RentalRefund::query()->with('rental')->find($transaction->reference_id);
            $rental = $refund?->rental;

            return [
                'label' => 'Pengembalian dana sewa'.($rental ? ' · '.$rental->code : ''),
                'url' => $rental ? route('admin.rentals.show', $rental) : null,
            ];
        }

        return ['label' => class_basename((string) $transaction->reference_type).' #'.$transaction->reference_id, 'url' => null];
    }
}
