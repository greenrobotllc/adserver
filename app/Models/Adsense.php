<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Models\Concerns\BelongsToZone;
use Database\Factories\AdsenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AdSense (web) or AdMob (native, adcode left empty) ad.
 *
 * @property int $id
 * @property string $name
 * @property string|null $adcode Raw HTML/JS entered by the admin (served as-is by design).
 * @property int $adsense_zone adsense_zones.id (AdSense ad unit used for RPM)
 * @property int $views
 */
#[Table('adsenses')]
#[Fillable(['name', 'adcode', 'adsense_zone'])]
class Adsense extends Model
{
    /** @use HasFactory<AdsenseFactory> */
    use BelongsToZone, HasFactory;

    protected $attributes = [
        'views' => 0,
        'adcode' => '',
    ];

    public static function providerType(): ProviderType
    {
        return ProviderType::Adsense;
    }

    /**
     * @return BelongsTo<AdsenseZone, $this>
     */
    public function adsenseUnit(): BelongsTo
    {
        return $this->belongsTo(AdsenseZone::class, 'adsense_zone');
    }
}
