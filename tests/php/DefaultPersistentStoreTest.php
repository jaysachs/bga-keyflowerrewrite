<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\ActivationReward;
use Bga\Games\keyflowerrewrite\Model\AllGameData;
use Bga\Games\keyflowerrewrite\Model\DefaultPersistentStore;
use Bga\Games\keyflowerrewrite\Model\Direction;
use Bga\Games\keyflowerrewrite\Model\Model;
use Bga\Games\keyflowerrewrite\Model\PersistentStore;
use Bga\Games\keyflowerrewrite\Model\ResourceType;
use Bga\Games\keyflowerrewrite\Model\RowCol;
use Bga\Games\keyflowerrewrite\Model\SkillType;
use Bga\Games\keyflowerrewrite\Model\StockTile;
use Bga\Games\keyflowerrewrite\Model\VillageTile;
use Bga\Games\keyflowerrewrite\Model\WorkerColor;

class CompoundStore implements PersistentStore {

    function __construct(private InMemoryStore $ims, private PersistentStore $dps) {}

    #[Override]
    public function readAllData(): AllGameData
    {
        $this->dps->readAllData();
        return $this->ims->readAllData();
    }

    #[Override]
    public function saveAllData(AllGameData $data): void
    {
        $this->ims->saveAllData($data);
        $this->dps->saveAllData($data);
    }

    function verify(): void {
        TestBase::assertEqualsCanonicalizing($this->ims->readAllData(), $this->dps->readAllData());
    }
}


final class DefaultPersistentStoreTest extends TestBase {

    const PIDS = [10001, 10002];

    private static SqliteDb $db;

    public static function setUpBeforeClass(): void {
        self::$db = new SqliteDb("kfdpstest");
    }

    public function setUp(): void {
        self::$db->execute('DELETE FROM pieces');
    }

    public function testStoreLoad_empty(): void {
        $ps = new DefaultPersistentStore(self::$db, self::PIDS);

        $allData = new AllGameData(self::PIDS);

        $ps->saveAllData($allData);

        $newAllData = $ps->readAllData();

        $this->assertEqualsCanonicalizing($allData, $newAllData);
    }

    public function testStoreLoad_newGame(): void {
        $ps = new DefaultPersistentStore(self::$db, self::PIDS);

        $allData = Model::createNewGame(self::PIDS, $ps);

        $newAllData = $ps->readAllData();

        $this->assertEqualsCanonicalizing($allData, $newAllData);
    }

    public function testStoreLoad_startNewSeason(): void {
        $ps = new DefaultPersistentStore(self::$db, self::PIDS);

        $allData = Model::createNewGame(self::PIDS, $ps);
        $model = new Model(0, self::PIDS, $ps);
        $model->nextSeason();
        $allData = $model->allData();

        $newAllData = $ps->readAllData();
        $this->assertEqualsCanonicalizing($allData, $newAllData);
    }

    public function testStoreLoad_villageSpiral_distanceFromOriginInsufficient(): void {
        $dps = new DefaultPersistentStore(self::$db, self::PIDS);

        $ps = new CompoundStore(new InMemoryStore(new AllGameData(self::PIDS)), $dps);

        Model::createNewGame(self::PIDS, $ps, false);
        new Model(0, self::PIDS, $ps)->nextSeason();

        /** @phpstan-ignore offsetAccess.notFound */
        $mod = fn (int $p) => new Model($p == 0 ? 0 : self::PIDS[$p-1], self::PIDS, $ps);

        $mod1 = $mod(0);
        $allData = $mod1->allData();
        $village1 = $mod1->villageFor(self::PIDS[0]);


        // This is a "near loop" in which the last location is closer to the origin than the middle locations
        //   so when sorting by distance, the last location is not last. It must be placed last, however.
        /*
                  4450
                 /     \
            4549         4551
              |           |
            4749         4751
              |
            4949
                \
                  5050
        */
        $places = [
            RowCol::of(49, 49),
            RowCol::of(47, 49),
            RowCol::of(45, 49),
            RowCol::of(44, 50),
            RowCol::of(45, 51),
            RowCol::of(47, 51)
        ];
        $tiles = [];
        // In a 2p game, there should be at least 6 (7 in fact) non-boats in the spring market.
        foreach ($allData->market->lots() as $lot) {
            if (!$lot->type->isBoat()) {
                $tiles[] = new StockTile($lot->tile_id, $lot->type);
            }
            if (count($tiles) == count($places)) {
                break;
            }
        }
        $allData->market->removeLots(array_map(fn ($t) => $t->tile_id, $tiles));
        foreach ($places as $rc) {
            /** @var StockTile $tile */
            $tile = array_shift($tiles);
            $pss = $village1->placeableOrientations($rc, $tile->type);
            $village1->placeTile(new VillageTile($tile->tile_id, $tile->type, $rc, $pss[0]));
        }
        $ps->saveAllData($allData);
        $ps->verify();
        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());
    }

    public function testStoreLoad_bidsAndActivate(): void {
        $dps = new DefaultPersistentStore(self::$db, self::PIDS);

        $ps = new CompoundStore(new InMemoryStore(new AllGameData(self::PIDS)), $dps);

        /** @phpstan-ignore offsetAccess.notFound */
        $mod = fn (int $p) => new Model($p == 0 ? 0 : self::PIDS[$p-1], self::PIDS, $ps);

        $allData = Model::createNewGame(self::PIDS, $ps, false);
        $model = $mod(0);
        $model->nextSeason();

        // Ok, let's figure out where some things are
        $lotsToActivate = [];
        foreach ($model->market()->lots() as $lot) {
            if ($lot->type->activationSkillCost() == SkillType::NONE
                && $lot->type->activationWorkerCost() == WorkerColor::NONE
                && $lot->type->activationReward() != ActivationReward::NONE
                && $lot->type->activationReward()->upgrades() == 0) {
                $lotsToActivate[] = $lot;
            }
        }

        // Now, make sure each player has 4 of each worker
        $bag = $model->workerStock()->bag();
        foreach (self::PIDS as $pid) {
            $wrks = $model->villageFor($pid)->workers();
            foreach (WorkerColor::concreteCases() as $c) {
                if ($c === WorkerColor::GREEN) { continue; }
                $ofColorSize = $wrks->sizeOfLargestSatisfyingGroup($c);
                if ($ofColorSize < 4) {
                    $x = $bag->takeNWorkersOfColor(4 - $ofColorSize, $c);
                    foreach ($x->allItems() as $x1) {
                        $model->villageFor($pid)->addWorker($x1);
                    }
                }
            }
        }
        $ps->saveAllData($model->allData());

        // Now do some stuff we know will work.

        $req0 = $lotsToActivate[0]->type->activationReward() == ActivationReward::RESOURCE_1 ? ResourceType::WOOD : null;
        $req1 = $lotsToActivate[1]->type->activationReward() == ActivationReward::RESOURCE_1 ? ResourceType::IRON : null;
        $mod(1)->bid($lotsToActivate[0]->tile_id, [], 1, WorkerColor::BLUE);

        $mod(2)->activateProduce($lotsToActivate[0]->tile_id, [], [WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, $req0);

        $mod(1)->bid($lotsToActivate[1]->tile_id, [], 2, WorkerColor::RED);

        $mod(2)->activateProduce($lotsToActivate[0]->tile_id, [], [WorkerColor::BLUE, WorkerColor::BLUE], SkillType::NONE, WorkerColor::NONE, $req0);

        $mod(1)->activateProduce($lotsToActivate[1]->tile_id, [], [WorkerColor::RED], SkillType::NONE, WorkerColor::NONE, $req1);

        $mod(0)->endSeason();

        $mod(1)->selectBoat($model->dock()->boats()[0]->id);

        $mod(2)->selectBoat($model->dock()->boats()[1]->id);

        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());

        $mod(1)->placePendingTile($lotsToActivate[0]->tile_id, 4850, Direction::NORTH);
        $ps->verify();

        $mod(1)->placePendingTile($lotsToActivate[1]->tile_id, 4650, Direction::NORTH);
        $ps->verify();

        $mod(1)->confirmPlacements();
        $ps->verify();

        $mod(2)->confirmPlacements();
        $ps->verify();

        $mod(0)->nextSeason();
        $ps->verify();
    }
}