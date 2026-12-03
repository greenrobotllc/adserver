<?php

namespace App\Http\Controllers\Ads;

use App\Enums\ProviderType;
use App\Http\Controllers\Controller;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use App\Services\AdRenderer;
use App\Services\WeightCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Generic admin CRUD for one provider type. Each ad belongs to exactly one
 * zone through an ad_zone_mappings row. Subclasses declare the provider
 * type and their own validation rules / extra form data.
 *
 * Views: resources/views/ads/{index,edit,show}.blade.php plus the
 * provider-specific resources/views/ads/fields/{type}.blade.php.
 */
abstract class ProviderAdController extends Controller
{
    abstract protected function type(): ProviderType;

    /**
     * Validation rules for the provider specific fields.
     *
     * @return array<string, mixed>
     */
    abstract protected function rules(?Model $ad): array;

    /**
     * Extra variables for the form partial (e.g. reporting units).
     *
     * @return array<string, mixed>
     */
    protected function formData(): array
    {
        return [];
    }

    /**
     * Map validated input to model attributes.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function attributes(array $validated): array
    {
        return Arr::except($validated, ['adzone']);
    }

    public function __construct(private WeightCalculator $weights) {}

    public function index(): View
    {
        $class = $this->type()->modelClass();

        return view('ads.index', [
            'type' => $this->type(),
            'ads' => $class::query()->with('mapping.zone')->orderBy('id')->get(),
            'zones' => AdZone::query()->orderBy('name')->get(),
            ...$this->formData(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->allRules(null));
        $class = $this->type()->modelClass();

        DB::transaction(function () use ($class, $data) {
            $ad = $class::create($this->attributes($data));
            $ad->mapping()->create(['adzone' => $data['adzone'], 'weight' => 1]);
        });

        $this->weights->recalculate();

        return redirect()->route($this->routeName('index'))->with('status', $this->type()->label().' ad created.');
    }

    /**
     * Preview page (the ad itself is rendered in a sandboxed iframe).
     */
    public function show(string $ad): View
    {
        return view('ads.show', ['type' => $this->type(), 'ad' => $this->findAd($ad)]);
    }

    /**
     * The raw ad HTML for the preview iframe. Served with a CSP sandbox so
     * the ad's scripts run in an opaque origin, isolated from the admin UI.
     */
    public function frame(string $ad, AdRenderer $renderer): Response
    {
        $model = $this->findAd($ad);
        $mapping = $model->mapping ?? new AdZoneMapping(['type' => $this->type()->value, 'add_id' => $model->getKey()]);
        $mapping->setRelation('ad', $model);
        $zone = $mapping->zone ?? new AdZone;

        $html = $renderer->html($mapping, $zone) ?? '<p>Nothing to render.</p>';

        return response("<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"></head><body>{$html}</body></html>")
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', "sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox; frame-ancestors 'self'")
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function edit(string $ad): View
    {
        return view('ads.edit', [
            'type' => $this->type(),
            'ad' => $this->findAd($ad),
            'zones' => AdZone::query()->orderBy('name')->get(),
            ...$this->formData(),
        ]);
    }

    public function update(Request $request, string $ad): RedirectResponse
    {
        $model = $this->findAd($ad);
        $data = $request->validate($this->allRules($model));

        DB::transaction(function () use ($model, $data) {
            $model->update($this->attributes($data));
            $model->mapping()->updateOrCreate([], ['adzone' => $data['adzone']]);
        });

        $this->weights->recalculate();

        return redirect()->route($this->routeName('index'))->with('status', $this->type()->label().' ad updated.');
    }

    public function destroy(string $ad): RedirectResponse
    {
        $model = $this->findAd($ad);

        DB::transaction(fn () => $model->delete());

        $this->weights->recalculate();

        return redirect()->route($this->routeName('index'))->with('status', $this->type()->label().' ad deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function allRules(?Model $ad): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:50'],
            'adzone' => ['required', 'integer', 'exists:ad_zones,id'],
            ...$this->rules($ad),
        ];
    }

    private function findAd(string $id): Model
    {
        abort_unless(ctype_digit($id), 404);

        $class = $this->type()->modelClass();

        return $class::query()->with('mapping.zone')->findOrFail((int) $id);
    }

    private function routeName(string $action): string
    {
        return $this->type()->routePrefix().'.'.$action;
    }
}
