<?php

namespace App\Simulation\Rules;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\MatchEngine;
use Illuminate\Support\Collection;

class TieBreaker
{
    /**
     * Rank teams in a round-robin stage using:
     * 1. Match wins (DESC)
     * 2. Game differential (game_wins - game_losses, DESC)
     * 3. Head-to-head match wins (then h2h game diff) among tied teams
     * 4. Tie-break Bo1 match(es) if still tied
     *
     * @param  Collection<int, array<string, mixed>>  $statsByTeamId
     * @param  Collection<int, GameMatch>  $matches
     * @param  array<int, Team>  $teamsById
     * @return array<int, int> Ordered list of team IDs from rank 1 to N
     */
    public function rank(Stage $stage, array $statsByTeamId, Collection $matches, array $teamsById, MatchEngine $engine): array
    {
        // Group by (wins, game_diff)
        $groups = [];
        foreach ($statsByTeamId as $teamId => $stat) {
            $diff = $stat['game_wins'] - $stat['game_losses'];
            $key = sprintf('%05d_%06d', 10000 - $stat['wins'], 100000 - $diff);
            $groups[$key][] = (int) $teamId;
        }
        ksort($groups);

        $ordered = [];
        foreach ($groups as $tiedIds) {
            if (count($tiedIds) === 1) {
                $ordered[] = $tiedIds[0];

                continue;
            }

            $resolved = $this->resolveTiedGroup($stage, $tiedIds, $matches, $teamsById, $engine);
            foreach ($resolved as $tid) {
                $ordered[] = $tid;
            }
        }

        return $ordered;
    }

    /**
     * @param  array<int, int>  $tiedIds
     * @return array<int, int>
     */
    private function resolveTiedGroup(Stage $stage, array $tiedIds, Collection $matches, array $teamsById, MatchEngine $engine): array
    {
        $h2hWins = array_fill_keys($tiedIds, 0);
        $h2hDiff = array_fill_keys($tiedIds, 0);
        $tiedSet = array_flip($tiedIds);

        foreach ($matches as $m) {
            if ($m->winner_id === null) {
                continue;
            }
            if (isset($tiedSet[$m->team_a_id]) && isset($tiedSet[$m->team_b_id])) {
                if ((int) $m->winner_id === (int) $m->team_a_id) {
                    $h2hWins[$m->team_a_id]++;
                } else {
                    $h2hWins[$m->team_b_id]++;
                }
                $h2hDiff[$m->team_a_id] += ((int) $m->score_a - (int) $m->score_b);
                $h2hDiff[$m->team_b_id] += ((int) $m->score_b - (int) $m->score_a);
            }
        }

        $subGroups = [];
        foreach ($tiedIds as $tid) {
            $key = sprintf('%05d_%06d', 10000 - $h2hWins[$tid], 100000 - $h2hDiff[$tid]);
            $subGroups[$key][] = $tid;
        }
        ksort($subGroups);

        $result = [];
        foreach ($subGroups as $stillTied) {
            if (count($stillTied) === 1) {
                $result[] = $stillTied[0];

                continue;
            }

            // Simulate tie-break Bo1 round-robin among remaining tied teams
            $tbWins = array_fill_keys($stillTied, 0);
            $count = count($stillTied);
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $a = $teamsById[$stillTied[$i]];
                    $b = $teamsById[$stillTied[$j]];
                    $res = $engine->simulateMatch($a, $b, 1);

                    GameMatch::create([
                        'stage_id' => $stage->id,
                        'round_name' => 'Tie-Break',
                        'bracket_slot' => 'TB',
                        'team_a_id' => $a->id,
                        'team_b_id' => $b->id,
                        'best_of' => 1,
                        'score_a' => $res['score_a'],
                        'score_b' => $res['score_b'],
                        'winner_id' => $res['winner_id'],
                    ]);

                    $tbWins[$res['winner_id']]++;
                }
            }

            // Sort by tie-break wins, fallback to higher team rating / deterministic order
            usort($stillTied, function (int $x, int $y) use ($tbWins, $teamsById) {
                if ($tbWins[$x] !== $tbWins[$y]) {
                    return $tbWins[$y] <=> $tbWins[$x];
                }

                return $teamsById[$y]->rating <=> $teamsById[$x]->rating;
            });

            foreach ($stillTied as $tid) {
                $result[] = $tid;
            }
        }

        return $result;
    }
}
