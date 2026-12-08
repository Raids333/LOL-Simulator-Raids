<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\StageTeam;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;

class GroupDrawFormat implements StageFormat
{
    /**
     * Draw 8 teams into Group A and Group B respecting Pool 1 & Pool 2 rules:
     * - Each group has 2 Pool 1 teams and 2 Pool 2 teams
     * - Pool 1 in same group: different region AND different seed (LCK1+LPL2, LCK2+LPL1)
     * - Pool 2 in same group: different regions
     *
     * @param  array<string, Team>  $pool1  Map like ['LCK1' => Team, 'LCK2' => Team, 'LPL1' => Team, 'LPL2' => Team]
     * @param  array<string, Team>  $pool2  Map like ['LEC1' => Team, 'LCS1' => Team, 'LCP1' => Team, 'CBLOL1' => Team]
     * @return array{A: array<int, array{team: Team, pool: int, label: string}>, B: array<int, array{team: Team, pool: int, label: string}>}
     */
    public function drawTwoGroups(array $pool1, array $pool2, MatchEngine $engine): array
    {
        $p1Keys = array_keys($pool1);
        $p2Keys = array_keys($pool2);

        for ($attempt = 0; $attempt < 1000; $attempt++) {
            $shuffledP1 = $engine->shuffle($p1Keys);
            $shuffledP2 = $engine->shuffle($p2Keys);

            $groupAP1 = [$shuffledP1[0], $shuffledP1[1]];
            $groupBP1 = [$shuffledP1[2], $shuffledP1[3]];
            $groupAP2 = [$shuffledP2[0], $shuffledP2[1]];
            $groupBP2 = [$shuffledP2[2], $shuffledP2[3]];

            if (! $this->isValidPool1Pair($groupAP1[0], $groupAP1[1], $pool1)) {
                continue;
            }
            if (! $this->isValidPool1Pair($groupBP1[0], $groupBP1[1], $pool1)) {
                continue;
            }
            if ($pool2[$groupAP2[0]]->region_id === $pool2[$groupAP2[1]]->region_id) {
                continue;
            }
            if ($pool2[$groupBP2[0]]->region_id === $pool2[$groupBP2[1]]->region_id) {
                continue;
            }

            return [
                'A' => [
                    ['team' => $pool1[$groupAP1[0]], 'pool' => 1, 'label' => $groupAP1[0]],
                    ['team' => $pool1[$groupAP1[1]], 'pool' => 1, 'label' => $groupAP1[1]],
                    ['team' => $pool2[$groupAP2[0]], 'pool' => 2, 'label' => $groupAP2[0]],
                    ['team' => $pool2[$groupAP2[1]], 'pool' => 2, 'label' => $groupAP2[1]],
                ],
                'B' => [
                    ['team' => $pool1[$groupBP1[0]], 'pool' => 1, 'label' => $groupBP1[0]],
                    ['team' => $pool1[$groupBP1[1]], 'pool' => 1, 'label' => $groupBP1[1]],
                    ['team' => $pool2[$groupBP2[0]], 'pool' => 2, 'label' => $groupBP2[0]],
                    ['team' => $pool2[$groupBP2[1]], 'pool' => 2, 'label' => $groupBP2[1]],
                ],
            ];
        }

        throw new \RuntimeException('Failed to find valid two-group draw within 1000 attempts.');
    }

    /**
     * @param  array<string, Team>  $pool1
     */
    private function isValidPool1Pair(string $labelA, string $labelB, array $pool1): bool
    {
        if ($pool1[$labelA]->region_id === $pool1[$labelB]->region_id) {
            return false;
        }
        // Seed is last char ('1' or '2')
        $seedA = substr($labelA, -1);
        $seedB = substr($labelB, -1);

        return $seedA !== $seedB;
    }

    /**
     * Run GSL Double Elimination Group Stage for First Stand (2 groups of 4, Bo5).
     *
     * @param  array{groups: array{A: array<int, array{team: Team, pool: int, label: string}>, B: array<int, array{team: Team, pool: int, label: string}>}, best_of?: int}  $options
     * @return array{A: array<int, Team>, B: array<int, Team>} Top 2 from each group
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $groups = $options['groups'];
        $bestOf = (int) ($options['best_of'] ?? 5);
        $advancing = [];

        foreach (['A', 'B'] as $groupName) {
            $entries = $groups[$groupName];
            $p1 = array_values(array_filter($entries, fn ($e) => $e['pool'] === 1));
            $p2 = array_values(array_filter($entries, fn ($e) => $e['pool'] === 2));

            // Save stage_teams with group_name
            foreach ($entries as $idx => $entry) {
                StageTeam::updateOrCreate(
                    ['stage_id' => $stage->id, 'team_id' => $entry['team']->id],
                    ['seed' => $entry['pool'], 'group_name' => 'Group '.$groupName, 'source' => $entry['label']]
                );
            }

            // Opening matches: Pool 1 vs Pool 2
            $m1 = $this->play($stage, $engine, "Group {$groupName} - Opening", "{$groupName}-OP1", $p1[0]['team'], $p2[0]['team'], $bestOf, "{$groupName}-WIN", "{$groupName}-LOS");
            $m2 = $this->play($stage, $engine, "Group {$groupName} - Opening", "{$groupName}-OP2", $p1[1]['team'], $p2[1]['team'], $bestOf, "{$groupName}-WIN", "{$groupName}-LOS");

            // Winners match
            $wMatch = $this->play($stage, $engine, "Group {$groupName} - Winners", "{$groupName}-WIN", $m1['winner'], $m2['winner'], $bestOf, null, "{$groupName}-DEC");

            // Losers match
            $lMatch = $this->play($stage, $engine, "Group {$groupName} - Losers", "{$groupName}-LOS", $m1['loser'], $m2['loser'], $bestOf, "{$groupName}-DEC", null);

            // Decider match
            $decMatch = $this->play($stage, $engine, "Group {$groupName} - Decider", "{$groupName}-DEC", $wMatch['loser'], $lMatch['winner'], $bestOf, null, null);

            $advancing[$groupName] = [
                1 => $wMatch['winner'],
                2 => $decMatch['winner'],
            ];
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
