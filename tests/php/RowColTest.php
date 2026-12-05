<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    Direction,
    RowCol,
};

final class RowColTest extends TestBase
{
    public function testNeighbors(): void {
        $rc = RowCol::of(12, 15);

        $other = RowCol::neighbor($rc, Direction::NORTH);
        $this->assertEquals(10, RowCol::row($other));
        $this->assertEquals(15, RowCol::col($other));

        $other = RowCol::neighbor($rc, Direction::NORTHEAST);
        $this->assertEquals(11, RowCol::row($other));
        $this->assertEquals(16, RowCol::col($other));

        $other = RowCol::neighbor($rc, Direction::NORTHWEST);
        $this->assertEquals(11, RowCol::row($other));
        $this->assertEquals(14, RowCol::col($other));

        $other = RowCol::neighbor($rc, Direction::SOUTH);
        $this->assertEquals(14, RowCol::row($other));
        $this->assertEquals(15, RowCol::col($other));

        $other = RowCol::neighbor($rc, Direction::SOUTHEAST);
        $this->assertEquals(13, RowCol::row($other));
        $this->assertEquals(16, RowCol::col($other));

        $other = RowCol::neighbor($rc, Direction::SOUTHWEST);
        $this->assertEquals(13, RowCol::row($other));
        $this->assertEquals(14, RowCol::col($other));
    }

    public function testDistance(): void {
        $c = RowCol::of(50, 50);
        $this->assertEquals(0, RowCol::distance($c, $c));
        $todo = [$c];
        $seen = [];
        for ($i = 1; $i < 4; ++$i) {
            $next = [];
            foreach ($todo as $t) {
                foreach (Direction::cases() as $dir) {
                    $nb = RowCol::neighbor($t, $dir);
                    if (array_search($nb, $seen) !== false) {
                        continue;
                    }
                    // error_log("{$i}: looking at {$nb}, next=[" . implode(',', $next) . "], seen=[" . implode(',', $seen) . "]");
                    $this->assertEquals($i, RowCol::distance($c, $nb), "comparing distance {$c} -> {$nb}");
                    $next[] = $nb;
                    $seen[] = $nb;
                }
                $seen[] = $t;
            }
            $todo = $next;
        }
    }
}
