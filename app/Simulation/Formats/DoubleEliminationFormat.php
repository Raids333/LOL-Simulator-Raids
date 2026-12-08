<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class DoubleEliminationFormat implements StageFormat
{
    /**
     * @param array{
     *   variant: string,
     *   seeded_teams: array<int, Team>,
     *   best_of?: int
     * } $options
     * @return array{placements: array<int, int>, ordered_team_ids: array<int, int>}
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $variant = $options['variant'] ?? 'de_8_standard';
        $bestOf = (int) ($options['best_of'] ?? 5);
        /** @var array<int, Team> $seededTeams 1-indexed [1 => Team, 2 => Team, ...] */
        $seededTeams = $options['seeded_teams'];

        return match ($variant) {
            'de_8_standard' => $this->runDe8Standard($stage, $engine, $seededTeams, $bestOf),
            'de_6_bye' => $this->runDe6Bye($stage, $engine, $seededTeams, $bestOf),
            'de_6_lb_start' => $this->runDe6LbStart($stage, $engine, $seededTeams, $bestOf),
            'de_6_lcp' => $this->runDe6Lcp($stage, $engine, $seededTeams, $bestOf),
            'de_lck_split2' => $this->runLckSplit2($stage, $engine, $seededTeams, $bestOf),
            'de_8_lpl_split3' => $this->runDe8LplSplit3($stage, $engine, $seededTeams, $bestOf),
            'de_4_playin' => $this->runDe4PlayIn($stage, $engine, $seededTeams, $bestOf),
            default => throw new \InvalidArgumentException("Unknown DoubleElimination variant: {$variant}"),
        };
    }

    /**
     * Play a single bracket match and persist it.
     *
     * @return array{winner: Team, loser: Team, winner_seed: int, loser_seed: int}
     */
    private function play(
        Stage $stage,
        MatchEngine $engine,
        string $roundName,
        string $slot,
        Team $teamA,
        int $seedA,
        Team $teamB,
        int $seedB,
        int $bestOf,
        ?string $winnerNextSlot = null,
        ?string $loserNextSlot = null
    ): array {
        $res = $engine->simulateMatch($teamA, $teamB, $bestOf);

        GameMatch::create([
            'stage_id' => $stage->id,
            'round_name' => $roundName,
            'bracket_slot' => $slot,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'best_of' => $bestOf,
            'score_a' => $res['score_a'],
            'score_b' => $res['score_b'],
            'winner_id' => $res['winner_id'],
            'winner_next_slot' => $winnerNextSlot,
            'loser_next_slot' => $loserNextSlot,
        ]);

        if ($res['winner_id'] === $teamA->id) {
            return ['winner' => $teamA, 'loser' => $teamB, 'winner_seed' => $seedA, 'loser_seed' => $seedB];
        }

        return ['winner' => $teamB, 'loser' => $teamA, 'winner_seed' => $seedB, 'loser_seed' => $seedA];
    }

    /**
     * Standard 8-team Double Elimination (LPL/LEC Split 1, LPL Split 2, MSI).
     *
     * @param  array<int, Team>  $s  1..8
     */
    private function runDe8Standard(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        // UB R1
        $ub1 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M1', $s[1], 1, $s[8], 8, $bo, 'UB-R2-M1', 'LB-R1-M1');
        $ub2 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M2', $s[4], 4, $s[5], 5, $bo, 'UB-R2-M1', 'LB-R1-M1');
        $ub3 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M3', $s[2], 2, $s[7], 7, $bo, 'UB-R2-M2', 'LB-R1-M2');
        $ub4 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M4', $s[3], 3, $s[6], 6, $bo, 'UB-R2-M2', 'LB-R1-M2');

        // UB R2
        $ubSf1 = $this->play($stage, $engine, 'Upper Bracket Semis', 'UB-R2-M1', $ub1['winner'], $ub1['winner_seed'], $ub2['winner'], $ub2['winner_seed'], $bo, 'UB-FINAL', 'LB-R2-M2');
        $ubSf2 = $this->play($stage, $engine, 'Upper Bracket Semis', 'UB-R2-M2', $ub3['winner'], $ub3['winner_seed'], $ub4['winner'], $ub4['winner_seed'], $bo, 'UB-FINAL', 'LB-R2-M1');

        // UB Final
        $ubF = $this->play($stage, $engine, 'Upper Bracket Final', 'UB-FINAL', $ubSf1['winner'], $ubSf1['winner_seed'], $ubSf2['winner'], $ubSf2['winner_seed'], $bo, 'GRAND-FINAL', 'LB-FINAL');

        // LB R1
        $lb1 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M1', $ub1['loser'], $ub1['loser_seed'], $ub2['loser'], $ub2['loser_seed'], $bo, 'LB-R2-M1', null);
        $lb2 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M2', $ub3['loser'], $ub3['loser_seed'], $ub4['loser'], $ub4['loser_seed'], $bo, 'LB-R2-M2', null);
        $placements[$lb1['loser']->id] = 7;
        $placements[$lb2['loser']->id] = 8;

        // LB R2 (cross-bracket)
        $lb2a = $this->play($stage, $engine, 'Lower Bracket R2', 'LB-R2-M1', $lb1['winner'], $lb1['winner_seed'], $ubSf2['loser'], $ubSf2['loser_seed'], $bo, 'LB-R3', null);
        $lb2b = $this->play($stage, $engine, 'Lower Bracket R2', 'LB-R2-M2', $lb2['winner'], $lb2['winner_seed'], $ubSf1['loser'], $ubSf1['loser_seed'], $bo, 'LB-R3', null);
        $placements[$lb2a['loser']->id] = 5;
        $placements[$lb2b['loser']->id] = 6;

        // LB R3 (LB Semis)
        $lb3 = $this->play($stage, $engine, 'Lower Bracket Semis', 'LB-R3', $lb2a['winner'], $lb2a['winner_seed'], $lb2b['winner'], $lb2b['winner_seed'], $bo, 'LB-FINAL', null);
        $placements[$lb3['loser']->id] = 4;

        // LB Final
        $lbF = $this->play($stage, $engine, 'Lower Bracket Final', 'LB-FINAL', $ubF['loser'], $ubF['loser_seed'], $lb3['winner'], $lb3['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$lbF['loser']->id] = 3;

        // Grand Final
        $gf = $this->play($stage, $engine, 'Grand Final', 'GRAND-FINAL', $ubF['winner'], $ubF['winner_seed'], $lbF['winner'], $lbF['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * 6-team Double Elimination with Seed 1 & 2 Bye to UB R2 (LCK Split 1, CBLOL, LCS/LCP Split 3, LCK Split 3).
     * Seed 1 faces lower-seeded UB R1 winner; Seed 2 faces higher-seeded UB R1 winner.
     *
     * @param  array<int, Team>  $s  1..6
     */
    private function runDe6Bye(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        // UB R1
        $ub1 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M1', $s[3], 3, $s[6], 6, $bo, 'UB-R2', 'LB-R1-M2');
        $ub2 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M2', $s[4], 4, $s[5], 5, $bo, 'UB-R2', 'LB-R1-M1');

        // Dynamic re-seeding: Seed 1 plays lower-seeded winner (larger seed number)
        if ($ub1['winner_seed'] > $ub2['winner_seed']) {
            $opp1 = ['team' => $ub1['winner'], 'seed' => $ub1['winner_seed']];
            $opp2 = ['team' => $ub2['winner'], 'seed' => $ub2['winner_seed']];
        } else {
            $opp1 = ['team' => $ub2['winner'], 'seed' => $ub2['winner_seed']];
            $opp2 = ['team' => $ub1['winner'], 'seed' => $ub1['winner_seed']];
        }

        // UB R2
        $ubSf1 = $this->play($stage, $engine, 'Upper Bracket Semis', 'UB-R2-M1', $s[1], 1, $opp1['team'], $opp1['seed'], $bo, 'UB-FINAL', 'LB-R1-M1');
        $ubSf2 = $this->play($stage, $engine, 'Upper Bracket Semis', 'UB-R2-M2', $s[2], 2, $opp2['team'], $opp2['seed'], $bo, 'UB-FINAL', 'LB-R1-M2');

        // UB Final
        $ubF = $this->play($stage, $engine, 'Upper Bracket Final', 'UB-FINAL', $ubSf1['winner'], $ubSf1['winner_seed'], $ubSf2['winner'], $ubSf2['winner_seed'], $bo, 'GRAND-FINAL', 'LB-FINAL');

        // LB R1 (UB R1 losers cross against UB R2 losers)
        $lb1 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M1', $ubSf1['loser'], $ubSf1['loser_seed'], $ub2['loser'], $ub2['loser_seed'], $bo, 'LB-R2', null);
        $lb2 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M2', $ubSf2['loser'], $ubSf2['loser_seed'], $ub1['loser'], $ub1['loser_seed'], $bo, 'LB-R2', null);
        $placements[$lb1['loser']->id] = 5;
        $placements[$lb2['loser']->id] = 6;

        // LB R2
        $lb3 = $this->play($stage, $engine, 'Lower Bracket R2', 'LB-R2', $lb1['winner'], $lb1['winner_seed'], $lb2['winner'], $lb2['winner_seed'], $bo, 'LB-FINAL', null);
        $placements[$lb3['loser']->id] = 4;

        // LB Final
        $lbF = $this->play($stage, $engine, 'Lower Bracket Final', 'LB-FINAL', $ubF['loser'], $ubF['loser_seed'], $lb3['winner'], $lb3['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$lbF['loser']->id] = 3;

        // Grand Final
        $gf = $this->play($stage, $engine, 'Grand Final', 'GRAND-FINAL', $ubF['winner'], $ubF['winner_seed'], $lbF['winner'], $lbF['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * 6-team Double Elimination where Seed 5 & 6 start in LB R1 (LCS Split 1/2, LEC Split 2/3).
     *
     * @param  array<int, Team>  $s  1..6
     */
    private function runDe6LbStart(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        // UB R1 (1v4, 2v3)
        $ub1 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M1', $s[1], 1, $s[4], 4, $bo, 'UB-FINAL', 'LB-R1-M1');
        $ub2 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M2', $s[2], 2, $s[3], 3, $bo, 'UB-FINAL', 'LB-R1-M2');

        // LB R1 (Seed 5 vs Loser(1v4), Seed 6 vs Loser(2v3))
        $lb1 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M1', $ub1['loser'], $ub1['loser_seed'], $s[5], 5, $bo, 'LB-R2', null);
        $lb2 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M2', $ub2['loser'], $ub2['loser_seed'], $s[6], 6, $bo, 'LB-R2', null);
        $placements[$lb1['loser']->id] = 5;
        $placements[$lb2['loser']->id] = 6;

        // UB Final
        $ubF = $this->play($stage, $engine, 'Upper Bracket Final', 'UB-FINAL', $ub1['winner'], $ub1['winner_seed'], $ub2['winner'], $ub2['winner_seed'], $bo, 'GRAND-FINAL', 'LB-FINAL');

        // LB R2
        $lb3 = $this->play($stage, $engine, 'Lower Bracket R2', 'LB-R2', $lb1['winner'], $lb1['winner_seed'], $lb2['winner'], $lb2['winner_seed'], $bo, 'LB-FINAL', null);
        $placements[$lb3['loser']->id] = 4;

        // LB Final
        $lbF = $this->play($stage, $engine, 'Lower Bracket Final', 'LB-FINAL', $ubF['loser'], $ubF['loser_seed'], $lb3['winner'], $lb3['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$lbF['loser']->id] = 3;

        // Grand Final
        $gf = $this->play($stage, $engine, 'Grand Final', 'GRAND-FINAL', $ubF['winner'], $ubF['winner_seed'], $lbF['winner'], $lbF['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * LCP Split 1/2: Round 1 (3v6, 4v5) are single-elim knockout; winners join Seed 1 & 2 in 4-team DE.
     *
     * @param  array<int, Team>  $s  1..6
     */
    private function runDe6Lcp(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        // Knockout R1
        $ko1 = $this->play($stage, $engine, 'Knockout R1', 'KO-R1-M1', $s[3], 3, $s[6], 6, $bo, 'UB-R2', null);
        $ko2 = $this->play($stage, $engine, 'Knockout R1', 'KO-R1-M2', $s[4], 4, $s[5], 5, $bo, 'UB-R2', null);
        $placements[$ko1['loser']->id] = 5;
        $placements[$ko2['loser']->id] = 6;

        // Dynamic seeding: Seed 1 plays lower-seeded winner
        if ($ko1['winner_seed'] > $ko2['winner_seed']) {
            $opp1 = ['team' => $ko1['winner'], 'seed' => $ko1['winner_seed']];
            $opp2 = ['team' => $ko2['winner'], 'seed' => $ko2['winner_seed']];
        } else {
            $opp1 = ['team' => $ko2['winner'], 'seed' => $ko2['winner_seed']];
            $opp2 = ['team' => $ko1['winner'], 'seed' => $ko1['winner_seed']];
        }

        // UB R2
        $ub1 = $this->play($stage, $engine, 'Upper Bracket R2', 'UB-R2-M1', $s[1], 1, $opp1['team'], $opp1['seed'], $bo, 'UB-FINAL', 'LB-R1');
        $ub2 = $this->play($stage, $engine, 'Upper Bracket R2', 'UB-R2-M2', $s[2], 2, $opp2['team'], $opp2['seed'], $bo, 'UB-FINAL', 'LB-R1');

        // UB Final & LB R1
        $ubF = $this->play($stage, $engine, 'Upper Bracket Final', 'UB-FINAL', $ub1['winner'], $ub1['winner_seed'], $ub2['winner'], $ub2['winner_seed'], $bo, 'GRAND-FINAL', 'LB-FINAL');
        $lb1 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1', $ub1['loser'], $ub1['loser_seed'], $ub2['loser'], $ub2['loser_seed'], $bo, 'LB-FINAL', null);
        $placements[$lb1['loser']->id] = 4;

        // LB Final
        $lbF = $this->play($stage, $engine, 'Lower Bracket Final', 'LB-FINAL', $ubF['loser'], $ubF['loser_seed'], $lb1['winner'], $lb1['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$lbF['loser']->id] = 3;

        // Grand Final
        $gf = $this->play($stage, $engine, 'Grand Final', 'GRAND-FINAL', $ubF['winner'], $ubF['winner_seed'], $lbF['winner'], $lbF['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * LCK Split 2 Playoffs (R1: 5v6, R2: 4vW(R1), R3: 1v2, R4: 3vW(R2), R5: L(R3)vW(R4), GF: W(R3)vW(R5)).
     *
     * @param  array<int, Team>  $s  1..6
     */
    private function runLckSplit2(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        $r1 = $this->play($stage, $engine, 'Round 1', 'R1', $s[5], 5, $s[6], 6, $bo, 'R2', null);
        $placements[$r1['loser']->id] = 6;

        $r2 = $this->play($stage, $engine, 'Round 2', 'R2', $s[4], 4, $r1['winner'], $r1['winner_seed'], $bo, 'R4', null);
        $placements[$r2['loser']->id] = 5;

        $r3 = $this->play($stage, $engine, 'Round 3 (Upper)', 'R3', $s[1], 1, $s[2], 2, $bo, 'GRAND-FINAL', 'R5');

        $r4 = $this->play($stage, $engine, 'Round 4', 'R4', $s[3], 3, $r2['winner'], $r2['winner_seed'], $bo, 'R5', null);
        $placements[$r4['loser']->id] = 4;

        $r5 = $this->play($stage, $engine, 'Round 5 (Lower Final)', 'R5', $r3['loser'], $r3['loser_seed'], $r4['winner'], $r4['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$r5['loser']->id] = 3;

        $gf = $this->play($stage, $engine, 'Grand Final', 'GRAND-FINAL', $r3['winner'], $r3['winner_seed'], $r5['winner'], $r5['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * LPL Split 3 Knockout Stage (8 teams):
     * Seed 1 & 2 bye to UB Semis; Seed 3-6 play UB QF; Seed 7-8 (KR winners) start in LB R1.
     *
     * @param  array<int, Team>  $s  1..8
     */
    private function runDe8LplSplit3(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        // UB QF (3v6, 4v5)
        $ubQf1 = $this->play($stage, $engine, 'Upper Bracket QF', 'UB-QF-M1', $s[3], 3, $s[6], 6, $bo, 'UB-SF', 'LB-R1-M2');
        $ubQf2 = $this->play($stage, $engine, 'Upper Bracket QF', 'UB-QF-M2', $s[4], 4, $s[5], 5, $bo, 'UB-SF', 'LB-R1-M1');

        // Dynamic seeding for UB SF: Seed 1 vs lower-seeded UB QF winner
        if ($ubQf1['winner_seed'] > $ubQf2['winner_seed']) {
            $opp1 = ['team' => $ubQf1['winner'], 'seed' => $ubQf1['winner_seed']];
            $opp2 = ['team' => $ubQf2['winner'], 'seed' => $ubQf2['winner_seed']];
        } else {
            $opp1 = ['team' => $ubQf2['winner'], 'seed' => $ubQf2['winner_seed']];
            $opp2 = ['team' => $ubQf1['winner'], 'seed' => $ubQf1['winner_seed']];
        }

        // UB SF
        $ubSf1 = $this->play($stage, $engine, 'Upper Bracket Semis', 'UB-SF-M1', $s[1], 1, $opp1['team'], $opp1['seed'], $bo, 'UB-FINAL', 'LB-R2-M2');
        $ubSf2 = $this->play($stage, $engine, 'Upper Bracket Semis', 'UB-SF-M2', $s[2], 2, $opp2['team'], $opp2['seed'], $bo, 'UB-FINAL', 'LB-R2-M1');

        // UB Final
        $ubF = $this->play($stage, $engine, 'Upper Bracket Final', 'UB-FINAL', $ubSf1['winner'], $ubSf1['winner_seed'], $ubSf2['winner'], $ubSf2['winner_seed'], $bo, 'GRAND-FINAL', 'LB-FINAL');

        // LB R1 (KR winners s[7], s[8] vs UB QF losers)
        $lb1 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M1', $ubQf2['loser'], $ubQf2['loser_seed'], $s[7], 7, $bo, 'LB-R2-M1', null);
        $lb2 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1-M2', $ubQf1['loser'], $ubQf1['loser_seed'], $s[8], 8, $bo, 'LB-R2-M2', null);
        $placements[$lb1['loser']->id] = 7;
        $placements[$lb2['loser']->id] = 8;

        // LB R2
        $lb2a = $this->play($stage, $engine, 'Lower Bracket R2', 'LB-R2-M1', $lb1['winner'], $lb1['winner_seed'], $ubSf2['loser'], $ubSf2['loser_seed'], $bo, 'LB-R3', null);
        $lb2b = $this->play($stage, $engine, 'Lower Bracket R2', 'LB-R2-M2', $lb2['winner'], $lb2['winner_seed'], $ubSf1['loser'], $ubSf1['loser_seed'], $bo, 'LB-R3', null);
        $placements[$lb2a['loser']->id] = 5;
        $placements[$lb2b['loser']->id] = 6;

        // LB R3 (LB Semis)
        $lb3 = $this->play($stage, $engine, 'Lower Bracket Semis', 'LB-R3', $lb2a['winner'], $lb2a['winner_seed'], $lb2b['winner'], $lb2b['winner_seed'], $bo, 'LB-FINAL', null);
        $placements[$lb3['loser']->id] = 4;

        // LB Final
        $lbF = $this->play($stage, $engine, 'Lower Bracket Final', 'LB-FINAL', $ubF['loser'], $ubF['loser_seed'], $lb3['winner'], $lb3['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$lbF['loser']->id] = 3;

        // Grand Final
        $gf = $this->play($stage, $engine, 'Grand Final', 'GRAND-FINAL', $ubF['winner'], $ubF['winner_seed'], $lbF['winner'], $lbF['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * 4-team Double Elimination (Worlds Play-In).
     *
     * @param  array<int, Team>  $s  1..4
     */
    private function runDe4PlayIn(Stage $stage, MatchEngine $engine, array $s, int $bo): array
    {
        $placements = [];

        $ub1 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M1', $s[1], 1, $s[4], 4, $bo, 'UB-FINAL', 'LB-R1');
        $ub2 = $this->play($stage, $engine, 'Upper Bracket R1', 'UB-R1-M2', $s[2], 2, $s[3], 3, $bo, 'UB-FINAL', 'LB-R1');

        $ubF = $this->play($stage, $engine, 'Upper Bracket Final', 'UB-FINAL', $ub1['winner'], $ub1['winner_seed'], $ub2['winner'], $ub2['winner_seed'], $bo, 'GRAND-FINAL', 'LB-FINAL');

        $lb1 = $this->play($stage, $engine, 'Lower Bracket R1', 'LB-R1', $ub1['loser'], $ub1['loser_seed'], $ub2['loser'], $ub2['loser_seed'], $bo, 'LB-FINAL', null);
        $placements[$lb1['loser']->id] = 4;

        $lbF = $this->play($stage, $engine, 'Lower Bracket Final', 'LB-FINAL', $ubF['loser'], $ubF['loser_seed'], $lb1['winner'], $lb1['winner_seed'], $bo, 'GRAND-FINAL', null);
        $placements[$lbF['loser']->id] = 3;

        $gf = $this->play($stage, $engine, 'Decider Final', 'GRAND-FINAL', $ubF['winner'], $ubF['winner_seed'], $lbF['winner'], $lbF['winner_seed'], $bo, null, null);
        $placements[$gf['winner']->id] = 1;
        $placements[$gf['loser']->id] = 2;

        return $this->finalize($placements);
    }

    /**
     * @param  array<int, int>  $placements  [team_id => place]
     * @return array{placements: array<int, int>, ordered_team_ids: array<int, int>}
     */
    private function finalize(array $placements): array
    {
        asort($placements);

        return [
            'placements' => $placements,
            'ordered_team_ids' => array_keys($placements),
        ];
    }
}
