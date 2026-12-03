<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily AdSense report per ad unit.
 */
#[Table('zone_reports')]
#[Fillable(['adunit_id', 'revenue', 'rpm', 'adunit_name', 'date'])]
class ZoneReport extends Model {}
