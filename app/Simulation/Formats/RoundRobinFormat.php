<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;
use App\Simulation\Rules\TieBreaker;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class RoundRobinFormat implements StageFormat
{
    public function __construct(private TieBreaker $tieBreaker) {}

    /**
     * @param  array{rounds?: int, best_of?: int, teams?: array<int, Team>}  $options
     * @return array{ordered_team_ids: array<int, int>, stats: array<int, array<string, int>>}
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $rounds = (int) ($options['rounds'] ?? 1);
        $bestOf = (int) ($options['best_of'] ?? 3);

        /** @var array<int, Team> $teamsById */
        $teamsById = [];
        if (isset($options['teams'])) {
            foreach ($options['teams'] as $team) {
                $teamsById[$team->id] = $team;
            }
        } else {
            foreach ($stage->stageTeams()->with('team')->get() as $st) {
                $teamsById[$st->team_id] = $st->team;
            }
        }

        $teamIds = array_keys($teamsById);
        $n = count($teamIds);

        $stats = [];
        foreach ($teamIds as $tid) {
            $stats[$tid] = [
                'wins' => 0,
                'losses' => 0,
                'game_wins' => 0,
                'game_losses' => 0,
            ];
        }

        $schedule = $this->generateSchedule($teamIds, $rounds);
        $createdMatches = collect();

        foreach ($schedule as $leg => $roundList) {
            foreach ($roundList as $roundIdx => $pairs) {
                $roundLabel = $rounds > 1
                    ? sprintf('Lượt %d - Vòng %d', $leg + 1, $roundIdx + 1)
                    : sprintf('Vòng %d', $roundIdx + 1);

                foreach ($pairs as [$idA, $idB]) {
                    $teamA = $teamsById[$idA];
                    $teamB = $teamsById[$idB];
                    $res = $engine->simulateMatch($teamA, $teamB, $bestOf);

                    $match = GameMatch::create([
                        'stage_id' => $stage->id,
                        'round_name' => $roundLabel,
                        'bracket_slot' => null,
                        'team_a_id' => $idA,
                        'team_b_id' => $idB,
                        'best_of' => $bestOf,
                        'score_a' => $res['score_a'],
                        'score_b' => $res['score_b'],
                        'winner_id' => $res['winner_id'],
                    ]);
                    $createdMatches->push($match);

                    $stats[$idA]['game_wins'] += $res['score_a'];
                    $stats[$idA]['game_losses'] += $res['score_b'];
                    $stats[$idB]['game_wins'] += $res['score_b'];
                    $stats[$idB]['game_losses'] += $res['score_a'];

                    if ($res['winner_id'] === $idA) {
                        $stats[$idA]['wins']++;
                        $stats[$idB]['losses']++;
                    } else {
                        $stats[$idB]['wins']++;
                        $stats[$idA]['losses']++;
                    }
                }
            }
        }

        $orderedIds = $this->tieBreaker->rank($stage, $stats, $createdMatches, $teamsById, $engine);

        foreach ($orderedIds as $idx => $tid) {
            $stats[$tid]['rank'] = $idx + 1;
        }

        $this->persistStandings($stage->id, $orderedIds, $stats);

        return [
            'ordered_team_ids' => $orderedIds,
            'stats' => $stats,
        ];
    }

    /**
     * Persist standings with retry on MySQL deadlock (1213).
     *
     * @param  array<int, int>  $orderedIds
     * @param  array<int, array<string, int>>  $stats
     */
    private function persistStandings(int $stageId, array $orderedIds, array $stats): void
    {
        $rows = [];
        foreach ($orderedIds as $idx => $tid) {
            $rank = $idx + 1;
            $stats[$tid]['rank'] = $rank;
            $rows[] = [
                'stage_id' => $stageId,
                'team_id' => $tid,
                'wins' => $stats[$tid]['wins'],
                'losses' => $stats[$tid]['losses'],
                'game_wins' => $stats[$tid]['game_wins'],
                'game_losses' => $stats[$tid]['game_losses'],
                'rank_position' => $rank,
            ];
        }

        $attempts = 0;
        while (true) {
            try {
                DB::table('standings')->where('stage_id', $stageId)->delete();
                foreach (array_chunk($rows, 25) as $chunk) {
                    DB::table('standings')->insert($chunk);
                }

                return;
            } catch (QueryException $e) {
                $isDeadlock = (
                    ($e->errorInfo[1] ?? null) === 1213
                    || ($e->errorInfo[0] ?? null) === '40001'
                    || $e->getCode() === '40001'
                );
                if (! $isDeadlock || $attempts >= 3) {
                    throw $e;
                }
                $attempts++;
                usleep(random_int(50000, 250000));
            }
        }
    }

    /**
     * Circle method round-robin schedule for N teams across R legs.
     *
     * @param  array<int, int>  $teamIds
     * @return array<int, array<int, array<int, array{0: int, 1: int}>>>
     */
    private function generateSchedule(array $teamIds, int $rounds): array
    {
        $list = array_values($teamIds);
        if (count($list) % 2 !== 0) {
            $list[] = -1; // bye
        }
        $n = count($list);
        $numRounds = $n - 1;
        $half = intdiv($n, 2);

        $singleLeg = [];
        $rotating = array_slice($list, 1);
        $fixed = $list[0];

        for ($r = 0; $r < $numRounds; $r++) {
            $current = array_merge([$fixed], $rotating);
            $pairs = [];
            for ($i = 0; $i < $half; $i++) {
                $a = $current[$i];
                $b = $current[$n - 1 - $i];
                if ($a !== -1 && $b !== -1) {
                    $pairs[] = ($r % 2 === 0) ? [$a, $b] : [$b, $a];
                }
            }
            $singleLeg[] = $pairs;

            $last = array_pop($rotating);
            array_unshift($rotating, $last);
        }

        $all = [];
        for ($leg = 0; $leg < $rounds; $leg++) {
            $legRounds = [];
            foreach ($singleLeg as $pairs) {
                if ($leg % 2 === 1) {
                    $legRounds[] = array_map(fn (array $p) => [$p[1], $p[0]], $pairs);
                } else {
                    $legRounds[] = $pairs;
                }
            }
            $all[] = $legRounds;
        }

        return $all;
    }
}
