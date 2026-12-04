<?php

namespace App\Http\Controllers\Rewarded;

use App\Enums\RewardedSourceType;
use App\Http\Controllers\Controller;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RewardedSourceController extends Controller
{
    public function store(Request $request, RewardedZone $rewardedZone): RedirectResponse
    {
        $rewardedZone->sources()->create($this->validated($request));

        return back()->with('status', 'Source added.');
    }

    public function update(Request $request, RewardedZone $rewardedZone, RewardedSource $source): RedirectResponse
    {
        abort_unless($source->rewarded_zone_id === $rewardedZone->id, 404);
        $source->update($this->validated($request, $source));

        return back()->with('status', 'Source saved.');
    }

    public function destroy(RewardedZone $rewardedZone, RewardedSource $source): RedirectResponse
    {
        abort_unless($source->rewarded_zone_id === $rewardedZone->id, 404);
        $source->delete();

        return back()->with('status', 'Source removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?RewardedSource $existing = null): array
    {
        $type = RewardedSourceType::tryFrom((string) $request->input('type', $existing?->type->value));
        abort_if($type === null, 422, 'Unknown source type');

        $rules = [
            'type' => ['required', Rule::enum(RewardedSourceType::class)],
            'name' => ['required', 'string', 'max:80'],
            'priority' => ['required', 'integer', 'min:0', 'max:1000'],
            'weight' => ['required', 'integer', 'min:1', 'max:1000'],
            'floor_ecpm' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'enabled' => ['sometimes', 'boolean'],
        ];
        $rules += match ($type) {
            RewardedSourceType::Liberty => [
                'network_unit_key' => ['required', 'string', 'regex:/^ru_[a-z0-9]{8,40}$/'],
                'allow_exchange' => ['sometimes', 'boolean'],
            ],
            RewardedSourceType::Client => [
                'client_network' => ['required', 'string', 'regex:/^[a-z0-9_]{2,40}$/'],
                'client_unit_id' => ['required', 'string', 'max:255'],
                'client_platforms' => ['required', 'array', 'min:1'],
                'client_platforms.*' => ['in:ios,android'],
            ],
            RewardedSourceType::House => [
                'format' => ['required', 'in:video,image'],
                'media' => [$existing?->media_url ? 'nullable' : 'required_without:media_url', 'file', 'max:102400',
                    'mimetypes:video/mp4,video/quicktime,video/webm,image/png,image/jpeg,image/webp,image/gif'],
                'media_url' => ['nullable', 'url:https', 'max:2048'],
                'duration_seconds' => ['required', 'integer', 'min:5', 'max:120'],
                'min_view_seconds' => ['required', 'integer', 'min:0', 'max:120', 'lte:duration_seconds'],
                'headline' => ['nullable', 'string', 'max:90'],
                'body' => ['nullable', 'string', 'max:200'],
                'cta' => ['nullable', 'string', 'max:25'],
                'icon_url' => ['nullable', 'url:https', 'max:2048'],
                'advertiser' => ['nullable', 'string', 'max:60'],
                'landing_url' => ['required', 'url:https', 'max:2048'],
            ],
        };

        $data = $request->validate($rules);
        $data['enabled'] = $request->boolean('enabled');
        // Unticked = paid ads only from the network. Other source types ignore it.
        $data['allow_exchange'] = $type !== RewardedSourceType::Liberty || $request->boolean('allow_exchange');
        // A source keeps only its own type's identity: e.g. an AdMob source turned
        // into a house ad must release its AdMob unit.
        if ($type !== RewardedSourceType::Client) {
            $data += ['client_network' => null, 'client_unit_id' => null, 'client_platforms' => null];
        }
        if ($type !== RewardedSourceType::Liberty) {
            $data += ['network_unit_key' => null];
        }
        $data['floor_ecpm_micros'] = (int) round(((float) ($data['floor_ecpm'] ?? 0)) * 1_000_000);
        unset($data['floor_ecpm']);

        if ($type === RewardedSourceType::Client) {
            $data['client_platforms'] = implode(',', $data['client_platforms']);
            // A client-SDK unit (e.g. AdMob) belongs to exactly one source, in any zone:
            // its network reports earnings per unit in its own reporting day.
            if (RewardedSource::query()->where('client_network', $data['client_network'])
                ->where('client_unit_id', $data['client_unit_id'])
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists()) {
                throw ValidationException::withMessages(['client_unit_id' => 'This ad unit is already used by another source. Create one ad unit per zone in the network\'s console.']);
            }
        }
        if ($type === RewardedSourceType::House) {
            if ($request->hasFile('media')) {
                $file = $request->file('media');
                $path = $file->store('creatives', 'public');
                $data['media_url'] = Storage::disk('public')->url($path);
                $data['media_type'] = $file->getMimeType();
            } elseif (! empty($data['media_url'])) {
                $data['media_type'] = $data['format'] === 'video' ? 'video/mp4' : null;
            } else {
                unset($data['media_url']); // keep the existing file
            }
            unset($data['media']);
        }

        return $data;
    }
}
