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

    private function allData(): AllGameData {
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

        $result = new AllGameData($playerIds, null);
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

        $this->ps->clearPasses();
        $this->hackSaveAll();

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
     * @return array{group:WorkerGroup,movedBids:list<MovedBid>}
     */
    private function assembleValidatedWorkerGroup(array $moved_bid_ids, int $numBlue, int $numRed, int $numYellow, int $numGreen): array {
        if (count(array_unique($moved_bid_ids)) != count($moved_bid_ids)) {
            throw new InvalidArgumentException("cannot move the same bid multiple times");
        }
        $numWorkersFromStock = $numBlue + $numRed + $numYellow + $numGreen;
        $workerColor = null;
        if ($numWorkersFromStock == max($numBlue, $numRed, $numYellow, $numGreen)) {
            if ($numBlue > 0) { $workerColor = WorkerColor::BLUE; }
            else if ($numRed > 0) { $workerColor = WorkerColor::RED; }
            else if ($numYellow > 0) { $workerColor = WorkerColor::YELLOW; }
            else if ($numGreen > 0) { $workerColor = WorkerColor::GREEN; }
        }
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
            if ($workerColor === null) {
                $workerColor = $bid->color();
            }
            else if ($bid->color() != $workerColor) {
                throw new InvalidArgumentException("cannot mix colors in a bid");
            }
            // FIXME: remove from market tile? Or leave empty?
            $moved[] = new MovedBid($bid, $movedBidTile);
        }
        if ($numWorkersFromStock <= 0 && count($moved) == 0) {
            throw new InvalidArgumentException("no workers bid from stock, no bids moved");
        }

        $group = new WorkerGroup();
        $group->addGroup($this->village()->takeWorkersFromStock(WorkerColor::BLUE, $numBlue));
        $group->addGroup($this->village()->takeWorkersFromStock(WorkerColor::RED, $numRed));
        $group->addGroup($this->village()->takeWorkersFromStock(WorkerColor::YELLOW, $numYellow));
        $group->addGroup($this->village()->takeWorkersFromStock(WorkerColor::GREEN, $numGreen));
        if ($group->size() < $numWorkersFromStock) {
            throw new InvalidArgumentException("Insufficent workers from hand");
        }
        foreach ($moved as $movedBid) {
            $group->addGroup($movedBid->bid);
        }

        return [
            "group" => $group,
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

        $currentColor = $lot->currentColor();
        if ($currentColor->isConcrete() && $workerColor != $currentColor) {
            if (!$hasBoat4a || $currentColor == WorkerColor::GREEN) {
                throw new InvalidArgumentException("bids must match bid color");
            }
        }

        if (count(array_unique($moved_bid_ids)) != count($moved_bid_ids)) {
            throw new InvalidArgumentException("cannot move the same bid multiple times");
        }

        // be tolerant of including target tile; it will get combined.
        $moved_bid_ids = array_filter($moved_bid_ids, fn ($id) => $id != $market_tile_id);

        $numBlue = $workerColor == WorkerColor::BLUE ? $numWorkersFromStock : 0;
        $numRed = $workerColor == WorkerColor::RED ? $numWorkersFromStock : 0;
        $numYellow = $workerColor == WorkerColor::YELLOW ? $numWorkersFromStock : 0;
        $numGreen = $workerColor == WorkerColor::GREEN ? $numWorkersFromStock : 0;
        $assembled = $this->assembleValidatedWorkerGroup($moved_bid_ids, $numBlue, $numRed, $numYellow, $numGreen);

        $newBid = $assembled["group"];
        $lot->bid($this->activePlayerId, $newBid);

        $this->ps->updateBidWorkerLocations($this->activePlayerId, $lot, $newBid);
        $this->ps->clearPasses();

        return new BidResult($newBid, $lot->tile_id, $assembled["movedBids"]);
    }

    /**
     * @param MarketLot|VillageTile $tile
     */
    private function computeActivationCost(mixed $tile, ?int $skill_pmt_id, ?int $worker_pmt_id): ActivationPayment {
        $skill = null;
        if ($skill_pmt_id !== null) {
            $skill = $this->village()->skills()->skillById($skill_pmt_id);
            if (!$skill) {
                throw new InvalidArgumentException("No skill {$skill_pmt_id} found");
            }
        }
        $worker = null;
        if ($worker_pmt_id !== null) {
            $worker = $this->village()->workerById($worker_pmt_id);
            if (!$worker) {
                throw new InvalidArgumentException("No worker {$worker_pmt_id} found");
            }
        }
        if ($worker && $skill) {
            throw new InvalidArgumentException("both skill and worker provided");
        }
        switch ($tile->type->activationCost()) {
            case ActivationCost::SKILL_ANY:
                if (! $skill) {
                    throw new InvalidArgumentException("skill required to active, non provided");
                }
                break;
            case ActivationCost::SKILL_ANVIL:
                if (! $skill) {
                    throw new InvalidArgumentException("anvil skill required to active, non provided");
                }
                if ($skill->type != SkillType::ANVIL) {
                    throw new InvalidArgumentException("anvil skill required to active, but {$skill->type->value} provided");
                }
                break;
            case ActivationCost::SKILL_PICKAXE:
                if (! $skill) {
                    throw new InvalidArgumentException("pickaxe skill required to active, non provided");
                }
                if ($skill->type != SkillType::PICKAXE) {
                    throw new InvalidArgumentException("pickaxe skill required to active, but {$skill->type->value} provided");
                }
                break;
            case ActivationCost::SKILL_SAW:
                if (! $skill) {
                    throw new InvalidArgumentException("saw skill required to active, non provided");
                }
                if ($skill->type != SkillType::SAW) {
                    throw new InvalidArgumentException("saw skill required to active, but {$skill->type->value} provided");
                }
                break;
            case ActivationCost::WORKER_ANY:
                if (!$worker) {
                    throw new InvalidArgumentException("worker required for activation, none provided");
                }
                break;
            case ActivationCost::WORKER_BLUE:
                if (!$worker) {
                    throw new InvalidArgumentException("blue worker required for activation, none provided");
                }
                if ($worker->color != WorkerColor::BLUE) {
                    throw new InvalidArgumentException("blue worker required for activation, {$worker->color->value} provided");
                }
                break;
            case ActivationCost::WORKER_RED:
                if (!$worker) {
                    throw new InvalidArgumentException("red worker required for activation, none provided");
                }
                if ($worker->color != WorkerColor::RED) {
                    throw new InvalidArgumentException("red worker required for activation, {$worker->color->value} provided");
                }
                break;
            case ActivationCost::WORKER_YELLOW:
                if (!$worker) {
                    throw new InvalidArgumentException("yellow worker required for activation, none provided");
                }
                if ($worker->color != WorkerColor::YELLOW) {
                    throw new InvalidArgumentException("yellow worker required for activation, {$worker->color->value} provided");
                }
                break;
            default:
                if ($worker || $skill) {
                    throw new InvalidArgumentException("no skill or worker required for activation but one provided");
                }
        }
        return new ActivationPayment($worker, $skill);
    }


    private function applyActivationPayment(int $playerId, ActivationPayment $payment): void {
        $worker = $payment->worker;
        $skill = $payment->skill;

        if ($worker) {
            $this->workerStock()->putInBag($worker);
            $this->villageFor($playerId)->takeWorker($worker->id);
        } else if ($skill) {
            $this->skillPile()->add($skill);
            $this->villageFor($playerId)->takeSkill($skill->id);
        }

    }

    private function takeActivationRewards(ActivationReward $rewardType, ?ResourceType $requested): ProductionResult {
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
        return new ProductionResult($workers, $resources, $skills, $upgrades);
    }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     */
    public function activate(
        int $tile_id,
        array $moved_bid_ids,
        int $numBlue,
        int $numRed,
        int $numYellow,
        int $numGreen,
        ?int $skill_pmt_id = null,
        ?int $worker_pmt_id = null,
        ?ResourceType $requested_reward_type = null): ActivationResult {

        $hasBoat4b = $this->village()->hasTileType(TileType::BOAT4B);

        $owningPlayerId = null;
        /** @var MarketLot|VillageTile|null */
        $tile = array_find($this->market()->lots(), fn (MarketLot $mt) => $mt->tile_id == $tile_id);
        if ($tile === null) {
            foreach ($this->villages() as $pid => $village) {
                $tile = array_find($village->tiles(), fn ($vt) => $vt->tile_id == $tile_id);
                if ($tile) {
                    $owningPlayerId = $pid;
                    break;
                }
            }
            if ($tile === null) {
                throw new InvalidArgumentException("no activatable tile {$tile_id}");
            }
        }
        $rewardType = $tile->type->activationReward();
        if ($rewardType == ActivationReward::NONE) {
            throw new InvalidArgumentException("tile {$tile->tile_id} {$tile->type->value} is not activatable");
        }

        $activationInfo = $this->assembleValidatedWorkerGroup($moved_bid_ids, $numBlue, $numRed, $numYellow, $numGreen);
        $activatingWorkerGroup = $activationInfo["group"];

        $currentColor = $tile->currentColor();
        if ($currentColor->isConcrete()) {
            if ($activatingWorkerGroup->color() !== $currentColor && !$hasBoat4b) {
                throw new InvalidArgumentException("activations must match tile color {$currentColor->value} != {$activatingWorkerGroup->color()->value}");
            }
        } else {
            if (!$activatingWorkerGroup->color()->isConcrete()) {
                throw new InvalidArgumentException("activations on empty tile must have a single color");
            }
        }

        $payment = $this->computeActivationCost($tile, $skill_pmt_id, $worker_pmt_id);
        $this->applyActivationPayment($this->activePlayerId, $payment);

        $tile->productionActivations()->add($activatingWorkerGroup);

        $result = $this->takeActivationRewards($rewardType, $requested_reward_type);

        // TODO: maybe want $destTile as part of ProductionResult; move takeActivationRewards back onto Model?
        // TODO: consider that AllGameData is not that different from Model ... except that it doesnt' persist.
        //       that's an interesting avenue to explore.
        $destTile = null;
        if (!$result->resources->isEmpty()) {
            if ($tile instanceof VillageTile) {
                if ($owningPlayerId === $this->activePlayerId) {
                    $destTile = $tile;
                } else {
                    $destTile = $this->village()->homeTile();
                }
            } else {
                $destTile = $this->village()->homeTile();
            }
            foreach ($result->resources->allItems() as $resource) {
                $destTile->addResource($resource);
            }
        } else if (!$result->skills->isEmpty()) {
            $this->village()->skills()->addSet($result->skills);
        } else if (!$result->workers->isEmpty()) {
            $this->village()->addWorkerGroup($result->workers);
        }

        $this->ps->updateActivation(
            $this->activePlayerId,
            $tile->tile_id,
            count($tile->productionActivations()->activations()) - 1,
            $activatingWorkerGroup,
            $result,
            $payment,
            $destTile);
        $this->ps->clearPasses();

        return new ActivationResult($tile, $result, $activatingWorkerGroup, $activationInfo["movedBids"], $destTile);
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
        // FIXME: need to put tiles "in the box"
        $lots = $this->market()->removeUnbidLots();
        foreach ($lots as $lot) {
            $pa = $lot->productionActivations();
            foreach ($pa->activations() as $activation) {
                $this->workerStock()->putAllInBag($activation);
            }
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
                $village->addWorkerGroup($activation->takeNWorkersOfColor(100, WorkerColor::MANY));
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
                    $village->addWorkerGroup($activation->takeNWorkersOfColor(100, WorkerColor::MANY));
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
        $this->ps->setStartPlayerAwarded(false);
        $losingBids = $this->returnLosingBids();
        $discardedLots = $this->discardUnbidLots();
        $awardedLots = $this->awardWonTiles();
        $collectedWorkers = $this->collectVillageWorkers();
        foreach ($discardedLots as $lot) {
            $this->allData()->discardedTiles[$lot->tile_id] = $lot->type;
        }
        // FIXME: optimize this!
        $this->hackSaveAll();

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
            $this->ps->setStartPlayerAwarded(true);
            $this->setStartPlayerId($winningPlayerId);
        }
        $this->hackSaveAll();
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

        $this->hackSaveAll();

        return [
            "boat" => $boat,
            "cargo" => $cargo,
            "passengers" => $passengers
        ];
    }

    public function moveStartPlayerIfNotAwarded(): ?int
    {
        $needBoats = $this->getPlayersNeedingBoats();
        if (count($needBoats) > 0) {
            throw new InvalidArgumentException("can't move start player until all boats awarded");
        }
        $newStartPlayer = null;
        if (!$this->ps->getStartPlayerAwarded()) {
            $newStartPlayer = $this->playerOrder[$this->currentStartPlayerId()];
            $this->setStartPlayerId($newStartPlayer);
        }
        $this->hackSaveAll();
        return $newStartPlayer;
    }


    public function placePendingTile(int $tile_id, int $rowcol, Direction $orientation): VillageTile {
        $tile = array_find($this->village()->wonTiles(), fn ($t) => $t->tile_id == $tile_id);
        if ($tile === null) {
            throw new InvalidArgumentException("no tile {$tile_id} in won tiles");
        }
        $vt = new VillageTile($tile_id, $tile->type, $rowcol, $orientation, true);
        $this->village()->placeTile($vt);
        $this->hackSaveAll();
        return $vt;
    }

    public function rotatePendingTile(int $tile_id, Direction $orientation): VillageTile {
        $tile = $this->village()->tileById($tile_id);
        if ($tile === null) {
            throw new InvalidArgumentException("no tile {$tile_id} in won tiles");
        }
        if (!$tile->isPending()) {
            throw new InvalidArgumentException("cannot not change tile {$tile_id} placed in previous season");
        }
        if (!$this->village()->canHaveOrientation($tile->tile_id, $orientation)) {
            throw new InvalidArgumentException("{$tile_id} cannot not be rotated to {$orientation->value}");
        }
        $tile->setOrientation($orientation);

        $this->hackSaveAll();
        return $tile;
    }

    /** @return array{tile:VillageTile,others:list<VillageTile>} */
    public function unplacePendingTile(int $tile_id): array {
        $tile = $this->village()->tileById($tile_id);
        if ($tile === null) {
            throw new InvalidArgumentException("no tile {$tile_id} in won tiles");
        }
        if (!$tile->isPending()) {
            throw new InvalidArgumentException("cannot not change tile {$tile_id} placed in previous season");
        }
        $others = $this->village()->removePendingTile($tile_id);
        $this->hackSaveAll();
        return [
            "tile" => $tile,
            "others" => $others,
        ];
    }

    /** @return list<VillageTile> */
    public function confirmPlacements(): array {
        if (count($this->village()->wonTiles()) > 0) {
            throw new InvalidArgumentException("all won tiles not placed");
        }
        $result = $this->village()->confirmAllPendingPlacements();
        $this->hackSaveAll();
        return $result;
    }

    public function passTurn(): void {
        $this->ps->incPasses();
    }

    public function numPassed(): int {
        return $this->ps->numPasses();
    }

    public function hackSaveAll(): void {
        $this->ps->saveAllData($this->allData());
    }
}