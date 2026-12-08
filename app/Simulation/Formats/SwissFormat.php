<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SwissFormat implements StageFormat
{
    /**
     * Worlds Swiss Stage (16 teams -> 8 advance: 2 at 3-0, 3 at 3-1, 3 at 3-2).
     *
     * @param  array{pools: array{1: array<int, Team>, 2: array<int, Team>, 3: array<int, Team>, 4: array<int, Team>}}  $options
     * @return array{
     *   qualified_3_0: array<int, Team>,
     *   qualified_3_1: array<int, Team>,
     *   qualified_3_2: array<int, Team>,
     *   eliminated: array<int, Team>
     * }
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        $pools = $options['pools'];
        /** @var array<int, Team> $teamsById */
        $teamsById = [];
        $records = [];
        $played = [];

        foreach ($pools as $poolTeams) {
            foreach ($poolTeams as $team) {
                $teamsById[$team->id] = $team;
                $records[$team->id] = ['wins' => 0, 'losses' => 0, 'game_wins' => 0, 'game_losses' => 0];
                $played[$team->id] = [];
            }
        }

        // Round 1: Pool 1 vs Pool 4, Pool 2 vs Pool 3 (no same-region)
        $r1Pairs = array_merge(
            $this->pairPoolsNoSameRegion($pools[1], $pools[4], $engine),
            $this->pairPoolsNoSameRegion($pools[2], $pools[3], $engine)
        );
        $this->playRound($stage, $engine, 'Swiss Round 1', $r1Pairs, 1, $records, $played);

        // Rounds 2..5
        $qualifiedByRound = [3 => [], 4 => [], 5 => []];
        $eliminated = [];

        for ($round = 2; $round <= 5; $round++) {
            $buckets = [];
            foreach ($teamsById as $tid => $team) {
                $w = $records[$tid]['wins'];
                $l = $records[$tid]['losses'];
                if ($w >= 3 || $l >= 3) {
                    continue;
                }
                $key = "{$w}-{$l}";
                $buckets[$key][] = $team;
            }

            // Sort buckets highest record first
            krsort($buckets);

            foreach ($buckets as $recordKey => $bucketTeams) {
                [$w, $l] = array_map('intval', explode('-', $recordKey));
                $bestOf = ($w === 2 || $l === 2) ? 3 : 1;
                $pairs = $this->pairBucketNoRematch($bucketTeams, $played, $engine);
                $roundLabel = "Swiss Round {$round} ({$recordKey})";
                $this->playRound($stage, $engine, $roundLabel, $pairs, $bestOf, $records, $played);
            }

            // Collect newly qualified/eliminated
            foreach ($teamsById as $tid => $team) {
                if ($records[$tid]['wins'] === 3 && ! isset($qualifiedByRound[$round][$tid]) && ! $this->inAny($tid, $qualifiedByRound)) {
                    $qualifiedByRound[$round][$tid] = $team;
                }
                if ($records[$tid]['losses'] === 3 && ! isset($eliminated[$tid])) {
                    $eliminated[$tid] = $team;
                }
            }
        }

        // Persist standings
        $orderedIds = array_keys($teamsById);
        usort($orderedIds, function (int $a, int $b) use ($records) {
            if ($records[$a]['wins'] !== $records[$b]['wins']) {
                return $records[$b]['wins'] <=> $records[$a]['wins'];
            }
            if ($records[$a]['losses'] !== $records[$b]['losses']) {
                return $records[$a]['losses'] <=> $records[$b]['losses'];
            }
            $diffA = $records[$a]['game_wins'] - $records[$a]['game_losses'];
            $diffB = $records[$b]['game_wins'] - $records[$b]['game_losses'];

            return $diffB <=> $diffA;
        });

        $this->persistStandings($stage->id, $orderedIds, $records);

        return [
            'qualified_3_0' => array_values($qualifiedByRound[3]),
            'qualified_3_1' => array_values($qualifiedByRound[4]),
            'qualified_3_2' => array_values($qualifiedByRound[5]),
            'eliminated' => array_values($eliminated),
        ];
    }

    /**
     * Persist standings with retry on MySQL deadlock (1213).
     *
     * @param  array<int, int>  $orderedIds
     * @param  array<int, array<string, int>>  $records
     */
    private function persistStandings(int $stageId, array $orderedIds, array $records): void
    {
        $rows = [];
        foreach ($orderedIds as $idx => $tid) {
            $rows[] = [
                'stage_id' => $stageId,
                'team_id' => $tid,
                'wins' => $records[$tid]['wins'],
                'losses' => $records[$tid]['losses'],
                'game_wins' => $records[$tid]['game_wins'],
                'game_losses' => $records[$tid]['game_losses'],
                'rank_position' => $idx + 1,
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
     * @param  array<int, Team>  $poolA
     * @param  array<int, Team>  $poolB
     * @return array<int, array{0: Team, 1: Team}>
     */
    private function pairPoolsNoSameRegion(array $poolA, array $poolB, MatchEngine $engine): array
    {
        $aList = $engine->shuffle($poolA);
        for ($attempt = 0; $attempt < 200; $attempt++) {
            $bList = $engine->shuffle($poolB);
            $valid = true;
            $pairs = [];
            for ($i = 0; $i < count($aList); $i++) {
                if ($aList[$i]->region_id === $bList[$i]->region_id) {
                    $valid = false;
                    break;
                }
                $pairs[] = [$aList[$i], $bList[$i]];
            }
            if ($valid) {
                return $pairs;
            }
        }

        // Fallback (should not happen)
        $pairs = [];
        for ($i = 0; $i < count($aList); $i++) {
            $pairs[] = [$aList[$i], $poolB[$i]];
        }

        return $pairs;
    }

    /**
     * @param  array<int, Team>  $teams
     * @param  array<int, array<int, bool>>  $played
     * @return array<int, array{0: Team, 1: Team}>
     */
    private function pairBucketNoRematch(array $teams, array $played, MatchEngine $engine): array
    {
        $shuffled = $engine->shuffle($teams);
        $result = $this->backtrackPair($shuffled, $played);
        if ($result !== null) {
            return $result;
        }

        // Fallback if unavoidable
        $pairs = [];
        for ($i = 0; $i < count($shuffled); $i += 2) {
            $pairs[] = [$shuffled[$i], $shuffled[$i + 1]];
        }

        return $pairs;
    }

    /**
     * @param  array<int, Team>  $remaining
     * @param  array<int, array<int, bool>>  $played
     * @return array<int, array{0: Team, 1: Team}>|null
     */
    private function backtrackPair(array $remaining, array $played): ?array
    {
        if (count($remaining) === 0) {
            return [];
        }

        $first = $remaining[0];
        $rest = array_slice($remaining, 1);

        foreach ($rest as $idx => $candidate) {
            if (! empty($played[$first->id][$candidate->id])) {
                continue;
            }
            $nextRemaining = $rest;
            array_splice($nextRemaining, $idx, 1);
            $sub = $this->backtrackPair($nextRemaining, $played);
            if ($sub !== null) {
                array_unshift($sub, [$first, $candidate]);

                return $sub;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{0: Team, 1: Team}>  $pairs
     * @param  array<int, array<string, int>>  $records
     * @param  array<int, array<int, bool>>  $played
     */
    private function playRound(
        Stage $stage,
        MatchEngine $engine,
        string $roundName,
        array $pairs,
        int $bestOf,
        array &$records,
        array &$played
    ): void {
        foreach ($pairs as $idx => [$teamA, $teamB]) {
            $res = $engine->simulateMatch($teamA, $teamB, $bestOf);

            GameMatch::create([
                'stage_id' => $stage->id,
                'round_name' => $roundName,
                'bracket_slot' => 'SW-'.($idx + 1),
                'team_a_id' => $teamA->id,
                'team_b_id' => $teamB->id,
                'best_of' => $bestOf,
                'score_a' => $res['score_a'],
                'score_b' => $res['score_b'],
                'winner_id' => $res['winner_id'],
            ]);

            $played[$teamA->id][$teamB->id] = true;
            $played[$teamB->id][$teamA->id] = true;

            $records[$teamA->id]['game_wins'] += $res['score_a'];
            $records[$teamA->id]['game_losses'] += $res['score_b'];
            $records[$teamB->id]['game_wins'] += $res['score_b'];
            $records[$teamB->id]['game_losses'] += $res['score_a'];

            if ($res['winner_id'] === $teamA->id) {
                $records[$teamA->id]['wins']++;
                $records[$teamB->id]['losses']++;
            } else {
                $records[$teamB->id]['wins']++;
                $records[$teamA->id]['losses']++;
            }
        }
    }

    /**
     * @param  array<int, array<int, Team>>  $map
     */
    private function inAny(int $teamId, array $map): bool
    {
        foreach ($map as $list) {
            if (isset($list[$teamId])) {
                return true;
            }
        }

        return false;
    }
}
