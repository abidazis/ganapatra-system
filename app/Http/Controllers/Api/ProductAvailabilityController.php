<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProductAvailabilityController extends Controller
{
    public function show(Request $request, string $slug, AvailabilityService $availability): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        if ($request->filled('month')) {
            $validated = $request->validate([
                'month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            ]);

            return response()->json($availability->monthlyAvailability($product, $validated['month']));
        }

        if ($request->filled('start') || $request->filled('end')) {
            $validated = $request->validate([
                'start' => ['required', 'date_format:Y-m-d'],
                'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            ]);

            $start = CarbonImmutable::parse($validated['start']);
            $end = CarbonImmutable::parse($validated['end']);

            if ($start->diffInDays($end) > 366) {
                throw ValidationException::withMessages([
                    'end' => 'Rentang tanggal maksimal 366 hari.',
                ]);
            }

            return response()->json([
                'product' => [
                    'slug' => $product->slug,
                    'name' => $product->name,
                ],
                'basis' => 'event_dates',
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'variants' => $availability->getEventAvailabilityDetails($product, $start, $end),
            ]);
        }

        throw ValidationException::withMessages([
            'month' => 'Sertakan parameter month (YYYY-MM) atau start dan end (YYYY-MM-DD).',
        ]);
    }
}
