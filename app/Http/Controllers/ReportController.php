<?php

namespace App\Http\Controllers;

use App\Services\Reporting\ReportSummary;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __invoke(ReportSummary $summary): View
    {
        return view('reports.index', $summary->build());
    }
}
