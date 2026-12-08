<?php

namespace Tests\Unit;

use App\Models\Team;
use App\Simulation\Formats\GroupDrawFormat;
use App\Simulation\MatchEngine;
use PHPUnit\Framework\TestCase;

class GroupDrawTest extends TestCase
{
    public function test_two_group_draw_respects_all_constraints_across_1000_runs(): void
    {
        $makeTeam = function (int $id, int $regionId, string $code): Team {
            $t = new Team(['region_id' => $regionId, 'code' => $code, 'rating' => 1400]);
            $t->id = $id;

            return $t;
        };

        $pool1 = [
            'LCK1' => $makeTeam(1, 2, 'GEN'),
            'LCK2' => $makeTeam(2, 2, 'HLE'),
            'LPL1' => $makeTeam(3, 1, 'BLG'),
            'LPL2' => $makeTeam(4, 1, 'IG'),
        ];
        $pool2 = [
            'LEC1' => $makeTeam(5, 3, 'G2'),
            'LCS1' => $makeTeam(6, 4, 'LYON'),
            'LCP1' => $makeTeam(7, 5, 'TSW'),
            'CBLOL1' => $makeTeam(8, 6, 'LOS'),
        ];

        $draw = new GroupDrawFormat;
        $engine = new MatchEngine(2026);

        for ($i = 0; $i < 1000; $i++) {
            $groups = $draw->drawTwoGroups($pool1, $pool2, $engine);

            foreach (['A', 'B'] as $g) {
                $entries = $groups[$g];
                $this->assertCount(4, $entries);

                $regionIds = array_map(fn ($e) => $e['team']->region_id, $entries);
                $this->assertCount(4, array_unique($regionIds), "Duplicate region in group {$g}");

                $p1 = array_values(array_filter($entries, fn ($e) => $e['pool'] === 1));
                $p2 = array_values(array_filter($entries, fn ($e) => $e['pool'] === 2));
                $this->assertCount(2, $p1);
                $this->assertCount(2, $p2);

                $seed0 = substr($p1[0]['label'], -1);
                $seed1 = substr($p1[1]['label'], -1);
                $this->assertNotSame($seed0, $seed1, "Pool 1 teams in group {$g} must have different seeds");
            }
        }
    }
}
