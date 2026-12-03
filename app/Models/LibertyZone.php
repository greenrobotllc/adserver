<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Liberty ad network widget discovered from publisher reports.
 */
#[Table('liberty_zones')]
#[Fillable(['name', 'unit_id', 'app', 'platform'])]
class LibertyZone extends Model {}
