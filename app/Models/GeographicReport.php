<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily per-country RPM (stored in the legacy 'impressions' column) and earnings ('cost') per provider type.
 */
#[Table('geographic_reports')]
#[Fillable(['type', 'date', 'country', 'impressions', 'cost'])]
class GeographicReport extends Model {}
