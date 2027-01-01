<?php

/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * Keyflower implementation : © Jay Sachs <vagabond@covariant.org>
 *
 * Copyright 2026 Jay Sachs <vagabond@covariant.org>
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\keyflowerrewrite\Model;

use InvalidArgumentException;
use UnexpectedValueException;

class Model {

    /**
     * note that activePlayerId may be the current active player in a
     * multiplayer active state.
     */
    /** @param array<int,int> $playerOrder */
    public function __construct(private readonly int $activePlayerId, private array $playerOrder, private PersistentStore $ps) {
    }

    private ?AllGameData $_allData = null;

    public function allData(): AllGameData {
        if ($this->_allData === null) {
            $this->_allData = $this->ps->readAllData();
        }
        return $this->_allData;
    }

    /**
     * @param list<int> $playerIds
     */
    public static function createNewGame(array $playerIds, PersistentStore $ps, bool $randomHome = true): AllGameData {
        $numPlayers = count($playerIds);
        if ($numPlayers < 2 || $numPlayers > 6) {
            throw new InvalidArgumentException("player count must be between 2 and 6");
        }

        $result = new AllGameData($playerIds);
        $result->workerStock = WorkerStock::forNewGame();
        $result->skillPile = SkillSet::forNewGame();
        $result->resourceStock = ResourceSet::forNewGame();
        $result->tilesStock = TilesStock::forNewGame($numPlayers);

        $lastTileId = 1100;
        foreach (TileType::turnOrderTiles(count($playerIds)) as $type) {
            $result->market->addLot(new MarketLot(++$lastTileId, $type));
        }

        $homes = TileType::initialHomeTiles();
        if ($randomHome) {
            shuffle($homes);
        }
        array_splice($homes, $numPlayers);
        $min = TileType::HOME6;
        foreach ($homes as $home) {
            if ($home->value < $min->value) {
                $min = $home;
            }
        }

        $lastTileId = 1200;
        $winterTiles = $result->tilesStock->takeTilesFor(Season::WINTER);
        $perPlayer = intval(count($winterTiles) / $numPlayers);
        foreach ($playerIds as $playerId) {
            /** @var TileType */
            $home = array_shift($homes);
            $village = new Village($playerId);
            foreach (array_splice($winterTiles, 0, $perPlayer) as $wt) {
                $village->addWinterTile($wt);
            };
            $village->addWorkerGroup($result->workerStock->takeFromBag(8));
            $village->placeTile(new VillageTile(++$lastTileId, $home, Village::$origin, Direction::NORTH));
            $result->villages[$playerId] = $village;
            if ($home == $min) {
                $village->setHasStartPlayer(true);
            }
        }

        $result->dock = Dock::forNewGame($numPlayers);

        $result->season = null;

        $ps->saveAllData($result);
        return $result;
    }

    /** @return array{season:Season} */
    public function nextSeason(): array {

        $curr = $this->allData()->season;
        $season = match ($curr) {
            null => Season::SPRING,
            Season::SPRING => Season::SUMMER,
            Season::SUMMER => Season::FALL,
            Season::FALL => Season::WINTER,
            default => throw new UnexpectedValueException("no next season after {$curr->value}")
        };
        $this->allData()->season = $season;

        $this->dock()->flipForSeason($season);

        $this->dock()->replenish($this->workerStock(), $this->skillPile());

        $this->market()->replenish($season, $this->tilesStock());

        $this->allData()->playerPassCount = 0;
        $this->saveAllData();

        return [
            'season' => $season,
        ];
    }

    public function season(): ?Season {
        return $this->allData()->season;
    }

    public function dock(): Dock {
        return $this->allData()->dock;
    }

    public function market(): Market {
        return $this->allData()->market;
    }

    public function resourceStock(): ResourceSet {
        return $this->allData()->resourceStock;
    }

    public function workerStock(): WorkerStock {
        return $this->allData()->workerStock;
    }

    public function skillPile(): SkillSet {
        return $this->allData()->skillPile;
    }

    private function tilesStock(): TilesStock {
        return $this->allData()->tilesStock;
    }

    /** @return array<int,Village> */
    public function & villages(): array {
        return $this->allData()->villages;
    }

    public function villageFor(int $playerId): Village {
        $villages = & $this->villages();
        return $villages[$playerId];
    }

    public function village(): Village {
        return $this->villageFor($this->activePlayerId);
    }

    /**
     * @param array<int,int> $moved_bid_ids
     * @param list<WorkerColor> $fromStock
     * @return array{fullGroup:WorkerGroup,newlyAdded:WorkerGroup,movedBids:list<MovedBid>}
     */
    private function assembleValidatedWorkerGroup(array $moved_bid_ids, array $fromStock): array {
        if (count(array_unique($moved_bid_ids)) != count($moved_bid_ids)) {
            throw new InvalidArgumentException("cannot move the same bid multiple times");
        }
        $numWorkersFromStock = count($fromStock);
        /** @var list<MovedBid> */
        $moved = [];
        foreach ($moved_bid_ids as $movedBidTileId) {
            $movedBidTile = $this->market()->marketLotById($movedBidTileId);
            $bid = $movedBidTile->bidBy($this->activePlayerId);
            if ($bid === null) {
                throw new InvalidArgumentException("no bid to move on market tile {$movedBidTileId}");
            }
            if ($bid === $movedBidTile->highBid()) {
                throw new InvalidArgumentException("cannot move a high bid {$movedBidTileId}");
            }
            $moved[] = new MovedBid($bid, $movedBidTile);
            $movedBidTile->removeBidBy($this->activePlayerId);
        }
        if ($numWorkersFromStock <= 0 && count($moved) == 0) {
            throw new InvalidArgumentException("no workers bid from stock, no bids moved");
        }

        $newlyAdded = new WorkerGroup();
        foreach ($fromStock as $wc) {
            $newlyAdded->addGroup($this->village()->takeWorkersFromStock($wc, 1));
        }
        if ($newlyAdded->size() < $numWorkersFromStock) {
            throw new InvalidArgumentException("Insufficent workers from hand");
        }

        $resultingBid = WorkerGroup::of(...$newlyAdded->allItems());
        foreach ($moved as $movedBid) {
            $resultingBid->addGroup($movedBid->bid);
        }

        return [
            "fullGroup" => $resultingBid,
            "newlyAdded" => $newlyAdded,
            "movedBids" => $moved,
        ];

    }


    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     */
    public function bid(int $market_tile_id, array $moved_bid_ids, int $numWorkersFromStock, WorkerColor $workerColor): BidResult {

        $hasBoat4a = $this->village()->hasTileType(TileType::BOAT4A);
        $market = $this->market();

        $lot = $market->marketLotById($market_tile_id);

        $requiredColor = $lot->requiredColor();
        if ($requiredColor->isConcrete() && $workerColor != $requiredColor) {
            if (!$hasBoat4a || $requiredColor == WorkerColor::GREEN) {
                throw new InvalidArgumentException("bids must match bid color");
            }
        }

        if (count(array_unique($moved_bid_ids)) != count($moved_bid_ids)) {
            throw new InvalidArgumentException("cannot move the same bid multiple times");
        }

        // be tolerant of including target tile; it will get combined.
        $moved_bid_ids = array_filter($moved_bid_ids, fn ($id) => $id != $market_tile_id);

        $assembled = $this->assembleValidatedWorkerGroup($moved_bid_ids, array_fill(0, $numWorkersFromStock, $workerColor));

        $fullBid = $assembled["fullGroup"];

        $lot->bid($this->activePlayerId, $fullBid);

        $this->allData()->playerPassCount = 0;
        $this->saveAllData();

        return new BidResult($fullBid, $assembled["newlyAdded"], $lot->tile_id, $assembled["movedBids"]);
    }

    /**
     * @param MarketLot|VillageTile $tile
     */
    private function applyActivationCost(mixed $tile, SkillType $skill_pmt, WorkerColor $worker_pmt): ActivationPayment {
        $skill = null;
        if ($skill_pmt !== SkillType::NONE) {
            $skill = $this->village()->skills()->takeOneOfType($skill_pmt);
            if (!$skill) {
                throw new InvalidArgumentException("No skill {$skill_pmt->value} found");
            }
        }
        $worker = null;
        if ($worker_pmt !== WorkerColor::NONE) {
            $workers = $this->village()->takeWorkersFromStock($worker_pmt, 1);
            if ($workers->isEmpty()) {
                throw new InvalidArgumentException("No worker {$worker_pmt->value} found");
            }
            $worker = array_values($workers->allItems())[0];
        }
        if ($worker && $skill) {
            throw new InvalidArgumentException("both skill and worker provided");
        }
        $requiredSkill = $tile->type->activationSkillCost();
        if (!($skill->type ?? SkillType::NONE)->satisfies($requiredSkill)) {
            $provided = $skill?->type->value ?? 'none';
            throw new InvalidArgumentException("skill {$requiredSkill->value} required to activate, {$provided} provided");
        }
        $requiredWorker = $tile->type->activationWorkerCost();
        if (!($worker->color ?? WorkerColor::NONE)->satisfies($requiredWorker)) {
            $provided = $worker?->color->value ?? 'none';
            throw new InvalidArgumentException("worker {$requiredWorker->value} required to activate, {$provided} provided");
        }
        if ($worker) {
            $this->workerStock()->putInBag($worker);
        } else if ($skill) {
            $this->skillPile()->add($skill);
        }
        return new ActivationPayment($worker, $skill);
    }

    /** @return array{resources:ResourceSet,workers:WorkerGroup,skills:SkillSet} */
    private function takeActivationRewards(ActivationReward $rewardType, ?ResourceType $requested): array {
        $skills = new SkillSet();
        $resources = new ResourceSet();
        $workers = new WorkerGroup();
        $upgrades = null;

        switch ($rewardType) {
            case ActivationReward::RESOURCE_1:
                if (!$requested) {
                    throw new InvalidArgumentException("selected resource reward requires a specific type requested");
                }
                $resources->addAll($this->resourceStock()->take($requested, 1));
                $requested = null;
                break;
            case ActivationReward::GOLD:
                $resources = $this->resourceStock()->take(ResourceType::GOLD, 1);
                break;
            case ActivationReward::GOLD_2:
                $resources = $this->resourceStock()->take(ResourceType::GOLD, 2);
                break;
            case ActivationReward::GOLD_3:
                $resources = $this->resourceStock()->take(ResourceType::GOLD, 3);
                break;
            case ActivationReward::WOOD:
                $resources = $this->resourceStock()->take(ResourceType::WOOD, 1);
                break;
            case ActivationReward::WOOD_2:
                $resources = $this->resourceStock()->take(ResourceType::WOOD, 2);
                break;
            case ActivationReward::WOOD_3:
                $resources = $this->resourceStock()->take(ResourceType::WOOD, 3);
                break;
            case ActivationReward::IRON:
                $resources = $this->resourceStock()->take(ResourceType::IRON, 1);
                break;
            case ActivationReward::IRON_2:
                $resources = $this->resourceStock()->take(ResourceType::IRON, 2);
                break;
            case ActivationReward::IRON_3:
                $resources = $this->resourceStock()->take(ResourceType::IRON, 3);
                break;
            case ActivationReward::STONE:
                $resources = $this->resourceStock()->take(ResourceType::STONE, 1);
                break;
            case ActivationReward::STONE_2:
                $resources = $this->resourceStock()->take(ResourceType::STONE, 2);
                break;
            case ActivationReward::STONE_3:
                $resources = $this->resourceStock()->take(ResourceType::STONE, 3);
                break;
            case ActivationReward::IRON_GOLD:
                $resources = $this->resourceStock()->take(ResourceType::IRON, 1);
                $resources->addAll($this->resourceStock()->take(ResourceType::GOLD, 1));
                break;
            case ActivationReward::WOOD_GOLD:
                $resources = $this->resourceStock()->take(ResourceType::WOOD, 1);
                $resources->addAll($this->resourceStock()->take(ResourceType::GOLD, 1));
                break;
            case ActivationReward::STONE_GOLD:
                $resources = $this->resourceStock()->take(ResourceType::STONE, 1);
                $resources->addAll($this->resourceStock()->take(ResourceType::GOLD, 1));
                break;
            case ActivationReward::RESOURCE_3:
                $resources = $this->resourceStock()->take(ResourceType::WOOD, 1);
                $resources->addAll($this->resourceStock()->take(ResourceType::STONE, 1));
                $resources->addAll($this->resourceStock()->take(ResourceType::IRON, 1));
                break;
            case ActivationReward::SKILL_ANY:
                $skills->addSet($this->skillPile()->takeN(1));
                break;
            case ActivationReward::SKILL_ANY_2:
                $skills->addSet($this->skillPile()->takeN(2));
                break;
            case  ActivationReward::SKILL_ANY_3:
                $skills->addSet($this->skillPile()->takeN(3));
                break;
            case ActivationReward::WORKER_ANY:
                $workers = $this->workerStock()->takeFromBag(1);
                break;
            case ActivationReward::WORKER_ANY_2:
                $workers = $this->workerStock()->takeFromBag(2);
                break;
            case ActivationReward::WORKER_ANY_3:
                $workers = $this->workerStock()->takeFromBag(3);
                break;
            case ActivationReward::WORKER_GREEN:
                $workers = $this->workerStock()->takeGreens(1);
                break;
            case ActivationReward::WORKER_GREEN_2:
                $workers = $this->workerStock()->takeGreens(2);
                break;
            case ActivationReward::UPGRADE_1:
                $upgrades = 1;
                break;
            case ActivationReward::UPGRADE_2:
                $upgrades = 2;
                break;
            case ActivationReward::UPGRADE_3:
                $upgrades = 3;
                break;
            case ActivationReward::UPGRADE_4:
                $upgrades = 4;
                break;
            case ActivationReward::UPGRADE_5:
                $upgrades = 5;
                break;
            case ActivationReward::UPGRADE_6:
                $upgrades = 6;
                break;
            default:
                throw new InvalidArgumentException("Unknown reward type: {$rewardType->value}");
        }
        if ($requested) {
            throw new InvalidArgumentException("cannot specify a resource type");
        }
        return [
            "workers" => $workers,
            "resources" => $resources,
            "skills" => $skills
        ];
    }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     * @param list<WorkerColor> $fromStock
     * @return array{tile:VillageTile|MarketLot,fullGroup:WorkerGroup,newlyAdded:WorkerGroup,movedBids:list<MovedBid>}
     */
    private function assembleActivation(int $tile_id, array $moved_bid_ids, array $fromStock): array {
        $hasBoat4b = $this->village()->hasTileType(TileType::BOAT4B);

        /** @var MarketLot|VillageTile|null */
        $tile = array_find($this->market()->lots(), fn (MarketLot $mt) => $mt->tile_id == $tile_id);
        if ($tile === null) {
            foreach ($this->villages() as $pid => $village) {
                $tile = array_find($village->tiles(), fn ($vt) => $vt->tile_id == $tile_id);
                if ($tile) {
                    break;
                }
            }
            if ($tile === null) {
                throw new InvalidArgumentException("no activatable tile {$tile_id}");
            }
        }
        $assembled = $this->assembleValidatedWorkerGroup($moved_bid_ids, $fromStock);
        $activatingWorkerGroup = $assembled["fullGroup"];

        $currentColor = $tile->requiredColor();
        if ($currentColor->isConcrete()) {
            if ($activatingWorkerGroup->color() !== $currentColor && !$hasBoat4b) {
                throw new InvalidArgumentException("activations must match tile color {$currentColor->value} != {$activatingWorkerGroup->color()->value}");
            }
        }
        else {
            if (!$activatingWorkerGroup->color()->isConcrete()) {
                throw new InvalidArgumentException("activations on empty tile must have a single color");
            }
        }

        $tile->productionActivations()->add($activatingWorkerGroup);
        return $assembled + [
            "tile" => $tile,
        ];
    }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     * @param list<WorkerColor> $fromStock
     */
    public function activateProduce(
        int $tile_id,
        array $moved_bid_ids,
        array $fromStock,
        SkillType $skill_pmt,
        WorkerColor $worker_pmt,
        ?ResourceType $requested_reward_type): ProductionResult {

        $assembled = $this->assembleActivation($tile_id, $moved_bid_ids, $fromStock);
        $tile = $assembled["tile"];

        $rewardType = $tile->type->activationReward();
        if ($rewardType == ActivationReward::NONE) {
            throw new InvalidArgumentException("tile {$tile->tile_id} {$tile->type->value} is not activatable");
        }
        if ($rewardType->isUpgrade()) {
            throw new InvalidArgumentException("tile {$tile->tile_id} {$tile->type->value} is an upgrade tile; use actUpgrade");
        }
        $payment = $this->applyActivationCost($tile, $skill_pmt, $worker_pmt);
        $result = $this->takeActivationRewards($rewardType, $requested_reward_type);

        // TODO: maybe want $destTile as part of ProductionResult; move takeActivationRewards back onto Model?
        // TODO: consider that AllGameData is not that different from Model ... except that it doesnt' persist.
        //       that's an interesting avenue to explore.
        $destTile = null;
        if (!$result["resources"]->isEmpty()) {
            if ($tile instanceof VillageTile) {
                if ($this->village()->maybeTileById($tile_id) !== null) {
                    $destTile = $tile;
                } else {
                    $destTile = $this->village()->homeTile();
                }
            } else {
                $destTile = $this->village()->homeTile();
            }
            foreach ($result["resources"]->allItems() as $resource) {
                $destTile->addResource($resource);
            }
        } else if (!$result["skills"]->isEmpty()) {
            $this->village()->skills()->addSet($result["skills"]);
        } else if (!$result["workers"]->isEmpty()) {
            $this->village()->addWorkerGroup($result["workers"]);
        }

        $this->allData()->playerPassCount = 0;
        $this->saveAllData();

        return new ProductionResult(
            $tile,
            $result["workers"],
            $result["resources"],
            $result["skills"],
            $assembled["fullGroup"],
            $assembled["newlyAdded"],
            $assembled["movedBids"],
            $destTile,
            $payment->worker->color ?? WorkerColor::NONE,
            $payment->skill->type ?? SkillType::NONE);
    }

    private function processResourceMove(Village $village, ResourceMove $move): MovedResource {
        if (!$move->resourceType->isConcrete()) {
            throw new InvalidArgumentException("Must specify concrete resource type to move, got {$move->resourceType->value}");
        }
        $fromTile = $village->tileById($move->from_tile_id);
        $toTile = $village->tileById($move->to_tile_id);

        if (array_search($toTile, $village->accessibleNeighborTiles($fromTile->rowcol)) === false) {
            throw new InvalidArgumentException("cannot transport goods from {$fromTile->shortName()} to {$toTile->shortName()}");
        }

        $res = $fromTile->resources()->take($move->resourceType);
        if ($res->isEmpty()) {
            throw new InvalidArgumentException("No resource of type {$move->resourceType->value} to move from tile {$fromTile->shortName()}");
        }
        $toTile->resources()->addAll($res);

        // NOTE: capture tile types here in case the source and/or destination tile gets upgraded
        return new MovedResource($move->resourceType, $fromTile->tile_id, $fromTile->type, $toTile->tile_id, $toTile->type);
    }

    private function processUpgrade(Village $village, TileUpgrade $upgrade, bool $hasBoat3a): UpgradedTile {
        $upgradingTile = $village->tileById($upgrade->tile_id);
        if (!$upgradingTile->type->isUpgradable()) {
            throw new InvalidArgumentException("tile {$upgradingTile->shortName()} is not upgradeable");
        }

        $skillCost = $upgradingTile->type->upgradeSkillCost();
        $skillSupplied = $upgrade->skill ?? SkillType::NONE;
        if ($skillCost === SkillType::NONE) {
            if ($upgrade->skill !== SkillType::NONE) {
                throw new InvalidArgumentException("Cannot provide skill when upgrading {$upgradingTile->shortName()}");
            }
        }
        else if ($skillSupplied === SkillType::NONE) {
            throw new InvalidArgumentException("Must provide skill when upgrading {$upgradingTile->shortName()}");
        }
        else if (!$skillSupplied->satisfies($skillCost)) {
            throw new InvalidArgumentException("Must provide skill {$skillCost->value} not {$skillSupplied->value} when upgrading {$upgradingTile->shortName()}");
        }
        else {
            $skill = $village->skills()->takeOneOfType($skillSupplied);
            if ($skill === null) {
                throw new InvalidArgumentException("No appropriate skill {$skillSupplied->value} in village");
            }
            $this->allData()->skillPile->add($skill);
        }

        $resCost = $upgradingTile->type->upgradeResourceCost();
        $n1 = count($resCost);
        $n2 = count($upgrade->resourceTypes);
        if ($n1 !== $n2) {
            throw new InvalidArgumentException("Expected {$n1} resources but got {$n2} when upgrading {$upgradingTile->shortName()}");
        }

        $consumed = ResourceSet::of();
        foreach ($upgrade->resourcesSortedWithGoldLast() as $resourceType) {
            if (!$resourceType->isConcrete()) {
                throw new InvalidArgumentException("Must supply concrete resources as upgrade payments");
            }
            $i = $hasBoat3a ? 0 : array_search($resourceType, $resCost);
            if ($i === false) {
                $i = array_search(ResourceType::ANY, $resCost);
            }
            if ($i === false) {
                if ($resourceType === ResourceType::GOLD) {
                    $i = 0;
                }
            }
            if ($i === false) {
                throw new InvalidArgumentException("Supplied resource {$resourceType->value} for upgrade but not part of cost");
            }
            array_splice($resCost, $i, 1);
            $res = $upgradingTile->resources()->take($resourceType);
            if ($res->isEmpty()) {
                throw new InvalidArgumentException("No appropriate resource {$resourceType->value} on tile {$upgradingTile->shortName()} to upgrade");
            }
            // NOTE: there is only one since we took just one
            $consumed->addAll($res);
        }
        $this->allData()->resourceStock->addAll($consumed);
        $upgradingTile->upgrade();

        return new UpgradedTile($upgradingTile, $upgrade->resourceTypes, $skillSupplied);
     }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     * @param list<WorkerColor> $fromStock
     * @param list<ResourceMove> $resource_moves
     * @param list<TileUpgrade> $tile_upgrades
     */
    public function activateUpgrade(
        int $tile_id,
        array $moved_bid_ids,
        array $fromStock,
        array $resource_moves,
        array $tile_upgrades): UpgradeResult {

        $village = $this->village();
        $hasBoat3a = $village->hasTileType(TileType::BOAT3A);
        $assembled = $this->assembleActivation($tile_id, $moved_bid_ids, $fromStock);
        $activatedTile = $assembled["tile"];
        $rewardType = $activatedTile->type->activationReward();
        if ($rewardType == ActivationReward::NONE) {
            throw new InvalidArgumentException("tile {$activatedTile->shortName()} is not activatable");
        }
        if (!$rewardType->isUpgrade()) {
            throw new InvalidArgumentException("use actActivateProduce for tile {$activatedTile->shortName()}");
        }

        $n = count($resource_moves);
        if ($n > $rewardType->resourceMoves()) {
            throw new InvalidArgumentException("resource moves {$n} larger than {$rewardType->resourceMoves()} provided by tile {$activatedTile->shortName()}");
        }
        $n = count($tile_upgrades);
        if (count($tile_upgrades) > $rewardType->upgrades()) {
            throw new InvalidArgumentException("upgrades {$n} larger than {$rewardType->upgrades()} provided by tile {$activatedTile->shortName()}");
        }

        $movedResources = array_map(fn (ResourceMove $move) => $this->processResourceMove($village, $move), $resource_moves);

        $upgradedTiles = array_map(fn (TileUpgrade $upgrade) => $this->processUpgrade($village, $upgrade, $hasBoat3a), $tile_upgrades);

        $this->allData()->playerPassCount = 0;
        $this->saveAllData();

        return new UpgradeResult(
            $activatedTile,
            $assembled["fullGroup"],
            $assembled["newlyAdded"],
            $assembled["movedBids"],
            $movedResources,
            $upgradedTiles,
        );
    }

    /** @return array<int,list<int>> lot_id x player_ids */
    private function returnLosingBids(): array {
        /** @var array<int,list<int>> lot_id x player_ids */
        $result = [];
        foreach ($this->market()->lots() as $lot) {
            $pids = [];
            $losingBids = $lot->removeLosingBids();
            foreach ($losingBids as $pid => $bid) {
                $pids[] = $pid;
                $this->villageFor($pid)->addWorkerGroup($bid);
            }
            $result[$lot->tile_id] = $pids;
        }
        return $result;
    }

    /** @return list<MarketLot> discarded lot IDs */
    private function discardUnbidLots(): array {
        $lots = $this->market()->removeUnbidLots();
        foreach ($lots as $lot) {
            $pa = $lot->productionActivations();
            foreach ($pa->activations() as $activation) {
                $this->workerStock()->putAllInBag($activation);
            }
        }
        foreach ($lots as $lot) {
            $this->tilesStock()->discard($lot->tile_id, $lot->type);
        }
        return $lots;
    }

    /**
     * returns:
     *   awarded: array<int,int> lot_id x player_id of awarded tiles
     *      -- that's sufficient for client to return winning bids to bag
     *      -- and to know which player got each tile
     *      -- and to know which player to give all workers on the tile
     *  @return array<int,int>
     */
    private function awardWonTiles(): array {
        $result = [];
        foreach ($this->market()->lots() as $lot) {
            if ($lot->type->isTurnOrder()) {
                continue;
            }
            $winningPlayerId = $lot->winningPlayerId();
            $result[$lot->tile_id] = $winningPlayerId;
            $winningBid = $lot->highBid();
            $this->workerStock()->putAllInBag($winningBid);
            $village = $this->villageFor($winningPlayerId);
            $village->addWonTile(new StockTile($lot->tile_id, $lot->type));
            $pa = $lot->productionActivations();
            foreach ($pa->activations() as $activation) {
                $village->addWorkerGroup($activation->takeNWorkersOfColor(100, WorkerColor::MULTI));
            }
            $lot->removeAllBids();
        }
        $this->market()->removeLots(array_keys($result));
        return $result;
    }

    /**
     * @return array<int,list<int>> playerId x village tile IDs with workers to reclaim
     */
    private function collectVillageWorkers(): array {
        $result = [];
        foreach ($this->villages() as $pid => $village) {
            $result[$pid] = [];
            foreach ($village->tiles() as $tile) {
                $pa = $tile->productionActivations();
                foreach ($pa->activations() as $activation) {
                    $village->addWorkerGroup($activation->takeNWorkersOfColor(100, WorkerColor::MULTI));
                }
                if (count($pa->activations()) > 0) {
                    $result[$pid][] = $tile->tile_id;
                }
            }
        }
        return $result;
    }


    /** @return array{losingBids:array<int,list<int>>,discardedLots:list<MarketLot>,awardedLots:array<int,int>,collectedWorkers:array<int,list<int>>} */
    public function endSeason(): array {
        $this->allData()->startPlayerAwarded = false;
        $losingBids = $this->returnLosingBids();
        $discardedLots = $this->discardUnbidLots();
        $awardedLots = $this->awardWonTiles();
        $collectedWorkers = $this->collectVillageWorkers();
        foreach ($discardedLots as $lot) {
            $this->allData()->tilesStock->discard($lot->tile_id, $lot->type);
        }
        $this->saveAllData();

        return [
            "losingBids" => $losingBids,
            "discardedLots" => $discardedLots,
            "awardedLots" => $awardedLots,
            "collectedWorkers" => $collectedWorkers
        ];
    }

    /** @return array<int,int> player IDs */
    private function getPlayersNeedingBoats(): array {
        $hasBoat = array_filter(array_map(fn (DockTile $boat) => $boat->takenByPlayer(), $this->dock()->boats()), fn ($id) => $id > 0);
        return array_filter(
            array_keys($this->villages()),
            function (int $pid) use (&$hasBoat): bool { return array_search($pid, $hasBoat) === false; }
        );
    }

    public function nextPlayerNeedingBoat(): ?int {
        // starting with current start player, and proceeding in table order, find
        // the next player who has not selected a boat

        $startPid = $this->currentStartPlayerId();
        /** @var list<int> */
        $needBoats = $this->getPlayersNeedingBoats();

        $pid = $startPid;
        do {
            if (array_search($pid, $needBoats) !== false) {
                return $pid;
            }
        } while (($pid = $this->playerOrder[$pid]) != $startPid);
        return null;
    }

    /** @return array{winningPlayerId:int,needsBoat:bool,lot:MarketLot,winningBid:WorkerGroup,gotStartPlayer:bool}|null */
    function processNextTurnOrderTile(): ?array {
        $wonTurnOrderTiles = array_filter(
            $this->market()->lots(),
            fn (MarketLot $lot) => $lot->type->isTurnOrder() && !$lot->highBid()->isEmpty());
        if (count($wonTurnOrderTiles) == 0) {
            return null;
        }
        $lot = array_shift($wonTurnOrderTiles);
        $winningBid = $lot->highBid();
        $winningPlayerId = $lot->winningPlayerId();
        $this->workerStock()->putAllInBag($winningBid);
        $lot->removeAllBids();
        $gotStartPlayer = false;
        if ($lot->type->awardsStartPlayer()) {
            $gotStartPlayer = true;
            $this->allData()->startPlayerAwarded = true;
            $this->setStartPlayerId($winningPlayerId);
        }
        $this->saveAllData();
        return [
            "winningPlayerId" => $winningPlayerId,
            "winningBid" => $winningBid,
            "gotStartPlayer" => $gotStartPlayer,
            "lot" => $lot,
            "needsBoat" => array_search($winningPlayerId, $this->getPlayersNeedingBoats()) !== false,
        ];
    }

    private function setStartPlayerId(int $pid): void {
        $this->villageFor($this->currentStartPlayerId())->setHasStartPlayer(false);
        $this->villageFor($pid)->setHasStartPlayer(true);
    }

    public function currentStartPlayerId(): int {
        $startPlayerId = 0;
        foreach ($this->villages() as $village) {
            if ($village->hasStartPlayer()) {
                if ($startPlayerId <> 0) {
                    throw new InvalidArgumentException("two players have start player?!");
                }
                $startPlayerId = $village->playerId;
            }
        }
        if ($startPlayerId == 0) {
            throw new InvalidArgumentException("no players have start player?!");
        }
        return $startPlayerId;
    }

    /** @return list<int> */
    public function availableBoatIds(): array {
        return array_values(array_map(
            fn ($t) => $t->id,
            array_filter(
                $this->dock()->boats(),
                fn (DockTile $t) => ! ($t->passengers()->isEmpty() && $t->cargo()->isEmpty())
            )
        ));
    }

    /** @return array{boat:DockTile,cargo:SkillSet,passengers:WorkerGroup} */
    public function selectBoat(int $boat_id): array {
        $boat = $this->dock()->boatById($boat_id);
        if ($boat === null) {
            throw new InvalidArgumentException("no boat {$boat_id}");
        }
        if (array_search($this->activePlayerId, $this->getPlayersNeedingBoats()) === false) {
            throw new InvalidArgumentException("could not find player who selected boat in needing boats");
        }
        if ($boat->takenByPlayer() > 0) {
            throw new InvalidArgumentException("boat {$boat->type->value} already taken by {$boat->takenByPlayer()}");
        }
        if ($boat->cargo()->isEmpty() && $boat->passengers()->isEmpty()) {
            throw new InvalidArgumentException("boat {$boat->type->value} empty");
        }
        $cargo = $boat->takeAllCargo();
        $passengers = $boat->takeAllPassengers();
        $boat->setTakenByPlayer($this->activePlayerId);
        $this->village()->workers()->addGroup($passengers);
        $this->village()->skills()->addSet($cargo);

        $this->saveAllData();

        return [
            "boat" => $boat,
            "cargo" => $cargo,
            "passengers" => $passengers
        ];
    }

    /** @return array{player_id:int,workers:WorkerGroup,boat:VillageTile}|null */
    public function unloadBoat1a(): ?array {
        foreach ($this->villages() as $pid => $village) {
            $boat = $village->tileByType(TileType::BOAT1A);
            if ($boat !== null) {
                $workers = $this->workerStock()->takeFromBag(2);
                $village->workers()->addGroup($workers);
                return [
                    "player_id" => $pid,
                    "workers" => $workers,
                    "boat" => $boat
                ];
            }
        }
        return null;
    }

    /** @return array{player_id:int,workers:WorkerGroup,boat:VillageTile}|null */
    public function unloadBoat1b(): ?array {
        foreach ($this->villages() as $pid => $village) {
            $boat = $village->tileByType(TileType::BOAT1B);
            if ($boat !== null) {
                $workers = $this->workerStock()->takeGreens(1);
                $village->workers()->addGroup($workers);
                return [
                    "player_id" => $pid,
                    "workers" => $workers,
                    "boat" => $boat
                ];
            }
        }
        return null;
    }

    public function moveStartPlayerIfNotAwarded(): ?int
    {
        $needBoats = $this->getPlayersNeedingBoats();
        if (count($needBoats) > 0) {
            throw new InvalidArgumentException("can't move start player until all boats awarded");
        }
        $newStartPlayer = null;
        if (!$this->allData()->startPlayerAwarded) {
            $newStartPlayer = $this->playerOrder[$this->currentStartPlayerId()];
            $this->setStartPlayerId($newStartPlayer);
        }
        $this->saveAllData();
        return $newStartPlayer;
    }


    public function placePendingTile(int $tile_id, int $rowcol, Direction $orientation): VillageTile {
        $tile = array_find($this->village()->wonTiles(), fn ($t) => $t->tile_id == $tile_id);
        if ($tile === null) {
            throw new InvalidArgumentException("no tile {$tile_id} in won tiles");
        }
        $vt = new VillageTile($tile_id, $tile->type, $rowcol, $orientation, true);
        $this->village()->placeTile($vt);
        $this->saveAllData();
        return $vt;
    }

    public function rotatePendingTile(int $tile_id, Direction $orientation): VillageTile {
        $tile = $this->village()->tileById($tile_id);
        if (!$tile->isPending()) {
            throw new InvalidArgumentException("cannot not change tile {$tile_id} placed in previous season");
        }
        if (!$this->village()->canHaveOrientation($tile->tile_id, $orientation)) {
            throw new InvalidArgumentException("{$tile_id} cannot not be rotated to {$orientation->value}");
        }
        $tile->setOrientation($orientation);

        $this->saveAllData();
        return $tile;
    }

    /** @return array{tile:StockTile,others:list<StockTile>} */
    public function unplacePendingTile(int $tile_id): array {
        $tile = $this->village()->tileById($tile_id);
        if (!$tile->isPending()) {
            throw new InvalidArgumentException("cannot not change tile {$tile_id} placed in previous season");
        }
        $result = $this->village()->removePendingTile($tile_id);
        $this->saveAllData();
        return $result;
    }

    /** @return list<VillageTile> */
    public function confirmPlacements(): array {
        if (count($this->village()->wonTiles()) > 0) {
            throw new InvalidArgumentException("all won tiles not placed");
        }
        $result = $this->village()->confirmAllPendingPlacements();
        $this->saveAllData();
        return $result;
    }

    public function passTurn(): void {
        $this->allData()->playerPassCount++;
        $this->saveAllData();
    }

    public function numPassed(): int {
        return $this->allData()->playerPassCount;
    }

    // public for debug purposes
    public function debug_saveAllData(): void {
        $this->saveAllData();
    }


    private function saveAllData(): void {
        $this->ps->saveAllData($this->allData());
    }
}