<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function __construct(private ScheduleService $service) {}

    public function index(Request $request): View
    {
        $statuses = array_column(RentalStatus::cases(), 'value');

        $filters = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'status' => ['nullable', Rule::in($statuses)],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $month = $filters['month'] ?? CarbonImmutable::today()->format('Y-m');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = CarbonImmutable::today()->format('Y-m');
        }

        $schedule = $this->service->monthlySchedule(
            $month,
            $filters['status'] ?? null,
            isset($filters['category_id']) ? (int) $filters['category_id'] : null,
        );

        return view('admin.schedule.index', [
            'schedule' => $schedule,
            'month' => $month,
            'statuses' => RentalStatus::cases(),
            'scheduleShowUrlBase' => url('/admin/schedule'),
            'categories' => Category::query()->orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'month' => $month,
                'status' => $filters['status'] ?? '',
                'category_id' => $filters['category_id'] ?? '',
            ],
        ]);
    }

    public function show(int $rental): View
    {
        $dto = $this->service->findSafeRental($rental);

        abort_unless($dto !== null, 404);

        return view('admin.schedule.show', [
            'rental' => $dto,
        ]);
    }
}
