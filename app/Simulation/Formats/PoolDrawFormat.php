<?php

namespace App\Simulation\Formats;

use App\Models\Team;
use App\Simulation\MatchEngine;

class PoolDrawFormat
{
    /**
     * Draw 16 teams into 4 groups of 4, one team from each pool per group.
     * Rule: two teams of the same region may NOT share a group.
     *
     * @param  array<int, array<int, Team>>  $pools  Map pool number (1..4) => list of teams
     * @return array<string, array<int, array{team: Team, pool: int}>> Groups A-D
     */
    public function drawGroups(array $pools, MatchEngine $engine): array
    {
        for ($attempt = 0; $attempt < 5000; $attempt++) {
            $shuffled = [];
            foreach ($pools as $poolNum => $teams) {
                $shuffled[$poolNum] = $engine->shuffle($teams);
            }

            // groups[gi][poolNum] = team
            $groups = [];
            for ($gi = 0; $gi < 4; $gi++) {
                $groups[$gi] = [
                    1 => $shuffled[1][$gi],
                    2 => $shuffled[2][$gi],
                    3 => $shuffled[3][$gi],
                    4 => $shuffled[4][$gi],
                ];
            }

            $valid = true;
            foreach ($groups as $entries) {
                $regions = array_map(fn (Team $t) => $t->region_id, $entries);
                if (count(array_unique($regions)) < 4) {
                    $valid = false;
                    break;
                }
            }
            if (! $valid) {
                continue;
            }

            $named = [];
            foreach (['A', 'B', 'C', 'D'] as $i => $name) {
                $named[$name] = [];
                foreach ([1, 2, 3, 4] as $poolNum) {
                    $named[$name][] = ['team' => $groups[$i][$poolNum], 'pool' => $poolNum];
                }
            }

            return $named;
        }

        throw new \RuntimeException('Failed to find valid EWC group draw within 5000 attempts.');
    }
}
