<?php

namespace Tests\Unit;

use App\Models\GameMatch;
use App\Models\Region;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Formats\DoubleEliminationFormat;
use App\Simulation\MatchEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoubleEliminationFormatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, Team> 1-indexed seeded teams
     */
    private function createSeededTeams(int $count): array
    {
        $region = Region::create([
            'code' => 'TEST',
            'name' => 'Test Region',
            'rating' => 1300,
        ]);

        $teams = [];
        for ($i = 1; $i <= $count; $i++) {
            $teams[$i] = Team::create([
                'region_id' => $region->id,
                'code' => 'T'.$i,
                'name' => 'Team '.$i,
                'rating' => 1500 - ($i * 25),
                'is_guest' => false,
            ]);
        }

        return $teams;
    }

    private function createStage(string $format = 'DOUBLE_ELIM'): Stage
    {
        $sim = Simulation::create(['seed' => 4242, 'status' => 'running']);

        return Stage::create([
            'simulation_id' => $sim->id,
            'tournament' => 'SPLIT1',
            'region_id' => null,
            'name' => 'Test Playoffs',
            'format' => $format,
            'stage_order' => 10,
        ]);
    }

    public function test_de_8_standard_bracket_structure_and_placements(): void
    {
        $teams = $this->createSeededTeams(8);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(101), [
            'variant' => 'de_8_standard',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(14, $matches);
        $this->assertCount(8, $res['placements']);
        $this->assertSame(range(1, 8), array_values($res['placements']));
        $this->assertCount(8, array_unique($res['ordered_team_ids']));

        $gf = $matches->firstWhere('bracket_slot', 'GRAND-FINAL');
        $this->assertNotNull($gf);
        $this->assertSame($res['ordered_team_ids'][0], $gf->winner_id);
        $this->assertSame(5, $gf->best_of);
    }

    public function test_de_6_bye_bracket_structure_and_dynamic_reseeding(): void
    {
        $teams = $this->createSeededTeams(6);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(202), [
            'variant' => 'de_6_bye',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(10, $matches);
        $this->assertSame(range(1, 6), array_values($res['placements']));

        // Seed 1 & Seed 2 must start in UB-R2-M1 and UB-R2-M2
        $ubSf1 = $matches->firstWhere('bracket_slot', 'UB-R2-M1');
        $ubSf2 = $matches->firstWhere('bracket_slot', 'UB-R2-M2');
        $this->assertSame($teams[1]->id, $ubSf1->team_a_id);
        $this->assertSame($teams[2]->id, $ubSf2->team_a_id);

        // Seed 1 faces the lower-seeded (higher seed number) UB R1 winner
        $ubR1M1 = $matches->firstWhere('bracket_slot', 'UB-R1-M1'); // 3 vs 6
        $ubR1M2 = $matches->firstWhere('bracket_slot', 'UB-R1-M2'); // 4 vs 5
        $seedById = [];
        foreach ($teams as $seed => $t) {
            $seedById[$t->id] = $seed;
        }
        $this->assertGreaterThan(
            $seedById[$ubSf2->team_b_id],
            $seedById[$ubSf1->team_b_id],
            'Seed 1 must face the lower-seeded (larger seed number) UB R1 winner'
        );
        $this->assertContains($ubSf1->team_b_id, [$ubR1M1->winner_id, $ubR1M2->winner_id]);
    }

    public function test_de_6_lb_start_places_seeds_5_and_6_in_lower_bracket(): void
    {
        $teams = $this->createSeededTeams(6);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(303), [
            'variant' => 'de_6_lb_start',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(8, $matches);
        $this->assertSame(range(1, 6), array_values($res['placements']));

        $lb1 = $matches->firstWhere('bracket_slot', 'LB-R1-M1');
        $lb2 = $matches->firstWhere('bracket_slot', 'LB-R1-M2');
        $this->assertSame($teams[5]->id, $lb1->team_b_id);
        $this->assertSame($teams[6]->id, $lb2->team_b_id);
    }

    public function test_de_6_lcp_knockout_r1_and_4_team_double_elim(): void
    {
        $teams = $this->createSeededTeams(6);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(404), [
            'variant' => 'de_6_lcp',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(8, $matches);
        $this->assertSame(range(1, 6), array_values($res['placements']));

        // KO R1 losers must be eliminated immediately at 5th & 6th
        $ko1 = $matches->firstWhere('bracket_slot', 'KO-R1-M1');
        $ko2 = $matches->firstWhere('bracket_slot', 'KO-R1-M2');
        $ko1Loser = $ko1->winner_id === $ko1->team_a_id ? $ko1->team_b_id : $ko1->team_a_id;
        $ko2Loser = $ko2->winner_id === $ko2->team_a_id ? $ko2->team_b_id : $ko2->team_a_id;
        $this->assertSame(5, $res['placements'][$ko1Loser]);
        $this->assertSame(6, $res['placements'][$ko2Loser]);
    }

    public function test_de_lck_split2_gauntlet_hybrid_bracket(): void
    {
        $teams = $this->createSeededTeams(6);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(505), [
            'variant' => 'de_lck_split2',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(6, $matches);
        $this->assertSame(range(1, 6), array_values($res['placements']));

        $r1 = $matches->firstWhere('bracket_slot', 'R1');
        $r3 = $matches->firstWhere('bracket_slot', 'R3');
        $this->assertSame($teams[5]->id, $r1->team_a_id);
        $this->assertSame($teams[6]->id, $r1->team_b_id);
        $this->assertSame($teams[1]->id, $r3->team_a_id);
        $this->assertSame($teams[2]->id, $r3->team_b_id);
    }

    public function test_de_8_lpl_split3_byes_and_knights_rivals_lb_entry(): void
    {
        $teams = $this->createSeededTeams(8);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(606), [
            'variant' => 'de_8_lpl_split3',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(12, $matches);
        $this->assertSame(range(1, 8), array_values($res['placements']));

        $ubSf1 = $matches->firstWhere('bracket_slot', 'UB-SF-M1');
        $ubSf2 = $matches->firstWhere('bracket_slot', 'UB-SF-M2');
        $lb1 = $matches->firstWhere('bracket_slot', 'LB-R1-M1');
        $lb2 = $matches->firstWhere('bracket_slot', 'LB-R1-M2');
        $this->assertSame($teams[1]->id, $ubSf1->team_a_id);
        $this->assertSame($teams[2]->id, $ubSf2->team_a_id);
        $this->assertSame($teams[7]->id, $lb1->team_b_id);
        $this->assertSame($teams[8]->id, $lb2->team_b_id);
    }

    public function test_de_4_playin_bracket(): void
    {
        $teams = $this->createSeededTeams(4);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $res = $format->run($stage, new MatchEngine(707), [
            'variant' => 'de_4_playin',
            'seeded_teams' => $teams,
            'best_of' => 5,
        ]);

        $matches = GameMatch::where('stage_id', $stage->id)->get();
        $this->assertCount(6, $matches);
        $this->assertSame(range(1, 4), array_values($res['placements']));
    }

    public function test_unknown_variant_throws_invalid_argument(): void
    {
        $teams = $this->createSeededTeams(4);
        $stage = $this->createStage();
        $format = new DoubleEliminationFormat;

        $this->expectException(\InvalidArgumentException::class);
        $format->run($stage, new MatchEngine(1), [
            'variant' => 'non_existent_variant',
            'seeded_teams' => $teams,
        ]);
    }
}
