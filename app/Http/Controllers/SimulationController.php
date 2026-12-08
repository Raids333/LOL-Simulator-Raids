<?php

namespace App\Http\Controllers;

use App\Models\ChampionshipPoint;
use App\Models\GameMatch;
use App\Models\Qualification;
use App\Models\Region;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\SeasonOrchestrator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SimulationController extends Controller
{
    public function index(Request $request): View
    {
        $simulations = Simulation::orderByDesc('id')->limit(30)->get();
        $simId = $request->query('sim_id');
        $currentSim = $simId
            ? Simulation::find($simId)
            : $simulations->first();

        $summary = null;
        if ($currentSim) {
            $summary = $this->buildSummary($currentSim);
        }

        return view('simulations.index', [
            'simulations' => $simulations,
            'currentSim' => $currentSim,
            'summary' => $summary,
        ]);
    }

    public function store(Request $request, SeasonOrchestrator $orchestrator): RedirectResponse
    {
        $validated = $request->validate([
            'seed' => ['nullable', 'integer', 'min:1', 'max:2000000000'],
            'mode' => ['required', 'in:full,step'],
        ]);

        $seed = isset($validated['seed']) && $validated['seed'] !== ''
            ? (int) $validated['seed']
            : null;

        if ($validated['mode'] === 'full') {
            $sim = $orchestrator->runFullSeason($seed);

            return redirect()->route('home', ['sim_id' => $sim->id])
                ->with('success', "Đã mô phỏng trọn vẹn mùa giải 2026 (Seed: {$sim->seed}).");
        }

        $sim = $orchestrator->createSimulation($seed);

        return redirect()->route('home', ['sim_id' => $sim->id])
            ->with('success', "Đã tạo mô phỏng #{$sim->id} (Seed: {$sim->seed}). Nhấn 'Chạy bước tiếp theo' để bắt đầu.");
    }

    public function step(Simulation $simulation, SeasonOrchestrator $orchestrator): RedirectResponse
    {
        $executed = $orchestrator->runNextStep($simulation);

        if ($executed === null) {
            return redirect()->route('home', ['sim_id' => $simulation->id])
                ->with('info', 'Mô phỏng này đã hoàn thành toàn bộ mùa giải.');
        }

        return redirect()->route('home', ['sim_id' => $simulation->id])
            ->with('success', "Đã hoàn thành giai đoạn: {$executed}.");
    }

    public function destroy(Simulation $simulation): RedirectResponse
    {
        $simulation->delete();

        return redirect()->route('home')
            ->with('success', 'Đã xóa phiên mô phỏng.');
    }

    public function regional(Request $request, Simulation $simulation): View
    {
        $regions = Region::orderBy('id')->get();
        $regionCode = $request->query('region', 'LCK');
        $split = $request->query('split', 'SPLIT1');

        $selectedRegion = $regions->firstWhere('code', $regionCode) ?? $regions->first();

        $stages = Stage::with([
            'standings.team.region',
            'matches.teamA',
            'matches.teamB',
            'matches.winner',
            'stageTeams.team',
        ])
            ->where('simulation_id', $simulation->id)
            ->where('tournament', $split)
            ->where('region_id', $selectedRegion->id)
            ->orderBy('stage_order')
            ->get();

        $qualifications = Qualification::with(['team', 'fromStage'])
            ->where('simulation_id', $simulation->id)
            ->whereIn('from_stage_id', $stages->pluck('id'))
            ->get();

        $championshipPoints = collect();
        if (in_array($selectedRegion->code, ['LCK', 'LPL', 'LCP', 'LEC', 'LCS', 'CBLOL'], true)) {
            $championshipPoints = ChampionshipPoint::with('team')
                ->where('simulation_id', $simulation->id)
                ->whereHas('team', fn ($q) => $q->where('region_id', $selectedRegion->id))
                ->get()
                ->groupBy('team_id')
                ->map(function ($rows) {
                    $team = $rows->first()->team;
                    $bySplit = $rows->keyBy('split');
                    $s1 = $bySplit->get('SPLIT1')?->points ?? 0;
                    $s2 = $bySplit->get('SPLIT2')?->points ?? 0;
                    $s3 = $bySplit->get('SPLIT3')?->points ?? 0;

                    return [
                        'team' => $team,
                        'SPLIT1' => $s1,
                        'SPLIT2' => $s2,
                        'SPLIT3' => $s3,
                        'total' => $s1 + $s2 + $s3,
                    ];
                })
                ->sortByDesc('total')
                ->values();
        }

        return view('simulations.regional', [
            'simulation' => $simulation,
            'regions' => $regions,
            'selectedRegion' => $selectedRegion,
            'split' => $split,
            'stages' => $stages,
            'qualifications' => $qualifications,
            'championshipPoints' => $championshipPoints,
        ]);
    }

    public function international(Request $request, Simulation $simulation): View
    {
        $tournament = $request->query('tournament', 'WORLDS');
        if (! in_array($tournament, ['LI', 'FIRST_STAND', 'MSI', 'EWC', 'WORLDS', 'DCGI'], true)) {
            $tournament = 'WORLDS';
        }

        $stages = Stage::with([
            'standings.team.region',
            'matches.teamA.region',
            'matches.teamB.region',
            'matches.winner',
            'stageTeams.team.region',
        ])
            ->where('simulation_id', $simulation->id)
            ->where('tournament', $tournament)
            ->orderBy('stage_order')
            ->get();

        $qualifications = Qualification::with('team.region')
            ->where('simulation_id', $simulation->id)
            ->where('to_tournament', $tournament)
            ->get();

        if ($qualifications->isEmpty() && $stages->isNotEmpty()) {
            $qualifications = $stages->first()->stageTeams
                ->sortBy('seed')
                ->values()
                ->map(fn ($st, $idx) => (object) [
                    'slot_label' => ($st->team->region?->code ?? 'TEAM').' #'.($st->seed ?? ($idx + 1)),
                    'team' => $st->team,
                ]);
        }

        return view('simulations.international', [
            'simulation' => $simulation,
            'tournament' => $tournament,
            'stages' => $stages,
            'qualifications' => $qualifications,
        ]);
    }

    public function matches(Request $request, Simulation $simulation): View
    {
        $tournament = $request->query('tournament');
        $teamId = $request->query('team_id');
        $regionId = $request->query('region_id');
        $bestOf = $request->query('best_of');
        $search = trim((string) $request->query('q', ''));

        $stageQuery = Stage::where('simulation_id', $simulation->id);
        if ($tournament) {
            $stageQuery->where('tournament', $tournament);
        }
        if ($regionId) {
            $stageQuery->where('region_id', $regionId);
        }
        $stageIds = $stageQuery->pluck('id');

        $matchesQuery = GameMatch::with([
            'stage:id,name,tournament,region_id',
            'stage.region:id,code',
            'teamA:id,code,name,rating,region_id,logo_path',
            'teamB:id,code,name,rating,region_id,logo_path',
            'winner:id,code',
        ])
            ->whereIn('stage_id', $stageIds)
            ->orderBy('id');

        if ($teamId) {
            $matchesQuery->where(function ($q) use ($teamId) {
                $q->where('team_a_id', $teamId)->orWhere('team_b_id', $teamId);
            });
        }

        if ($bestOf && in_array((int) $bestOf, [1, 3, 5], true)) {
            $matchesQuery->where('best_of', (int) $bestOf);
        }

        if ($search !== '') {
            $matchesQuery->where(function ($q) use ($search) {
                $q->where('round_name', 'like', "%{$search}%")
                    ->orWhere('bracket_slot', 'like', "%{$search}%");
            });
        }

        $matches = $matchesQuery->paginate(50)->withQueryString();

        return view('simulations.matches', [
            'simulation' => $simulation,
            'matches' => $matches,
            'regions' => Region::orderBy('id')->get(['id', 'code']),
            'teams' => Team::with('region:id,code')->orderBy('code')->get(['id', 'region_id', 'code', 'name']),
            'filters' => [
                'tournament' => $tournament,
                'team_id' => $teamId,
                'region_id' => $regionId,
                'best_of' => $bestOf,
                'q' => $search,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSummary(Simulation $sim): array
    {
        $stages = $sim->stages()->select(['id', 'tournament', 'stage_order'])->get();
        $completedTournaments = $stages->pluck('tournament')->unique()->values()->all();
        $stageIds = $stages->pluck('id');

        $koStageIdsByIntl = [];
        foreach (['LI', 'FIRST_STAND', 'MSI', 'EWC', 'WORLDS', 'DCGI'] as $intl) {
            $ko = $stages->where('tournament', $intl)->sortByDesc('stage_order')->first();
            if ($ko) {
                $koStageIdsByIntl[$intl] = $ko->id;
            }
        }

        $finalsByStage = empty($koStageIdsByIntl)
            ? collect()
            : GameMatch::with('winner:id,code,name,logo_path,rating')
                ->whereIn('stage_id', array_values($koStageIdsByIntl))
                ->whereIn('bracket_slot', ['FINAL', 'GRAND-FINAL'])
                ->get()
                ->keyBy('stage_id');

        $champions = [];
        foreach (['LI', 'FIRST_STAND', 'MSI', 'EWC', 'WORLDS', 'DCGI'] as $intl) {
            $koId = $koStageIdsByIntl[$intl] ?? null;
            $champions[$intl] = $koId ? $finalsByStage->get($koId)?->winner : null;
        }

        $totalMatches = $stageIds->isEmpty()
            ? 0
            : GameMatch::whereIn('stage_id', $stageIds)->count();

        $stepsOrder = ['LI', 'SPLIT1', 'FIRST_STAND', 'SPLIT2', 'MSI', 'EWC', 'SPLIT3', 'WORLDS', 'DCGI'];
        $nextStep = null;
        foreach ($stepsOrder as $s) {
            if (! in_array($s, $completedTournaments, true)) {
                $nextStep = $s;
                break;
            }
        }

        return [
            'completed_tournaments' => $completedTournaments,
            'next_step' => $nextStep,
            'champions' => $champions,
            'total_matches' => $totalMatches,
            'stages_count' => $stages->count(),
        ];
    }
}
