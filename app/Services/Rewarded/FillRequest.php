<?php

namespace App\Services\Rewarded;

use Illuminate\Http\Request;

/**
 * A validated rewarded ad request (PROTOCOL.md §1).
 */
final readonly class FillRequest
{
    public const PLATFORMS = ['macos', 'ios', 'ipados', 'catalyst', 'visionos', 'android', 'windows', 'web'];

    /**
     * @param  list<string>  $networks  client-side SDK networks the app can run
     * @param  list<int>  $skip  sources already tried by the client
     */
    public function __construct(
        public string $deviceId,
        public string $platform,
        public ?string $osVersion,
        public ?string $appVersion,
        public ?string $sdkVersion,
        public ?string $userId,
        public ?string $customData,
        public array $networks,
        public array $skip,
        public ?string $ip,
        public ?string $userAgent,
    ) {}

    public static function rules(): array
    {
        return [
            'device_id' => ['required', 'uuid'],
            'platform' => ['required', 'in:'.implode(',', self::PLATFORMS)],
            'os_version' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'sdk_version' => ['nullable', 'string', 'max:40'],
            'user_id' => ['nullable', 'string', 'max:128'],
            'custom_data' => ['nullable', 'string', 'max:1024'],
            'networks' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9_,]*$/'],
            'skip' => ['nullable', 'string', 'max:200', 'regex:/^[0-9,]*$/'],
        ];
    }

    public static function fromRequest(Request $request): self
    {
        $data = $request->validate(self::rules());
        $list = fn (?string $v) => array_values(array_filter(explode(',', (string) $v), 'strlen'));

        return new self(
            deviceId: strtolower($data['device_id']),
            platform: $data['platform'],
            osVersion: $data['os_version'] ?? null,
            appVersion: $data['app_version'] ?? null,
            sdkVersion: $data['sdk_version'] ?? null,
            userId: $data['user_id'] ?? null,
            customData: $data['custom_data'] ?? null,
            networks: $list($data['networks'] ?? null),
            skip: array_map('intval', $list($data['skip'] ?? null)),
            ip: $request->ip(),
            userAgent: substr((string) $request->userAgent(), 0, 512) ?: null,
        );
    }

    /** What the Liberty network is told about the viewer (authenticated S2S only). */
    public function networkContext(): array
    {
        return array_filter([
            'device_id' => $this->deviceId,
            'platform' => $this->platform,
            'os_version' => $this->osVersion,
            'app_version' => $this->appVersion,
            'sdk_version' => $this->sdkVersion,
            'user_id' => $this->userId,
            'custom_data' => $this->customData,
            'client_ip' => $this->ip,
            'user_agent' => $this->userAgent,
        ], fn ($v) => $v !== null);
    }

    public function supportsClientSdks(): bool
    {
        return in_array($this->platform, ['ios', 'ipados', 'android'], true);
    }
}
