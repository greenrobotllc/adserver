<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TimezoneController extends Controller
{
    public function edit(Settings $settings): View
    {
        return view('settings.timezone', [
            'current' => $settings->timezone(),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['timezone' => ['required', 'string', 'timezone:all']]);

        $settings->put(Settings::TIMEZONE, $data['timezone']);

        return redirect()->route('timezone.edit')->with('status', 'Timezone saved.');
    }
}
