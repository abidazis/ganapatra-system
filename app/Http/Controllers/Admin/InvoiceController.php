<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\PdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Invoice::class);

        $statuses = array_column(InvoiceStatus::cases(), 'value');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statuses)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $term = trim((string) ($filters['q'] ?? ''));

        $invoices = Invoice::query()
            ->with(['rental:id,code,customer_id,grand_total', 'rental.customer:id,name,institution'])
            ->when($term !== '', fn ($query) => $query->where('number', 'like', "%{$term}%"))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($query, $customerId) => $query->whereHas(
                'rental.customer',
                fn ($customerQuery) => $customerQuery->whereKey((int) $customerId),
            ))
            ->when($filters['date_from'] ?? null, fn ($query, string $date) => $query->whereDate('issue_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, string $date) => $query->whereDate('issue_date', '<=', $date))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $totalReceivable = (int) Invoice::query()
            ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ->selectRaw('COALESCE(SUM(total - paid), 0) as total')
            ->value('total');

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'statuses' => InvoiceStatus::cases(),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'totalReceivable' => $totalReceivable,
            'filters' => [
                'q' => $term,
                'status' => $filters['status'] ?? '',
                'customer_id' => $filters['customer_id'] ?? '',
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
            ],
        ]);
    }

    public function pdf(Request $request, Invoice $invoice, PdfService $pdf): Response
    {
        Gate::authorize('view', $invoice);

        return $pdf->invoice($invoice, $request->boolean('download'));
    }
}
