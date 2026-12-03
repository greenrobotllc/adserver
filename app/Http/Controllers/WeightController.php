<?php

namespace App\Http\Controllers;

use App\Services\WeightCalculator;
use Illuminate\Http\RedirectResponse;

class WeightController extends Controller
{
    public function store(WeightCalculator $weights): RedirectResponse
    {
        $zones = $weights->recalculate();

        return back()->with('status', "Weights recalculated for {$zones} zone(s).");
    }
}
