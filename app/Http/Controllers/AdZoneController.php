<?php

namespace App\Http\Controllers;

use App\Enums\Platform;
use App\Http\Requests\AdZoneRequest;
use App\Models\AdZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AdZoneController extends Controller
{
    public function index(): View
    {
        return view('zones.index', [
            'zones' => AdZone::query()->withCount('mappings')->orderBy('id')->get(),
            'platforms' => Platform::cases(),
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('zones.index');
    }

    public function store(AdZoneRequest $request): RedirectResponse
    {
        $zone = AdZone::create($request->validated());

        return redirect()->route('zones.show', $zone)->with('status', 'Ad zone created.');
    }

    /**
     * Embed code for the zone.
     */
    public function show(AdZone $zone): View
    {
        return view('zones.show', ['zone' => $zone]);
    }

    public function edit(AdZone $zone): View
    {
        return view('zones.edit', ['zone' => $zone, 'platforms' => Platform::cases()]);
    }

    public function update(AdZoneRequest $request, AdZone $zone): RedirectResponse
    {
        $zone->update($request->validated());

        return redirect()->route('zones.index')->with('status', 'Ad zone updated.');
    }

    /**
     * Only empty zones can be deleted (ads must be moved or deleted first).
     */
    public function destroy(AdZone $zone): RedirectResponse
    {
        if ($zone->mappings()->exists()) {
            return redirect()->route('zones.index')
                ->withErrors(['zone' => 'Remove or move the ads in this zone before deleting it.']);
        }

        $zone->delete();

        return redirect()->route('zones.index')->with('status', 'Ad zone deleted.');
    }
}
