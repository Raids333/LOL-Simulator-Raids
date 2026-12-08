<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class PlayInFormat implements StageFormat
{
    /**
     * LCK Split 3 Play-In (4 teams -> 2 advance, Bo5).
     * Expects $options['teams'] = ['legend5' => Team, 'rise1' => Team, 'rise2' => Team, 'rise3' => Team]
     *
     * @return array{qualifiers: array<int, Team>, eliminated: array<int, Team>}
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $bestOf = (int) ($options['best_of'] ?? 5);
        $teams = $options['teams'];

        $m1 = $this->play($stage, $engine, 'Play-In Round 1', 'PI-R1-M1', $teams['legend5'], $teams['rise1'], $bestOf, 'PLAYOFFS-5', 'PI-R2');
        $m2 = $this->play($stage, $engine, 'Play-In Round 1', 'PI-R1-M2', $teams['rise2'], $teams['rise3'], $bestOf, 'PI-R2', null);

        $r2 = $this->play($stage, $engine, 'Play-In Round 2', 'PI-R2', $m1['loser'], $m2['winner'], $bestOf, 'PLAYOFFS-6', null);

        return [
            'qualifiers' => [$m1['winner'], $r2['winner']],
            'eliminated' => [$m2['loser'], $r2['loser']],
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
