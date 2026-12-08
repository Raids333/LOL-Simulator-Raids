<?php

namespace Tests\Feature;

use App\Models\ChampionshipPoint;
use App\Models\GameMatch;
use App\Models\Qualification;
use App\Models\Region;
use App\Models\Stage;
use App\Simulation\SeasonOrchestrator;
use Database\Seeders\LolSimulatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SimulationAccuracyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LolSimulatorSeeder::class);
    }

    public function test_international_qualifications_and_championship_points_invariants(): void
    {
        /** @var SeasonOrchestrator $orchestrator */
        $orchestrator = app(SeasonOrchestrator::class);
        $sim = $orchestrator->runFullSeason(202601);

        $this->assertSame('finished', $sim->status);

        // 1. First Stand: 8 distinct teams (LCK 2, LPL 2, LEC 1, LCS 1, LCP 1, CBLOL 1)
        $fsQuals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'FIRST_STAND')
            ->get()
            ->keyBy('slot_label');
        $this->assertCount(8, $fsQuals);
        $this->assertCount(8, $fsQuals->pluck('team_id')->unique());
        foreach (['LCK1', 'LCK2', 'LPL1', 'LPL2', 'LEC1', 'LCS1', 'LCP1', 'CBLOL1'] as $slot) {
            $this->assertTrue($fsQuals->has($slot), "Missing First Stand slot {$slot}");
        }

        // 2. MSI: 8 distinct teams (LCK 2, LPL 2, LEC 1, LCS 1, LCP 1, CBLOL 1)
        $msiQuals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'MSI')
            ->get()
            ->keyBy('slot_label');
        $this->assertCount(8, $msiQuals);
        $this->assertCount(8, $msiQuals->pluck('team_id')->unique());
        foreach (['LCK1', 'LCK2', 'LPL1', 'LPL2', 'LEC1', 'LCS1', 'LCP1', 'CBLOL1'] as $slot) {
            $this->assertTrue($msiQuals->has($slot), "Missing MSI slot {$slot}");
        }

        // 3. EWC: 16 distinct teams (MSI Champion + 15 regional Split 2 playoff slots)
        $ewcQuals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'EWC')
            ->get()
            ->keyBy('slot_label');
        $this->assertCount(16, $ewcQuals);
        $this->assertCount(16, $ewcQuals->pluck('team_id')->unique());
        $this->assertTrue($ewcQuals->has('MSI 2026'));

        // 4. Worlds: 19 distinct teams (LCK 4, LPL 4, LEC 3, LCS 3, LCP 3, CBLOL 2)
        $worldsQuals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'WORLDS')
            ->get()
            ->keyBy('slot_label');
        $this->assertCount(19, $worldsQuals);
        $this->assertCount(19, $worldsQuals->pluck('team_id')->unique());
        foreach ([
            'LCK1', 'LCK2', 'LCK3', 'LCK4',
            'LPL1', 'LPL2', 'LPL3', 'LPL4',
            'LEC1', 'LEC2', 'LEC3',
            'LCS1', 'LCS2', 'LCS3',
            'LCP1', 'LCP2', 'LCP3',
            'CBLOL1', 'CBLOL2',
        ] as $slot) {
            $this->assertTrue($worldsQuals->has($slot), "Missing Worlds slot {$slot}");
        }

        // 5. DCGI: 12 distinct teams (LPL 3, LCK 3, LCS 2, LEC 2, LCP 1, CBLOL 1), NO overlap with Worlds
        $dcgiQuals = Qualification::where('simulation_id', $sim->id)
            ->where('to_tournament', 'DCGI')
            ->get()
            ->keyBy('slot_label');
        $this->assertCount(12, $dcgiQuals);
        $this->assertCount(12, $dcgiQuals->pluck('team_id')->unique());
        foreach ([
            'LPL1', 'LPL2', 'LPL3',
            'LCK1', 'LCK2', 'LCK3',
            'LCS1', 'LCS2',
            'LEC1', 'LEC2',
            'LCP1',
            'CBLOL1',
        ] as $slot) {
            $this->assertTrue($dcgiQuals->has($slot), "Missing DCGI slot {$slot}");
        }

        $worldsIds = $worldsQuals->pluck('team_id')->all();
        $dcgiIds = $dcgiQuals->pluck('team_id')->all();
        $this->assertEmpty(array_intersect($worldsIds, $dcgiIds), 'DCGI teams must not overlap with Worlds teams');

        // 6. Championship Points: all active teams across 6 regions have CP for SPLIT1, SPLIT2, SPLIT3
        // (LPL Split 3 has 12 teams: 8 Ascend + 4 Nirvana; bottom 2 from Split 2 sit out Split 3)
        $regions = Region::all()->keyBy('code');
        $expectedTeamCounts = ['LPL' => 14, 'LCK' => 10, 'LEC' => 10, 'LCS' => 8, 'LCP' => 10, 'CBLOL' => 8];
        foreach ($expectedTeamCounts as $code => $teamCount) {
            foreach (['SPLIT1', 'SPLIT2', 'SPLIT3'] as $split) {
                $expected = ($code === 'LPL' && $split === 'SPLIT3') ? 12 : $teamCount;
                $count = ChampionshipPoint::where('simulation_id', $sim->id)
                    ->where('split', $split)
                    ->whereHas('team', fn ($q) => $q->where('region_id', $regions[$code]->id))
                    ->count();
                $this->assertSame($expected, $count, "Expected {$expected} CP rows for {$code} {$split}");
            }
        }
    }

    public function test_seed_reproducibility_produces_identical_full_season_results(): void
    {
        /** @var SeasonOrchestrator $orchestrator */
        $orchestrator = app(SeasonOrchestrator::class);

        $simA = $orchestrator->runFullSeason(888888);
        $simB = $orchestrator->runFullSeason(888888);

        $snapshotMatches = function (int $simId): array {
            $stageIds = Stage::where('simulation_id', $simId)->orderBy('stage_order')->orderBy('id')->pluck('id');
            $rows = [];
            foreach ($stageIds as $idx => $stageId) {
                $matches = GameMatch::where('stage_id', $stageId)->orderBy('id')->get();
                foreach ($matches as $m) {
                    $rows[] = [
                        'stage_idx' => $idx,
                        'round_name' => $m->round_name,
                        'bracket_slot' => $m->bracket_slot,
                        'team_a_id' => $m->team_a_id,
                        'team_b_id' => $m->team_b_id,
                        'best_of' => $m->best_of,
                        'score_a' => $m->score_a,
                        'score_b' => $m->score_b,
                        'winner_id' => $m->winner_id,
                    ];
                }
            }

            return $rows;
        };

        $this->assertSame($snapshotMatches($simA->id), $snapshotMatches($simB->id), 'All matches must be identical for the same seed');

        $qualsA = Qualification::where('simulation_id', $simA->id)
            ->orderBy('to_tournament')->orderBy('slot_label')
            ->get(['to_tournament', 'slot_label', 'team_id'])->toArray();
        $qualsB = Qualification::where('simulation_id', $simB->id)
            ->orderBy('to_tournament')->orderBy('slot_label')
            ->get(['to_tournament', 'slot_label', 'team_id'])->toArray();
        $this->assertSame($qualsA, $qualsB, 'All qualifications must be identical for the same seed');

        $cpA = ChampionshipPoint::where('simulation_id', $simA->id)
            ->orderBy('split')->orderBy('team_id')
            ->get(['split', 'team_id', 'points'])->toArray();
        $cpB = ChampionshipPoint::where('simulation_id', $simB->id)
            ->orderBy('split')->orderBy('team_id')
            ->get(['split', 'team_id', 'points'])->toArray();
        $this->assertSame($cpA, $cpB, 'All championship points must be identical for the same seed');

        $resA = DB::table('simulation_results')
            ->where('simulation_id', $simA->id)
            ->orderBy('tournament')->orderBy('final_place')->orderBy('team_id')
            ->get(['tournament', 'team_id', 'final_place'])
            ->map(fn ($r) => (array) $r)
            ->all();
        $resB = DB::table('simulation_results')
            ->where('simulation_id', $simB->id)
            ->orderBy('tournament')->orderBy('final_place')->orderBy('team_id')
            ->get(['tournament', 'team_id', 'final_place'])
            ->map(fn ($r) => (array) $r)
            ->all();
        $this->assertSame($resA, $resB, 'All simulation results must be identical for the same seed');
    }
}
