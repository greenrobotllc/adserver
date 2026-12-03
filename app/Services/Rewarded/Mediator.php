<?php

namespace App\Services\Rewarded;

use App\Enums\RewardedSourceType;
use App\Models\RewardedSource;
use App\Models\RewardedZone;

/**
 * Walks a rewarded zone's waterfall and returns the first source that fills.
 */
class Mediator
{
    /** The source that filled the last call to fill() (for the admin's test fill). */
    public ?RewardedSource $lastSource = null;

    public function __construct(
        private readonly Waterfall $waterfall,
        private readonly AdnetworkClient $network,
        private readonly HouseAds $house,
        private readonly RewardedStats $stats,
    ) {}

    /**
     * @return array{source: 'server', ad: array}|array{source: 'client', network: string, unit_id: string, fallback_url: string}|null
     */
    public function fill(RewardedZone $zone, FillRequest $req): ?array
    {
        $this->lastSource = null;
        $sources = $this->waterfall->order($zone, $zone->sources()->where('enabled', true)->get());
        $tried = $req->skip;

        foreach ($sources as $source) {
            if (in_array($source->id, $req->skip, true)) {
                continue;
            }
            $tried[] = $source->id;

            $result = match ($source->type) {
                RewardedSourceType::Liberty => $this->liberty($source, $req),
                RewardedSourceType::House => $this->houseAd($zone, $source, $req),
                RewardedSourceType::Client => $this->client($zone, $source, $req, $tried),
            };

            if ($result !== null) {
                $this->lastSource = $source;
                // One date for all of this fill's counters, even across UTC midnight.
                $date = now('UTC')->toDateString();
                $this->stats->bump($zone->id, $source->id, 'requests', date: $date);
                $this->stats->bump($zone->id, $source->id, 'fills', date: $date);
                // Exchange ads earn credits, not money: kept out of measured eCPM.
                if (($result['ad']['exchange'] ?? false) === true) {
                    $this->stats->bump($zone->id, $source->id, 'exchange_fills', date: $date);
                }

                return $result;
            }
        }

        $this->stats->bump($zone->id, 0, 'requests');

        return null;
    }

    private function liberty(RewardedSource $source, FillRequest $req): ?array
    {
        $ad = $this->network->rewardedAd((string) $source->network_unit_key, $req->networkContext() + ['exchange' => (bool) ($source->allow_exchange ?? true)]);

        return $ad === null ? null : ['source' => 'server', 'ad' => $ad];
    }

    private function houseAd(RewardedZone $zone, RewardedSource $source, FillRequest $req): ?array
    {
        if (! $source->media_url || ! in_array($source->format, ['video', 'image'], true)) {
            return null;
        }

        return ['source' => 'server', 'ad' => $this->house->issue($zone, $source, $req)];
    }

    /** @param list<int> $tried */
    private function client(RewardedZone $zone, RewardedSource $source, FillRequest $req, array $tried): ?array
    {
        $platform = $req->platform === 'ipados' ? 'ios' : $req->platform;
        if (! $req->supportsClientSdks()
            || ! in_array((string) $source->client_network, $req->networks, true)
            || ! in_array($platform, $source->clientPlatforms(), true)
            || ! $source->client_unit_id) {
            return null;
        }

        return [
            'source' => 'client',
            'network' => $source->client_network,
            'unit_id' => $source->client_unit_id,
            'fallback_url' => route('rewarded.ad', ['zone' => $zone->public_key]).'?'.http_build_query(array_filter([
                'device_id' => $req->deviceId,
                'platform' => $req->platform,
                'user_id' => $req->userId,
                'custom_data' => $req->customData,
                'networks' => implode(',', $req->networks),
                'skip' => implode(',', $tried),
            ], fn ($v) => $v !== null && $v !== '')),
        ];
    }
}
