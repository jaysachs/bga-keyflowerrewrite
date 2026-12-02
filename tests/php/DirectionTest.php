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

    public function testDeoriented(): void {
        foreach (Direction::cases() as $d) {
            $this->assertEquals($d, $d->deorientTo(Direction::NORTH));
            // $this->assertEquals($d, Direction::NORTH->deorientTo($d));
        }

        $this->assertEquals(Direction::SOUTHEAST, Direction::NORTHWEST->deorientTo(Direction::SOUTH));
        $this->assertEquals(Direction::SOUTHWEST, Direction::NORTHWEST->deorientTo(Direction::NORTHEAST));
        $this->assertEquals(Direction::SOUTH, Direction::NORTHWEST->deorientTo(Direction::SOUTHEAST));
    }

    public function testOpposite(): void {
        $this->assertEquals(Direction::SOUTH, Direction::NORTH->opposite());
        $this->assertEquals(Direction::SOUTHWEST, Direction::NORTHEAST->opposite());
        $this->assertEquals(Direction::SOUTHEAST, Direction::NORTHWEST->opposite());
        $this->assertEquals(Direction::NORTH, Direction::SOUTH->opposite());
        $this->assertEquals(Direction::NORTHWEST, Direction::SOUTHEAST->opposite());
        $this->assertEquals(Direction::NORTHEAST, Direction::SOUTHWEST->opposite());
    }
}
