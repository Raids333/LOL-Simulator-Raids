<?php

namespace App\Http\Controllers;

use App\Jobs\RunMonteCarloJob;
use App\Models\MonteCarloRun;
use App\Models\Region;
use App\Models\Simulation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StatisticsController extends Controller
{
    public function index(Request $request): View
    {
        $runs = MonteCarloRun::orderByDesc('id')->limit(20)->get();
        $runIdParam = $request->query('run_id');

        /** @var MonteCarloRun|null $selectedRun */
        $selectedRun = null;
        if ($runIdParam !== 'all') {
            if ($runIdParam !== null) {
                $selectedRun = MonteCarloRun::find((int) $runIdParam);
            } else {
                $selectedRun = $runs->first();
            }
        }

        if ($selectedRun) {
            $finishedCount = $selectedRun->status === 'finished'
                ? $selectedRun->num_simulations
                : $selectedRun->progress;
            $worldsChamps = $this->aggregateRunWinners($selectedRun->id, 'WORLDS', $finishedCount);
            $msiChamps = $this->aggregateRunWinners($selectedRun->id, 'MSI', $finishedCount);
            $fsChamps = $this->aggregateRunWinners($selectedRun->id, 'FIRST_STAND', $finishedCount);
            $dcgiChamps = $this->aggregateRunWinners($selectedRun->id, 'DCGI', $finishedCount);
            $ewcChamps = $this->aggregateRunWinners($selectedRun->id, 'EWC', $finishedCount);
            $liChamps = $this->aggregateRunWinners($selectedRun->id, 'LI', $finishedCount);
            $topChampions = $this->aggregateRunInternationalTitles($selectedRun->id);
            $mostFinalsLost = $this->aggregateRunFinalsLost($selectedRun->id);
            $regionStrength = $this->aggregateRunRegionStrength($selectedRun->id);
        } else {
            $finishedCount = Simulation::where('status', 'finished')->count();
            $worldsChamps = $this->aggregateTournamentWinners('WORLDS', 'FINAL');
            $msiChamps = $this->aggregateTournamentWinners('MSI', 'GRAND-FINAL');
            $fsChamps = $this->aggregateTournamentWinners('FIRST_STAND', 'FINAL');
            $dcgiChamps = $this->aggregateTournamentWinners('DCGI', 'FINAL');
            $ewcChamps = $this->aggregateTournamentWinners('EWC', 'FINAL');
            $liChamps = $this->aggregateTournamentWinners('LI', 'FINAL');
            $topChampions = $this->aggregateAllInternationalTitles();
            $mostFinalsLost = $this->aggregateFinalsLost();
            $regionStrength = $this->aggregateRegionStrength();
        }

        return view('statistics.index', [
            'runs' => $runs,
            'selectedRun' => $selectedRun,
            'finishedCount' => $finishedCount,
            'worldsChamps' => $worldsChamps,
            'msiChamps' => $msiChamps,
            'fsChamps' => $fsChamps,
            'dcgiChamps' => $dcgiChamps,
            'ewcChamps' => $ewcChamps,
            'liChamps' => $liChamps,
            'topChampions' => $topChampions,
            'mostFinalsLost' => $mostFinalsLost,
            'regionStrength' => $regionStrength,
        ]);
    }

    public function runMonteCarlo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'runs' => ['required', 'integer', 'min:1', 'max:10000'],
            'base_seed' => ['nullable', 'integer', 'min:1', 'max:1999999000'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        $runs = (int) $validated['runs'];
        $baseSeed = isset($validated['base_seed']) && $validated['base_seed'] !== ''
            ? (int) $validated['base_seed']
            : random_int(1, 1_999_999_000);

        $mcRun = MonteCarloRun::create([
            'label' => $validated['label'] ?? "Monte Carlo {$runs} mùa",
            'num_simulations' => $runs,
            'progress' => 0,
            'base_seed' => $baseSeed,
            'status' => 'pending',
            'config' => ['persist_simulations' => false],
        ]);

        RunMonteCarloJob::dispatch($mcRun->id);

        return redirect()->route('statistics.index', ['run_id' => $mcRun->id])
            ->with('success', "Đã tạo đợt chạy Monte Carlo #{$mcRun->id} ({$runs} mùa giải).");
    }

    public function monteCarloStatus(MonteCarloRun $run): JsonResponse
    {
        return response()->json([
            'id' => $run->id,
            'status' => $run->status,
            'progress' => $run->progress,
            'num_simulations' => $run->num_simulations,
            'percent' => $run->progressPercent(),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ]);
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateTournamentWinners(string $tournament, string $finalSlot): Collection
    {
        $rows = DB::table('matches as m')
            ->join('stages as s', 's.id', '=', 'm.stage_id')
            ->join('simulations as sim', 'sim.id', '=', 's.simulation_id')
            ->join('teams as t', 't.id', '=', 'm.winner_id')
            ->join('regions as r', 'r.id', '=', 't.region_id')
            ->where('sim.status', 'finished')
            ->where('s.tournament', $tournament)
            ->whereNull('s.region_id')
            ->where('m.bracket_slot', $finalSlot)
            ->select(
                't.id',
                't.code',
                't.name',
                't.rating',
                't.logo_path',
                'r.code as region_code',
                DB::raw('COUNT(*) as titles')
            )
            ->groupBy('t.id', 't.code', 't.name', 't.rating', 't.logo_path', 'r.code')
            ->orderByDesc('titles')
            ->orderByDesc('t.rating')
            ->get();

        $total = $rows->sum('titles');

        return $rows->map(function ($row) use ($total) {
            $row->rate = $total > 0 ? round(($row->titles / $total) * 100, 1) : 0;
            $row->logo_url = $this->resolveLogoUrl($row->logo_path);

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateAllInternationalTitles(): Collection
    {
        $rows = DB::table('matches as m')
            ->join('stages as s', 's.id', '=', 'm.stage_id')
            ->join('simulations as sim', 'sim.id', '=', 's.simulation_id')
            ->join('teams as t', 't.id', '=', 'm.winner_id')
            ->join('regions as r', 'r.id', '=', 't.region_id')
            ->where('sim.status', 'finished')
            ->whereNull('s.region_id');

        $this->applyInternationalFinalsFilter($rows);

        $rows = $rows->select(
            't.id',
            't.code',
            't.name',
            't.rating',
            't.logo_path',
            'r.code as region_code',
            DB::raw('COUNT(*) as titles')
        )
            ->groupBy('t.id', 't.code', 't.name', 't.rating', 't.logo_path', 'r.code')
            ->orderByDesc('titles')
            ->orderByDesc('t.rating')
            ->limit(10)
            ->get();

        return $rows->map(function ($row) {
            $row->logo_url = $this->resolveLogoUrl($row->logo_path);

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateFinalsLost(): Collection
    {
        $rows = DB::table('matches as m')
            ->join('stages as s', 's.id', '=', 'm.stage_id')
            ->join('simulations as sim', 'sim.id', '=', 's.simulation_id')
            ->join('teams as t', 't.id', '=', DB::raw('CASE WHEN m.winner_id = m.team_a_id THEN m.team_b_id ELSE m.team_a_id END'))
            ->join('regions as r', 'r.id', '=', 't.region_id')
            ->where('sim.status', 'finished')
            ->whereNull('s.region_id')
            ->whereNotNull('m.winner_id');

        $this->applyInternationalFinalsFilter($rows);

        $rows = $rows->select(
            't.id',
            't.code',
            't.name',
            't.rating',
            't.logo_path',
            'r.code as region_code',
            DB::raw('COUNT(*) as finals_lost')
        )
            ->groupBy('t.id', 't.code', 't.name', 't.rating', 't.logo_path', 'r.code')
            ->orderByDesc('finals_lost')
            ->orderByDesc('t.rating')
            ->limit(10)
            ->get();

        return $rows->map(function ($row) {
            $row->logo_url = $this->resolveLogoUrl($row->logo_path);

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateRegionStrength(): Collection
    {
        $titlesByRegion = DB::table('matches as m')
            ->join('stages as s', 's.id', '=', 'm.stage_id')
            ->join('simulations as sim', 'sim.id', '=', 's.simulation_id')
            ->join('teams as t', 't.id', '=', 'm.winner_id')
            ->where('sim.status', 'finished')
            ->whereNull('s.region_id');

        $this->applyInternationalFinalsFilter($titlesByRegion);

        $titlesByRegion = $titlesByRegion->select('t.region_id', DB::raw('COUNT(*) as titles'))
            ->groupBy('t.region_id')
            ->pluck('titles', 'region_id');

        return Region::with('teams')
            ->orderByDesc('rating')
            ->get()
            ->map(function (Region $reg) use ($titlesByRegion) {
                $avgRating = $reg->teams->count() > 0 ? round($reg->teams->avg('rating'), 1) : 0;
                $maxRating = $reg->teams->max('rating') ?? 0;

                return (object) [
                    'id' => $reg->id,
                    'code' => $reg->code,
                    'name' => $reg->name,
                    'rating' => $reg->rating,
                    'team_count' => $reg->teams->count(),
                    'avg_rating' => $avgRating,
                    'max_rating' => $maxRating,
                    'titles' => (int) ($titlesByRegion[$reg->id] ?? 0),
                ];
            });
    }

    /**
     * Filter query to final matches of all international tournaments.
     */
    private function applyInternationalFinalsFilter(Builder $query): void
    {
        $query->where(function ($q) {
            $q->where(fn ($sub) => $sub->where('s.tournament', 'WORLDS')->where('m.bracket_slot', 'FINAL'))
                ->orWhere(fn ($sub) => $sub->where('s.tournament', 'MSI')->where('m.bracket_slot', 'GRAND-FINAL'))
                ->orWhere(fn ($sub) => $sub->where('s.tournament', 'FIRST_STAND')->where('m.bracket_slot', 'FINAL'))
                ->orWhere(fn ($sub) => $sub->where('s.tournament', 'EWC')->where('m.bracket_slot', 'FINAL'))
                ->orWhere(fn ($sub) => $sub->where('s.tournament', 'DCGI')->where('m.bracket_slot', 'FINAL'))
                ->orWhere(fn ($sub) => $sub->where('s.tournament', 'LI')->where('m.bracket_slot', 'FINAL'));
        });
    }

    private function resolveLogoUrl(?string $logoPath): ?string
    {
        if ($logoPath && file_exists(public_path('storage/'.$logoPath))) {
            return asset('storage/'.$logoPath);
        }

        return null;
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateRunWinners(int $runId, string $tournament, int $totalRuns): Collection
    {
        $rows = DB::table('monte_carlo_results as mcr')
            ->join('teams as t', 't.id', '=', 'mcr.team_id')
            ->join('regions as r', 'r.id', '=', 't.region_id')
            ->where('mcr.run_id', $runId)
            ->where('mcr.tournament', $tournament)
            ->where('mcr.titles', '>', 0)
            ->select(
                't.id',
                't.code',
                't.name',
                't.rating',
                't.logo_path',
                'r.code as region_code',
                'mcr.titles',
                'mcr.appearances',
                'mcr.advanced_count',
                'mcr.finals_count',
                'mcr.placement_sum'
            )
            ->orderByDesc('mcr.titles')
            ->orderByDesc('t.rating')
            ->get();

        $denom = max(1, $totalRuns);

        return $rows->map(function ($row) use ($denom) {
            $row->rate = round(($row->titles / $denom) * 100, 1);
            $row->logo_url = $this->resolveLogoUrl($row->logo_path);

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateRunInternationalTitles(int $runId): Collection
    {
        $rows = DB::table('monte_carlo_results as mcr')
            ->join('teams as t', 't.id', '=', 'mcr.team_id')
            ->join('regions as r', 'r.id', '=', 't.region_id')
            ->where('mcr.run_id', $runId)
            ->whereIn('mcr.tournament', ['WORLDS', 'MSI', 'FIRST_STAND', 'EWC', 'DCGI', 'LI'])
            ->select(
                't.id',
                't.code',
                't.name',
                't.rating',
                't.logo_path',
                'r.code as region_code',
                DB::raw('SUM(mcr.titles) as titles')
            )
            ->groupBy('t.id', 't.code', 't.name', 't.rating', 't.logo_path', 'r.code')
            ->havingRaw('SUM(mcr.titles) > 0')
            ->orderByDesc('titles')
            ->orderByDesc('t.rating')
            ->limit(10)
            ->get();

        return $rows->map(function ($row) {
            $row->logo_url = $this->resolveLogoUrl($row->logo_path);

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateRunFinalsLost(int $runId): Collection
    {
        $rows = DB::table('monte_carlo_results as mcr')
            ->join('teams as t', 't.id', '=', 'mcr.team_id')
            ->join('regions as r', 'r.id', '=', 't.region_id')
            ->where('mcr.run_id', $runId)
            ->whereIn('mcr.tournament', ['WORLDS', 'MSI', 'FIRST_STAND', 'EWC', 'DCGI', 'LI'])
            ->select(
                't.id',
                't.code',
                't.name',
                't.rating',
                't.logo_path',
                'r.code as region_code',
                DB::raw('SUM(mcr.finals_count - mcr.titles) as finals_lost')
            )
            ->groupBy('t.id', 't.code', 't.name', 't.rating', 't.logo_path', 'r.code')
            ->havingRaw('SUM(mcr.finals_count - mcr.titles) > 0')
            ->orderByDesc('finals_lost')
            ->orderByDesc('t.rating')
            ->limit(10)
            ->get();

        return $rows->map(function ($row) {
            $row->logo_url = $this->resolveLogoUrl($row->logo_path);

            return $row;
        });
    }

    /**
     * @return Collection<int, object>
     */
    private function aggregateRunRegionStrength(int $runId): Collection
    {
        $titlesByRegion = DB::table('monte_carlo_results as mcr')
            ->join('teams as t', 't.id', '=', 'mcr.team_id')
            ->where('mcr.run_id', $runId)
            ->whereIn('mcr.tournament', ['WORLDS', 'MSI', 'FIRST_STAND', 'EWC', 'DCGI', 'LI'])
            ->select('t.region_id', DB::raw('SUM(mcr.titles) as titles'))
            ->groupBy('t.region_id')
            ->pluck('titles', 'region_id');

        return Region::with('teams')
            ->orderByDesc('rating')
            ->get()
            ->map(function (Region $reg) use ($titlesByRegion) {
                $avgRating = $reg->teams->count() > 0 ? round($reg->teams->avg('rating'), 1) : 0;
                $maxRating = $reg->teams->max('rating') ?? 0;

                return (object) [
                    'id' => $reg->id,
                    'code' => $reg->code,
                    'name' => $reg->name,
                    'rating' => $reg->rating,
                    'team_count' => $reg->teams->count(),
                    'avg_rating' => $avgRating,
                    'max_rating' => $maxRating,
                    'titles' => (int) ($titlesByRegion[$reg->id] ?? 0),
                ];
            });
    }
}
