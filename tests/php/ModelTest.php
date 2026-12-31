<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    AllGameData,
    BidResult,
    Direction,
    DockTile,
    MarketLot,
    Model,
    MovedBid,
    ProductionResult,
    Resource,
    ResourceMove,
    ResourceSet,
    ResourceType,
    RowCol,
    Season,
    Skill,
    SkillSet,
    SkillType,
    TileType,
    TileUpgrade,
    VillageTile,
    Worker,
    WorkerColor,
    WorkerGroup
};


final class ModelTest extends TestBase {

    private int $lastWorkerId = 1000;
    private int $lastLotId = 3000;
    private int $lastResourceId = 4000;
    private int $lastSkillId = 5000;

    private Model $model;
    private InMemoryStore $ps;

    public function setUp(): void {
        $pids = [self::PID1, self::PID2];
        $this->ps = new InMemoryStore(new AllGameData($pids));
        $data = Model::createNewGame($pids, $this->ps, false);
        $data->market->removeUnbidLots();
        $this->ps->saveAllData($data);

        $this->model = $this->modelFor(self::PID1);
        foreach ($this->model->villages() as $village) {
            $village->workers()->takeNWorkersOfColor(40, WorkerColor::ANY);
        }
    }

    private const PID1 = 101;
    private const PID2 = 102;
    private const ORDER = [ 0 => self::PID1, self::PID1 => self::PID2, self::PID2 => self::PID1 ];

    private function makeResource(ResourceType $type): Resource {
        return new Resource($this->lastResourceId++, $type);
    }

    private function makeSkill(SkillType $type): Skill {
        return new Skill($this->lastSkillId++, $type);
    }

    private function makeWorker(WorkerColor $color): Worker {
        return new Worker($this->lastWorkerId++, $color);
    }

    private function workerGroup(WorkerColor... $colors): WorkerGroup {
        return new WorkerGroup(array_map($this->makeWorker(...), $colors));
    }

    private function setWorkerStock(WorkerColor... $colors): WorkerGroup {
        $this->model->workerStock()->takeFromBag(200);
        $workers = [];
        foreach ($colors as $color) {
            $worker = $this->makeWorker($color);
            $workers[] = $worker;
            $this->model->workerStock()->putInBag($worker);
        }
        return new WorkerGroup($workers);
    }

    private function addBoat4bToVillage(): void {
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4B, RowCol::of(52,50), Direction::NORTH));
    }

    protected function addBoat3aToVillage(): void {
        $this->model->village()->placeTile(new VillageTile(10001, TileType::BOAT3A, RowCol::of(52,50), Direction::NORTH));
    }

    /** @param array<int,WorkerGroup> $bids */
    private function addLot(TileType $type, array $bids = []): MarketLot {
        $lot = new MarketLot($this->lastLotId++, $type, $bids);
        $this->model->market()->addLot($lot);
        return $lot;
    }

    private function addBoat(TileType $type, WorkerGroup $passengers, SkillSet $cargo): DockTile {
        $boat = new DockTile(++$this->lastLotId, $type, 0, $passengers, $cargo);
        $this->model->dock()->add($boat);
        return $boat;
    }

    private function modelFor(int $pid): Model {
        return new Model($pid, self::ORDER, $this->ps);
    }

    private function initializeVillageWorkers(WorkerColor $color, int $num) : WorkerGroup {
        $wg = $this->makeWorkerGroup($color, $num);
        $this->model->village()->addWorkerGroup($wg);
        return $wg;
    }

    private function makeWorkerGroup(WorkerColor $color, int $num) : WorkerGroup {
        $w = [];
        for ($i = 0; $i < $num; ++$i) {
            $w[] = $this->makeWorker($color);
        }
        return new WorkerGroup($w);
    }


    // next season tests

    public function testNextSeason(): void {
        $pids = [self::PID1, self::PID2];
        Model::createNewGame($pids, $this->ps);

        foreach (Season::cases() as $season) {
            $model = $this->modelFor(0);
            $result = $model->nextSeason();

            $this->assertEquals($season, $result["season"]);

            $this->assertTrue($model->currentStartPlayerId() !== 0, "should have start player");

            $newData = $this->ps->readAllData();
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
        }
    }


    // activation tests

    public function testActivate_boat4b_works_multiColorsfromStock(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $this->addBoat4bToVillage();

        $wg = WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW), $this->makeWorker(WorkerColor::RED));
        $this->model->village()->addWorkerGroup($wg);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::RED, WorkerColor::YELLOW], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, WorkerGroup::of($worker), new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivate_boat4b_works_multiColorsfromStockAndMovedBid(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $lot2 = $this->addLot(TileType::KEYMINE);
        $bidwg = $this->workerGroup(WorkerColor::BLUE);
        $lot2->bid(SELF::PID1, $bidwg);
        $lot2->bid(SELF::PID2, $this->workerGroup(WorkerColor::BLUE, WorkerColor::BLUE));

        $reward = $this->setWorkerStock(WorkerColor::YELLOW);
        $this->addBoat4bToVillage();

        $wg = $this->workerGroup(WorkerColor::YELLOW, WorkerColor::RED);
        $this->model->village()->addWorkerGroup($wg);
        $awg = new WorkerGroup($wg->allItems());
        $awg->addGroup($bidwg);
        $result = $this->model->activateProduce($lot1->tile_id, [$lot2->tile_id], [WorkerColor::RED, WorkerColor::YELLOW], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $awg, $wg, [new MovedBid($bidwg, $lot2)], null), $result);
    }

    public function testActivate_boat4b_failsIfFirstWorkers(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $this->addBoat4bToVillage();

        $wg = WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW), $this->makeWorker(WorkerColor::RED));
        $this->model->village()->addWorkerGroup($wg);

        $this->assertThrows(fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::RED, WorkerColor::YELLOW], SkillType::NONE, WorkerColor::NONE, null));
    }

    public function testActivate_works_fromStock_matchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));

        $wg = $this->workerGroup(WorkerColor::BLUE);
        $this->model->village()->addWorkerGroup($wg);

        $reward = $this->setWorkerStock(WorkerColor::YELLOW);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivate_fails_fromStock_nonMatchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));

        $wg = $this->workerGroup(WorkerColor::RED);
        $this->model->village()->addWorkerGroup($wg);

        $this->setWorkerStock(WorkerColor::YELLOW);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::YELLOW], SkillType::NONE, WorkerColor::NONE, null),
            "Insufficent workers from hand");
    }

    public function testActivate_works_movingBid_matchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));
        $lot2 = $this->addLot(TileType::KEYMINE);
        $wg = $this->workerGroup(WorkerColor::BLUE);
        $lot2->bid(SELF::PID1, $wg);
        $lot2->bid(SELF::PID2, $this->workerGroup(WorkerColor::BLUE, WorkerColor::BLUE));

        $reward = $this->setWorkerStock(WorkerColor::YELLOW);

        $result = $this->model->activateProduce($lot1->tile_id, [$lot2->tile_id], [], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, WorkerGroup::of(), [new MovedBid($wg, $lot2)], null), $result);
    }

    public function testActivate_fails_movingBid_nonMatchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));
        $lot2 = $this->addLot(TileType::KEYMINE);
        $wg = $this->workerGroup(WorkerColor::RED);
        $lot2->bid(SELF::PID1, $wg);
        $lot2->bid(SELF::PID2, $this->workerGroup(WorkerColor::BLUE, WorkerColor::BLUE));

        $this->setWorkerStock(WorkerColor::YELLOW);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [$lot2->tile_id], [], SkillType::NONE, WorkerColor::NONE, null),
            "activations must match tile color blue != red");
    }

    public function testActivate_fails_movingBidAndStock_nonMatchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));
        $lot2 = $this->addLot(TileType::KEYMINE);
        $wg = $this->workerGroup(WorkerColor::RED);
        $lot2->bid(SELF::PID1, $wg);
        $lot2->bid(SELF::PID2, $this->workerGroup(WorkerColor::BLUE, WorkerColor::BLUE));

        $reward = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($reward);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [$lot2->tile_id], [], SkillType::NONE, WorkerColor::NONE, null),
            "activations must match tile color blue != red");
    }

    public function testActivate_works_movingBid_nonMatchingColor_boat4b(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));
        $lot2 = $this->addLot(TileType::KEYMINE);
        $wg = $this->workerGroup(WorkerColor::RED);
        $lot2->bid(SELF::PID1, $wg);
        $lot2->bid(SELF::PID2, $this->workerGroup(WorkerColor::BLUE, WorkerColor::BLUE));

        $reward = $this->setWorkerStock(WorkerColor::YELLOW);

        $this->addBoat4bToVillage();

        $result = $this->model->activateProduce($lot1->tile_id, [$lot2->tile_id], [/* WorkerColor::RED, WorkerColor::YELLOW */], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, WorkerGroup::of(), [new MovedBid($wg, $lot2)], null), $result);
    }

   public function testActivate_resourcesFromMarketLot(): void {
        $lot1 = $this->addLot(TileType::KEYWOOD);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), $wg, $wg, [], $this->model->village()->homeTile()), $result);
    }

    public function testActivate_resourcesFromOwnVillage(): void {
        $tile = new VillageTile(2501, TileType::KEYWOOD, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($tile->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($tile, new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), $wg, $wg, [], $tile), $result);
    }

    public function testActivate_resourcesFromOtherVillage(): void {
        $tile = new VillageTile(2501, TileType::KEYWOOD, RowCol::of(48,50), Direction::NORTH);
        $this->model->villageFor(self::PID2)->placeTile($tile);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($tile->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($tile, new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), $wg, $wg, [], $this->model->village()->homeTile()), $result);
    }

    public function testActivate_emptyLot(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $reward = $this->setWorkerStock(WorkerColor::YELLOW);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivate_matchesColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $reward = $this->setWorkerStock(WorkerColor::YELLOW);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivate_doesNotMatchBidColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null),
            "activations must match tile color yellow != blue");
    }

    public function testActivate_doesNotMatchActivationColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->productionActivations()->add(WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null));
    }

    public function testActivate_costPaid(): void {
        $lot1 = $this->addLot(TileType::FAIR);
        $this->model->workerStock()->takeGreens(100);
        $reward = $this->makeWorker(WorkerColor::GREEN);
        $this->model->workerStock()->putGreen($reward);
        $pmt = $this->makeWorker(WorkerColor::RED);
        $this->model->village()->addWorker($pmt);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, $pmt->color, null);

        $this->assertEquals(new ProductionResult($lot1, WorkerGroup::of($reward), new ResourceSet(), new SkillSet(), $wg, $wg, [], null, $pmt->color, SkillType::NONE), $result);
    }

    public function testActivate_costNotPaid(): void {
        $lot1 = $this->addLot(TileType::FAIR);
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null),
            "worker red required to activate, none provided");
    }


    // bidding tests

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


    // end season tests

    // public function testEndSeason(): void {
    //     // TODO
    // }


    // turn order and boat selection tests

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

    private function homeTile(): VillageTile {
        return $this->model->village()->homeTile();
    }

    private function homeTileId(): int {
        return $this->model->village()->homeTile()->tile_id;
    }

    public function testActivateUpgrade_nonUpgradeableTile_fails(): void {
        $this->model->village()->placeTile(new VillageTile(50, TileType::ALEHOUSE_U, RowCol::of(48,50), Direction::NORTH));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->assertThrows(fn() => $this->model->activateUpgrade(50, [], [WorkerColor::RED], [], []));
    }

    public function testActivateUpgrade_noMoves_noUpgrades_succeeds(): void {
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $result = $this->model->activateUpgrade($this->homeTileId(), [], [WorkerColor::RED], [], []);
        $this->assertEquals($this->homeTile(), $result->activatedTile);
    }

    public function testActivateUpgrade_noMoves_upgrade_noResources_fails(): void {
        $this->model->village()->placeTile(new VillageTile(50, TileType::PEDDLER, RowCol::of(48,50), Direction::NORTH));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->assertThrows(fn() => $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ], SkillType::NONE)]));
    }

    public function testActivateUpgrade_noMoves_upgrade_insufficentResources_fails(): void {
        $this->model->village()->placeTile(new VillageTile(50, TileType::ALEHOUSE, RowCol::of(48,50), Direction::NORTH));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->assertThrows(fn() => $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ResourceType::WOOD ], SkillType::NONE)]));
    }

    public function testActivateUpgrade_noMoves_upgrade_insufficentResourcesSent_fails(): void {
        $tile = new VillageTile(50, TileType::ALEHOUSE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::IRON));
        $tile->resources()->add($this->makeResource(ResourceType::STONE));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->assertThrows(fn() => $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ResourceType::WOOD ], SkillType::NONE)]));
    }

    public function testActivateUpgrade_noMoves_upgrade_succeeds(): void {
        $tile = new VillageTile(50, TileType::ALEHOUSE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::IRON));
        $tile->resources()->add($this->makeResource(ResourceType::STONE));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ResourceType::WOOD , ResourceType::STONE, ResourceType::IRON], SkillType::NONE)]);
        $this->assertEquals(0, $tile->resources()->size());
        $this->assertEquals(TileType::ALEHOUSE_U, $this->model->village()->tileById(50)->type);
    }

    public function testActivateUpgrade_noMoves_upgrade_nonmatchingSkill_fails(): void {
        $tile = new VillageTile(50, TileType::KEYMINE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->model->village()->skills()->add($this->makeSkill(SkillType::SAW));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->assertThrows(fn () =>
            $this->model->activateUpgrade(
                 $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade($tile->tile_id, [], SkillType::SAW)]
            )
        );
    }

    public function testActivateUpgrade_noMoves_upgrade_matchingSkill_succeeds(): void {
        $tile = new VillageTile(50, TileType::KEYMINE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->model->village()->skills()->add($this->makeSkill(SkillType::ANVIL));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [], SkillType::ANVIL)]);
        $this->assertEquals(0, $this->model->village()->skills()->size());
        $this->assertEquals(TileType::KEYMINE_U, $this->model->village()->tileById(50)->type);
    }

    public function testActivateUpgrade_noMoves_upgrade_nomatchingSkill_fails(): void {
        $tile = new VillageTile(50, TileType::KEYMINE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->assertThrows(fn () =>
            $this->model->activateUpgrade(
                 $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade($tile->tile_id, [], SkillType::ANVIL)]
            )
        );
    }

    public function testActivateUpgrade_noMoves_upgrade_skill_and_workers_succeeds(): void {
        $tile = new VillageTile(50, TileType::INN, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->model->village()->skills()->add(new Skill(70, SkillType::ANVIL));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ResourceType::WOOD], SkillType::ANVIL)]);
        $this->assertEquals(0, $tile->resources()->size());
        $this->assertEquals(0, $this->model->village()->skills()->size());
        $this->assertEquals(TileType::INN_U, $this->model->village()->tileById(50)->type);
    }

    public function testActivateUpgrade_movesOnly_succeeds(): void {
        $tile = new VillageTile(50, TileType::INN, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::IRON));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED],
                [
                    new ResourceMove(ResourceType::WOOD, 50, $this->homeTileId()),
                ],
                []);
        $this->assertEquals(2, $tile->resources()->size());
        $this->assertEquals(1, $this->homeTile()->resources()->size());
    }

    public function testActivateUpgrade_movesOnly_tooManyMoves_fails(): void {
        $tile = new VillageTile(50, TileType::INN, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::IRON));
        $this->assertThrows(fn() => $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED],
            [
                new ResourceMove(ResourceType::WOOD, 50, $this->homeTileId()),
                new ResourceMove(ResourceType::IRON, 50, $this->homeTileId()),
            ],
            []
        ));
    }

    public function testActivateUpgrade_movesOnly_noRoad_fails(): void {
        $tile = new VillageTile(50, TileType::INN, RowCol::of(48,50), Direction::NORTH);
        $tile2 = new VillageTile(51, TileType::ALEHOUSE, RowCol::of(46,50), Direction::NORTHEAST);
        $this->model->village()->placeTile($tile);
        $this->model->village()->placeTile($tile2);
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::IRON));
        $this->assertThrows(fn() => $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED],
            [
                new ResourceMove(ResourceType::WOOD, 50, 51),
            ],
            []
        ));
    }

    public function testActivateUpgrade_move_upgrade_skill_and_workers_succeeds(): void {
        $tile = new VillageTile(50, TileType::INN, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->homeTile()->resources()->add($this->makeResource(ResourceType::WOOD));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->model->village()->skills()->add(new Skill(70, SkillType::ANVIL));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(),
            [],
            [WorkerColor::RED],
            [new ResourceMove(ResourceType::WOOD, $this->homeTileId(), $tile->tile_id)],
            [new TileUpgrade(50, [ ResourceType::WOOD], SkillType::ANVIL)]
        );
        $this->assertEquals(0, $tile->resources()->size());
        $this->assertEquals(0, $this->model->village()->skills()->size());
        $this->assertEquals(TileType::INN_U, $this->model->village()->tileById(50)->type);
    }

    public function testActivateUpgrade_noMoves_upgrade_boat3a_succeeds(): void {
        $tile = new VillageTile(50, TileType::ALEHOUSE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $this->addBoat3aToVillage();
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ResourceType::WOOD , ResourceType::WOOD, ResourceType::WOOD], SkillType::NONE)]);
        $this->assertEquals(0, $tile->resources()->size());
        $this->assertEquals(TileType::ALEHOUSE_U, $this->model->village()->tileById(50)->type);
    }

    public function testActivateUpgrade_noMoves_upgrade_goldwild_succeeds(): void {
        $tile = new VillageTile(50, TileType::ALEHOUSE, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $tile->resources()->add($this->makeResource(ResourceType::WOOD));
        $tile->resources()->add($this->makeResource(ResourceType::GOLD));
        $tile->resources()->add($this->makeResource(ResourceType::GOLD));
        $this->model->village()->workers()->add($this->makeWorker(WorkerColor::RED));
        $result = $this->model->activateUpgrade(
            $this->homeTileId(), [], [WorkerColor::RED], [],
                 [new TileUpgrade(50, [ ResourceType::GOLD , ResourceType::GOLD, ResourceType::WOOD], SkillType::NONE)]);
        $this->assertEquals(0, $tile->resources()->size());
        $this->assertEquals(TileType::ALEHOUSE_U, $this->model->village()->tileById(50)->type);
    }
}