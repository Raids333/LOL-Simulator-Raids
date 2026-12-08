<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class KnightsRivalsFormat implements StageFormat
{
    /**
     * @param array{
     *   mode: 'split2'|'split3',
     *   ascend: array<int, Team>,
     *   nirvana: array<int, Team>,
     *   best_of?: int
     * } $options
     * @return array{winners: array<int, Team>, losers: array<int, Team>}
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $mode = $options['mode'] ?? 'split2';
        $bestOf = (int) ($options['best_of'] ?? 5);
        $ascend = $options['ascend'];
        $nirvana = $options['nirvana'];

        if ($mode === 'split2') {
            // 4 single-elim Bo5 matches: Ascend 5vN4, 6vN3, 7vN2, 8vN1
            $pairs = [
                ['slot' => 'KR-M1', 'a' => $ascend[5], 'b' => $nirvana[4]],
                ['slot' => 'KR-M2', 'a' => $ascend[6], 'b' => $nirvana[3]],
                ['slot' => 'KR-M3', 'a' => $ascend[7], 'b' => $nirvana[2]],
                ['slot' => 'KR-M4', 'a' => $ascend[8], 'b' => $nirvana[1]],
            ];

            $winners = [];
            $losers = [];
            foreach ($pairs as $p) {
                $res = $this->play($stage, $engine, 'Knights Rivals', $p['slot'], $p['a'], $p['b'], $bestOf, 'KNOCKOUT', null);
                $winners[] = $res['winner'];
                $losers[] = $res['loser'];
            }

            return ['winners' => $winners, 'losers' => $losers];
        }

        // Split 3: 4 teams (Ascend 7, Ascend 8, Nirvana 1, Nirvana 2) -> 2 advance via Double Elim Bo5
        $m1 = $this->play($stage, $engine, "Knights' Rivals R1", 'KR-R1-M1', $ascend[7], $nirvana[2], $bestOf, 'KR-UB-FINAL', 'KR-LB-R1');
        $m2 = $this->play($stage, $engine, "Knights' Rivals R1", 'KR-R1-M2', $ascend[8], $nirvana[1], $bestOf, 'KR-UB-FINAL', 'KR-LB-R1');

        $ubF = $this->play($stage, $engine, "Knights' Rivals UB Final", 'KR-UB-FINAL', $m1['winner'], $m2['winner'], $bestOf, 'PLAYOFFS', 'KR-LB-FINAL');
        $lb1 = $this->play($stage, $engine, "Knights' Rivals LB R1", 'KR-LB-R1', $m1['loser'], $m2['loser'], $bestOf, 'KR-LB-FINAL', null);
        $lbF = $this->play($stage, $engine, "Knights' Rivals Decider", 'KR-LB-FINAL', $ubF['loser'], $lb1['winner'], $bestOf, 'PLAYOFFS', null);

        return [
            'winners' => [$ubF['winner'], $lbF['winner']],
            'losers' => [$lb1['loser'], $lbF['loser']],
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
