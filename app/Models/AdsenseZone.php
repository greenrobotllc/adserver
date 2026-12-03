<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * AdSense ad unit discovered through the Management API (adsense_id = reporting dimension id, e.g. ca-pub-123:456).
 */
#[Table('adsense_zones')]
#[Fillable(['name', 'adsense_id'])]
class AdsenseZone extends Model {}
