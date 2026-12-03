<?php

namespace App\Http\Controllers\Rewarded;

use App\Http\Controllers\Controller;
use App\Models\RewardedImpression;
use App\Models\RewardedZone;
use App\Services\Rewarded\FillRequest;
use App\Services\Rewarded\HouseAds;
use App\Services\Rewarded\Mediator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public rewarded-ad endpoints for the game SDKs (PROTOCOL.md §1–5).
 */
class RewardedApiController extends Controller
{
    /** GET /api/v1/rewarded/{zone}/ad */
    public function ad(Request $request, string $zone, Mediator $mediator): JsonResponse|Response
    {
        $rewardedZone = RewardedZone::query()->where('public_key', $zone)->where('enabled', true)->first();
        if ($rewardedZone === null) {
            return response()->json(['error' => 'unknown_unit'], 404);
        }

        $result = $mediator->fill($rewardedZone, FillRequest::fromRequest($request));

        return $result === null ? response()->noContent() : response()->json($result);
    }

    /** POST /api/v1/rewarded/i/{token}/start */
    public function start(Request $request, string $token, HouseAds $house): Response|JsonResponse
    {
        $data = $request->validate(['device_id' => ['required', 'uuid']]);
        $imp = RewardedImpression::findByToken($token);
        if ($imp === null) {
            return response()->json(['error' => 'unknown_impression'], 404);
        }

        return $house->start($imp, $data['device_id'])
            ? response()->noContent()
            : response()->json(['error' => 'refused'], 409);
    }

    /** POST /api/v1/rewarded/i/{token}/complete */
    public function complete(Request $request, string $token, HouseAds $house): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'uuid'],
            'watched_seconds' => ['nullable', 'numeric', 'min:0', 'max:3600'],
        ]);
        $imp = RewardedImpression::findByToken($token);
        if ($imp === null) {
            return response()->json(['rewarded' => false, 'reason' => 'unknown_impression'], 404);
        }

        $result = $house->complete($imp, $data['device_id']);

        return response()->json($result, $result['rewarded'] ? 200 : 409);
    }

    /** GET /api/v1/rewarded/i/{token}/click: 302 to the stored landing page. */
    public function click(string $token, HouseAds $house): RedirectResponse|JsonResponse
    {
        $imp = RewardedImpression::findByToken($token);
        $url = $imp ? $house->click($imp) : null;

        return $url === null
            ? response()->json(['error' => 'unknown_impression'], 404)
            : redirect()->away($url);
    }
}
