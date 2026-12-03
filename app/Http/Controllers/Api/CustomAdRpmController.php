<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomAd;
use App\Services\WeightCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Lets other systems push the RPM of a custom ad (identified by its slug).
 * Authenticated by the AuthenticateApiToken middleware.
 */
class CustomAdRpmController extends Controller
{
    public function __construct(private WeightCalculator $weights) {}

    /**
     * POST /api with action=verify | action=rpm&addkey={slug}&value={rpm}
     */
    public function legacy(Request $request): JsonResponse
    {
        return match ($request->input('action', 'rpm')) {
            'verify' => response()->json(['success' => 'API Credentials Verified']),
            'rpm' => $this->setRpm($request->input('addkey'), $request->input('value')),
            default => $this->invalid(),
        };
    }

    /**
     * POST /api/custom-ads/{slug}/rpm with {"rpm": 1.25}
     */
    public function update(Request $request, string $slug): JsonResponse
    {
        return $this->setRpm($slug, $request->input('rpm'));
    }

    private function setRpm(mixed $slug, mixed $rpm): JsonResponse
    {
        $validator = Validator::make(
            ['slug' => $slug, 'rpm' => $rpm],
            ['slug' => ['required', 'string', 'max:255'], 'rpm' => ['required', 'numeric', 'min:0', 'max:99.999']],
        );

        if ($validator->fails()) {
            return $this->invalid();
        }

        $ad = CustomAd::query()->where('slug', $slug)->first();
        if ($ad === null) {
            return response()->json(['error' => 'Unknown custom ad'], 404);
        }

        $ad->update(['rpm' => $rpm]);
        $this->weights->recalculate();

        return response()->json(['success' => 'RPM VALUE UPDATED', 'slug' => $ad->slug, 'rpm' => (float) $ad->rpm]);
    }

    private function invalid(): JsonResponse
    {
        return response()->json(['error' => 'Invalid API Request'], 400);
    }
}
