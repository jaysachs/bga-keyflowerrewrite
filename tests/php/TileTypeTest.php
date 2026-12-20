<?php

declare(strict_types=1);

namespace Bga\Games\keyflowerrewrite\Model {

function clienttranslate(string $text): string {
    return "KFTEST:" . $text;
}

}


namespace Bga\Games\keywflowerrewrite\Tests {

use Bga\Games\keyflowerrewrite\Model\{
    EdgeType,
    Season,
    TileType,
};

use TestBase;


final class TileTypeTest extends TestBase
{
    public function testStandardBoatsFlippable(): void {
        foreach (TileType::initialStandardBoats(6) as $bt) {
            $this->assertTrue($bt->flip() !== null, "boat {$bt->value} should be flippable");
        }
    }

    public function testSanityChecks(): void
    {
        $this->assertEquals(6, count(TileType::initialHomeTiles()));

        $sts = TileType::initialSeasonTiles(Season::SPRING);
        $this->assertEquals(12, count($sts));
        $this->assertEquals(0, count(array_filter($sts, fn ($t) => $t->isBoat())));

        $sts = TileType::initialSeasonTiles(Season::SUMMER);
        $this->assertEquals(12, count($sts));
        $this->assertEquals(4, count(array_filter($sts, fn ($t) => $t->isBoat())));
        $this->assertEquals(4, count(array_filter($sts, fn ($t) => $t->isBoat() && $t->flip() !== null)));

        $sts = TileType::initialSeasonTiles(Season::FALL);
        $this->assertEquals(12, count($sts));
        $this->assertEquals(0, count(array_filter($sts, fn ($t) => $t->isBoat())));

        $sts = TileType::initialSeasonTiles(Season::WINTER);
        $this->assertEquals(12, count($sts));
        $this->assertEquals(0, count(array_filter($sts, fn ($t) => $t->isBoat())));

        for ($p = 2; $p <= 6; ++$p) {
            $this->assertEquals($p, count(TileType::initialStandardBoats($p)));
        }
    }

    public function testAllClassified(): void
    {
        foreach (TileType::cases() as $tt) {
            $i = 0;
            if ($tt->isStandardBoat()) {$i++;}
            if ($tt->isHome()) {$i++;}
            if ($tt->isTurnOrder()) {$i++;}
            foreach (Season::cases() as $season) {
                if ($tt->season() == $season) { $i++; }
            }
            $this->assertTrue($i == 1, "{$tt->value} is $i");
        }
    }

    public function testRoadCounts(): void {
        foreach (TileType::cases() as $tt) {
            $edges = $tt->edges();
            $roads = count(array_filter($edges, fn ($e) => $e == EdgeType::ROAD));
            $water = count(array_filter($edges, fn ($e) => $e == EdgeType::WATER));
            $open = count(array_filter($edges, fn ($e) => $e == EdgeType::OPEN));
            if ($tt->isHome()) {
                $this->assertEquals(1, $water);
                $this->assertEquals(5, $roads);
                $this->assertEquals(0, $open);
            } else if ($tt->isBoat()) {
                $this->assertEquals(2, $water);
                $this->assertEquals(0, $roads);
                $this->assertEquals(4, $open);
            } else if ($tt->season() == Season::SPRING) {
                $this->assertEquals(0, $water);
                $this->assertEquals(4, $roads);
                $this->assertEquals(2, $open);
            } else if ($tt->season() == Season::SUMMER) {
                $this->assertEquals(0, $water);
                $this->assertEquals(3, $roads);
                $this->assertEquals(3, $open);
            } else if ($tt->season() == Season::FALL) {
                $this->assertEquals(0, $water);
                $this->assertEquals(2, $roads);
                $this->assertEquals(4, $open);
            } else if ($tt->season() == Season::WINTER) {
                $this->assertEquals(0, $water);
                $this->assertEquals(1, $roads);
                $this->assertEquals(5, $open);
            }
        }
    }

    public function testTranslations(): void {
        foreach (TileType::cases() as $tt) {
            $n = $tt->translatedName();
            $this->assertTrue(str_starts_with($n, "KFTEST:"), "Tile {$tt->value} does not have a translated name '{$n}'");
        }
    }
}

}