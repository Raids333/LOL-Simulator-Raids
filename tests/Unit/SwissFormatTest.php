<?php

namespace Tests\Unit;

use App\Models\GameMatch;
use App\Models\Region;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\Standing;
use App\Models\Team;
use App\Simulation\Formats\SwissFormat;
use App\Simulation\MatchEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SwissFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_worlds_swiss_full_schedule_invariants(): void
    {
        // Create 4 regions with 4 teams each -> 16 teams across 4 pools (1 per region in each pool)
        $pools = [1 => [], 2 => [], 3 => [], 4 => []];
        $teamsById = [];

        foreach (['LCK', 'LPL', 'LEC', 'LCS'] as $rIdx => $rCode) {
            $region = Region::create([
                'code' => $rCode,
                'name' => $rCode,
                'rating' => 1400 - ($rIdx * 50),
            ]);

            for ($p = 1; $p <= 4; $p++) {
                $team = Team::create([
                    'region_id' => $region->id,
                    'code' => $rCode.$p,
                    'name' => $rCode.' Seed '.$p,
                    'rating' => 1500 - ($p * 40) - ($rIdx * 20),
                    'is_guest' => false,
                ]);
                $pools[$p][] = $team;
                $teamsById[$team->id] = $team;
            }
        }

        $sim = Simulation::create(['seed' => 2026, 'status' => 'running']);
        $stage = Stage::create([
            'simulation_id' => $sim->id,
            'tournament' => 'WORLDS',
            'region_id' => null,
            'name' => 'Worlds 2026 - Swiss Stage',
            'format' => 'SWISS',
            'stage_order' => 601,
        ]);

        $swiss = new SwissFormat;
        $res = $swiss->run($stage, new MatchEngine(2026), ['pools' => $pools]);

        // 2 teams at 3-0, 3 teams at 3-1, 3 teams at 3-2 -> 8 qualified, 8 eliminated
        $this->assertCount(2, $res['qualified_3_0']);
        $this->assertCount(3, $res['qualified_3_1']);
        $this->assertCount(3, $res['qualified_3_2']);
        $this->assertCount(8, $res['eliminated']);

        // Total matches in 16-team Swiss = 8 (R1) + 8 (R2) + 8 (R3) + 6 (R4) + 3 (R5) = 33
        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(33, $matches);

        // Round 1: 8 Bo1 matches, no same-region matchup
        $r1Matches = $matches->where('round_name', 'Swiss Round 1');
        $this->assertCount(8, $r1Matches);
        foreach ($r1Matches as $m) {
            $this->assertSame(1, $m->best_of);
            $this->assertNotSame(
                $teamsById[$m->team_a_id]->region_id,
                $teamsById[$m->team_b_id]->region_id,
                'Swiss Round 1 must not pair same-region teams'
            );
        }

        // Elimination / advancement matches (2-0, 0-2, 2-1, 1-2, 2-2) must be Bo3; others Bo1
        foreach ($matches as $m) {
            if (preg_match('/\((2-0|0-2|2-1|1-2|2-2)\)/', $m->round_name)) {
                $this->assertSame(3, $m->best_of, "{$m->round_name} must be Bo3");
            } else {
                $this->assertSame(1, $m->best_of, "{$m->round_name} must be Bo1");
            }
        }

        // No rematches across the entire Swiss stage
        $seenPairs = [];
        foreach ($matches as $m) {
            $pair = min($m->team_a_id, $m->team_b_id).'-'.max($m->team_a_id, $m->team_b_id);
            $this->assertArrayNotHasKey($pair, $seenPairs, "Swiss rematch detected: {$pair}");
            $seenPairs[$pair] = true;
        }

        // Standings persisted for all 16 teams
        $standings = Standing::where('stage_id', $stage->id)->get();
        $this->assertCount(16, $standings);
        $this->assertSame(8, $standings->where('wins', 3)->count());
        $this->assertSame(8, $standings->where('losses', 3)->count());
    }
}
