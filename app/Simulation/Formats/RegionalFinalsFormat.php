<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class RegionalFinalsFormat implements StageFormat
{
    /**
     * LPL Split 3 Regional Finals (Top 3-6 by Championship Points -> Seed 3 & Seed 4 Worlds).
     * Expects $options['teams'] = [3 => Team, 4 => Team, 5 => Team, 6 => Team]
     *
     * @return array{seed3: Team, seed4: Team}
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $bestOf = (int) ($options['best_of'] ?? 5);
        $teams = $options['teams'];

        $r1 = $this->play($stage, $engine, 'Regional Finals Round 1', 'RF-R1', $teams[3], $teams[4], $bestOf, 'WORLDS-3', 'RF-FINAL');
        $r2 = $this->play($stage, $engine, 'Regional Finals Round 2', 'RF-R2', $teams[5], $teams[6], $bestOf, 'RF-FINAL', null);
        $final = $this->play($stage, $engine, 'Regional Finals Decider', 'RF-FINAL', $r1['loser'], $r2['winner'], $bestOf, 'WORLDS-4', null);

        return [
            'seed3' => $r1['winner'],
            'seed4' => $final['winner'],
        ];
    }

    /**
     * @return array{winner: Team, loser: Team}
     */
    private function play(
        Stage $stage,
        MatchEngine $engine,
        string $roundName,
        string $slot,
        Team $teamA,
        Team $teamB,
        int $bestOf,
        ?string $winnerNext,
        ?string $loserNext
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
            'winner_next_slot' => $winnerNext,
            'loser_next_slot' => $loserNext,
        ]);

        return $res['winner_id'] === $teamA->id
            ? ['winner' => $teamA, 'loser' => $teamB]
            : ['winner' => $teamB, 'loser' => $teamA];
    }
}
