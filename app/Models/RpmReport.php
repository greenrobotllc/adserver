<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily RPM per provider type.
 */
#[Table('rpm_reports')]
#[Fillable(['type', 'rpm', 'relation', 'date'])]
class RpmReport extends Model {}
