<?php

namespace App\Http\Controllers;

use App\Models\Adsense;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use App\Models\Liberty;
use App\Services\AdRenderer;
use App\Services\ImpressionRecorder;
use App\Services\ZoneSelector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Throwable;

/**
 * Public ad serving endpoints. Errors are logged, never echoed.
 */
class ServeAdController extends Controller
{
    /**
     * GET /getad/{zone}: JavaScript that document.write()s a weighted-random
     * ad of the zone. Embed with <script src=".../getad/{zone}"></script>.
     */
    public function script(int $zone, ZoneSelector $selector, AdRenderer $renderer, ImpressionRecorder $impressions): Response
    {
        try {
            $adZone = AdZone::query()->find($zone);
            if ($adZone === null) {
                return $this->javascript("/* unknown ad zone */\n", 404);
            }

            $html = null;
            $mapping = $selector->pickForZone($adZone);

            if ($mapping !== null) {
                $mapping->load('ad');
                $html = $renderer->html($mapping, $adZone);
                if ($html !== null) {
                    $impressions->record($mapping);
                }
            }

            return $this->javascript($renderer->javascript($html));
        } catch (Throwable $e) {
            report($e);

            return $this->javascript("/* ad unavailable */\n");
        }
    }

    /**
     * GET /getadmobile/{zone}: the zone's servable ads and weights for the
     * native SDKs, which pick and render locally. Backwards compatible with
     * the original response (a JSON array of objects with "type" and
     * "weight"); "id" and "ad_unit_id" were added.
     */
    public function mobile(int $zone): JsonResponse
    {
        $adZone = AdZone::query()->find($zone);
        if ($adZone === null) {
            return response()->json(['error' => 'Unknown ad zone'], 404);
        }

        $ads = $adZone->servableMappings()
            ->with(['ad' => fn ($morph) => $morph->morphWith([Adsense::class => ['adsenseUnit']])])
            ->orderBy('id')
            ->get()
            ->filter(fn (AdZoneMapping $m) => $m->ad !== null)
            ->map(fn (AdZoneMapping $m) => [
                'id' => $m->add_id,
                'type' => $m->type,
                'weight' => (float) $m->weight,
                'ad_unit_id' => $this->adUnitId($m),
            ])
            ->values();

        return response()->json($ads);
    }

    private function adUnitId(AdZoneMapping $mapping): ?string
    {
        $ad = $mapping->ad;

        return match (true) {
            $ad instanceof Liberty => (string) $ad->ad_unit_id,
            $ad instanceof Adsense => $ad->adsenseUnit?->adsense_id,
            default => null,
        };
    }

    private function javascript(string $body, int $status = 200): Response
    {
        return response($body, $status)->header('Content-Type', 'application/javascript; charset=UTF-8');
    }
}
