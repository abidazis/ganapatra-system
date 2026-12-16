<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finance\FinanceDashboardRequest;
use App\Services\FinancePeriod;
use App\Services\FinanceService;
use Illuminate\View\View;

class FinanceDashboardController extends Controller
{
    public function __construct(private FinanceService $finance) {}

    public function index(FinanceDashboardRequest $request): View
    {
        $period = FinancePeriod::fromRequest($request->validated());
        $user = $request->user();

        $canViewTransactions = $user->can('transaction.view');
        $canViewInvoices = $user->can('invoice.view');
        $canViewReturns = $user->can('rental.view');

        $dashboard = $this->finance->dashboard($period, $canViewTransactions, $canViewInvoices, $canViewReturns);

        return view('admin.finance.dashboard', [
            'dashboard' => $dashboard,
            'period' => $period,
            'filters' => [
                'period' => $period->preset,
                'from' => $period->fromDate(),
                'to' => $period->toDate(),
            ],
            'canViewTransactions' => $canViewTransactions,
            'canViewInvoices' => $canViewInvoices,
            'canViewReturns' => $canViewReturns,
            'lockedUntil' => $this->finance->lockedUntil(),
        ]);
    }
}
