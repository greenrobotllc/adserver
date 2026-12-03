<?php

namespace App\Services\Reporting;

use App\Enums\ProviderType;
use App\Models\AdZoneMapping;
use App\Models\DailyView;
use App\Models\GeographicReport;
use App\Models\IncomeReport;
use App\Models\RpmReport;
use App\Services\WeightCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only aggregates for the Reports page.
 */
class ReportSummary
{
    /** Provider types that have income/RPM reports. */
    public const REPORTED = ['adsense', 'lsm', 'liberty'];

    public function __construct(private WeightCalculator $weights) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $today = Carbon::today()->toDateString();
        $yesterday = Carbon::yesterday()->toDateString();
        $days = collect(range(7, 0))->map(fn (int $d) => Carbon::today()->subDays($d)->toDateString());
        $weekStart = $days->first();

        return [
            'days' => [
                'today' => $this->day($today),
                'yesterday' => $this->day($yesterday),
            ],
            'chart' => [
                'labels' => $days->all(),
                'income' => $this->series(IncomeReport::class, 'income', $weekStart, $days),
                'rpm' => $this->series(RpmReport::class, 'rpm', $weekStart, $days),
                'views' => DailyView::query()
                    ->where('date', '>=', $weekStart)
                    ->selectRaw('type, sum(views) as total')
                    ->groupBy('type')
                    ->pluck('total', 'type')
                    ->map(fn ($v) => (int) $v)
                    ->all(),
            ],
            'weeklyIncome' => (float) IncomeReport::query()->where('date', '>=', $weekStart)->sum('income'),
            'zoneViews' => DailyView::query()
                ->with('zone')
                ->where('date', $today)
                ->selectRaw('adzone, sum(views) as total')
                ->groupBy('adzone')
                ->get(),
            'geographic' => [
                'today' => GeographicReport::query()->where('date', $today)->orderBy('country')->get(),
                'yesterday' => GeographicReport::query()->where('date', $yesterday)->orderBy('country')->get(),
            ],
            'adDetails' => $this->adDetails(),
        ];
    }

    /**
     * @return array{views: array<string, int>, totalViews: int, income: array<string, float>, totalIncome: float}
     */
    private function day(string $date): array
    {
        $views = DailyView::query()->where('date', $date)
            ->selectRaw('type, sum(views) as total')->groupBy('type')
            ->pluck('total', 'type')->map(fn ($v) => (int) $v)->all();

        $income = IncomeReport::query()->where('date', $date)
            ->selectRaw('type, sum(income) as total')->groupBy('type')
            ->pluck('total', 'type')->map(fn ($v) => (float) $v)->all();

        return [
            'views' => $views,
            'totalViews' => array_sum($views),
            'income' => $income,
            'totalIncome' => array_sum($income),
        ];
    }

    /**
     * @param  class-string<IncomeReport|RpmReport>  $model
     * @param  Collection<int, string>  $days
     * @return array<string, list<float>>
     */
    private function series(string $model, string $column, string $from, Collection $days): array
    {
        $rows = $model::query()->where('date', '>=', $from)->whereIn('type', self::REPORTED)->get()
            ->groupBy('type');

        $series = [];
        foreach (self::REPORTED as $type) {
            $byDate = ($rows[$type] ?? collect())->mapWithKeys(fn ($r) => [Carbon::parse($r->date)->toDateString() => (float) $r->{$column}]);
            $series[$type] = $days->map(fn (string $d) => $byDate[$d] ?? 0.0)->all();
        }

        return $series;
    }

    /**
     * @return Collection<int, array{id: int, name: string, type: string, weight: float, rpm: float, zone: ?string}>
     */
    private function adDetails(): Collection
    {
        return AdZoneMapping::query()
            ->whereIn('type', ProviderType::servableValues())
            ->with(['ad', 'zone'])
            ->orderBy('type')
            ->get()
            ->filter(fn (AdZoneMapping $m) => $m->ad !== null)
            ->map(fn (AdZoneMapping $m) => [
                'id' => $m->add_id,
                'name' => (string) $m->ad->name,
                'type' => $m->providerType()?->label() ?? $m->type,
                'weight' => (float) $m->weight,
                'rpm' => $this->weights->rpmFor($m),
                'zone' => $m->zone?->name,
            ])
            ->values();
    }
}
