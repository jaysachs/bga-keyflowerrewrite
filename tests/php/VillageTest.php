<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    Direction,
    MarketLot,
    RowCol,
    Skill,
    SkillType,
    StockTile,
    TileType,
    Village,
    VillageTile,
    Worker,
    WorkerColor,
    WorkerGroup
};

final class VillageTest extends TestBase {
    const PLAYER_ID = 42;
    const TILE_ID = 1001;


    private Village $village;

    public function setUp(): void {
        $this->village = new Village(self::PLAYER_ID);
    }

    private int $lastWorkerId = 5000;

    private function makeWorker(WorkerColor $color): Worker{
        return new Worker($this->lastWorkerId++, $color);
    }

    // private function workerGroupMixed(WorkerColor ... $color ): WorkerGroup {
    //     return WorkerGroup::of(... array_map(fn ($c) => $this->makeWorker($c), $color));
    // }

    private function workerGroup(WorkerColor $color, int $n = 1): WorkerGroup {
        return WorkerGroup::of(... array_map(fn ($c) => $this->makeWorker($color), range(1, $n)));
    }

    private int $lastTileId = 4000;
    private function makeTile(TileType $type, int $row = 50, int $col = 50, Direction $dir = Direction::NORTH, bool $pending = false): VillageTile {
        return new VillageTile($this->lastTileId++, $type, RowCol::of($row, $col), $dir, $pending);
    }

    private function makeLot(TileType $type): MarketLot {
        return new MarketLot($this->lastTileId++, $type);
    }

    public function testCannotActivate_unactivated_noStock_noBids_noMovableBids(): void {
        $tile = $this->makeTile(TileType::ALEHOUSE);

        $this->assertFalse($this->village->canActivate($tile, []), "no workers or movable bids shouldn't be able to activate");
    }

    public function testCanActivate_unactivated_stock_noBids_noMovableBids(): void {
        $tile = $this->makeTile(TileType::ALEHOUSE);
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));

        $this->assertTrue($this->village->canActivate($tile, []), "worker in stock can activate an empty tile");
    }

    public function testCanActivate_unactivated_stock_existingBid_noMovableBids(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $tile->bid(self::PLAYER_ID, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));

        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));

        $this->assertTrue($this->village->canActivate($tile, []), "worker in stock can activate an tile with a same color bid");
    }

    public function testCannotActivate_unactivated_stock_existingBid_noMovableBids(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $tile->bid(self::PLAYER_ID, WorkerGroup::of($this->makeWorker(WorkerColor::RED)));

        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));

        $this->assertFalse($this->village->canActivate($tile, []), "worker in stock cannot activate a tile with different color bid");
    }

    public function testCannotActivate_activated_stockInsufficient_existingActivation_noMovableBids(): void {
        $tile = $this->makeTile(TileType::ALEHOUSE);
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE));

        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));

        $this->assertFalse($this->village->canActivate($tile, []), "worker in stock cannot activate a tile with different color bid");
    }

    public function testCanActivate_activated_stock_existingActivation_noMovableBids(): void {
        $tile = $this->makeTile(TileType::ALEHOUSE);
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE));

        $this->village->workers()->addGroup($this->workerGroup(WorkerColor::BLUE, 2));

        $this->assertTrue($this->village->canActivate($tile, []), "worker in stock can activate an already activiated tile");
    }

    public function testCannotActivate_unactivated_stock_fullyActivated_noMovableBids(): void {
        $tile = $this->makeTile(TileType::ALEHOUSE);
        // 3+ is full up
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE, 3));
        // more than is there
        $this->village->workers()->addGroup($this->workerGroup(WorkerColor::BLUE, 4));

        $this->assertFalse($this->village->canActivate($tile, []), "cannot activate a fully activated tile");
    }

     public function doNottestCannotActivate_activated_stock_existingActivationAndBid_differentColors1_noMovableBids(): void {
        // FIXME: this test exposes that we need to track history of bids and activations
        //   or, do what the rules suggest and lay tiles down if they're non-matching.
        // Although, maybe not: boat4a doesn't let you counter with a different color from activations
        $tile = $this->makeLot(TileType::ALEHOUSE);
        // first bid by blue but then a boat4b holder activated with RED
        $tile->bid(self::PLAYER_ID, $this->workerGroup(WorkerColor::BLUE));
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::RED));

        $this->village->workers()->addGroup($this->workerGroup(WorkerColor::BLUE, 2));

        $this->assertTrue($this->village->canActivate($tile, []), "worker in stock can activate an already activiated tile");
    }



    public function testCanActivate_unactivated_noStock_noBids_movableBids(): void {
        $tile = $this->makeTile(TileType::ALEHOUSE);
        $bids = [$this->workerGroup(WorkerColor::BLUE, 1)];

        $this->assertTrue($this->village->canActivate($tile, $bids), "worker in moveable bid can activate an empty tile");
    }

    public function testCannotActivate_unactivated_noStock_bids_movableBids(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $bids = [$this->workerGroup(WorkerColor::RED, 1)];
        $tile->bid(self::PLAYER_ID, $this->workerGroup(WorkerColor::BLUE));

        $this->assertFalse($this->village->canActivate($tile, $bids), "worker in moveable bid cannot activate of other color");
    }

    public function testCanActivate_unactivated_stock_bids_movableBids(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->bid(self::PLAYER_ID, $this->workerGroup(WorkerColor::BLUE));
        $bids = [$this->workerGroup(WorkerColor::BLUE)];

        $this->assertTrue($this->village->canActivate($tile, $bids), "moveable bid right color but stock wrong can activate");
    }

    public function testCannotActivate_activated_nostock_noBids_movableBids(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE, 2));
        $bids = [$this->workerGroup(WorkerColor::BLUE), $this->workerGroup(WorkerColor::BLUE)];

        $this->assertFalse($this->village->canActivate($tile, $bids), "moveable bids right color but insufficient to activate");
    }

    public function testCanActivate_activated_stock_noBids_movableBids_combined(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE, 1));
        $bids = [$this->workerGroup(WorkerColor::BLUE)];

        $this->assertTrue($this->village->canActivate($tile, $bids), "moveable bid right color sufficient when combined with stock to activate");
    }

    public function testCanActivate_activated_nostock_noBids_movableBids_combined(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE, 1));
        $bids = [$this->workerGroup(WorkerColor::BLUE), $this->workerGroup(WorkerColor::BLUE)];

        $this->assertTrue($this->village->canActivate($tile, $bids), "moveable bids right color sufficient when combined to activate");
    }

    public function testCanActivate_activated_nostock_noBids_movableBids(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE));
        $bids = [$this->workerGroup(WorkerColor::BLUE, 2)];

        $this->assertTrue($this->village->canActivate($tile, $bids), "moveable bid right color sufficient to activate");
    }

    public function testCannotActivate_activated_stock_noBids_movableBids_workerPmt(): void {
        $tile = $this->makeLot(TileType::TAVERN); // requires worker
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE)); // required to activate
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE, 1));
        $bids = [$this->workerGroup(WorkerColor::BLUE)];

        $this->assertFalse($this->village->canActivate($tile, $bids), "moveable bid right color sufficient when combined with stock to activate");
    }

    public function testCanActivate_activated_stock_noBids_movableBids_workerPmt(): void {
        $tile = $this->makeLot(TileType::TAVERN); // requires worker
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));
        $tile->productionActivations()->add($this->workerGroup(WorkerColor::BLUE, 1));
        $bids = [$this->workerGroup(WorkerColor::BLUE)];

        $this->assertTrue($this->village->canActivate($tile, $bids), "moveable bid right color sufficient when combined with stock to activate, worker pmt ");
    }


    public function testCannotActivate_noSkillToPay(): void {
        $tile = $this->makeTile(TileType::BREWER);
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));

        $this->assertFalse($this->village->canActivate($tile, []), "no skill to pay brewer");
    }

    public function testCannotActivate_wrongSkillToPay(): void {
        $tile = $this->makeTile(TileType::CARPENTER);
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));
        $this->village->skills()->add(new Skill(400, SkillType::ANVIL));

        $this->assertFalse($this->village->canActivate($tile, []), "no saw to pay brewer");
    }

    public function testCanActivate_anySkillToPay(): void {
        $tile = $this->makeTile(TileType::BREWER);
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));
        $this->village->skills()->add(new Skill(400, SkillType::ANVIL));

        $this->assertTrue($this->village->canActivate($tile, []), "can activate an empty tile paying skill cost");
    }

    public function testCanActivate_oneSkillToPay(): void {
        $tile = $this->makeTile(TileType::CARPENTER);
        $this->village->workers()->add($this->makeWorker(WorkerColor::BLUE));
        $this->village->skills()->add(new Skill(400, SkillType::SAW));

        $this->assertTrue($this->village->canActivate($tile, []), "can activate an empty tile paying skill cost");
    }


    public function testCanActivate_unactivated_stock_bids_boat4b(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $tile->bid(self::PLAYER_ID, WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $this->village->placeTile($this->makeTile(TileType::HOME1));
        $this->village->placeTile($this->makeTile(TileType::BOAT4B, 52, 50));
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));

        $this->assertTrue($this->village->canActivate($tile, []), "worker in stock, with boat4b, can activate an tile already bid with a different color");
    }

    public function testCanActivate_activated_stock_noBids_boat4b(): void {
        $tile = $this->makeLot(TileType::ALEHOUSE);
        $tile->productionActivations()->add(WorkerGroup::of($this->makeWorker(WorkerColor::BLUE)));
        $this->village->placeTile($this->makeTile(TileType::HOME1));
        $this->village->placeTile($this->makeTile(TileType::BOAT4B, 52, 50));
        $this->village->workers()->add($this->makeWorker(WorkerColor::RED));
        $this->village->workers()->add($this->makeWorker(WorkerColor::YELLOW));

        $this->assertTrue($this->village->canActivate($tile, []), "worker in stock, with boat4b, can activate an tile already activated with different colors");
    }

    // TODO: more tests for boat4b?


    /** @param list<VillageTile> $tiles */
    private function makeVillage(array $tiles): Village {
        $village = new Village(self::PLAYER_ID);
        foreach ($tiles as $tile) {
            $village->placeTile($tile);
        }
        return $village;
    }

    // tests on placeable tiles
    public function testOpenSpaces_justHome(): void {
        $village = $this->makeVillage([$this->makeTile(TileType::HOME1)]);
        $this->assertEquals(
            [RowCol::of(48,50),RowCol::of(49,51),RowCol::of(51,51),RowCol::of(52,50),RowCol::of(51,49),RowCol::of(49,49)],
            $village->openSpaces()
        );
    }

    public function testNeighbors_justHome(): void {
        $village = $this->makeVillage([$this->makeTile(TileType::HOME1)]);
        $this->assertEquals([], $village->neighborTiles(RowCol::of(50, 50)));
    }

        /*
                   --
                --    --
             --    AH    --
                H1    WS
             --    --    --
                --    --
        */
    public function testOpenSpaces_three(): void {
        $village = $this->makeVillage([
            $this->makeTile(TileType::HOME1, 50, 50),
            $this->makeTile(TileType::ALEHOUSE, 49, 51),
            $this->makeTile(TileType::WORKSHOP, 50, 52)]);
        $rc = fn (int $r, int $c) => RowCol::of($r,$c);
        $this->assertEqualsCanonicalizing(
            [$rc(48,50),$rc(47,51),$rc(48,52),$rc(49,53),$rc(51,53),$rc(52,52),$rc(51,51), $rc(52,50), $rc(51,49), $rc(49, 49)],
            $village->openSpaces()
        );
    }

    public function testNeighbors_three(): void {
        $tiles = [
            $this->makeTile(TileType::HOME1, 50, 50),
            $this->makeTile(TileType::ALEHOUSE, 49, 51),
            $this->makeTile(TileType::WORKSHOP, 50, 52)
        ];
        $village = $this->makeVillage($tiles);
        $this->assertEqualsCanonicalizing(
            [ Direction::SOUTHWEST->value => $tiles[0], Direction::SOUTHEAST->value => $tiles[2] ],
            $village->neighborTiles($tiles[1]->rowcol)
        );
        $this->assertEqualsCanonicalizing(
            [ Direction::NORTHEAST->value => $tiles[2],
              Direction::NORTH->value => $tiles[1],
              Direction::NORTHWEST->value => $tiles[0]],
            $village->neighborTiles(RowCol::neighbor($tiles[1]->rowcol, Direction::SOUTH))
        );
    }

    public function testPlaceableOrientations_justHome(): void {
        $home = $this->makeTile(TileType::HOME1);
        $village = $this->makeVillage([$home]);
        $this->assertEqualsCanonicalizing(
            [Direction::NORTH, Direction::NORTHWEST, Direction::SOUTHWEST, Direction::NORTHEAST],
            $village->placeableOrientations(
                RowCol::neighbor($home->rowcol, Direction::NORTHEAST),
                TileType::ALEHOUSE
            )
        );
    }
    /*
    AH/4    WS/1

        HO/0    MI/5

            KW/5

            QM/1

            KQ/1
    */
    public function testPendingTilesConnectedOnlyBy(): void {
        $home = $this->makeTile(TileType::HOME1);
        $village = $this->makeVillage([$home]);

        $alehouse = $this->makeTile(TileType::ALEHOUSE, 49, 49, Direction::SOUTH, true);
        $workshop = $this->makeTile(TileType::WORKSHOP, 49, 51, Direction::NORTHEAST, true);
        $keywood = $this->makeTile(TileType::KEYWOOD, 51, 51, Direction::NORTHWEST, true);
        $miner = $this->makeTile(TileType::MINER, 50, 52, Direction::NORTHWEST, true);
        $quarryman = $this->makeTile(TileType::QUARRYMAN, 53, 51, Direction::NORTH, true);
        $keyquarry = $this->makeTile(TileType::KEYSTONEQUARRY, 54, 52, Direction::NORTH, true);

        $village->placeTile($alehouse);
        $village->placeTile($workshop);
        $village->placeTile($keywood);
        $village->placeTile($miner);
        $village->placeTile($quarryman);
        $village->placeTile($keyquarry);
        $this->assertEqualsCanonicalizing(
            [$quarryman, $keyquarry],
            $village->pendingTilesConnectedOnlyBy($keywood->tile_id)
        );
        $this->assertEqualsCanonicalizing(
            [],
            $village->pendingTilesConnectedOnlyBy($keyquarry->tile_id)
        );
    }

    public function testRemovePendingTile(): void {
        $home = $this->makeTile(TileType::HOME1);
        $village = $this->makeVillage([$home]);
        $alehouse = $this->makeTile(TileType::ALEHOUSE, 49, 49, Direction::SOUTH, true);
        $wonTile = new StockTile($alehouse->tile_id, TileType::ALEHOUSE);
        $village->addWonTile($wonTile);

        $this->assertEqualsCanonicalizing([], $village->pendingTiles());
        $village->placeTile($alehouse);

        $this->assertEqualsCanonicalizing([$alehouse], $village->pendingTiles());

        $result = $village->removePendingTile($alehouse->tile_id);
        $this->assertEquals([
                "tile" => $wonTile,
                "others" => []
            ],
            $result);
        $this->assertEqualsCanonicalizing([], $village->pendingTiles());
    }

    public function testAllowedOrientations_rotate(): void {
        $home = $this->makeTile(TileType::HOME1);
        $village = $this->makeVillage([$home]);
        $woodcutter = $this->makeTile(TileType::WOODCUTTER, 49, 51);
        $village->placeTile($woodcutter);
        $keywood = $this->makeTile(TileType::KEYWOOD, 48, 52, Direction::SOUTHEAST);
        $village->placeTile($keywood);

        $this->assertEquals(
            [Direction::NORTH, Direction::NORTHWEST],
            $village->placeableOrientations($woodcutter->rowcol, TileType::WOODCUTTER)
        );
    }

    public function testAllowedOrientations_singlePlacement(): void {
        $home = $this->makeTile(TileType::HOME1);
        $village = $this->makeVillage([$home]);
        $boat1a = $this->makeTile(TileType::BOAT1A, 52, 50);
        $village->placeTile($boat1a);

        $this->assertEquals(
            [Direction::SOUTHEAST],
            $village->placeableOrientations(RowCol::neighbor($home->rowcol, Direction::SOUTHEAST), TileType::WOODCUTTER)
        );
    }

    public function testAllowedOrientations_unplaceable(): void {
        $home = $this->makeTile(TileType::HOME1);
        $village = $this->makeVillage([$home]);
        $woodcutter = $this->makeTile(TileType::WOODCUTTER, 49, 51);
        $village->placeTile($woodcutter);

        $this->assertEquals(
            [],
            $village->placeableOrientations(RowCol::neighbor($home->rowcol, Direction::NORTH), TileType::TURN_ORDER_2)
        );
    }
}