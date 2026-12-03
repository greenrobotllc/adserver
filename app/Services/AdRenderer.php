<?php

namespace App\Services;

use App\Enums\ProviderType;
use App\Models\Adsense;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use App\Models\CustomAd;
use App\Models\Liberty;
use App\Models\Lsm;
use Illuminate\Support\Facades\Log;

/**
 * Turns a zone mapping into HTML, and HTML into the JavaScript returned by
 * /getad/{id}.
 */
class AdRenderer
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;

    /**
     * HTML for the mapped ad, or null when it cannot be rendered.
     *
     * Ad code (adcode/adhead) is raw HTML/JS entered by the authenticated
     * admin and is intentionally served unescaped.
     */
    public function html(AdZoneMapping $mapping, AdZone $zone): ?string
    {
        $ad = $mapping->ad;

        if ($ad === null) {
            return null;
        }

        return match ($mapping->providerType()) {
            ProviderType::Adsense => $ad instanceof Adsense ? (string) $ad->adcode : null,
            ProviderType::Lsm => $ad instanceof Lsm ? $ad->adhead.$ad->adcode : null,
            ProviderType::Liberty => $ad instanceof Liberty ? $this->libertyIframe($ad, $zone) : null,
            ProviderType::Custom => $ad instanceof CustomAd ? (string) $ad->adcode : null,
            default => null,
        };
    }

    public function libertyIframe(Liberty $ad, AdZone $zone): ?string
    {
        $base = config('adserver.adnetwork_url');

        if (! $base) {
            Log::warning('ADNETWORK_URL is not configured; cannot serve Liberty ad.', ['ad' => $ad->id]);

            return null;
        }

        $src = $base.'/ads/randomad?'.http_build_query(['wid' => $ad->ad_unit_id]);

        return sprintf(
            '<iframe width="%d" height="%d" scrolling="no" frameborder="0" style="border:0" src="%s"></iframe>',
            $zone->width,
            $zone->height,
            e($src),
        );
    }

    /**
     * JavaScript that writes the HTML into the page at the script's position.
     * json_encode with the HEX flags makes "</script>", quotes, ampersands
     * and U+2028/U+2029 safe inside the script.
     */
    public function javascript(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return "/* no ad available */\n";
        }

        return 'document.write('.json_encode($html, self::JSON_FLAGS).");\n";
    }
}
