<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    Direction,
    MovedBid,
    ProductionResult,
    ResourceMove,
    ResourceSet,
    ResourceType,
    RowCol,
    Skill,
    SkillSet,
    SkillType,
    TileType,
    TileUpgrade,
    VillageTile,
    WorkerColor,
    WorkerGroup
};


final class Model_ActivateUpgradeTest extends ModelTestBase {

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