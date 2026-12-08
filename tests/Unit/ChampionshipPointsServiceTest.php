<?php

namespace Tests\Unit;

use App\Models\ChampionshipPoint;
use App\Models\Region;
use App\Models\Simulation;
use App\Models\Team;
use App\Simulation\Rules\ChampionshipPointsService;
use Database\Seeders\LolSimulatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChampionshipPointsServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LolSimulatorSeeder::class);
    }

    public function test_record_final_split_applies_region_rules_accurately(): void
    {
        $sim = Simulation::create(['seed' => 111, 'status' => 'running']);
        $lck = Region::where('code', 'LCK')->firstOrFail();
        $teams = Team::where('region_id', $lck->id)->where('is_guest', false)->orderBy('id')->get();

        // Assign places 1..10
        $teamIdToPlace = [];
        foreach ($teams as $idx => $team) {
            $teamIdToPlace[$team->id] = $idx + 1;
        }

        $service = new ChampionshipPointsService;
        $service->recordFinalSplit($sim, $lck->id, 'SPLIT1', $teamIdToPlace);

        $recorded = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('split', 'SPLIT1')
            ->pluck('points', 'team_id')
            ->all();

        $this->assertCount(10, $recorded);
        // Place 1 > Place 2 >= Place 3 >= ... >= 0
        $this->assertGreaterThan($recorded[$teams[1]->id], $recorded[$teams[0]->id]);
        $this->assertGreaterThanOrEqual(0, $recorded[$teams[9]->id]);
    }

    public function test_record_lcp_split_combines_regular_game_points_and_playoff_points(): void
    {
        $sim = Simulation::create(['seed' => 222, 'status' => 'running']);
        $lcp = Region::where('code', 'LCP')->firstOrFail();
        $teams = Team::where('region_id', $lcp->id)->where('is_guest', false)->orderBy('id')->get();
        $this->assertCount(10, $teams);

        $regularStats = [];
        $playoffPlaces = [];
        foreach ($teams as $idx => $team) {
            $rank = $idx + 1;
            $regularStats[$team->id] = ['rank' => $rank, 'game_wins' => 10 - $idx]; // 10..1 wins
            if ($rank <= 6) {
                $playoffPlaces[$team->id] = $rank;
            }
        }

        $service = new ChampionshipPointsService;

        // Split 1: multiplier x1; Rank 1 regular = 7 + 10*1 = 17; Playoff 1st = 20 => 37
        $service->recordLcpSplit($sim, 'SPLIT1', $regularStats, $playoffPlaces);
        $s1Top = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[0]->id)
            ->where('split', 'SPLIT1')
            ->value('points');
        $this->assertSame(37, (int) $s1Top);

        // Split 2: multiplier x2; Rank 1 regular = 7 + 10*2 = 27; Playoff 1st = 20 => 47
        $service->recordLcpSplit($sim, 'SPLIT2', $regularStats, $playoffPlaces);
        $s2Top = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[0]->id)
            ->where('split', 'SPLIT2')
            ->value('points');
        $this->assertSame(47, (int) $s2Top);

        // Split 3: multiplier x3; Rank 1 regular = 7 + 10*3 = 37; Playoff 1st = 300 => 337
        $service->recordLcpSplit($sim, 'SPLIT3', $regularStats, $playoffPlaces);
        $s3Top = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[0]->id)
            ->where('split', 'SPLIT3')
            ->value('points');
        $this->assertSame(337, (int) $s3Top);

        // Rank 7 (did not make playoffs): Split 1 regular = 1 + 4*1 = 5, playoff = 0 => 5
        $s1Rank7 = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[6]->id)
            ->where('split', 'SPLIT1')
            ->value('points');
        $this->assertSame(5, (int) $s1Rank7);

        // Rank 9 & 10 (did not make playoffs): 0 + game_wins * multiplier across all 3 splits
        $s1Rank9 = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[8]->id)
            ->where('split', 'SPLIT1')
            ->value('points');
        $this->assertSame(2, (int) $s1Rank9); // 0 + 2*1

        $s2Rank10 = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[9]->id)
            ->where('split', 'SPLIT2')
            ->value('points');
        $this->assertSame(2, (int) $s2Rank10); // 0 + 1*2

        $s3Rank10 = ChampionshipPoint::where('simulation_id', $sim->id)
            ->where('team_id', $teams[9]->id)
            ->where('split', 'SPLIT3')
            ->value('points');
        $this->assertSame(3, (int) $s3Rank10); // 0 + 1*3
    }

    public function test_get_total_points_by_region_tiebreaks_by_split3_then_rating(): void
    {
        $sim = Simulation::create(['seed' => 333, 'status' => 'running']);
        $lec = Region::where('code', 'LEC')->firstOrFail();
        $teams = Team::where('region_id', $lec->id)->where('is_guest', false)->orderBy('rating', 'desc')->get();

        // Give team[1] (lower rating) and team[0] (higher rating) identical total CP (100)
        ChampionshipPoint::create(['simulation_id' => $sim->id, 'team_id' => $teams[0]->id, 'split' => 'SPLIT1', 'points' => 100]);
        ChampionshipPoint::create(['simulation_id' => $sim->id, 'team_id' => $teams[1]->id, 'split' => 'SPLIT1', 'points' => 100]);
        ChampionshipPoint::create(['simulation_id' => $sim->id, 'team_id' => $teams[2]->id, 'split' => 'SPLIT1', 'points' => 150]);

        $service = new ChampionshipPointsService;

        // Without split3Placements, higher rating (team[0]) wins the tie at 100
        $orderedNoSplit3 = $service->getTotalPointsByRegion($sim->id, $lec->id);
        $this->assertSame([$teams[2]->id, $teams[0]->id, $teams[1]->id], array_keys($orderedNoSplit3));

        // With split3Placements where team[1] placed 2nd and team[0] placed 5th, team[1] wins tie-break
        $orderedWithSplit3 = $service->getTotalPointsByRegion($sim->id, $lec->id, [
            $teams[0]->id => 5,
            $teams[1]->id => 2,
            $teams[2]->id => 1,
        ]);
        $this->assertSame([$teams[2]->id, $teams[1]->id, $teams[0]->id], array_keys($orderedWithSplit3));
    }
}
