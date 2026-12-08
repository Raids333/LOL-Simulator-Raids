<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\StageTeam;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class GslGroupFormat implements StageFormat
{
    /**
     * Run GSL groups (EWC): 4 groups of 4, all Bo3.
     * Round 1 pairs: Pool 1 vs Pool 4, Pool 2 vs Pool 3.
     * Winners/losers matches, then decider. Top 2 advance per group.
     *
     * @param  array<string, array<int, array{team: Team, pool: int}>>  $groups  Groups A-D
     * @return array<string, array<int, Team>> 1st and 2nd place of each group
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $groups = $options['groups'];
        $bestOf = (int) ($options['best_of'] ?? 3);
        $advancing = [];

        foreach ($groups as $groupName => $entries) {
            $byPool = [];
            foreach ($entries as $e) {
                $byPool[$e['pool']] = $e['team'];
            }

            foreach ($entries as $e) {
                StageTeam::updateOrCreate(
                    ['stage_id' => $stage->id, 'team_id' => $e['team']->id],
                    [
                        'seed' => $e['pool'],
                        'group_name' => 'Group '.$groupName,
                        // Đừng ghi đè nguồn nếu orchestrator đã lưu trước (VD: 'LI Pool N')
                        'source' => $e['label'] ?? ('EWC Pool '.$e['pool']),
                    ]
                );
            }

            $m1 = $this->play($stage, $engine, "Group {$groupName} - Vòng 1", "{$groupName}-OP1", $byPool[1], $byPool[4], $bestOf, "{$groupName}-WIN", "{$groupName}-LOS");
            $m2 = $this->play($stage, $engine, "Group {$groupName} - Vòng 1", "{$groupName}-OP2", $byPool[2], $byPool[3], $bestOf, "{$groupName}-WIN", "{$groupName}-LOS");

            $w = $this->play($stage, $engine, "Group {$groupName} - Nhánh thắng", "{$groupName}-WIN", $m1['winner'], $m2['winner'], $bestOf, null, "{$groupName}-DEC");
            $l = $this->play($stage, $engine, "Group {$groupName} - Nhánh thua", "{$groupName}-LOS", $m1['loser'], $m2['loser'], $bestOf, "{$groupName}-DEC", null);
            $dec = $this->play($stage, $engine, "Group {$groupName} - Trận quyết định", "{$groupName}-DEC", $w['loser'], $l['winner'], $bestOf, null, null);

            $advancing[$groupName] = [1 => $w['winner'], 2 => $dec['winner']];
        }

        return $advancing;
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
