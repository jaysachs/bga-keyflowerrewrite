<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    Direction,
    MovedBid,
    ProductionResult,
    ResourceSet,
    ResourceType,
    RowCol,
    SkillSet,
    SkillType,
    TileType,
    VillageTile,
    WorkerColor,
    WorkerGroup
};


final class Model_ActivateProduceTest extends ModelTestBase {

    public function testActivateProduce_boat4b_works_multiColorsfromStock(): void {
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

    public function testActivateProduce_boat4b_works_multiColorsfromStockAndMovedBid(): void {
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

    public function testActivateProduce_boat4b_failsIfFirstWorkers(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $worker = $this->makeWorker(WorkerColor::YELLOW);
        $this->model->workerStock()->takeFromBag(200);
        $this->model->workerStock()->putInBag($worker);
        $this->addBoat4bToVillage();

        $wg = WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW), $this->makeWorker(WorkerColor::RED));
        $this->model->village()->addWorkerGroup($wg);

        $this->assertThrows(fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::RED, WorkerColor::YELLOW], SkillType::NONE, WorkerColor::NONE, null));
    }

    public function testActivateProduce_works_fromStock_matchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));

        $wg = $this->workerGroup(WorkerColor::BLUE);
        $this->model->village()->addWorkerGroup($wg);

        $reward = $this->setWorkerStock(WorkerColor::YELLOW);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivateProduce_fails_fromStock_nonMatchingColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, $this->workerGroup(WorkerColor::BLUE));

        $wg = $this->workerGroup(WorkerColor::RED);
        $this->model->village()->addWorkerGroup($wg);

        $this->setWorkerStock(WorkerColor::YELLOW);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::YELLOW], SkillType::NONE, WorkerColor::NONE, null),
            "Insufficent workers from hand");
    }

    public function testActivateProduce_works_movingBid_matchingColor(): void {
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

    public function testActivateProduce_fails_movingBid_nonMatchingColor(): void {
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

    public function testActivateProduce_fails_movingBidAndStock_nonMatchingColor(): void {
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

    public function testActivateProduce_works_movingBid_nonMatchingColor_boat4b(): void {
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

   public function testActivateProduce_resourcesFromMarketLot(): void {
        $lot1 = $this->addLot(TileType::KEYWOOD);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), $wg, $wg, [], $this->model->village()->homeTile()), $result);
    }

    public function testActivateProduce_resourcesFromOwnVillage(): void {
        $tile = new VillageTile(2501, TileType::KEYWOOD, RowCol::of(48,50), Direction::NORTH);
        $this->model->village()->placeTile($tile);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($tile->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($tile, new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), $wg, $wg, [], $tile), $result);
    }

    public function testActivateProduce_resourcesFromOtherVillage(): void {
        $tile = new VillageTile(2501, TileType::KEYWOOD, RowCol::of(48,50), Direction::NORTH);
        $this->model->villageFor(self::PID2)->placeTile($tile);
        $resource = $this->makeResource(ResourceType::WOOD);
        $this->model->resourceStock()->take(ResourceType::WOOD, 100);
        $this->model->resourceStock()->add($resource);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($tile->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($tile, new WorkerGroup(), ResourceSet::of($resource), new SkillSet(), $wg, $wg, [], $this->model->village()->homeTile()), $result);
    }

    public function testActivateProduce_emptyLot(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $reward = $this->setWorkerStock(WorkerColor::YELLOW);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivateProduce_matchesColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $reward = $this->setWorkerStock(WorkerColor::YELLOW);
        $wg = $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $result = $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null);

        $this->assertEquals(new ProductionResult($lot1, $reward, new ResourceSet(), new SkillSet(), $wg, $wg, [], null), $result);
    }

    public function testActivateProduce_doesNotMatchBidColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->bid(SELF::PID1, WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null),
            "activations must match tile color yellow != blue");
    }

    public function testActivateProduce_doesNotMatchActivationColor(): void {
        $lot1 = $this->addLot(TileType::ALEHOUSE);
        $lot1->productionActivations()->add(WorkerGroup::of($this->makeWorker(WorkerColor::YELLOW)));
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null));
    }

    public function testActivateProduce_costPaid(): void {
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

    public function testActivateProduce_costNotPaid(): void {
        $lot1 = $this->addLot(TileType::FAIR);
        $this->initializeVillageWorkers(WorkerColor::BLUE, 1);

        $this->assertThrows(
            fn () => $this->model->activateProduce($lot1->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, null),
            "worker red required to activate, none provided");
    }
}