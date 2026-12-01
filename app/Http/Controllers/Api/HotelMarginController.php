<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HotelMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin CRUD for hotel margin rules. Rules are scoped by country, city, hotel and star rating. */
class HotelMarginController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json([
            'data' => HotelMargin::query()->orderByDesc('is_active')->orderByDesc('id')->get(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => HotelMargin::findOrFail($id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $margin = HotelMargin::create($this->validated($request));

        return response()->json(['message' => 'Hotel margin created successfully.', 'data' => $margin], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizeAdmin($request);
        $margin = HotelMargin::findOrFail($id);
        $margin->update($this->validated($request));

        return response()->json(['message' => 'Hotel margin updated successfully.', 'data' => $margin->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeAdmin($request);
        HotelMargin::findOrFail($id)->delete();

        return response()->json(['message' => 'Hotel margin deleted successfully.']);
    }

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->role === 'admin' || $user->can('manage-bookings')), 403, 'You are not allowed to manage hotel margins.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'margin_type' => ['required', Rule::in([HotelMargin::TYPE_PERCENTAGE, HotelMargin::TYPE_AMOUNT])],
            'margin_value' => 'required|numeric|min:0|max:'.($request->input('margin_type') === HotelMargin::TYPE_PERCENTAGE ? '100' : '1000000'),
            'amount_basis' => [
                'nullable',
                Rule::requiredIf($request->input('margin_type') === HotelMargin::TYPE_AMOUNT),
                Rule::in([
                    HotelMargin::BASIS_PER_BOOKING,
                    HotelMargin::BASIS_PER_ROOM,
                    HotelMargin::BASIS_PER_ROOM_NIGHT,
                    HotelMargin::BASIS_PER_PAX,
                    HotelMargin::BASIS_PER_PAX_NIGHT,
                ]),
            ],
            'country_codes' => 'nullable|array',
            'country_codes.*' => 'string|size:2',
            'city_codes' => 'nullable|array',
            'city_codes.*' => 'string|max:32',
            'star_ratings' => 'nullable|array',
            'star_ratings.*' => 'integer|between:1,5',
            'booking_start_date' => 'nullable|date',
            'booking_end_date' => 'nullable|date|after_or_equal:booking_start_date',
            'stay_start_date' => 'nullable|date',
            'stay_end_date' => 'nullable|date|after_or_equal:stay_start_date',
            'priority' => 'nullable|integer|between:-1000,1000',
            'is_active' => 'sometimes|boolean',
        ]);

        foreach (['country_codes', 'city_codes', 'star_ratings'] as $field) {
            $values = array_values(array_unique(array_filter(
                array_map(fn ($value) => is_string($value) ? trim($value) : $value, $data[$field] ?? []),
                fn ($value) => $value !== '' && $value !== null,
            )));
            if ($field === 'country_codes') {
                $values = array_map('strtoupper', $values);
            }
            if ($field === 'star_ratings') {
                $values = array_map('intval', $values);
            }
            $data[$field] = $values ?: null;
        }

        $data['provider'] = 'tbo';
        $data['priority'] = $data['priority'] ?? 0;
        $data['is_active'] = $data['is_active'] ?? true;
        if ($data['margin_type'] === HotelMargin::TYPE_PERCENTAGE) {
            $data['amount_basis'] = null;
        }

        return $data;
    }
}
