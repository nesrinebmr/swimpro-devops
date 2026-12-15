<?php

use PHPUnit\Framework\TestCase;

final class SwimProFunctionsTest extends TestCase
{
    public function testSwimmerAge(): void
    {
        $this->assertSame(15, swimmer_age('2011-05-10', '2026-07-20'));
    }

    public function testLaneOrderForEightLanes(): void
    {
        $this->assertSame(
            [4, 5, 3, 6, 2, 7, 1, 8],
            lane_order(8)
        );
    }

    public function testSplitHeatsDistributesSwimmersCorrectly(): void
    {
        $items = [];

        for ($i = 1; $i <= 9; $i++) {
            $items[] = ['id' => $i, 'seed_time' => (float) $i];
        }

        $heats = split_heats($items, 4);

        $this->assertCount(3, $heats);
        $this->assertSame([4, 3, 2], array_map('count', $heats));
        $this->assertSame(9, array_sum(array_map('count', $heats)));
    }

    public function testSortBySeed(): void
    {
        $items = [
            ['id' => 3, 'seed_time' => 58.5],
            ['id' => 1, 'seed_time' => 55.2],
            ['id' => 2, 'seed_time' => 55.2],
            ['id' => 4, 'seed_time' => null],
        ];

        $sorted = sort_by_seed($items);

        $this->assertSame([1, 2, 3, 4], array_column($sorted, 'id'));
    }

    public function testRankStandingsHandlesTies(): void
    {
        $list = [
            [
                'club' => 'Club B',
                'points' => 20,
                'gold' => 1,
                'silver' => 0,
                'bronze' => 0,
            ],
            [
                'club' => 'Club A',
                'points' => 30,
                'gold' => 2,
                'silver' => 0,
                'bronze' => 0,
            ],
            [
                'club' => 'Club C',
                'points' => 20,
                'gold' => 1,
                'silver' => 0,
                'bronze' => 0,
            ],
        ];

        $ranked = rank_standings($list);

        $this->assertSame(
            ['Club A', 'Club B', 'Club C'],
            array_column($ranked, 'club')
        );

        $this->assertSame([1, 2, 2], array_column($ranked, 'place'));
    }
}
