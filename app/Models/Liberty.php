<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Models\Concerns\BelongsToZone;
use Database\Factories\LibertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ad served by the sibling Liberty ad network (adnetwork project).
 *
 * @property int $id
 * @property string $name
 * @property string $ad_unit_id Liberty widget id (?wid=)
 * @property string $liberty_zone liberty_zones.id (reporting unit used for RPM)
 * @property string $views
 */
#[Table('liberties')]
#[Fillable(['name', 'ad_unit_id', 'liberty_zone'])]
class Liberty extends Model
{
    /** @use HasFactory<LibertyFactory> */
    use BelongsToZone, HasFactory;

    protected $attributes = [
        'views' => '0',
        'liberty_zone' => '',
    ];

    public static function providerType(): ProviderType
    {
        return ProviderType::Liberty;
    }

    /**
     * @return BelongsTo<LibertyZone, $this>
     */
    public function libertyUnit(): BelongsTo
    {
        return $this->belongsTo(LibertyZone::class, 'liberty_zone');
    }
}
