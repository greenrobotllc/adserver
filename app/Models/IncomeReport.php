<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily income per provider type.
 */
#[Table('income_reports')]
#[Fillable(['type', 'income', 'date'])]
class IncomeReport extends Model {}
