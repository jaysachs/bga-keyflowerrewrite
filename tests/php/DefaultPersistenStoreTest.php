<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\ActivationCost;
use Bga\Games\keyflowerrewrite\Model\ActivationPayment;
use Bga\Games\keyflowerrewrite\Model\ActivationReward;
use Bga\Games\keyflowerrewrite\Model\AllGameData;
use Bga\Games\keyflowerrewrite\Model\DefaultPersistentStore;
use Bga\Games\keyflowerrewrite\Model\Direction;
use Bga\Games\keyflowerrewrite\Model\MarketLot;
use Bga\Games\keyflowerrewrite\Model\Model;
use Bga\Games\keyflowerrewrite\Model\PersistentStore;
use Bga\Games\keyflowerrewrite\Model\ProductionResult;
use Bga\Games\keyflowerrewrite\Model\ResourceType;
use Bga\Games\keyflowerrewrite\Model\Season;
use Bga\Games\keyflowerrewrite\Model\VillageTile;
use Bga\Games\keyflowerrewrite\Model\WorkerColor;
use Bga\Games\keyflowerrewrite\Model\WorkerGroup;

class CompoundStore implements PersistentStore {

    function __construct(private InMemoryStore $ims, private PersistentStore $dps) {}

    public function readAllData(): AllGameData
    {
        return $this->ims->readAllData();
    }

    public function saveAllData(AllGameData $data): void
    {
        $this->ims->saveAllData($data);
        $this->dps->saveAllData($data);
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
        $this->ims->incPasses();
        $this->dps->incPasses();
    }

    #[Override]
    public function numPasses(): int
    {
        return $this->ims->numPasses();
    }

    #[Override]
    public function clearPasses(): void
    {
        $this->ims->clearPasses();
        $this->dps->clearPasses();
    }

    public function setStartPlayerAwarded(bool $awarded): void
    {
        $this->ims->setStartPlayerAwarded($awarded);
        $this->dps->setStartPlayerAwarded($awarded);
    }

    public function getStartPlayerAwarded(): bool
    {
        return $this->ims->getStartPlayerAwarded();
    }
}


final class DefaultPersistenStoreTest extends TestBase {

    const PIDS = [10001, 10002];

    private static SqliteDb $db;

    public static function setUpBeforeClass(): void {
        self::$db = new SqliteDb(self::PIDS);

        /** @ phpstan-ignore assign.propertyType */
        self::$db->execute('DELETE FROM pieces');
    }

    public static function tearDownAfterClass(): void {
    }

    public function testStoreLoad_newGame(): void {
        $ps = new DefaultPersistentStore(self::$db, new FakeGlobals());

        $allData = new AllGameData(self::PIDS, Season::SPRING);

        $ps->saveAllData($allData);

        $newAllData = $ps->readAllData();

        $this->assertEqualsCanonicalizing($allData, $newAllData);
    }

    public function testStoreLoad_startNewSeason(): void {
        $ps = new DefaultPersistentStore(self::$db, new FakeGlobals());

        $allData = Model::createNewGame(self::PIDS, $ps);
        $model = new Model(0, self::PIDS, $ps);
        $model->nextSeason();
        $allData = $model->allData();

        $newAllData = $ps->readAllData();
        $this->assertEqualsCanonicalizing($allData, $newAllData);
    }

    public function testStoreLoad_bidsAndActivate(): void {
        $dps = new DefaultPersistentStore(self::$db, new FakeGlobals());

        $ps = new CompoundStore(new InMemoryStore(), $dps);

        /** @phpstan-ignore offsetAccess.notFound */
        $mod = fn (int $p) => new Model($p == 0 ? 0 : self::PIDS[$p-1], self::PIDS, $ps);

        $allData = Model::createNewGame(self::PIDS, $ps, false);
        $model = $mod(0);
        $model->nextSeason();

        // Ok, let's figure out where some things are
        $lotsToActivate = [];
        foreach ($model->market()->lots() as $lot) {
            if ($lot->type->activationCost() == ActivationCost::NONE && $lot->type->activationReward() != ActivationReward::NONE) {
                $lotsToActivate[] = $lot;
            }
        }

        // Now, make sure each player has 4 of each worker
        $bag = $model->workerStock()->bag();
        foreach (self::PIDS as $pid) {
            $wrks = $model->villageFor($pid)->workers();
            foreach (WorkerColor::concreteCases() as $c) {
                if ($c === WorkerColor::GREEN) { continue; }
                $ofColor = $wrks->matching($c);
                if ($ofColor->size() < 4) {
                    $x = $bag->takeNWorkersOfColor(4 - $ofColor->size(), $c);
                    foreach ($x->allItems() as $x1) {
                        $model->villageFor($pid)->addWorker($x1);
                    }
                    // $wrks->addGroup($x);
                }
            }
        }
        $model->hackSaveAll();

        $allData = $model->allData();
        // Now do some stuff we know will work.

        $req0 = $lotsToActivate[0]->type->activationReward() == ActivationReward::RESOURCE_1 ? ResourceType::WOOD : null;
        $req1 = $lotsToActivate[1]->type->activationReward() == ActivationReward::RESOURCE_1 ? ResourceType::IRON : null;
        $mod(1)->bid($lotsToActivate[0]->tile_id, [], 1, WorkerColor::BLUE);

        $mod(2)->activate($lotsToActivate[0]->tile_id, [], 1, 0, 0, 0, null, null, $req0);

        $mod(1)->bid($lotsToActivate[1]->tile_id, [], 2, WorkerColor::RED);

        $mod(2)->activate($lotsToActivate[0]->tile_id, [], 2, 0, 0, 0, null, null, $req0);

        $mod(1)->activate($lotsToActivate[1]->tile_id, [], 0, 1, 0, 0, null, null, $req1);

        $mod(0)->endSeason();

        $mod(1)->selectBoat($model->dock()->boats()[0]->id);

        $mod(2)->selectBoat($model->dock()->boats()[1]->id);

        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());

        $mod(1)->placePendingTile($lotsToActivate[0]->tile_id, 4850, Direction::NORTH);
        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());
        $mod(1)->placePendingTile($lotsToActivate[1]->tile_id, 4650, Direction::NORTH);
        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());
        $mod(1)->confirmPlacements();
        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());

        $mod(2)->confirmPlacements();
        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());

        $mod(0)->nextSeason();
        $this->assertEqualsCanonicalizing($ps->readAllData(), $dps->readAllData());
    }
}