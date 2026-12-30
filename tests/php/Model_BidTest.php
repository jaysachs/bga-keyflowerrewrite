<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    BidResult,
    Direction,
    MovedBid,
    RowCol,
    TileType,
    VillageTile,
    WorkerColor,
    WorkerGroup
};


final class Model_BidTest extends ModelTestBase {

    public function testBid_emptyLot(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->bid($lot1->tile_id, [], 1, WorkerColor::BLUE);

        $this->assertEquals(new BidResult($wg, $wg,  $lot1->tile_id, []), $result);

        // also verify store was called
    }

    public function testBid_insufficientWorkers(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 5, WorkerColor::BLUE), "Insufficent workers from hand");

        // also verify store was NOT called
    }

    public function testBid_mustMatchActivationColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->productionActivations()->add(WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 1, WorkerColor::BLUE), "bids must match bid color");
    }

    public function testBid_overbiddingSucceeds(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $wg = $this->initializeVillageWorkers(WorkerColor::RED, 3);

        $result = $this->model->bid($lot1->tile_id, [], 3, WorkerColor::RED);

        $this->assertEquals(new BidResult($wg, $wg,  $lot1->tile_id, []), $result);

        // also verify store was called
    }

    public function testBid_overbiddingInsufficientLess(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $this->initializeVillageWorkers(WorkerColor::RED, 1);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 1, WorkerColor::RED), "new bid must be high bid");
    }

    public function testBid_overbiddingInsufficientEquals(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $this->initializeVillageWorkers(WorkerColor::RED, 3);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 2, WorkerColor::RED), "multiple high bids: 2");
    }

    public function testBid_overbiddingWrongColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::YELLOW, 2)]);
        $this->initializeVillageWorkers(WorkerColor::RED, 3);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 3, WorkerColor::RED), "bids must match bid color");
    }

    public function testBid_overbiddingDifferentColorWithBoat4a(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4A, RowCol::of(52,50), Direction::NORTH));
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 3);

        $result = $this->model->bid($lot1->tile_id, [], 3, WorkerColor::BLUE);

        $this->assertEquals(new BidResult($wg, $wg,  $lot1->tile_id, []), $result);
    }

    public function testBid_overbiddingWithBoat4aNotAllowedForGreen(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::GREEN, 2)]);
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4A, RowCol::of(52,50), Direction::NORTH));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 3);

        $this->assertThrows(fn() => $this->model->bid($lot1->tile_id, [], 3, WorkerColor::BLUE), "bids must match bid color");
    }

    public function testBid_moveBid(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, []);
        $bid1 = $this->makeWorkerGroup(WorkerColor::RED, 1);
        $lot2 = $this->addLot(TileType::WOODCUTTER, [
            self::PID1 => $bid1,
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)
        ]);

        $result = $this->model->bid($lot1->tile_id, [$lot2->tile_id], 0, WorkerColor::RED);

        $this->assertEquals(new BidResult($bid1, WorkerGroup::of(), $lot1->tile_id, [new MovedBid($bid1, $lot2)]), $result);
    }

    public function testBid_moveBidCantMoveWinningBid(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, []);
        $bid1 = $this->makeWorkerGroup(WorkerColor::RED, 3);
        $lot2 = $this->addLot(TileType::WOODCUTTER, [
            self::PID1 => $bid1,
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)
        ]);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [$lot2->tile_id], 0, WorkerColor::RED));
    }

    public function testBid_moveBidWithHandWorkers(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 1),
        ]);
        $bid1 = $this->makeWorkerGroup(WorkerColor::RED, 1);
        $lot2 = $this->addLot(TileType::WOODCUTTER, [
            self::PID1 => $bid1,
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)
        ]);
        $wg = $this->initializeVillageWorkers(WorkerColor::RED, 2);

        $result = $this->model->bid($lot1->tile_id, [$lot2->tile_id], 2, WorkerColor::RED);

        $resultingBid = WorkerGroup::of(...$wg->allItems());
        $resultingBid->addGroup($bid1);
        $this->assertEquals(new BidResult($resultingBid, $wg, $lot1->tile_id, [new MovedBid($bid1, $lot2)]), $result);

        // now verify bid saved properly
        $model = $this->modelFor(self::PID1);
        $this->assertEquals($resultingBid, $model->market()->lotByTileId($lot1->tile_id)?->bidBy(self::PID1));
        $this->assertEquals(0, $model->market()->lotByTileId($lot2->tile_id)?->bidBy(self::PID1)?->size());
    }

    public function testBid_moveBidMustHaveOneColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 1),
        ]);
        $bid1 = $this->makeWorkerGroup(WorkerColor::RED, 1);
        $lot2 = $this->addLot(TileType::WOODCUTTER, [
            self::PID1 => $bid1,
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)
        ]);
        $this->initializeVillageWorkers(WorkerColor::BLUE, 3);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [$lot2->tile_id], 1, WorkerColor::BLUE), "bids must match bid color");
    }

}