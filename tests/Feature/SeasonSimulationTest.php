<?php

namespace Tests\Feature;

use App\Models\ChampionshipPoint;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Qualification;
use App\Models\Region;
use App\Models\Stage;
use App\Models\Standing;
use App\Models\Team;
use App\Models\User;
use App\Simulation\SeasonOrchestrator;
use Tests\TestCase;

class SeasonSimulationTest extends TestCase
{
    public function test_full_season_simulation_invariants_and_web_routes(): void
    {
        /** @var SeasonOrchestrator $orchestrator */
        $orchestrator = app(SeasonOrchestrator::class);
        $sim = $orchestrator->runFullSeason(777777);

        try {
            $this->assertSame('finished', $sim->status);

            // 1. Check Split 1 regular season match counts (excluding any tie-breaks)
            $regions = Region::all()->keyBy('code');
            $expectedSplit1 = ['LCK' => 45, 'LPL' => 91, 'LEC' => 45, 'LCS' => 28, 'LCP' => 45, 'CBLOL' => 28];

            foreach ($expectedSplit1 as $code => $expectedCount) {
                $stage = Stage::where('simulation_id', $sim->id)
                    ->where('tournament', 'SPLIT1')
                    ->where('name', 'like', '%- Vòng bảng%')
                    ->where('region_id', $regions[$code]->id)
                    ->where('format', 'ROUND_ROBIN')
                    ->orderBy('stage_order')
                    ->firstOrFail();

                $nonTbCount = GameMatch::where('stage_id', $stage->id)
                    ->where('round_name', '!=', 'Tie-Break')
                    ->count();

                $this->assertSame($expectedCount, $nonTbCount, "Split 1 match count mismatch for {$code}");
            }

            // 1b. Lock-in 2026 (LI) invariants: SE 64 teams, 63 matches, Bo3->Bo5
            $liStages = Stage::where('simulation_id', $sim->id)->where('tournament', 'LI')->get();
            $this->assertSame(1, $liStages->count());

            $liStage = $liStages->first();
            $this->assertSame('SINGLE_ELIM_64', $liStage->format);
            $this->assertSame(64, $liStage->stageTeams()->count(), 'LI co dung 64 doi (60 chinh + 4 khach moi)');

            $liMatches = GameMatch::where('stage_id', $liStage->id)->get();
            $this->assertSame(63, $liMatches->count(), 'SE 64 = 32+16+8+4+2+1 = 63 tran');

            $byRound = $liMatches->groupBy('round_name');
            $this->assertSame(32, $byRound->get('Vòng 64')->count());
            $this->assertSame(16, $byRound->get('Vòng 32')->count());
            $this->assertSame(8, $byRound->get('Vòng 16')->count());
            $this->assertSame(4, $byRound->get('Tứ kết')->count());
            $this->assertSame(2, $byRound->get('Bán kết')->count());
            $this->assertSame(1, $byRound->get('Chung kết')->count());

            // Best of: R64/R32/R16 = Bo3, tu tu ket = Bo5
            $this->assertSame(3, $byRound->get('Vòng 64')->first()->best_of);
            $this->assertSame(3, $byRound->get('Vòng 32')->first()->best_of);
            $this->assertSame(3, $byRound->get('Vòng 16')->first()->best_of);
            $this->assertSame(5, $byRound->get('Tứ kết')->first()->best_of);
            $this->assertSame(5, $byRound->get('Bán kết')->first()->best_of);
            $this->assertSame(5, $byRound->get('Chung kết')->first()->best_of);

            // Guest teams (is_guest = 1) only ever play in Lock-in (4 guests: LR, NTH, FL, TGM)
            $guestIds = Team::where('is_guest', true)->pluck('id')->all();
            $this->assertCount(4, $guestIds, 'Phai co dung 4 doi khach moi Lock-in sau khi nang LCP len 10 doi');
            $this->assertSame(10, Team::where('region_id', $regions['LCP']->id)->where('is_guest', false)->count());
            $otherStageIds = Stage::where('simulation_id', $sim->id)
                ->where('tournament', '!=', 'LI')->pluck('id')->all();
            $this->assertSame(0, GameMatch::whereIn('stage_id', $otherStageIds)
                ->where(function ($q) use ($guestIds) {
                    $q->whereIn('team_a_id', $guestIds)->orWhereIn('team_b_id', $guestIds);
                })->count());

            // LI khong cho suat giai nao, khong cong Championship Points
            $this->assertSame(0, Qualification::where('simulation_id', $sim->id)->where('from_stage_id', $liStage->id)->count());
            $this->assertSame(0, Qualification::where('simulation_id', $sim->id)->where('to_tournament', 'LI')->count());

            // 2. Check International Qualification counts
            $this->assertSame(8, Qualification::where('simulation_id', $sim->id)->where('to_tournament', 'FIRST_STAND')->count());
            $this->assertSame(8, Qualification::where('simulation_id', $sim->id)->where('to_tournament', 'MSI')->count());
            $this->assertSame(19, Qualification::where('simulation_id', $sim->id)->where('to_tournament', 'WORLDS')->count());

            // 2b. EWC field is 16 teams seeded strictly by Split 2 Play-off results
            $ewcQuals = Qualification::where('simulation_id', $sim->id)
                ->where('to_tournament', 'EWC')
                ->get()
                ->keyBy('slot_label');
            $this->assertSame(16, $ewcQuals->count(), 'EWC must have exactly 16 teams');
            $this->assertCount(16, $ewcQuals->pluck('team_id')->unique(), 'EWC seeds must be 16 distinct teams');
            foreach (['LCK1', 'LCK2', 'LCK3', 'LPL1', 'LPL2', 'LPL3', 'LCP1', 'LCP2', 'LCP3', 'LEC1', 'LEC2', 'LCS1', 'LCS2', 'CBLOL1', 'CBLOL2'] as $ewcSlot) {
                $this->assertTrue($ewcQuals->has($ewcSlot), "Missing EWC slot {$ewcSlot}");
            }
            $msiChampionTeam = Qualification::where('simulation_id', $sim->id)
                ->where('to_tournament', 'MSI')
                ->exists();
            $this->assertTrue($ewcQuals->has('MSI 2026') || ! $msiChampionTeam);

            // Each region seed follows the Split 2 Play-off (Double Elim) finishing order.
            $poOrder = function (string $code) use ($sim, $regions): array {
                $stage = Stage::where('simulation_id', $sim->id)
                    ->where('tournament', 'SPLIT2')
                    ->where('region_id', $regions[$code]->id)
                    ->where('format', 'DOUBLE_ELIM')
                    ->orderByDesc('stage_order')
                    ->firstOrFail();
                $matches = $stage->matches()->orderBy('id')->get();
                $final = $matches->firstWhere('bracket_slot', 'GRAND-FINAL');
                $lastLoss = [];
                foreach ($matches as $m) {
                    $loser = $m->winner_id === $m->team_a_id ? $m->team_b_id : $m->team_a_id;
                    $lastLoss[$loser] = $m->id;
                }
                unset($lastLoss[$final->winner_id]);
                arsort($lastLoss);

                return array_merge([$final->winner_id], array_keys($lastLoss));
            };
            foreach (['LCK' => 3, 'LPL' => 3, 'LCP' => 3, 'LEC' => 2, 'LCS' => 2, 'CBLOL' => 2] as $code => $cap) {
                $order = array_values(array_filter(
                    $poOrder($code),
                    fn ($tid) => ! $ewcQuals->has('MSI 2026') || $ewcQuals['MSI 2026']->team_id !== $tid
                ));
                for ($i = 1; $i <= $cap; $i++) {
                    $this->assertSame(
                        $order[$i - 1],
                        $ewcQuals["{$code}{$i}"]->team_id,
                        "EWC {$code}{$i} must be the #{$i} Split 2 Play-off finisher"
                    );
                }
            }

            // EWC is never involved in Championship Points.
            $this->assertSame(0, ChampionshipPoint::where('simulation_id', $sim->id)
                ->where('split', 'EWC')
                ->count());

            // 3. Check Worlds Swiss Stage invariants (8 teams 3W, 8 teams 3L, no rematches)
            $swissStage = Stage::where('simulation_id', $sim->id)
                ->where('tournament', 'WORLDS')
                ->where('format', 'SWISS')
                ->firstOrFail();

            $swissStandings = Standing::where('stage_id', $swissStage->id)->get();
            $this->assertCount(16, $swissStandings);
            $this->assertSame(8, $swissStandings->where('wins', 3)->count());
            $this->assertSame(8, $swissStandings->where('losses', 3)->count());

            $swissMatches = GameMatch::where('stage_id', $swissStage->id)->get();
            $seenPairs = [];
            foreach ($swissMatches as $m) {
                $pair = min($m->team_a_id, $m->team_b_id).'-'.max($m->team_a_id, $m->team_b_id);
                $this->assertArrayNotHasKey($pair, $seenPairs, "Swiss rematch detected: {$pair}");
                $seenPairs[$pair] = true;
            }

            // 4. Check Championship Points for LCK, LPL, LCP, LEC, LCS, CBLOL and non-AQ Worlds seeds
            foreach (['LCK', 'LPL', 'LCP', 'LEC', 'LCS', 'CBLOL'] as $cpCode) {
                $cpCount = ChampionshipPoint::where('simulation_id', $sim->id)
                    ->whereHas('team', fn ($q) => $q->where('region_id', $regions[$cpCode]->id))
                    ->count();
                $this->assertGreaterThan(0, $cpCount, "Missing Championship Points for {$cpCode}");
            }

            $lckCpCount = ChampionshipPoint::where('simulation_id', $sim->id)
                ->whereHas('team', fn ($q) => $q->where('region_id', $regions['LCK']->id))
                ->count();
            $this->assertSame(30, $lckCpCount, 'LCK should record Championship Points for all 10 teams across 3 splits');

            $lcpCpCount = ChampionshipPoint::where('simulation_id', $sim->id)
                ->whereHas('team', fn ($q) => $q->where('region_id', $regions['LCP']->id))
                ->count();
            $this->assertSame(30, $lcpCpCount, 'LCP should record Championship Points for all 10 teams across 3 splits');

            foreach (['DFM', 'FAK'] as $lcpNewCode) {
                $teamCpCount = ChampionshipPoint::where('simulation_id', $sim->id)
                    ->whereHas('team', fn ($q) => $q->where('code', $lcpNewCode))
                    ->count();
                $this->assertSame(3, $teamCpCount, "{$lcpNewCode} must record CP across all 3 LCP splits");
            }

            $worldsQuals = Qualification::where('simulation_id', $sim->id)
                ->where('to_tournament', 'WORLDS')
                ->get()
                ->keyBy('slot_label');
            $lckWorldsIds = [
                $worldsQuals['LCK1']->team_id,
                $worldsQuals['LCK2']->team_id,
                $worldsQuals['LCK3']->team_id,
                $worldsQuals['LCK4']->team_id,
            ];
            $this->assertCount(4, array_unique($lckWorldsIds), 'LCK Worlds seeds 1-4 must be 4 distinct teams');
            $this->assertNotSame($worldsQuals['LEC1']->team_id, $worldsQuals['LEC3']->team_id);
            $this->assertNotSame($worldsQuals['LEC2']->team_id, $worldsQuals['LEC3']->team_id);
            $this->assertNotSame($worldsQuals['LCS1']->team_id, $worldsQuals['LCS3']->team_id);
            $this->assertNotSame($worldsQuals['LCS2']->team_id, $worldsQuals['LCS3']->team_id);
            $this->assertNotSame($worldsQuals['CBLOL1']->team_id, $worldsQuals['CBLOL2']->team_id);

            // 5. Check Web Routes return 200 and SVG bracket renders
            $this->get('/?sim_id='.$sim->id)->assertStatus(200);
            $this->get('/teams')->assertStatus(200);
            $this->get('/compare')->assertStatus(200)->assertSee('Best of 5 (Bo5)');
            $this->get('/players')->assertStatus(200);
            $this->get('/statistics')->assertStatus(200)->assertSee('So sánh sức mạnh theo khu vực');
            $this->get(route('simulations.regional', $sim->id))->assertStatus(200)->assertSee('svg-match-node')->assertSee('Championship Points — LCK');
            $this->get(route('simulations.international', $sim->id))->assertStatus(200)->assertSee('svg-match-node');
            $this->get(route('simulations.matches', $sim->id))->assertStatus(200);
        } finally {
            $sim->delete();
        }
    }

    public function test_player_crud_workflow(): void
    {
        $team = Team::where('code', 'T1')->firstOrFail();
        $admin = User::where('role', User::ROLE_ADMIN)->first() ?? User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->post(route('players.store'), [
            'team_id' => $team->id,
            'nickname' => 'TestFaker99',
            'full_name' => 'Lee Test',
            'role' => 'MID',
            'is_starter' => '1',
        ])->assertRedirect();

        $player = Player::where('team_id', $team->id)->where('nickname', 'TestFaker99')->firstOrFail();

        try {
            $this->actingAs($admin)->patch(route('players.update', $player->id), [
                'nickname' => 'TestFaker99Updated',
                'full_name' => 'Lee Updated',
                'role' => 'TOP',
            ])->assertRedirect();

            $player->refresh();
            $this->assertSame('TestFaker99Updated', $player->nickname);
            $this->assertSame('TOP', $player->role);
            $this->assertFalse($player->is_starter);
        } finally {
            $this->actingAs($admin)->delete(route('players.destroy', $player->id))->assertRedirect();
            $this->assertDatabaseMissing('players', ['id' => $player->id]);
        }
    }
}
