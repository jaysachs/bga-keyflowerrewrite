<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    ActivationPayment,
    ActivationResult,
    AllGameData,
    BidResult,
    DockTile,
    MarketLot,
    Model,
    MovedBid,
    PersistentStore,
    ProductionResult,
    Resource,
    ResourceSet,
    ResourceType,
    RowCol,
    Season,
    Skill,
    SkillSet,
    SkillType,
    TileType,
    VillageTile,
    Worker,
    WorkerColor,
    WorkerGroup
};

class InMemoryStore implements PersistentStore {
    public int $passes = 0;
    private bool $startPlayerAwarded = false;

    function __construct(public AllGameData $allData = new AllGameData([], null)) {}

    public function readAllData(): AllGameData
    {
        return $this->allData;
    }

    public function saveAllData(AllGameData $data): void
    {
        $this->allData = $data;
    }

    #[Override]
    public function updateBidWorkerLocations(int $player_id, MarketLot $bidTile, WorkerGroup $newBid): void
    {
    }

    public function updateActivation(
        int $player_id,
        int $tile_id,
        int $activationPos,
        WorkerGroup $group,
        ProductionResult $productionResult,
        ActivationPayment $payment,
        ?VillageTile $destTile): void
    {

    }

    #[Override]
    public function incPasses(): void
    {
        $this->passes++;
    }

    #[Override]
    public function numPasses(): int
    {
        return $this->passes;
    }
    #[Override]
    public function clearPasses(): void
    {
        $this->passes = 0;
    }

    /** @var list<int> */
    private array $needBoats = [];
    public function setPlayersNeedingBoats(array $playerIds): void {
        $this->needBoats = $playerIds;
    }

    /** @return list<int> $playerIds */
    public function getPlayersNeedingBoats(): array {
        return $this->needBoats;
    }

    public function setStartPlayerAwarded(bool $awarded): void
    {
        $this->startPlayerAwarded = $awarded;
    }

    public function getStartPlayerAwarded(): bool
    {
        return $this->startPlayerAwarded;
    }
}

final class ModelTest extends TestBase {

    private int $lastWorkerId = 1000;
    private int $lastLotId = 3000;
    private int $lastResourceId = 4000;

    private Model $model;
    private InMemoryStore $ps;

    public function setUp(): void {
        $this->ps = new InMemoryStore();
        $pids = [self::PID1, self::PID2];
        $data = Model::createNewGame($pids, $this->ps);
        $data->market->removeUnbidLots();
        $this->ps->saveAllData($data);

        $this->model = $this->modelFor(self::PID1);
        foreach ($this->model->villages() as $village) {
            $village->workers()->takeNWorkersOfColor(40, WorkerColor::ONE);
        }
    }

    private const PID1 = 101;
    private const PID2 = 102;
    private const ORDER = [ 0 => self::PID1, self::PID1 => self::PID2, self::PID2 => self::PID1 ];

    private function makeResource(ResourceType $type): Resource {
        return new Resource($this->lastResourceId++, $type);
    }

    private function makeWorker(WorkerColor $color): Worker {
        return new Worker($this->lastWorkerId++, $color);
    }

    /** @param array<int,WorkerGroup> $bids */
    private function addLot(TileType $type, array $bids = []): MarketLot {
        $lot = new MarketLot($this->lastLotId++, $type, $bids);
        $this->model->market()->addLot($lot);
        return $lot;
    }

    private function addBoat(TileType $type, WorkerGroup $passengers, SkillSet $cargo): DockTile {
        $boat = new DockTile(++$this->lastLotId, $type, $passengers, $cargo);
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
                $this->assertTrue($lot->type->season() == $season || $lot->type->isTurnOrder(), "lots should be spring or start player");
            }

            $boats = $newData->dock->boats();
            $expectedBoats = match ($season) {
                Season::SPRING, Season::SUMMER => [TileType::KEYFLOWER, TileType::SEABASTION],
                Season::FALL => [TileType::KEYFLOWER_U, TileType::SEABASTION],
                Season::WINTER => [TileType::KEYFLOWER_U, TileType::SEABASTION_U]
            };
            $this->assertEquals($expectedBoats, array_map(fn ($b) => $b->type, $boats));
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

    public function testActivate_boat4b_works(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4B, RowCol::fromRowCol(1,1), 1, self::PID1));

        $wg = WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW), $this->makeWorker(WorkerColor::RED));
        $this->model->village()->addWorkerGroup($wg);

        $result = $this->model->activate($lot1->tile_id, [], 0, 1, 1, 0);

        $this->assertEquals(new ActivationResult($lot1, new ProductionResult(WorkerGroup::of($worker), new ResourceSet(), new SkillSet(), null), $wg, [], null), $result);
    }

    public function testActivate_boat4b_failsIfFirstWorkers(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4B, RowCol::fromRowCol(1,1), 1, self::PID1));

        $wg = WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW), $this->makeWorker(WorkerColor::RED));
        $this->model->village()->addWorkerGroup($wg);

        $this->assertThrows(fn () => $this->model->activate($lot1->tile_id, [], 0, 1, 1, 0));
    }

    public function testActivate_resourcesFromMarketLot(): void {
        $lot1 = $this->addLot(TileType::KEYWOOD);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0);

        $this->assertEquals(new ActivationResult($lot1, new ProductionResult(new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), null), $wg, [], $this->model->village()->homeTile()), $result);
    }

    public function testActivate_resourcesFromOwnVillage(): void {
        $tile = new VillageTile(2501, TileType::KEYWOOD, RowCol::fromRowCol(1,1), 1, self::PID1);
        $this->model->village()->placeTile($tile);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activate($tile->tile_id, [], 1, 0, 0, 0);

        $this->assertEquals(new ActivationResult($tile, new ProductionResult(new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), null), $wg, [], $tile), $result);
    }

    public function testActivate_resourcesFromOtherVillage(): void {
        $tile = new VillageTile(2501, TileType::KEYWOOD, RowCol::fromRowCol(1,1), 1, self::PID2);
        $this->model->villageFor(self::PID2)->placeTile($tile);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activate($tile->tile_id, [], 1, 0, 0, 0);

        $this->assertEquals(new ActivationResult($tile, new ProductionResult(new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), null), $wg, [], $this->model->village()->homeTile()), $result);
    }

    public function testActivate_emptyLot(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0);

        $this->assertEquals(new ActivationResult($lot1, new ProductionResult(WorkerGroup::of($worker), new ResourceSet(), new SkillSet(), null), $wg, [], null), $result);
    }

    public function testActivate_matchesColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0);

        $this->assertEquals(new ActivationResult($lot1, new ProductionResult(WorkerGroup::of($worker), new ResourceSet(), new SkillSet(), null), $wg, [], null), $result);
    }

    public function testActivate_doesNotMatchBidColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0), "color mismatch should fail");
    }

    public function testActivate_doesNotMatchActivationColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->productionActivations()->add(WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0), "color mismatch should fail");
    }

    public function testActivate_costPaid(): void {
        $lot1 = $this->addLot(TileType::FAIR);
        $this->model->workerStock()->takeGreens(100);
        $reward = $this->makeWorker(WorkerColor::GREEN);
        $this->model->workerStock()->putGreen($reward);
        $pmt = $this->makeWorker(WorkerColor::RED);
        $this->model->village()->addWorker($pmt);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0, null, $pmt->id);

        $this->assertEquals(new ActivationResult($lot1, new ProductionResult(WorkerGroup::of($reward), new ResourceSet(), new SkillSet(), null), $wg, [], null), $result);
    }

    public function testActivate_costNotPaid(): void {
        $lot1 = $this->addLot(TileType::FAIR);
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->activate($lot1->tile_id, [], 1, 0, 0, 0), "cost not paid should fail");
    }


    // bidding tests

    public function testBid_emptyLot(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->bid($lot1->tile_id, [], 1, WorkerColor::BLUE);

        $this->assertEquals(new BidResult($wg, $lot1->tile_id, []), $result);

        // also verify store was called
    }

    public function testBid_insufficientWorkers(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 5, WorkerColor::BLUE));

        // also verify store was NOT called
    }

    public function testBid_mustMatchActivationColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->productionActivations()->add(WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 1, WorkerColor::BLUE), "color mismatch should fail");
    }

    public function testBid_overbiddingSucceeds(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $wg = $this->initializeVillageWorkers(WorkerColor::RED, 3);

        $result = $this->model->bid($lot1->tile_id, [], 3, WorkerColor::RED);

        $this->assertEquals(new BidResult($wg, $lot1->tile_id, []), $result);

        // also verify store was called
    }

    public function testBid_overbiddingInsufficientLess(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $this->initializeVillageWorkers(WorkerColor::RED, 1);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 1, WorkerColor::RED));
    }

    public function testBid_overbiddingInsufficientEquals(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $this->initializeVillageWorkers(WorkerColor::RED, 3);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 2, WorkerColor::RED));
    }

    public function testBid_overbiddingWrongColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::YELLOW, 2)]);
        $this->initializeVillageWorkers(WorkerColor::RED, 3);

        $this->assertThrows(fn () => $this->model->bid($lot1->tile_id, [], 3, WorkerColor::RED));
    }

    public function testBid_overbiddingDifferentColorWithBoat4a(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)]);
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4A, RowCol::fromRowCol(1,1), 1, self::PID1));
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 3);

        $result = $this->model->bid($lot1->tile_id, [], 3, WorkerColor::BLUE);

        $this->assertEquals(new BidResult($wg, $lot1->tile_id, []), $result);
    }

    public function testBid_overbiddingWithBoat4aNotAllowedForGreen(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, [self::PID2 => $this->makeWorkerGroup(WorkerColor::GREEN, 2)]);
        $this->model->village()->placeTile(new VillageTile(50, TileType::BOAT4A, RowCol::fromRowCol(1,1), 1, self::PID1));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 3);

        $this->assertThrows(fn() => $this->model->bid($lot1->tile_id, [], 3, WorkerColor::BLUE));
    }

    public function testBid_moveBid(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE, []);
        $bid1 = $this->makeWorkerGroup(WorkerColor::RED, 1);
        $lot2 = $this->addLot(TileType::WOODCUTTER, [
            self::PID1 => $bid1,
            self::PID2 => $this->makeWorkerGroup(WorkerColor::RED, 2)
        ]);

        $result = $this->model->bid($lot1->tile_id, [$lot2->tile_id], 0, WorkerColor::RED);

        $this->assertEquals(new BidResult($bid1, $lot1->tile_id, [new MovedBid($bid1, $lot2)]), $result);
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

        $wg->addGroup($bid1);
        $this->assertEquals(new BidResult($wg, $lot1->tile_id, [new MovedBid($bid1, $lot2)]), $result);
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

        $this->assertThrows(fn () => $result = $this->model->bid($lot1->tile_id, [$lot2->tile_id], 1, WorkerColor::BLUE));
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
        $this->ps->setPlayersNeedingBoats([self::PID1, self::PID2]);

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
        $this->assertEquals(self::PID1, $pid);

        $model = $this->modelFor(self::PID1);
        $sb = $model->selectBoat($boat2->id);
        $this->assertEquals([
            "boat" => $boat2,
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
        $this->ps->setPlayersNeedingBoats([self::PID1, self::PID2]);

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
            "boat" => $boat2,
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