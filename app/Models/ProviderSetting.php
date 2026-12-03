<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Key/value settings row in the legacy "adprovider" table (type = key).
 * Do not read config directly: use App\Services\Settings, which encrypts
 * new values and understands legacy (plain / serialized / JSON) rows.
 *
 * @property string $type
 * @property string $config
 * @property int $user_id
 */
#[Table('adprovider')]
#[Fillable(['type', 'config', 'user_id'])]
class ProviderSetting extends Model
{
    protected $hidden = ['config'];
}
