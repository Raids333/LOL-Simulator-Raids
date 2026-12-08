<?php

namespace App\Simulation;

use App\Models\ChampionshipPointRule;
use App\Models\GameMatch;
use App\Models\MonteCarloResult;
use App\Models\MonteCarloRun;
use App\Models\Region;
use App\Models\StageTeam;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

class MonteCarloRunner
{
    /** @var array<string, Region> */
    private array $regionsByCode = [];

    /** @var array<int, string> */
    private array $regionCodeById = [];

    /** @var array<string, array<int, int>> */
    private array $mainTeamIdsByRegion = [];

    /** @var array<int, int> */
    private array $guestTeamIds = [];

    /** @var array<int, int> */
    private array $teamRatings = [];

    /** @var array<int, Team> */
    private array $allTeamsById = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $cpRules = [];

    public function __construct(
        private SeasonOrchestrator $orchestrator,
    ) {}

    /**
     * Execute a MonteCarloRun: simulate N seasons, update progress, and persist per-run stats.
     */
    public function execute(MonteCarloRun $run): void
    {
        $run->update([
            'status' => 'running',
            'progress' => 0,
            'started_at' => now(),
            'finished_at' => null,
        ]);

        try {
            $persistSimulations = (bool) ($run->config['persist_simulations'] ?? false);
            $total = max(1, (int) $run->num_simulations);
            $baseSeed = (int) $run->base_seed;
            $updateStep = max(1, min(100, (int) ceil($total / 20)));

            $this->preloadStaticData();

            /** @var array<string, array<int, array{appearances: int, advanced_count: int, finals_count: int, titles: int, placement_sum: int}>> $stats */
            $stats = [];

            for ($i = 0; $i < $total; $i++) {
                $seed = $baseSeed + $i;

                if ($persistSimulations) {
                    $sim = $this->orchestrator->runFullSeason($seed, $run->id);
                    $this->collectFromPersistedSimulation($sim->id, $stats);
                } else {
                    $this->runInMemorySeason($seed, $stats);
                }

                if (($i + 1) % $updateStep === 0 || ($i + 1) === $total) {
                    MonteCarloRun::where('id', $run->id)->update(['progress' => $i + 1]);
                }
            }

            $this->saveResults($run->id, $stats);

            $run->update([
                'progress' => $total,
                'status' => 'finished',
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'finished_at' => now(),
            ]);
            throw $e;
        }
    }

    private function preloadStaticData(): void
    {
        if (! empty($this->allTeamsById)) {
            return;
        }

        foreach (Region::all() as $region) {
            $this->regionsByCode[$region->code] = $region;
            $this->regionCodeById[$region->id] = $region->code;
        }

        foreach (Team::orderByDesc('rating')->get() as $team) {
            $this->allTeamsById[$team->id] = $team;
            $this->teamRatings[$team->id] = (int) $team->rating;
            if ($team->is_guest) {
                $this->guestTeamIds[] = $team->id;
            } else {
                $code = $this->regionCodeById[$team->region_id] ?? '';
                $this->mainTeamIdsByRegion[$code][] = $team->id;
            }
        }

        foreach (ChampionshipPointRule::all() as $rule) {
            $code = $this->regionCodeById[$rule->region_id] ?? '';
            $key = "{$code}:{$rule->split}:{$rule->phase}";
            $this->cpRules[$key][] = [
                'from' => (int) $rule->place_from,
                'to' => (int) $rule->place_to,
                'points' => (int) $rule->points,
                'mult' => (int) $rule->game_point_multiplier,
            ];
        }
    }

    /**
     * Save aggregated per-run statistics into monte_carlo_results.
     *
     * @param  array<string, array<int, array{appearances: int, advanced_count: int, finals_count: int, titles: int, placement_sum: int}>>  $stats
     */
    private function saveResults(int $runId, array $stats): void
    {
        MonteCarloResult::where('run_id', $runId)->delete();

        $rows = [];
        foreach ($stats as $tournament => $teams) {
            foreach ($teams as $teamId => $row) {
                $rows[] = [
                    'run_id' => $runId,
                    'team_id' => $teamId,
                    'tournament' => $tournament,
                    'appearances' => $row['appearances'],
                    'advanced_count' => $row['advanced_count'],
                    'finals_count' => $row['finals_count'],
                    'titles' => $row['titles'],
                    'placement_sum' => $row['placement_sum'],
                ];
            }
        }

        foreach (array_chunk($rows, 400) as $chunk) {
            DB::table('monte_carlo_results')->insert($chunk);
        }
    }

    /**
     * Collect international tournament stats from a persisted Simulation.
     *
     * @param  array<string, array<int, array{appearances: int, advanced_count: int, finals_count: int, titles: int, placement_sum: int}>>  $stats
     */
    private function collectFromPersistedSimulation(int $simulationId, array &$stats): void
    {
        $stages = DB::table('stages')
            ->where('simulation_id', $simulationId)
            ->whereNull('region_id')
            ->get();

        $stagesByTournament = $stages->groupBy('tournament');

        foreach ($stagesByTournament as $tournament => $tStages) {
            $stageIds = $tStages->pluck('id')->all();
            $participantIds = StageTeam::whereIn('stage_id', $stageIds)->pluck('team_id')->unique()->all();

            $koStage = $tStages->first(fn ($s) => in_array($s->format, ['SINGLE_ELIM', 'SINGLE_ELIM_64', 'DOUBLE_ELIM'], true));
            $koTeamIds = $koStage ? StageTeam::where('stage_id', $koStage->id)->pluck('team_id')->unique()->all() : [];

            $finalSlot = $tournament === 'MSI' ? 'GRAND-FINAL' : 'FINAL';
            $finalMatch = $koStage
                ? GameMatch::where('stage_id', $koStage->id)->where('bracket_slot', $finalSlot)->first()
                : null;

            $finalists = $finalMatch ? array_filter([$finalMatch->team_a_id, $finalMatch->team_b_id]) : [];
            $championId = $finalMatch?->winner_id;

            foreach ($participantIds as $tid) {
                $place = 8;
                if ($tid === $championId) {
                    $place = 1;
                } elseif (in_array($tid, $finalists, true)) {
                    $place = 2;
                } elseif (in_array($tid, $koTeamIds, true)) {
                    $place = 4;
                }

                $this->recordStat(
                    $stats,
                    (string) $tournament,
                    (int) $tid,
                    in_array($tid, $koTeamIds, true),
                    in_array($tid, $finalists, true),
                    $tid === $championId,
                    $place
                );
            }
        }
    }

    /**
     * @param  array<string, array<int, array{appearances: int, advanced_count: int, finals_count: int, titles: int, placement_sum: int}>>  $stats
     */
    private function recordStat(
        array &$stats,
        string $tournament,
        int $teamId,
        bool $advanced,
        bool $finalist,
        bool $champion,
        int $place
    ): void {
        if (! isset($stats[$tournament][$teamId])) {
            $stats[$tournament][$teamId] = [
                'appearances' => 0,
                'advanced_count' => 0,
                'finals_count' => 0,
                'titles' => 0,
                'placement_sum' => 0,
            ];
        }

        $stats[$tournament][$teamId]['appearances']++;
        if ($advanced) {
            $stats[$tournament][$teamId]['advanced_count']++;
        }
        if ($finalist) {
            $stats[$tournament][$teamId]['finals_count']++;
        }
        if ($champion) {
            $stats[$tournament][$teamId]['titles']++;
        }
        $stats[$tournament][$teamId]['placement_sum'] += $place;
    }

    /**
     * Lightweight in-memory full season simulation for high-throughput Monte Carlo (100 - 10,000+ runs).
     *
     * @param  array<string, array<int, array{appearances: int, advanced_count: int, finals_count: int, titles: int, placement_sum: int}>>  $stats
     */
    private function runInMemorySeason(int $seed, array &$stats): void
    {
        $engine = new MatchEngine($seed);
        $cpTotals = [];
        foreach ($this->teamRatings as $tid => $_) {
            $cpTotals[$tid] = 0;
        }
        foreach ($this->guestTeamIds as $gid) {
            unset($cpTotals[$gid]);
        }

        // 1. Lock-in (64 teams SE: R64/R32/R16 Bo3, QF/SF/F Bo5)
        $liAll = [];
        foreach ($this->mainTeamIdsByRegion as $regionTeamIds) {
            foreach ($regionTeamIds as $tid) {
                $liAll[] = $tid;
            }
        }
        foreach ($this->guestTeamIds as $tid) {
            $liAll[] = $tid;
        }
        $liDraw = $engine->shuffle($liAll);
        $liRes = $this->simSingleElim($liDraw, $engine, [0 => 3, 1 => 3, 2 => 3, 3 => 5, 4 => 5, 5 => 5]);
        foreach ($liRes['placements'] as $tid => $place) {
            $this->recordStat($stats, 'LI', $tid, $place <= 8, $place <= 2, $place === 1, $place);
        }

        // 2. Split 1 + First Stand
        $fsTeamIds = [];
        foreach (['LCK', 'LPL', 'LEC', 'LCS', 'LCP', 'CBLOL'] as $code) {
            $teamIds = $this->mainTeamIdsByRegion[$code];
            $rr = $this->simRoundRobin($teamIds, $engine, 1, 3);
            $poCount = in_array($code, ['LPL', 'LEC'], true) ? 8 : 6;
            $seeded = [];
            for ($i = 0; $i < $poCount; $i++) {
                $seeded[$i + 1] = $rr['order'][$i];
            }
            $po = $this->simPlayoffSimple($seeded, $engine, 5);
            $places = $this->mergePlacements($po, $rr['order'], $poCount);
            $this->addSplitCp($cpTotals, $code, 'SPLIT1', $places, $rr);

            $fsTeamIds[] = $po[0];
            if (in_array($code, ['LCK', 'LPL'], true)) {
                $fsTeamIds[] = $po[1];
            }
        }

        $fsDraw = $engine->shuffle($fsTeamIds);
        $gA = $this->simGslGroup(array_slice($fsDraw, 0, 4), $engine, 3);
        $gB = $this->simGslGroup(array_slice($fsDraw, 4, 4), $engine, 3);
        $fsKo = $this->simSingleElim([$gA[0], $gB[1], $gB[0], $gA[1]], $engine, [0 => 5, 1 => 5]);
        foreach ($fsTeamIds as $tid) {
            $place = $fsKo['placements'][$tid] ?? 6;
            $this->recordStat($stats, 'FIRST_STAND', $tid, $place <= 4, $place <= 2, $place === 1, $place);
        }

        // 3. Split 2 + MSI + EWC
        $msiTeamIds = [];
        $ewcRegionPools = [];
        $lplSplit2Order = [];
        foreach (['LCK', 'LPL', 'LEC', 'LCS', 'LCP', 'CBLOL'] as $code) {
            $teamIds = $this->mainTeamIdsByRegion[$code];
            $rr = $this->simRoundRobin($teamIds, $engine, 1, 3);
            $poCount = $code === 'LPL' ? 8 : 6;
            $seeded = [];
            for ($i = 0; $i < $poCount; $i++) {
                $seeded[$i + 1] = $rr['order'][$i];
            }
            $po = $this->simPlayoffSimple($seeded, $engine, 5);
            $places = $this->mergePlacements($po, $rr['order'], $poCount);
            $this->addSplitCp($cpTotals, $code, 'SPLIT2', $places, $rr);

            $ewcRegionPools[$code] = $po;
            if ($code === 'LPL') {
                $lplSplit2Order = array_keys($places);
            }

            $msiTeamIds[] = $po[0];
            if (in_array($code, ['LCK', 'LPL'], true)) {
                $msiTeamIds[] = $po[1];
            }
        }

        $msiDraw = $engine->shuffle($msiTeamIds);
        $msiRes = $this->simSingleElim($msiDraw, $engine, [0 => 5, 1 => 5, 2 => 5]);
        $msiChampId = $msiRes['order'][0];
        foreach ($msiRes['placements'] as $tid => $place) {
            $this->recordStat($stats, 'MSI', $tid, $place <= 4, $place <= 2, $place === 1, $place);
        }

        // EWC (16 teams: MSI champ + 15 Split 2 playoff seeds)
        $ewcIds = [$msiChampId];
        foreach (['LCK' => 3, 'LPL' => 3, 'LCP' => 3, 'LEC' => 2, 'LCS' => 2, 'CBLOL' => 2] as $code => $cap) {
            $added = 0;
            foreach ($ewcRegionPools[$code] as $tid) {
                if (! in_array($tid, $ewcIds, true)) {
                    $ewcIds[] = $tid;
                    $added++;
                    if ($added >= $cap) {
                        break;
                    }
                }
            }
        }
        $ewcDraw = $engine->shuffle($ewcIds);
        $ewcRes = $this->simSingleElim($ewcDraw, $engine, [0 => 3, 1 => 3, 2 => 3, 3 => 5]);
        foreach ($ewcRes['placements'] as $tid => $place) {
            $this->recordStat($stats, 'EWC', $tid, $place <= 8, $place <= 2, $place === 1, $place);
        }

        // 4. Split 3 + Worlds + DCGI
        $worldsIds = [];
        $split3PlacesAll = [];
        foreach (['LCK', 'LPL', 'LEC', 'LCS', 'LCP', 'CBLOL'] as $code) {
            if ($code === 'LPL') {
                $ascIds = array_slice($lplSplit2Order, 0, 8);
                $nirIds = array_slice($lplSplit2Order, 8, 4);
                $ascRr = $this->simRoundRobin($ascIds, $engine, 2, 3);
                $nirRr = $this->simRoundRobin($nirIds, $engine, 2, 3);
                $kr1 = $this->simMatch($ascRr['order'][6], $nirRr['order'][0], 5, $engine);
                $kr2 = $this->simMatch($ascRr['order'][7], $nirRr['order'][1], 5, $engine);
                $seeded = [];
                for ($i = 0; $i < 6; $i++) {
                    $seeded[$i + 1] = $ascRr['order'][$i];
                }
                $seeded[7] = $kr1['winner_id'];
                $seeded[8] = $kr2['winner_id'];
                $po = $this->simPlayoffSimple($seeded, $engine, 5);
                $places = [];
                foreach ($po as $idx => $tid) {
                    $places[$tid] = $idx + 1;
                }
                $places[$kr1['loser_id']] = 9;
                $places[$kr2['loser_id']] = 10;
                $places[$nirRr['order'][2]] = 11;
                $places[$nirRr['order'][3]] = 12;
                $this->addSplitCp($cpTotals, 'LPL', 'SPLIT3', $places, $ascRr);
            } else {
                $teamIds = $this->mainTeamIdsByRegion[$code];
                $rr = $this->simRoundRobin($teamIds, $engine, 1, 3);
                $seeded = [];
                for ($i = 0; $i < 6; $i++) {
                    $seeded[$i + 1] = $rr['order'][$i];
                }
                $po = $this->simPlayoffSimple($seeded, $engine, 5);
                $places = $this->mergePlacements($po, $rr['order'], 6);
                $this->addSplitCp($cpTotals, $code, 'SPLIT3', $places, $rr);
            }

            foreach ($places as $tid => $pl) {
                $split3PlacesAll[$tid] = $pl;
            }

            // Pick Worlds seeds per region (LCK 4, LPL 4, LEC 3, LCS 3, LCP 3, CBLOL 2)
            $cap = match ($code) {
                'LCK', 'LPL' => 4,
                'LEC', 'LCS', 'LCP' => 3,
                default => 2,
            };
            $orderedIds = array_keys($places);
            $picked = [$orderedIds[0]];
            if ($code !== 'CBLOL') {
                $picked[] = $orderedIds[1];
            }
            $regionCpIds = $this->sortRegionByCp($code, $cpTotals, $places);
            foreach ($regionCpIds as $tid) {
                if (count($picked) >= $cap) {
                    break;
                }
                if (! in_array($tid, $picked, true)) {
                    $picked[] = $tid;
                }
            }
            foreach ($picked as $tid) {
                $worldsIds[] = $tid;
            }
        }

        // Worlds: Play-In (bottom 4 seeds -> 1 advances) + Swiss (16 teams -> 8) + SE Knockout (8 -> 1)
        $playInIds = array_slice($worldsIds, -4);
        $mainSwissIds = array_slice($worldsIds, 0, 15);
        $piRes = $this->simPlayoffSimple([
            1 => $playInIds[0],
            2 => $playInIds[1],
            3 => $playInIds[2],
            4 => $playInIds[3],
        ], $engine, 5);
        $swissIds = array_merge($mainSwissIds, [$piRes[0]]);
        $swissRes = $this->simSwiss16($swissIds, $engine);
        $worldsKoPairs = [];
        for ($i = 0; $i < 2; $i++) {
            $worldsKoPairs[] = $swissRes['q30'][$i];
            $worldsKoPairs[] = $swissRes['q32'][$i];
        }
        $worldsKoPairs[] = $swissRes['q31'][0];
        $worldsKoPairs[] = $swissRes['q32'][2];
        $worldsKoPairs[] = $swissRes['q31'][1];
        $worldsKoPairs[] = $swissRes['q31'][2];
        $worldsKo = $this->simSingleElim($worldsKoPairs, $engine, [0 => 5, 1 => 5, 2 => 5]);

        foreach ($worldsIds as $tid) {
            $inKo = isset($worldsKo['placements'][$tid]);
            $place = $worldsKo['placements'][$tid] ?? (in_array($tid, $swissIds, true) ? 12 : 18);
            $this->recordStat($stats, 'WORLDS', $tid, $inKo, $place <= 2, $place === 1, $place);
        }

        // DCGI (12 teams not in Worlds -> 12-team Swiss -> 8-team SE Knockout)
        $dcgiIds = [];
        foreach (['LPL' => 3, 'LCK' => 3, 'LCS' => 2, 'LEC' => 2, 'LCP' => 1, 'CBLOL' => 1] as $code => $cap) {
            $taken = 0;
            foreach ($this->sortRegionByCp($code, $cpTotals, $split3PlacesAll) as $tid) {
                if (in_array($tid, $worldsIds, true)) {
                    continue;
                }
                $dcgiIds[] = $tid;
                $taken++;
                if ($taken >= $cap) {
                    break;
                }
            }
        }
        $dcgiSwiss = $this->simDcgiSwiss12($dcgiIds, $engine);
        $dcgiKo = $this->simSingleElim($dcgiSwiss['qualified'], $engine, [0 => 5, 1 => 5, 2 => 5]);
        foreach ($dcgiIds as $tid) {
            $inKo = isset($dcgiKo['placements'][$tid]);
            $place = $dcgiKo['placements'][$tid] ?? 10;
            $this->recordStat($stats, 'DCGI', $tid, $inKo, $place <= 2, $place === 1, $place);
        }
    }

    /**
     * @return array{winner_id: int, loser_id: int, score_a: int, score_b: int}
     */
    private function simMatch(int $idA, int $idB, int $bestOf, MatchEngine $engine): array
    {
        return $engine->simulateMatchByIds(
            $idA,
            $this->teamRatings[$idA],
            $idB,
            $this->teamRatings[$idB],
            $bestOf
        );
    }

    /**
     * @param  array<int, int>  $teamIds
     * @param  array<int, int>  $roundBo
     * @return array{order: array<int, int>, placements: array<int, int>}
     */
    private function simSingleElim(array $teamIds, MatchEngine $engine, array $roundBo): array
    {
        $current = array_values($teamIds);
        $placements = [];
        $round = 0;

        while (count($current) > 1) {
            $bo = $roundBo[$round] ?? 5;
            $next = [];
            $loserRank = count($current);
            for ($i = 0; $i < count($current); $i += 2) {
                $m = $this->simMatch($current[$i], $current[$i + 1], $bo, $engine);
                $next[] = $m['winner_id'];
                $placements[$m['loser_id']] = $loserRank;
            }
            $current = $next;
            $round++;
        }

        $placements[$current[0]] = 1;
        asort($placements);

        return ['order' => array_keys($placements), 'placements' => $placements];
    }

    /**
     * @param  array<int, int>  $teamIds
     * @return array{order: array<int, int>, game_wins: array<int, int>}
     */
    private function simRoundRobin(array $teamIds, MatchEngine $engine, int $rounds, int $bo): array
    {
        $stats = [];
        foreach ($teamIds as $tid) {
            $stats[$tid] = ['w' => 0, 'gw' => 0, 'gl' => 0, 'rating' => $this->teamRatings[$tid]];
        }

        $n = count($teamIds);
        for ($r = 0; $r < $rounds; $r++) {
            for ($i = 0; $i < $n; $i++) {
                $idA = $teamIds[$i];
                for ($j = $i + 1; $j < $n; $j++) {
                    $idB = $teamIds[$j];
                    $m = $this->simMatch($idA, $idB, $bo, $engine);
                    $stats[$idA]['gw'] += $m['score_a'];
                    $stats[$idA]['gl'] += $m['score_b'];
                    $stats[$idB]['gw'] += $m['score_b'];
                    $stats[$idB]['gl'] += $m['score_a'];
                    $stats[$m['winner_id']]['w']++;
                }
            }
        }

        $ids = array_keys($stats);
        usort($ids, function (int $a, int $b) use ($stats) {
            if ($stats[$a]['w'] !== $stats[$b]['w']) {
                return $stats[$b]['w'] <=> $stats[$a]['w'];
            }
            $dA = $stats[$a]['gw'] - $stats[$a]['gl'];
            $dB = $stats[$b]['gw'] - $stats[$b]['gl'];
            if ($dA !== $dB) {
                return $dB <=> $dA;
            }

            return $stats[$b]['rating'] <=> $stats[$a]['rating'];
        });

        $gameWins = [];
        foreach ($stats as $tid => $s) {
            $gameWins[$tid] = $s['gw'];
        }

        return ['order' => $ids, 'game_wins' => $gameWins];
    }

    /**
     * @param  array<int, int>  $s  1-indexed team IDs
     * @return array<int, int> ordered team IDs [0 => 1st, 1 => 2nd, ...]
     */
    private function simPlayoffSimple(array $s, MatchEngine $engine, int $bo): array
    {
        $count = count($s);
        if ($count === 4) {
            $ub1 = $this->simMatch($s[1], $s[4], $bo, $engine);
            $ub2 = $this->simMatch($s[2], $s[3], $bo, $engine);
            $ubF = $this->simMatch($ub1['winner_id'], $ub2['winner_id'], $bo, $engine);
            $lb1 = $this->simMatch($ub1['loser_id'], $ub2['loser_id'], $bo, $engine);
            $lbF = $this->simMatch($ubF['loser_id'], $lb1['winner_id'], $bo, $engine);
            $gf = $this->simMatch($ubF['winner_id'], $lbF['winner_id'], $bo, $engine);

            return [$gf['winner_id'], $gf['loser_id'], $lbF['loser_id'], $lb1['loser_id']];
        }

        if ($count === 6) {
            $ub1 = $this->simMatch($s[3], $s[6], $bo, $engine);
            $ub2 = $this->simMatch($s[4], $s[5], $bo, $engine);
            $sf1 = $this->simMatch($s[1], $ub1['winner_id'], $bo, $engine);
            $sf2 = $this->simMatch($s[2], $ub2['winner_id'], $bo, $engine);
            $ubF = $this->simMatch($sf1['winner_id'], $sf2['winner_id'], $bo, $engine);
            $lb1 = $this->simMatch($sf1['loser_id'], $ub2['loser_id'], $bo, $engine);
            $lb2 = $this->simMatch($sf2['loser_id'], $ub1['loser_id'], $bo, $engine);
            $lb3 = $this->simMatch($lb1['winner_id'], $lb2['winner_id'], $bo, $engine);
            $lbF = $this->simMatch($ubF['loser_id'], $lb3['winner_id'], $bo, $engine);
            $gf = $this->simMatch($ubF['winner_id'], $lbF['winner_id'], $bo, $engine);

            return [$gf['winner_id'], $gf['loser_id'], $lbF['loser_id'], $lb3['loser_id'], $lb1['loser_id'], $lb2['loser_id']];
        }

        // 8 teams DE
        $ub1 = $this->simMatch($s[1], $s[8], $bo, $engine);
        $ub2 = $this->simMatch($s[4], $s[5], $bo, $engine);
        $ub3 = $this->simMatch($s[2], $s[7], $bo, $engine);
        $ub4 = $this->simMatch($s[3], $s[6], $bo, $engine);
        $sf1 = $this->simMatch($ub1['winner_id'], $ub2['winner_id'], $bo, $engine);
        $sf2 = $this->simMatch($ub3['winner_id'], $ub4['winner_id'], $bo, $engine);
        $ubF = $this->simMatch($sf1['winner_id'], $sf2['winner_id'], $bo, $engine);
        $lb1 = $this->simMatch($ub1['loser_id'], $ub2['loser_id'], $bo, $engine);
        $lb2 = $this->simMatch($ub3['loser_id'], $ub4['loser_id'], $bo, $engine);
        $lb2a = $this->simMatch($lb1['winner_id'], $sf2['loser_id'], $bo, $engine);
        $lb2b = $this->simMatch($lb2['winner_id'], $sf1['loser_id'], $bo, $engine);
        $lb3 = $this->simMatch($lb2a['winner_id'], $lb2b['winner_id'], $bo, $engine);
        $lbF = $this->simMatch($ubF['loser_id'], $lb3['winner_id'], $bo, $engine);
        $gf = $this->simMatch($ubF['winner_id'], $lbF['winner_id'], $bo, $engine);

        return [$gf['winner_id'], $gf['loser_id'], $lbF['loser_id'], $lb3['loser_id'], $lb2a['loser_id'], $lb2b['loser_id'], $lb1['loser_id'], $lb2['loser_id']];
    }

    /**
     * @param  array<int, int>  $teamIds
     * @return array<int, int> [0 => 1st, 1 => 2nd]
     */
    private function simGslGroup(array $teamIds, MatchEngine $engine, int $bo): array
    {
        $m1 = $this->simMatch($teamIds[0], $teamIds[3], $bo, $engine);
        $m2 = $this->simMatch($teamIds[1], $teamIds[2], $bo, $engine);
        $wM = $this->simMatch($m1['winner_id'], $m2['winner_id'], $bo, $engine);
        $lM = $this->simMatch($m1['loser_id'], $m2['loser_id'], $bo, $engine);
        $dec = $this->simMatch($wM['loser_id'], $lM['winner_id'], $bo, $engine);

        return [$wM['winner_id'], $dec['winner_id']];
    }

    /**
     * @param  array<int, int>  $teamIds
     * @return array{q30: array<int, int>, q31: array<int, int>, q32: array<int, int>}
     */
    private function simSwiss16(array $teamIds, MatchEngine $engine): array
    {
        $rec = [];
        foreach ($teamIds as $tid) {
            $rec[$tid] = ['w' => 0, 'l' => 0];
        }
        $q30 = [];
        $q31 = [];
        $q32 = [];

        for ($r = 1; $r <= 5; $r++) {
            $buckets = [];
            foreach ($teamIds as $tid) {
                if ($rec[$tid]['w'] >= 3 || $rec[$tid]['l'] >= 3) {
                    continue;
                }
                $buckets["{$rec[$tid]['w']}-{$rec[$tid]['l']}"][] = $tid;
            }
            krsort($buckets);
            foreach ($buckets as $key => $bIds) {
                [$w, $l] = array_map('intval', explode('-', $key));
                $bo = ($w === 2 || $l === 2) ? 3 : 1;
                $shuffled = $engine->shuffle($bIds);
                for ($i = 0; $i < count($shuffled); $i += 2) {
                    $m = $this->simMatch($shuffled[$i], $shuffled[$i + 1], $bo, $engine);
                    $rec[$m['winner_id']]['w']++;
                    $rec[$m['loser_id']]['l']++;
                    if ($rec[$m['winner_id']]['w'] === 3) {
                        if ($r === 3) {
                            $q30[] = $m['winner_id'];
                        } elseif ($r === 4) {
                            $q31[] = $m['winner_id'];
                        } else {
                            $q32[] = $m['winner_id'];
                        }
                    }
                }
            }
        }

        return ['q30' => $q30, 'q31' => $q31, 'q32' => $q32];
    }

    /**
     * @param  array<int, int>  $teamIds
     * @return array{qualified: array<int, int>}
     */
    private function simDcgiSwiss12(array $teamIds, MatchEngine $engine): array
    {
        $rec = [];
        foreach ($teamIds as $tid) {
            $rec[$tid] = ['w' => 0, 'l' => 0];
        }
        $qualified = [];
        $eliminated = [];

        // R1 Bo1
        $s1 = $engine->shuffle($teamIds);
        for ($i = 0; $i < 12; $i += 2) {
            $m = $this->simMatch($s1[$i], $s1[$i + 1], 1, $engine);
            $rec[$m['winner_id']]['w']++;
            $rec[$m['loser_id']]['l']++;
        }

        // R2-R4 Bo3
        for ($r = 2; $r <= 4; $r++) {
            $buckets = [];
            foreach ($teamIds as $tid) {
                if (isset($qualified[$tid]) || isset($eliminated[$tid])) {
                    continue;
                }
                $buckets["{$rec[$tid]['w']}-{$rec[$tid]['l']}"][] = $tid;
            }
            if ($r === 3 && count($buckets['0-2'] ?? []) === 3) {
                $tri = $buckets['0-2'];
                unset($buckets['0-2']);
                $triW = [$tri[0] => 0, $tri[1] => 0, $tri[2] => 0];
                foreach ([[0, 1], [0, 2], [1, 2]] as [$ia, $ib]) {
                    $m = $this->simMatch($tri[$ia], $tri[$ib], 3, $engine);
                    $triW[$m['winner_id']]++;
                }
                arsort($triW);
                $best = array_key_first($triW);
                $rec[$best] = ['w' => 1, 'l' => 2];
                foreach ($tri as $tid) {
                    if ($tid !== $best) {
                        $eliminated[$tid] = true;
                    }
                }
            }
            foreach ($buckets as $bIds) {
                $shuffled = $engine->shuffle($bIds);
                for ($i = 0; $i + 1 < count($shuffled); $i += 2) {
                    $m = $this->simMatch($shuffled[$i], $shuffled[$i + 1], 3, $engine);
                    $rec[$m['winner_id']]['w']++;
                    $rec[$m['loser_id']]['l']++;
                    if ($rec[$m['winner_id']]['w'] >= 2) {
                        $qualified[$m['winner_id']] = true;
                    }
                    if ($rec[$m['loser_id']]['l'] >= 3) {
                        $eliminated[$m['loser_id']] = true;
                    }
                }
            }
        }

        return ['qualified' => array_keys($qualified)];
    }

    /**
     * @param  array<int, int>  $poOrder
     * @param  array<int, int>  $rrOrder
     * @return array<int, int>
     */
    private function mergePlacements(array $poOrder, array $rrOrder, int $poCount): array
    {
        $places = [];
        foreach ($poOrder as $idx => $tid) {
            $places[$tid] = $idx + 1;
        }
        $rank = $poCount + 1;
        foreach ($rrOrder as $tid) {
            if (! isset($places[$tid])) {
                $places[$tid] = $rank++;
            }
        }

        return $places;
    }

    /**
     * @param  array<int, int>  $cpTotals
     * @param  array<int, int>  $places
     * @param  array{order: array<int, int>, game_wins: array<int, int>}  $rr
     */
    private function addSplitCp(array &$cpTotals, string $code, string $split, array $places, array $rr): void
    {
        if ($code === 'LCP') {
            $regRules = $this->cpRules["LCP:{$split}:REGULAR"] ?? [];
            $poRules = $this->cpRules["LCP:{$split}:PLAYOFF"] ?? [];
            foreach ($rr['order'] as $idx => $tid) {
                $regRank = $idx + 1;
                $pts = 0;
                foreach ($regRules as $r) {
                    if ($regRank >= $r['from'] && $regRank <= $r['to']) {
                        $pts += $r['points'] + ($rr['game_wins'][$tid] * $r['mult']);
                        break;
                    }
                }
                $poPlace = $places[$tid] ?? 99;
                foreach ($poRules as $r) {
                    if ($poPlace >= $r['from'] && $poPlace <= $r['to']) {
                        $pts += $r['points'];
                        break;
                    }
                }
                $cpTotals[$tid] += $pts;
            }

            return;
        }

        $rules = $this->cpRules["{$code}:{$split}:FINAL"] ?? [];
        foreach ($places as $tid => $place) {
            foreach ($rules as $r) {
                if ($place >= $r['from'] && $place <= $r['to']) {
                    $cpTotals[$tid] += $r['points'];
                    break;
                }
            }
        }
    }

    /**
     * @param  array<int, int>  $cpTotals
     * @param  array<int, int>  $split3Places
     * @return array<int, int>
     */
    private function sortRegionByCp(string $code, array $cpTotals, array $split3Places): array
    {
        $ids = $this->mainTeamIdsByRegion[$code];
        usort($ids, function (int $a, int $b) use ($cpTotals, $split3Places) {
            if ($cpTotals[$a] !== $cpTotals[$b]) {
                return $cpTotals[$b] <=> $cpTotals[$a];
            }
            $pa = $split3Places[$a] ?? 999;
            $pb = $split3Places[$b] ?? 999;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return $this->teamRatings[$b] <=> $this->teamRatings[$a];
        });

        return $ids;
    }
}
