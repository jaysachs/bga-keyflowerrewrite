<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    AllGameData,
    Direction,
    DockTile,
    MarketLot,
    Model,
    Resource,
    ResourceType,
    RowCol,
    SkillSet,
    TileType,
    VillageTile,
    Worker,
    WorkerColor,
    WorkerGroup
};


abstract class ModelTestBase extends TestBase {

    private int $lastWorkerId = 1000;
    private int $lastLotId = 3000;
    private int $lastResourceId = 4000;

    protected Model $model;
    private InMemoryStore $ps;

    public function setUp(): void {
        $pids = [self::PID1, self::PID2];
        $this->ps = new InMemoryStore(new AllGameData($pids));
        Model::createNewGame($pids, $this->ps, false);

        $this->model = $this->modelFor(self::PID1);
        foreach ($this->model->villages() as $village) {
            $village->workers()->takeNWorkersOfColor(40, WorkerColor::ANY);
        }
    }

    protected const PID1 = 101;
    protected const PID2 = 102;
    protected const ORDER = [ 0 => self::PID1, self::PID1 => self::PID2, self::PID2 => self::PID1 ];

    protected function makeResource(ResourceType $type): Resource {
        return new Resource($this->lastResourceId++, $type);
    }

    protected function makeWorker(WorkerColor $color): Worker {
        return new Worker($this->lastWorkerId++, $color);
    }

    protected function workerGroup(WorkerColor... $colors): WorkerGroup {
        return new WorkerGroup(array_map($this->makeWorker(...), $colors));
    }

    protected function setWorkerStock(WorkerColor... $colors): WorkerGroup {
        $this->model->workerStock()->takeFromBag(200);
        $workers = [];
        foreach ($colors as $color) {
            $worker = $this->makeWorker($color);
            $workers[] = $worker;
            $this->model->workerStock()->putInBag($worker);
        }
        return new WorkerGroup($workers);
    }

    protected function addBoat4bToVillage(): void {
        $this->model->village()->placeTile(new VillageTile(10000, TileType::BOAT4B, RowCol::of(52,50), Direction::NORTH));
    }

    protected function addBoat3aToVillage(): void {
        $this->model->village()->placeTile(new VillageTile(10001, TileType::BOAT3A, RowCol::of(52,50), Direction::NORTH));
    }

    /** @param array<int,WorkerGroup> $bids */
    protected function addLot(TileType $type, array $bids = []): MarketLot {
        $lot = new MarketLot($this->lastLotId++, $type, $bids);
        $this->model->market()->addLot($lot);
        return $lot;
    }

    protected function addBoat(TileType $type, WorkerGroup $passengers, SkillSet $cargo): DockTile {
        $boat = new DockTile(++$this->lastLotId, $type, 0, $passengers, $cargo);
        $this->model->dock()->add($boat);
        return $boat;
    }

    protected function modelFor(int $pid): Model {
        return new Model($pid, self::ORDER, $this->ps);
    }

    protected function initializeVillageWorkers(WorkerColor $color, int $num) : WorkerGroup {
        $wg = $this->makeWorkerGroup($color, $num);
        $this->model->village()->addWorkerGroup($wg);
        return $wg;
    }

    protected function makeWorkerGroup(WorkerColor $color, int $num) : WorkerGroup {
        $w = [];
        for ($i = 0; $i < $num; ++$i) {
            $w[] = $this->makeWorker($color);
        }
        return new WorkerGroup($w);
    }

}