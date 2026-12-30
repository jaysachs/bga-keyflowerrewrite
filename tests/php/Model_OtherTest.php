<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    DockTile,
    Season,
    Skill,
    SkillSet,
    SkillType,
    TileType,
    WorkerColor,
};


final class Model_OtherTest extends ModelTestBase {

   public function testNextSeason(): void {
        foreach (Season::cases() as $season) {
            $model = $this->modelFor(0);
            $result = $model->nextSeason();

            $this->assertEquals($season, $result["season"]);

            $this->assertTrue($model->currentStartPlayerId() !== 0, "should have start player");

            $newData = $model->allData();
            $lots = $newData->market->lots();
            // 2p has 6 tiles plus 1 start player to bid on
            $this->assertEquals($season == Season::WINTER ? 1 : 7, count($lots), "{$season->value}");

            foreach ($lots as $lot) {
                $this->assertTrue($lot->type->season() == $season || $lot->type->isTurnOrder(), "lots should be spring or start player {$season->value}");
            }

            $boats = $newData->dock->boats();
            $expectedBoats = match ($season) {
                Season::SPRING, Season::SUMMER => [TileType::KEYFLOWER, TileType::SEABASTION],
                Season::FALL => [TileType::KEYFLOWER_U, TileType::SEABASTION],
                Season::WINTER => [TileType::KEYFLOWER_U, TileType::SEABASTION_U]
            };
            $this->assertEquals($expectedBoats, array_map(fn ($b) => $b->type, $boats), "{$season->value}");
            foreach ($boats as $boat) {
                $this->assertEquals($boat->type->passengerCapacity(), $boat->passengers()->size());
                $this->assertEquals($boat->type->cargoCapacity(), $boat->cargo()->size());
                // simulate end of season stuff
                $boat->takeAllCargo();
                $boat->takeAllPassengers();
            }

            // simulate end of season stuff
            $newData->market->removeUnbidLots();
            $model->debug_saveAllData();
        }
    }

    public function testTurnOrderAndBoatSelection_2p_turnOrderTileBid(): void {
        $bid = $this->makeWorkerGroup(WorkerColor::RED, 1);
        $lot = $this->addLot(TileType::TURN_ORDER_2, [self::PID2 => $bid]);
        $wg1 = $this->makeWorkerGroup(WorkerColor::RED, 3);
        $s1 = new Skill(100, SkillType::ANVIL);
        $ss1 = SkillSet::of($s1);
        $wg2 = $this->makeWorkerGroup(WorkerColor::BLUE, 2);
        $s2 = new Skill(101, SkillType::PICKAXE);
        $ss2 = SkillSet::of($s2);
        $boat1 = $this->addBoat(TileType::KEYFLOWER, $wg1, $ss1);
        $boat2 = $this->addBoat(TileType::SEABASTION, $wg2, $ss2);



        $nt = $this->modelFor(0)->processNextTurnOrderTile();
        $this->assertEquals([
            'winningPlayerId' => self::PID2,
            'winningBid' => $bid,
            'gotStartPlayer' => true,
            'lot' => $lot,
            'needsBoat' => true
        ], $nt);

        $model = $this->modelFor(self::PID2);
        $sb = $model->selectBoat($boat1->id);
        $this->assertEquals([
            "boat" => new DockTile($boat1->id, $boat1->type, self::PID2),
            "passengers" => $wg1,
            "cargo" => SkillSet::of($s1)
        ], $sb);
        $this->assertEquals(0, $model->dock()->boatById($boat1->id)?->passengers()->size());
        $this->assertEquals(0, $model->dock()->boatById($boat1->id)?->cargo()->size());

        $model = $this->modelFor(0);
        $nt = $model->processNextTurnOrderTile();
        $this->assertEquals(null, $nt);

        $pid = $model->nextPlayerNeedingBoat();
        $this->assertEquals(self::PID1, $pid);

        $model = $this->modelFor(self::PID1);
        $sb = $model->selectBoat($boat2->id);
        $this->assertEquals([
            "boat" => new DockTile($boat2->id, $boat2->type, self::PID1),
            "passengers" => $wg2,
            "cargo" => SkillSet::of($s2)
        ], $sb);
        $this->assertEquals(0, $model->dock()->boatById($boat2->id)?->passengers()->size());
        $this->assertEquals(0, $model->dock()->boatById($boat2->id)?->cargo()->size());

        $model = $this->modelFor(0);
        $nt = $model->processNextTurnOrderTile();
        $this->assertEquals(null, $nt);
        $this->assertEquals(null, $model->nextPlayerNeedingBoat());
    }

    public function testTurnOrderAndBoatSelection_2p_noTurnOrderTileBid(): void {
        $bid = $this->makeWorkerGroup(WorkerColor::RED, 1);
        $lot = $this->addLot(TileType::TURN_ORDER_2);
        $wg1 = $this->makeWorkerGroup(WorkerColor::RED, 3);
        $s1 = new Skill(100, SkillType::ANVIL);
        $ss1 = SkillSet::of($s1);
        $wg2 = $this->makeWorkerGroup(WorkerColor::BLUE, 2);
        $s2 = new Skill(101, SkillType::PICKAXE);
        $ss2 = SkillSet::of($s2);
        $boat1 = $this->addBoat(TileType::KEYFLOWER, $wg1, $ss1);
        $boat2 = $this->addBoat(TileType::SEABASTION, $wg2, $ss2);

        $nt = $this->modelFor(0)->processNextTurnOrderTile();
        $this->assertEquals(null, $nt);

        $model = $this->modelFor(self::PID1);
        $sb = $model->selectBoat($boat1->id);
        $this->assertEquals([
            "boat" => $boat1,
            "passengers" => $wg1,
            "cargo" => SkillSet::of($s1)
        ], $sb);
        $this->assertEquals(0, $model->dock()->boatById($boat1->id)?->passengers()->size());
        $this->assertEquals(0, $model->dock()->boatById($boat1->id)?->cargo()->size());

        $model = $this->modelFor(0);
        $nt = $model->processNextTurnOrderTile();
        $this->assertEquals(null, $nt);

        $pid = $model->nextPlayerNeedingBoat();
        $this->assertEquals(self::PID2, $pid);

        $model = $this->modelFor(self::PID2);
        $sb = $model->selectBoat($boat2->id);
        $this->assertEquals([
            "boat" => new DockTile($boat2->id, $boat2->type, self::PID2),
            "passengers" => $wg2,
            "cargo" => SkillSet::of($s2)
        ], $sb);
        $this->assertEquals(0, $model->dock()->boatById($boat2->id)?->passengers()->size());
        $this->assertEquals(0, $model->dock()->boatById($boat2->id)?->cargo()->size());

        $model = $this->modelFor(0);
        $nt = $model->processNextTurnOrderTile();
        $this->assertEquals(null, $nt);
        $this->assertEquals(null, $model->nextPlayerNeedingBoat());
    }
}