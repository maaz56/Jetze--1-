<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Support\RouteTargetingInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CouponController extends Controller
{
    /** No 0/O or 1/I/L, so generated codes are easy to type. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const GENERATED_LENGTH = 8;

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));

        return Coupon::query()
            ->with('airline')
            ->withCount(['activeRedemptions as used_count'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('code', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            }))
            ->when($request->filled('batch_id'), fn ($query) => $query->where('batch_id', $request->input('batch_id')))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));
    }

    public function show(Coupon $coupon)
    {
        return $coupon->load('airline')->loadCount(['activeRedemptions as used_count']);
    }

    public function store(Request $request)
    {
        $this->uppercaseCode($request);
        $coupon = Coupon::create($this->validatedCoupon($request) + $request->validate([
            'code' => $this->codeRules(),
        ]));

        return response()->json([
            'message' => 'Coupon created successfully',
            'coupon' => $coupon->load('airline'),
        ], 201);
    }

    public function update(Request $request, Coupon $coupon)
    {
        $this->uppercaseCode($request);
        $coupon->update($this->validatedCoupon($request) + $request->validate([
            'code' => $this->codeRules($coupon),
        ]));

        return response()->json([
            'message' => 'Coupon updated successfully',
            'coupon' => $coupon->load('airline'),
        ]);
    }

    /** Turn a coupon on or off without touching its other settings. */
    public function updateStatus(Request $request, Coupon $coupon)
    {
        $coupon->update($request->validate(['is_active' => 'required|boolean']));

        return response()->json([
            'message' => "{$coupon->code} " . ($coupon->is_active ? 'activated' : 'deactivated'),
            'coupon' => $coupon,
        ]);
    }

    public function destroy(Coupon $coupon)
    {
        if ($coupon->redemptions()->exists()) {
            throw ValidationException::withMessages([
                'coupon' => 'This coupon has been used. Deactivate it instead of deleting it.',
            ]);
        }

        $coupon->delete();

        return response()->json(['message' => 'Coupon deleted successfully']);
    }

    /** Create many codes that share the same settings. Each is single-use unless a limit is given. */
    public function generate(Request $request)
    {
        $options = $request->validate([
            'count' => 'required|integer|min:1|max:500',
            'prefix' => 'nullable|alpha_num|max:12',
        ]);
        $settings = $this->validatedCoupon($request);
        $settings['usage_limit'] ??= 1;
        $prefix = strtoupper((string) ($options['prefix'] ?? ''));
        $batchId = (string) Str::uuid();

        $codes = DB::transaction(function () use ($options, $settings, $prefix, $batchId): array {
            $codes = [];

            while (count($codes) < $options['count']) {
                $code = $prefix . $this->randomCode();
                if (Coupon::where('code', $code)->exists()) {
                    continue;
                }

                Coupon::create($settings + ['code' => $code, 'batch_id' => $batchId]);
                $codes[] = $code;
            }

            return $codes;
        });

        return response()->json([
            'message' => count($codes) . ' coupons generated successfully',
            'batch_id' => $batchId,
            'codes' => $codes,
        ], 201);
    }

    private function uppercaseCode(Request $request): void
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
    }

    private function codeRules(?Coupon $coupon = null): array
    {
        return ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9-]+$/', Rule::unique('coupons', 'code')->ignore($coupon)];
    }

    /** Validate every setting except the code. */
    private function validatedCoupon(Request $request): array
    {
        $validated = $request->validate(RouteTargetingInput::rules() + [
            'title' => 'required|string|max:255',
            'is_active' => 'sometimes|boolean',
            'discount_type' => 'required|in:amount,percentage',
            'discount_value' => 'required|numeric|min:0.01|max:99999999',
            'max_discount_aed' => 'nullable|numeric|min:0.01|max:99999999',
            'min_fare_aed' => 'nullable|numeric|min:0|max:99999999',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'usage_limit' => 'nullable|integer|min:1',
            'per_user_limit' => 'nullable|integer|min:1',
            'first_booking_only' => 'sometimes|boolean',
            'airline_id' => 'nullable|integer|exists:airlines,id',
            'reservation_type' => 'required|in:ALL-SECTORS,INTERLINE,EX-PAKISTAN,SOTO,DOMESTIC,CODE-SHARE',
            'travel_start_date' => 'nullable|date',
            'travel_end_date' => 'nullable|date|after_or_equal:travel_start_date',
        ]);

        if ($validated['discount_type'] === 'percentage') {
            if ((float) $validated['discount_value'] > 100) {
                throw ValidationException::withMessages([
                    'discount_value' => 'A percentage discount cannot exceed 100%.',
                ]);
            }
        } else {
            // A cap only means something for a percentage.
            $validated['max_discount_aed'] = null;
        }

        return RouteTargetingInput::normalize($validated);
    }

    private function randomCode(): string
    {
        $code = '';
        for ($index = 0; $index < self::GENERATED_LENGTH; $index++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
