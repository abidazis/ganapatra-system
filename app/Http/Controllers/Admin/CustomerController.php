<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private CustomerService $service) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $term = trim((string) ($filters['q'] ?? ''));

        $customers = Customer::query()
            ->withCount('rentals')
            ->when($term !== '', function ($query) use ($term): void {
                $digits = preg_replace('/\D+/', '', $term) ?? '';

                $query->where(function ($inner) use ($term, $digits): void {
                    $inner->where('name', 'like', "%{$term}%")
                        ->orWhere('institution', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");

                    if (strlen($digits) >= 3) {
                        $inner->orWhere('phone', 'like', "%{$digits}%");
                    }
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', [
            'customers' => $customers,
            'filters' => ['q' => $term],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Customer::class);

        return view('admin.customers.form', [
            'customer' => new Customer,
        ]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $customer = $this->service->create($request->validated());

        return $this->redirectAfterSave($customer, 'Pelanggan berhasil ditambahkan.');
    }

    public function show(Customer $customer): View
    {
        Gate::authorize('view', $customer);

        $customer->load([
            'rentals' => fn ($query) => $query->with(['items.variant.product'])->latest('start_date'),
        ]);

        return view('admin.customers.show', [
            'customer' => $customer,
            'canManageIdentity' => request()->user()->can('customer.manage'),
        ]);
    }

    public function edit(Customer $customer): View
    {
        Gate::authorize('update', $customer);

        return view('admin.customers.form', [
            'customer' => $customer,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $customer = $this->service->update($customer, $request->validated());

        return $this->redirectAfterSave($customer, 'Data pelanggan berhasil diperbarui.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        Gate::authorize('delete', $customer);

        $this->service->delete($customer);

        return redirect()->route('admin.customers.index')
            ->with('success', 'Pelanggan berhasil dihapus.');
    }

    private function redirectAfterSave(Customer $customer, string $message): RedirectResponse
    {
        $duplicate = $this->service->findDuplicatePhone($customer->phone, $customer->id);
        $redirect = redirect()->route('admin.customers.show', $customer)->with('success', $message);

        if ($duplicate) {
            $redirect->with('warning', "Nomor telepon ini juga terdaftar pada pelanggan lain: {$duplicate->name}. Pastikan bukan data ganda.");
        }

        return $redirect;
    }
}
