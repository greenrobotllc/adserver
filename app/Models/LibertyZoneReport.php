<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily Liberty report per widget (unique adunit_id + date).
 */
#[Table('liberty_zone_reports')]
#[Fillable(['adunit_id', 'revenue', 'rpm', 'adunit_name', 'date', 'app', 'platform'])]
class LibertyZoneReport extends Model {}
