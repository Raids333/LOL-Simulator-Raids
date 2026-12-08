<?php

namespace Tests\Unit;

use App\Models\GameMatch;
use App\Models\Region;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Formats\DcgiSwissFormat;
use App\Simulation\MatchEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DcgiSwissFormatTest extends TestCase
{
    use RefreshDatabase;

    private function seedRegionsAndDcgiTeams(): array
    {
        $counts = ['LPL' => 3, 'LCK' => 3, 'LCS' => 2, 'LEC' => 2, 'LCP' => 1, 'CBLOL' => 1];
        $teams = [];
        $idx = 1;
        foreach ($counts as $code => $count) {
            $region = Region::create([
                'code' => $code,
                'name' => $code,
                'rating' => 1200,
            ]);
            for ($i = 1; $i <= $count; $i++) {
                $teams[] = Team::create([
                    'region_id' => $region->id,
                    'code' => $code.$i,
                    'name' => $code.' Team '.$i,
                    'rating' => 1300 - ($idx * 10),
                    'is_guest' => false,
                ]);
                $idx++;
            }
        }

        return $teams;
    }

    public function test_dcgi_swiss_produces_8_qualified_and_4_eliminated_without_rematches(): void
    {
        $teams = $this->seedRegionsAndDcgiTeams();
        $sim = Simulation::create(['seed' => 12345, 'status' => 'running']);
        $stage = Stage::create([
            'simulation_id' => $sim->id,
            'tournament' => 'DCGI',
            'region_id' => null,
            'name' => 'DCGI 2026 - Swiss Stage',
            'format' => 'DCGI_SWISS',
            'stage_order' => 700,
        ]);

        $format = new DcgiSwissFormat;
        $engine = new MatchEngine(12345);
        $result = $format->run($stage, $engine, ['teams' => $teams]);

        $this->assertCount(3, $result['qualified_2_0']);
        $this->assertCount(3, $result['qualified_2_1']);
        $this->assertCount(2, $result['qualified_2_2']);
        $this->assertCount(4, $result['eliminated']);

        // Round 1: no same-region matchup
        $r1Matches = GameMatch::where('stage_id', $stage->id)
            ->where('round_name', 'DCGI Swiss Round 1')
            ->get();
        $this->assertCount(6, $r1Matches);
        $teamsById = collect($teams)->keyBy('id');
        foreach ($r1Matches as $m) {
            $this->assertNotSame(
                $teamsById[$m->team_a_id]->region_id,
                $teamsById[$m->team_b_id]->region_id,
                'Round 1 must not pair same-region teams'
            );
        }

        // Round 4: exactly 2 matches (4 teams at 1-2)
        $r4Matches = GameMatch::where('stage_id', $stage->id)
            ->where('round_name', 'like', 'DCGI Swiss Round 4%')
            ->get();
        $this->assertCount(2, $r4Matches);
    }

    public function test_dcgi_swiss_zero_two_triangular_three_way_tie_triggers_tiebreak_bo3(): void
    {
        $teams = $this->seedRegionsAndDcgiTeams();
        $sim = Simulation::create(['seed' => 999, 'status' => 'running']);
        $stage = Stage::create([
            'simulation_id' => $sim->id,
            'tournament' => 'DCGI',
            'region_id' => null,
            'name' => 'DCGI 2026 - Swiss Stage',
            'format' => 'DCGI_SWISS',
            'stage_order' => 700,
        ]);

        // Deterministic MatchEngine that forces a 1-1-1 tie with identical 2-1 / 1-2 scores
        // in the Round 3 0-2 triangular, so the Bo3 tie-break MUST trigger.
        $engine = new class(999) extends MatchEngine
        {
            private int $triMatchCount = 0;

            public function simulateMatch(Team $teamA, Team $teamB, int $bestOf = 3): array
            {
                // Detect triangular matches by checking if both teams have already lost twice?
                // Simpler: use parent normally, except for matches 13, 14, 15 (the 3 triangular matches:
                // R1 = 6 matches, R2 = 6 matches -> matches 1..12, then 0-2 triangular is first in R3 = matches 13..15).
                $this->triMatchCount++;
                if ($this->triMatchCount === 13) {
                    // Pair 0: T0 vs T1 -> T0 wins 2-1
                    return ['score_a' => 2, 'score_b' => 1, 'winner_id' => $teamA->id, 'games' => []];
                }
                if ($this->triMatchCount === 14) {
                    // Pair 1: T0 vs T2 -> T2 wins 2-1
                    return ['score_a' => 1, 'score_b' => 2, 'winner_id' => $teamB->id, 'games' => []];
                }
                if ($this->triMatchCount === 15) {
                    // Pair 2: T1 vs T2 -> T1 wins 2-1
                    return ['score_a' => 2, 'score_b' => 1, 'winner_id' => $teamA->id, 'games' => []];
                }

                return parent::simulateMatch($teamA, $teamB, $bestOf);
            }
        };

        $format = new DcgiSwissFormat;
        $result = $format->run($stage, $engine, ['teams' => $teams]);

        $tieBreakMatches = GameMatch::where('stage_id', $stage->id)
            ->where('round_name', 'DCGI Tie-break Vòng 3')
            ->get();

        $this->assertCount(2, $tieBreakMatches, '3-way 1-1 tie with equal game diff must play TB-1 and TB-2 Bo3');
        $this->assertCount(8, array_merge($result['qualified_2_0'], $result['qualified_2_1'], $result['qualified_2_2']));
        $this->assertCount(4, $result['eliminated']);
    }
}
