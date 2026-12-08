<?php

namespace App\Simulation\Formats;

use App\Models\GameMatch;
use App\Models\Stage;
use App\Models\Team;
use App\Simulation\Contracts\StageFormat;
use App\Simulation\MatchEngine;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DcgiSwissFormat implements StageFormat
{
    /**
     * DCGI Swiss Stage (12 teams -> 8 advance to Knockout).
     *
     * - 4 rounds; Round 1 is Bo1 with random pairing, no same-region matchup.
     * - Rounds 2-4 are Bo3; teams never rematch.
     * - A team with 2 wins qualifies for Knockout.
     * - Round 3: the three 0-2 teams play a single round robin (Bo3).
     *   The best team (record 2-0, or by game diff / draw order + Bo3 play-off if
     *   all finish 1-1) is reset to 1-2 (counted as 1 match win) and plays Round 4;
     *   the other two are eliminated. A team qualifies with its 2nd match win.
     *   A team is eliminated at its 3rd match loss, or from the 0-2 triangular.
     *
     *   Round 4 is Bo3; the 1-2 teams must win to qualify (a loss eliminates
     *   them at 3 losses).
     *
     * @param  array<int, Team>  $teams
     * @return array{
     *   qualified_2_0: array<int, Team>,
     *   qualified_2_1: array<int, Team>,
     *   qualified_2_2: array<int, Team>,
     *   eliminated: array<int, Team>,
     *   records: array<int, array{wins: int, losses: int, game_wins: int, game_losses: int}>
     * }
     */
    public function run(Stage $stage, MatchEngine $engine, array $options = []): array
    {
        /** @var array<int, Team> $teams */
        $teams = $options['teams'];
        /** @var array<int, Team> $teamsById */
        $teamsById = [];
        $records = [];
        $played = [];
        $eliminated = [];
        $qualified = [];

        foreach ($teams as $team) {
            $teamsById[$team->id] = $team;
            $records[$team->id] = ['wins' => 0, 'losses' => 0, 'game_wins' => 0, 'game_losses' => 0];
            $played[$team->id] = [];
        }

        // Round 1: Bo1, random pairs, no same-region matchup.
        $r1Pairs = $this->pairRound1NoSameRegion(array_values($teams), $engine);
        $this->playRound($stage, $engine, 'DCGI Swiss Round 1', $r1Pairs, 1, $records, $played);

        // Rounds 2-4: Bo3, group by record, no rematch.
        for ($round = 2; $round <= 4; $round++) {
            $buckets = [];
            foreach ($teamsById as $tid => $team) {
                if (isset($qualified[$tid]) || isset($eliminated[$tid])) {
                    continue;
                }
                $buckets["{$records[$tid]['wins']}-{$records[$tid]['losses']}"][] = $team;
            }
            krsort($buckets);

            // Round 3 special case: three 0-2 teams play a single round robin (Bo3).
            if ($round === 3 && count($buckets['0-2'] ?? []) === 3) {
                $this->playZeroTwoTriangular($stage, $engine, $teamsById, $records, $played, $qualified, $eliminated);
                unset($buckets['0-2']);
            }

            // If any bucket has an odd count, promote its best team (by rating)
            // to play a team from the nearest lower bucket.
            foreach ($buckets as $recordKey => $bucketTeams) {
                if (count($bucketTeams) % 2 === 1) {
                    $nextKey = $this->nextLowerKey($buckets, $recordKey);
                    if ($nextKey === null) {
                        continue;
                    }
                    // The promoted team (best rating from the odd bucket) plays
                    // the top-rated team of the lower bucket.
                    $teamMap = [];
                    foreach ($bucketTeams as $t) {
                        $teamMap[$t->id] = $t;
                    }
                    $sorted = $bucketTeams;
                    usort($sorted, fn ($a, $b) => $b->rating <=> $a->rating);
                    $promoted = $sorted[0];
                    $lowerSorted = $buckets[$nextKey];
                    usort($lowerSorted, fn ($a, $b) => $b->rating <=> $a->rating);
                    $lowerPick = $lowerSorted[0];

                    $buckets[$recordKey] = array_values(array_filter($bucketTeams, fn ($t) => $t->id !== $promoted->id));
                    $buckets[$nextKey] = array_values(array_filter($lowerSorted, fn ($t) => $t->id !== $lowerPick->id));
                    $buckets['CROSS'][] = [$promoted, $lowerPick, "({$recordKey} vs {$nextKey})"];
                }
            }

            foreach ($buckets as $recordKey => $val) {
                if ($recordKey === 'CROSS') {
                    foreach ($val as [$teamA, $teamB, $crossLabel]) {
                        $this->playRound($stage, $engine, "DCGI Swiss Round {$round} {$crossLabel}", [[$teamA, $teamB]], 3, $records, $played);
                    }

                    continue;
                }

                $bucketTeams = $val;
                if (count($bucketTeams) % 2 === 1) {
                    // No lower bucket available: pair the odd team with the top
                    // rated team of its own bucket (fallback, rematch allowed).
                    $sorted = $bucketTeams;
                    usort($sorted, fn ($a, $b) => $b->rating <=> $a->rating);
                    $odd = array_shift($sorted);
                    $pairs = $this->pairBucketNoRematch($sorted, $played, $engine);
                    $this->playRound($stage, $engine, "DCGI Swiss Round {$round} ({$recordKey})", $pairs, 3, $records, $played);
                    $this->playRound($stage, $engine, "DCGI Swiss Round {$round} ({$recordKey})", [[$odd, $sorted[0]]], 3, $records, $played);

                    continue;
                }

                $pairs = $this->pairBucketNoRematch($bucketTeams, $played, $engine);
                $this->playRound($stage, $engine, "DCGI Swiss Round {$round} ({$recordKey})", $pairs, 3, $records, $played);
            }

            // Collect qualified / eliminated after this round.
            // A team with 2 wins qualifies. A team is eliminated at 3 losses
            // (or by the 0-2 triangular in round 3).
            foreach ($teamsById as $tid => $team) {
                if (! isset($qualified[$tid]) && ! isset($eliminated[$tid]) && $records[$tid]['wins'] >= 2) {
                    $qualified[$tid] = $team;
                }
                if (! isset($eliminated[$tid]) && $records[$tid]['losses'] >= 3) {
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

        $qualified20 = [];
        $qualified21 = [];
        $qualified22 = [];
        foreach ($qualified as $tid => $team) {
            $losses = $records[$tid]['losses'];
            if ($losses === 0) {
                $qualified20[] = $team;
            } elseif ($losses === 1) {
                $qualified21[] = $team;
            } else {
                $qualified22[] = $team;
            }
        }

        return [
            'qualified_2_0' => $qualified20,
            'qualified_2_1' => $qualified21,
            'qualified_2_2' => $qualified22,
            'eliminated' => array_values($eliminated),
            'records' => $records,
        ];
    }

    /**
     * Round 3 special case: three 0-2 teams play a single round robin (Bo3).
     * Best team advances to Round 4 at 1-2 (counted as 1 win, 2 losses;
     * not qualified yet - it must still win Round 4). Other two eliminated.
     * If all three finish 1-1: game diff, then draw order + play-off (Bo3).
     *
     * @param  array<int, Team>  $teamsById
     */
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

    private function playZeroTwoTriangular(
        Stage $stage,
        MatchEngine $engine,
        array $teamsById,
        array &$records,
        array &$played,
        array &$qualified,
        array &$eliminated
    ): void {
        $zeroTwo = [];
        foreach ($records as $tid => $rec) {
            if ($rec['wins'] === 0 && $rec['losses'] === 2) {
                $zeroTwo[] = $tid;
            }
        }
        if (count($zeroTwo) < 3) {
            return;
        }
        $zeroTwo = array_slice($zeroTwo, 0, 3);
        $teams = [];
        $triRecords = [];
        foreach ($zeroTwo as $tid) {
            $teams[] = $teamsById[$tid] ?? Team::find($tid);
            $triRecords[$tid] = ['wins' => 0, 'losses' => 0, 'game_wins' => 0, 'game_losses' => 0];
        }

        // Single round robin, Bo3; track triangular-only records separately.
        $pairs = [[$teams[0], $teams[1]], [$teams[0], $teams[2]], [$teams[1], $teams[2]]];
        foreach ($pairs as $idx => [$teamA, $teamB]) {
            $res = $this->play(
                $stage,
                $engine,
                'DCGI Swiss Round 3 (0-2 vòng tròn)',
                'DSW-'.$idx.'-'.$teamA->id.'-'.$teamB->id,
                $teamA,
                $teamB,
                3,
                $records,
                $played
            );

            $triRecords[$teamA->id]['game_wins'] += $res['score_a'];
            $triRecords[$teamA->id]['game_losses'] += $res['score_b'];
            $triRecords[$teamB->id]['game_wins'] += $res['score_b'];
            $triRecords[$teamB->id]['game_losses'] += $res['score_a'];

            if ($res['winner']->id === $teamA->id) {
                $triRecords[$teamA->id]['wins']++;
                $triRecords[$teamB->id]['losses']++;
            } else {
                $triRecords[$teamB->id]['wins']++;
                $triRecords[$teamA->id]['losses']++;
            }
        }

        // Records after triangular: determine best team.
        $triTeams = $zeroTwo;
        usort($triTeams, function ($a, $b) use ($triRecords) {
            $winsCmp = $triRecords[$b]['wins'] <=> $triRecords[$a]['wins'];
            if ($winsCmp !== 0) {
                return $winsCmp;
            }
            $diffA = $triRecords[$a]['game_wins'] - $triRecords[$a]['game_losses'];
            $diffB = $triRecords[$b]['game_wins'] - $triRecords[$b]['game_losses'];

            return $diffB <=> $diffA;
        });

        $allOneOne = ($triRecords[$triTeams[0]]['wins'] === 1 && $triRecords[$triTeams[0]]['losses'] === 1);

        if ($allOneOne) {
            // All three are 1-1: triangular game diff first; if tied for 1st, draw order + play-off (Bo3).
            $diffs = [];
            foreach ($triTeams as $tid) {
                $diffs[$tid] = $triRecords[$tid]['game_wins'] - $triRecords[$tid]['game_losses'];
            }
            $maxDiff = max($diffs);
            $topTied = array_values(array_filter($triTeams, fn ($tid) => $diffs[$tid] === $maxDiff));

            if (count($topTied) === 1) {
                $best = $topTied[0];
            } elseif (count($topTied) === 2) {
                $drawn = $engine->shuffle($topTied);
                $drawA = $teamsById[$drawn[0]] ?? Team::find($drawn[0]);
                $drawB = $teamsById[$drawn[1]] ?? Team::find($drawn[1]);
                $t1 = $this->play($stage, $engine, 'DCGI Tie-break Vòng 3', 'TB-1', $drawA, $drawB, 3);
                $best = $t1['winner']->id;
            } else {
                $drawn = $engine->shuffle($topTied);
                $drawA = $teamsById[$drawn[0]] ?? Team::find($drawn[0]);
                $drawB = $teamsById[$drawn[1]] ?? Team::find($drawn[1]);
                $drawC = $teamsById[$drawn[2]] ?? Team::find($drawn[2]);
                $t1 = $this->play($stage, $engine, 'DCGI Tie-break Vòng 3', 'TB-1', $drawA, $drawB, 3);
                $t2 = $this->play($stage, $engine, 'DCGI Tie-break Vòng 3', 'TB-2', $t1['winner'], $drawC, 3);
                $best = $t2['winner']->id;
            }
        } else {
            // Best team by triangular record (2-0) advances.
            $best = $triTeams[0];
        }

        // Winner is counted as 1 match win (record reset to 1-2) and enters Round 4.
        $records[$best]['wins'] = 1;
        $records[$best]['losses'] = 2;

        // The other two are eliminated.
        foreach ($zeroTwo as $tid) {
            if ($tid !== $best) {
                $eliminated[$tid] = $teamsById[$tid] ?? Team::find($tid);
            }
        }
    }

    /**
     * @param  array<int, Team>  $teams
     * @return array<int, array{0: Team, 1: Team}>
     */
    private function pairRound1NoSameRegion(array $teams, MatchEngine $engine): array
    {
        for ($attempt = 0; $attempt < 300; $attempt++) {
            $shuffled = $engine->shuffle($teams);
            $valid = true;
            $pairs = [];
            for ($i = 0; $i < count($shuffled); $i += 2) {
                if ($shuffled[$i]->region_id === $shuffled[$i + 1]->region_id) {
                    $valid = false;
                    break;
                }
                $pairs[] = [$shuffled[$i], $shuffled[$i + 1]];
            }
            if ($valid) {
                return $pairs;
            }
        }

        // Fallback: deterministic pairing (should not happen with 12 teams / 6 regions)
        $pairs = [];
        for ($i = 0; $i < count($teams); $i += 2) {
            $pairs[] = [$teams[$i], $teams[$i + 1]];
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
     * @param  array<int, Team>  $bucketTeams
     * @param  array<int, Team>  $nextBucket
     * @return array<int, array{0: Team, 1: Team}>
     */
    private function pairOddBucket(array $bucketTeams, array $nextBucket, array $records, array $played, MatchEngine $engine): array
    {
        // One team from the odd bucket plays one team from the next bucket.
        $pairs = [];
        $odd = $engine->shuffle($bucketTeams);
        $lower = $engine->shuffle($nextBucket);
        $pairs[] = [$odd[0], $lower[0]];
        $restOdd = array_slice($odd, 1);
        $restLower = array_slice($lower, 1);

        $oddPairs = $this->pairBucketNoRematch($restOdd, $played, $engine);
        $lowerPairs = $this->pairBucketNoRematch($restLower, $played, $engine);

        return array_merge($pairs, $oddPairs, $lowerPairs);
    }

    /**
     * Find the next lower record key from buckets (e.g. for 2-0 it's 1-1, for 1-2 it's 0-2).
     *
     * @param  array<string, array<int, Team>>  $buckets
     */
    private function nextLowerKey(array $buckets, string $recordKey): ?string
    {
        [$w, $l] = array_map('intval', explode('-', $recordKey));
        for ($lw = $w - 1; $lw >= 0; $lw--) {
            $key = "{$lw}-".($l + ($w - $lw));
            if (isset($buckets[$key])) {
                return $key;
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
            $this->play($stage, $engine, $roundName, 'DSW-'.$idx.'-'.$teamA->id.'-'.$teamB->id, $teamA, $teamB, $bestOf, $records, $played);
        }
    }

    private function play(
        Stage $stage,
        MatchEngine $engine,
        string $roundName,
        string $slot,
        Team $teamA,
        Team $teamB,
        int $bestOf,
        ?array &$records = null,
        ?array &$played = null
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
        ]);

        if ($records !== null && $played !== null) {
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

        return $res['winner_id'] === $teamA->id
            ? ['winner' => $teamA, 'loser' => $teamB, 'score_a' => $res['score_a'], 'score_b' => $res['score_b']]
            : ['winner' => $teamB, 'loser' => $teamA, 'score_a' => $res['score_a'], 'score_b' => $res['score_b']];
    }
}
