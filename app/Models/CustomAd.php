<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Models\Concerns\BelongsToZone;
use Database\Factories\CustomAdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Custom / house / "other network" ad with a manually maintained RPM.
 * The slug identifies the ad for the RPM update API.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $rpm
 * @property string $adcode
 * @property int $views
 */
#[Table('custom_adds')]
#[Fillable(['name', 'rpm', 'adcode'])]
class CustomAd extends Model
{
    /** @use HasFactory<CustomAdFactory> */
    use BelongsToZone, HasFactory;

    protected $attributes = [
        'views' => 0,
    ];

    protected function casts(): array
    {
        return [
            'rpm' => 'decimal:3',
        ];
    }

    public static function providerType(): ProviderType
    {
        return ProviderType::Custom;
    }

    protected static function booted(): void
    {
        static::creating(function (self $ad) {
            if (blank($ad->slug)) {
                $ad->slug = static::uniqueSlug($ad->name);
            }
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'ad';
        $slug = $base;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
