<?php

namespace App\Services\Rewarded;

use App\Jobs\SendRewardCallback;
use App\Models\RewardedImpression;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * House / cross-promotion rewarded ads issued by this adserver: the impression
 * token, start, complete (single use, timed, capped), and click.
 */
class HouseAds
{
    public const TTL_MINUTES = 60;

    public function __construct(private readonly RewardedStats $stats) {}

    /** @return array<string, mixed> the protocol's "ad" object */
    public function issue(RewardedZone $zone, RewardedSource $source, FillRequest $req): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $duration = max(1, (int) $source->duration_seconds);
        $minView = min($duration, max(0, (int) ($source->min_view_seconds ?? min(15, $duration))));

        $impression = RewardedImpression::query()->create([
            'public_id' => 'imp_'.Str::lower((string) Str::ulid()),
            'token_hash' => hash('sha256', $token),
            'rewarded_zone_id' => $zone->id,
            'rewarded_source_id' => $source->id,
            'device_id' => $req->deviceId,
            'platform' => $req->platform,
            'ip_address' => $req->ip,
            'user_id' => $req->userId,
            'custom_data' => $req->customData,
            'min_view_seconds' => $minView,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        $url = fn (string $action) => route('rewarded.'.$action, ['token' => $token]);

        return [
            'id' => $impression->public_id,
            'format' => $source->format,
            'media_url' => $source->media_url,
            'media_type' => $source->media_type,
            'width' => null,
            'height' => null,
            'duration_seconds' => $duration,
            'min_view_seconds' => $minView,
            'headline' => $source->headline,
            'body' => $source->body,
            'cta' => $source->cta,
            'icon_url' => $source->icon_url,
            'advertiser' => $source->advertiser,
            'click_url' => $url('click'),
            'start_url' => $url('start'),
            'complete_url' => $url('complete'),
            'reward' => ['type' => $zone->reward_type, 'amount' => $zone->reward_amount],
            'expires_at' => $impression->expires_at->utc()->toIso8601ZuluString(),
        ];
    }

    public function start(RewardedImpression $imp, string $deviceId): bool
    {
        if (! hash_equals($imp->device_id, strtolower($deviceId)) || $imp->expires_at->isPast()) {
            return false;
        }
        $updated = RewardedImpression::query()->whereKey($imp->id)->whereNull('started_at')
            ->update(['started_at' => now(), 'updated_at' => now()]);
        if ($updated === 1) {
            $this->stats->bump($imp->rewarded_zone_id, $imp->rewarded_source_id, 'starts');
        }

        return true;
    }

    /**
     * @return array{rewarded: bool, reason?: string, reward?: array, transaction_id?: string, receipt?: string}
     */
    public function complete(RewardedImpression $imp, string $deviceId): array
    {
        $zone = $imp->zone;
        $refuse = fn (string $reason) => ['rewarded' => false, 'reason' => $reason];

        if (! hash_equals($imp->device_id, strtolower($deviceId))) {
            return $refuse('device_mismatch');
        }
        if ($imp->completed_at !== null) {
            return $refuse('already_completed');
        }
        if ($imp->expires_at->isPast()) {
            return $refuse('expired');
        }
        if ($imp->started_at === null) {
            return $refuse('not_started');
        }
        // Server clock, 1 s tolerance for network latency.
        if ($imp->started_at->diffInMilliseconds(now()) < ($imp->min_view_seconds - 1) * 1000) {
            return $refuse('too_soon');
        }

        $txn = 'txn_'.Str::lower((string) Str::ulid());
        $granted = DB::transaction(function () use ($imp, $zone, $txn) {
            $today = RewardedImpression::query()
                ->where('rewarded_zone_id', $zone->id)
                ->where('device_id', $imp->device_id)
                ->where('completed_at', '>=', now()->startOfDay())
                ->lockForUpdate()
                ->count();
            if ($today >= $zone->rewards_per_device_per_day) {
                return 'daily_cap';
            }

            // Single use even under concurrent requests.
            return RewardedImpression::query()->whereKey($imp->id)->whereNull('completed_at')
                ->update(['completed_at' => now(), 'transaction_id' => $txn, 'updated_at' => now()]) === 1
                ? true : 'already_completed';
        });
        if ($granted !== true) {
            return $refuse($granted);
        }

        $this->stats->bump($imp->rewarded_zone_id, $imp->rewarded_source_id, 'completions');
        $payload = [
            'txn' => $txn,
            'unit' => $zone->public_key,
            'reward_type' => $zone->reward_type,
            'reward_amount' => $zone->reward_amount,
            'user_id' => $imp->user_id,
            'custom_data' => $imp->custom_data,
            'ts' => now()->getTimestamp(),
        ];
        if ($zone->callback_url) {
            SendRewardCallback::dispatch($zone->id, RewardSigner::callbackUrl($zone->callback_url, [
                'ad_network' => 'greenrobot_house',
                'ad_unit' => $zone->public_key,
                'reward_type' => $zone->reward_type,
                'reward_amount' => $zone->reward_amount,
                'timestamp' => $payload['ts'],
                'transaction_id' => $txn,
                'user_id' => $imp->user_id,
                'custom_data' => $imp->custom_data,
            ], $zone->secret));
        }

        return [
            'rewarded' => true,
            'reward' => ['type' => $zone->reward_type, 'amount' => $zone->reward_amount],
            'transaction_id' => $txn,
            'receipt' => RewardSigner::receipt($payload, $zone->secret),
        ];
    }

    /** Counts the click once (only after start) and returns the stored landing URL. */
    public function click(RewardedImpression $imp): ?string
    {
        if ($imp->started_at !== null) {
            $updated = RewardedImpression::query()->whereKey($imp->id)->whereNull('clicked_at')
                ->update(['clicked_at' => now(), 'updated_at' => now()]);
            if ($updated === 1) {
                $this->stats->bump($imp->rewarded_zone_id, $imp->rewarded_source_id, 'clicks');
            }
        }
        $url = $imp->source?->landing_url;

        return $url && SafeUrl::isAllowed($url) ? $url : null;
    }
}
