<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    Direction,
    RowCol,
};

final class RowColTest extends TestBase
{
    public function testNeighbors(): void {
        $rc = RowCol::fromRowCol(12, 15);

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
}
