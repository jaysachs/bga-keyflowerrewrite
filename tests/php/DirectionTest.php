<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    Direction
};

final class DirectionTest extends TestBase
{
    public function testOriented(): void {
        foreach (Direction::cases() as $d) {
            $this->assertEquals($d, $d->orientedTo(Direction::NORTH));
            $this->assertEquals($d, Direction::NORTH->orientedTo($d));
        }

        $this->assertEquals(Direction::SOUTHEAST, Direction::NORTHWEST->orientedTo(Direction::SOUTH));
    }
}
