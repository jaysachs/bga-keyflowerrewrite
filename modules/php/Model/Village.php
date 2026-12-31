<?php

/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * Keyflower implementation : © Jay Sachs <vagabond@covariant.org>
 *
 * Copyright 2026 Jay Sachs <vagabond@covariant.org>
 *
 * Licensed under the Apache License; Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing; software
 * distributed under the License is distributed on an "AS IS" BASIS;
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND; either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 */

declare(strict_types=1);

namespace Bga\Games\keyflowerrewrite\Model;

use Bga\Games\keyflowerrewrite\Utils\Arrays;
use InvalidArgumentException;

class Village {

    public static int $origin = 5050; // RowCol::of(50, 50);

    /** @var array<int, VillageTile> keyed by rowcol */
    private array $tiles;
    private WorkerGroup $workers;
    private SkillSet $skills;
    /** @var list<StockTile> */
    private array $winterTiles;
    /** @var array<int,StockTile> */
    private array $wonTiles;
    private bool $hasStartPlayer;

    public function __construct(public readonly int $playerId) {
        $this->winterTiles = [];
        $this->tiles = [];
        $this->workers = new WorkerGroup();
        $this->skills = new SkillSet();
        $this->wonTiles = [];
        $this->hasStartPlayer = false;
    }

    public function addWinterTile(StockTile $tile): void {
        if ($tile->type->season() !== Season::WINTER) {
            throw new InvalidArgumentException("tile {$tile->tile_id}/{$tile->type->value} is not a winter tile");
        }
        if (count($this->tiles) > 0 || count ($this->wonTiles) > 0) {
            throw new InvalidArgumentException("cannot add winter tiles if any tiles in village");
        }
        $this->winterTiles[] = $tile;
    }

    public function takeWorkersFromStock(WorkerColor $color, int $num): WorkerGroup {
        return $this->workers->takeNWorkersOfColor($num, $color);
    }

    /** @return array<int,VillageTile> */
    public function tiles(): array {
        return $this->tiles;
    }

    public function workers(): WorkerGroup {
        return $this->workers;
    }

    public function skills(): SkillSet {
        return $this->skills;
    }

    // FIXME: do we need these 3 forwarders now?

    public function workerById(int $id): ?Worker {
        return $this->workers->workerById($id);
    }
    public function addWorker(Worker $worker): void {
        $this->workers->add($worker);
    }

    public function addWorkerGroup(WorkerGroup $wg): void {
        $this->workers->addGroup($wg);
    }

    public function takeWorker(int $id): void {
        $this->workers->takeWorkerById($id);
    }

    public function addSkill(Skill $skill): void {
        $this->skills->add($skill);
    }

    public function takeSkill(int $id): void {
        $this->skills->takeSkillById($id);
    }

    /** @return list<StockTile> */
    public function winterTiles(): array {
        return $this->winterTiles;
    }

    /** @return list<StockTile> */
    public function wonTiles(): array {
        return array_values($this->wonTiles);
    }

    public function addWonTile(StockTile $tile): void {
        if (array_find($this->tiles, fn ($t) => $t->tile_id === $tile->tile_id) !== null) {
            throw new InvalidArgumentException("Tile {$tile->tile_id} still in village");
        }
        if (isset($this->wonTiles[$tile->tile_id])) {
            throw new InvalidArgumentException("Tile {$tile->tile_id} already in won tiles");
        }
        $this->wonTiles[$tile->tile_id] = $tile;
    }

    private function wonTileById(int $tile_id): StockTile {
        $tile = $this->wonTiles[$tile_id] ?? null;
        if ($tile === null) {
            throw new InvalidArgumentException("tile {$tile_id} not in won tiles");
        }
        return $tile;
    }

    public function placeTile(VillageTile $tile): void {
        if (!$this->canBePlaced($tile->rowcol, $tile->type, $tile->orientation())) {
            throw new InvalidArgumentException("tile {$tile->tile_id}:{$tile->type->value} cannot be placed at {$tile->rowcol} facing {$tile->orientation()->value}");
        }
        $this->tiles[$tile->rowcol] = $tile;
        $this->wonTiles = array_filter($this->wonTiles, fn ($t) => $t->tile_id !== $tile->tile_id);
    }

    /** @param array<int,VillageTile> $tiles */
    public function placeTiles(array $tiles): void {
        foreach ($tiles as $tile) {
            if (isset($this->tiles[$tile->rowcol])) {
                throw new InvalidArgumentException("Tile already exists at {$tile->rowcol}");
            }
            $this->tiles[$tile->rowcol] = $tile;
        }
        // filter wonTiles?

        // Now check for correct placement
        foreach ($tiles as $tile) {
            if (!$this->placeableAt($tile->rowcol, $tile->type, $tile->orientation())) {
                throw new InvalidArgumentException("tile {$tile->type->value} not allowed at {$tile->rowcol} orientation {$tile->orientation()->value}");
            }
        }
    }

    public function setHasStartPlayer(bool $hasStart): void {
        $this->hasStartPlayer = $hasStart;
    }

    public function hasStartPlayer(): bool {
        return $this->hasStartPlayer;
    }

    public function maybeTileById(int $tile_id): ?VillageTile {
        foreach ($this->tiles as $vtile) {
            if ($vtile->tile_id == $tile_id) {
                return $vtile;
            }
        }
        return null;
    }

    public function tileById(int $tile_id): VillageTile {
        $tile = $this->maybeTileById($tile_id);
        if ($tile === null) {
            throw new InvalidArgumentException("No tile with id {$tile_id} in village");
        }
        return $tile;
    }

    public function homeTile(): VillageTile {
        $tile = $this->tiles[self::$origin] ?? null;
        if ($tile === null) {
            throw new InvalidArgumentException("no tile at origin!");
        }
        if (!$tile->type->isHome()) {
            throw new InvalidArgumentException("tile at origin is not a home tile ({$tile->type->value})");
        }
        return $tile;
    }

    /**
     * Returns whether the tile type exists placed in the village *or* is also in won tiles.
     */
    public function hasTileType(TileType $tileType): bool {
        foreach ($this->tiles as $vtile) {
            if ($vtile->type == $tileType) {
                return true;
            }
        }
        foreach ($this->wonTiles as $wtile) {
            if ($wtile->type === $tileType) {
                return true;
            }
        }
        return false;
    }

    public function tileByType(TileType $tileType): ?VillageTile {
        foreach ($this->tiles as $vtile) {
            if ($vtile->type == $tileType) {
                return $vtile;
            }
        }
        return null;
    }

    /**
     * @return list<int> rowcol of spaces in which new tiles might be placed.
     */
    /* private */ function openSpaces(): array {
        $result = [];
        foreach ($this->tiles() as $t) {
            foreach (Direction::cases() as $dir) {
                $n = RowCol::neighbor($t->rowcol, $dir);
                if (!isset($this->tiles[$n])) {
                    $result[] = $n;
                }
            }
        }
        return array_values(array_unique($result));
    }

    /** @return array<int,VillageTile> dir -> tile */
    /* private */ function neighborTiles(int $rc): array {
        $result = [];
        foreach (Direction::cases() as $dir)  {
            $nrc = RowCol::neighbor($rc, $dir);
            $neighbor = $this->tiles[$nrc] ?? null;
            if ($neighbor === null) {
                continue;
            }
            $result[$dir->value] = $neighbor;
        }
        return $result;
    }

    public function areConnected(int $fromRc, int $destRc): bool {
        $hasBoat2a = $this->hasTileType(TileType::BOAT2A);
        foreach (Direction::cases() as $dir)  {
            if ($destRc === RowCol::neighbor($fromRc, $dir)) {
                $fromTile = $this->tiles[$fromRc];
                $destTile = $this->tiles[$destRc];
                return $this->isReachable($fromTile, $destTile, $dir, $hasBoat2a);
            }
        }
        return false;
    }

    private function isReachable(VillageTile $tile, VillageTile $neighbor, Direction $neighbordir, bool $hasBoat2a): bool {
        if ($hasBoat2a) {
            return true;
        }
        $incomingDir = $neighbordir->opposite()->deorientedTo($neighbor->orientation());
        $incomingEdge = $neighbor->type->edge($incomingDir);
        if ($incomingEdge !== EdgeType::ROAD) {
            return false;
        }
        $outgoingDir = $neighbordir->deorientedTo($tile->orientation());
        $outgoingEdge = $tile->type->edge($outgoingDir);
        if ($outgoingEdge === EdgeType::ROAD) {
            return true;
        }
        return false;
    }

    /** @return list<VillageTile> */
    public function reachableNeighborTiles(int $rc): array {
        $result = [];
        $tile = $this->tiles[$rc];
        $hasBoat2a = $this->hasTileType(TileType::BOAT2A);
        foreach (Direction::cases() as $dir)  {
            $nrc = RowCol::neighbor($rc, $dir);
            $neighbor = $this->tiles[$nrc] ?? null;
            if ($neighbor === null) {
                continue;
            }
            if ($this->isReachable($tile, $neighbor, $dir, $hasBoat2a)) {
                $result[/* $dir->value */] = $neighbor;
            }
        }
        return $result;
    }

    function canHaveOrientation(int $tile_id, Direction $orientation): bool {
        $tile = $this->tileById($tile_id);
        return $this->placeableAt($tile->rowcol, $tile->type, $orientation);
    }

    function canBePlaced(int $rc, TileType $type, Direction $orientation): bool {
        // initial home tile is fine
        if ($type->isHome() && count($this->tiles) == 0 && $rc === self::$origin) {
            return true;
        }
        if (isset($this->tiles[$rc])) {
            return false;
        }
        return $this->placeableAt($rc, $type, $orientation);
    }

    private function placeableAt(int $rc, TileType $type, Direction $ori): bool {
        $placeable = true;
        $hasNeighbor = false;
        foreach ($this->neighborTiles($rc) as $dirval => $neighbor) {
            $hasNeighbor = true;
            if ($this->hasTileType(TileType::BOAT2A)) {
                return true;
            }
            $neighbordir = Direction::from($dirval);
            /*
                 what direction points to neighbordir opposite rotation
                   when neighbor tile is rotated to its orientation?
            */
            $incomingDir = $neighbordir->opposite()->deorientedTo($neighbor->orientation());
            $incomingEdge = $neighbor->type->edge($incomingDir);

            $outgoingDir = $neighbordir->deorientedTo($ori);
            $outgoingEdge = $type->edge($outgoingDir);
            if ($incomingEdge !== $outgoingEdge) {
                $placeable = false;
                break;
            }
        }
        if (!$hasNeighbor) {
            return false;
        }
        return $placeable;
    }

    /** @return list<Direction> */
    public function placeableOrientations(int $rc, TileType $type): array {
        $result = [];
        foreach (Direction::cases() as $ori) {
            if ($this->placeableAt($rc, $type, $ori)) {
                $result[] = $ori;
            }
        }
        return $result;
    }

    /** @return array<int,list<Direction>> rc -> list<direction> */
    /* private */ function placeableSpacesFor(TileType $type): array {
        $result = [];
        foreach ($this->openSpaces() as $rc) {
            $possibilities = $this->placeableOrientations($rc, $type);
            if (count($possibilities) > 0) {
                $result[$rc] = $possibilities;
            }
        }
        return $result;
    }

    /** @return list<VillageTile> */
    public function pendingTiles(): array {
        $result = [];
        foreach ($this->tiles as $tile) {
            if ($tile->isPending()) {
                $result[] = $tile;
            }
        }
        return $result;
    }

    /** @return list<VillageTile> the confirmed placements */
    public function confirmAllPendingPlacements(): array {
        $result = $this->pendingTiles();
        foreach ($result as $tile) {
            $tile->confirmPlaced();
        }
        return $result;
    }

    /** @return array{tile:StockTile,others:list<StockTile>} */
    public function removePendingTile(int $tile_id): array {
        $tile = $this->tileById($tile_id);
        if (!$tile->isPending()) {
            throw new InvalidArgumentException("tile {$tile_id} is not pending");
        }
        $others = $this->pendingTilesConnectedOnlyBy($tile_id);
        foreach ($others as $other) {
            unset($this->tiles[$other->rowcol]);
            $this->addWonTile(new StockTile($other->tile_id, $other->type));
        }
        unset($this->tiles[$tile->rowcol]);
        $this->addWonTile(new StockTile($tile->tile_id, $tile->type));
        return [
            "tile" => $this->wonTileById($tile_id),
            "others" => array_map(fn ($t) => $this->wonTileById($t->tile_id), $others),
        ];
    }

    /** @return list<VillageTile> */
    public function pendingTilesConnectedOnlyBy(int $tile_id): array {
        // If a tile isn't pending, we know it will remain connected to home even if we
        // remove all pending tiles. So we only need to really consider what pending
        // tiles that are solely connected.

        // seeding this with tile_id accomplishes "removal" from the village
        $seen = [ $tile_id ];

        // Basic BFS traversal starting with home tile
        $tiles = [ $this->homeTile() ];
        while (($tile = array_shift($tiles)) !== null) {
            $seen[] = $tile->tile_id;
            foreach ($this->neighborTiles($tile->rowcol) as $nt) {
                if (array_search($nt->tile_id, $seen) === false) {
                    $tiles[] = $nt;
                }
            }
        }
        // Any pending tiles not in $seen would be disconnected
        return array_values(array_filter($this->pendingTiles(), fn ($t) => array_search($t->tile_id, $seen) === false));
    }

    /**
     * @return array<mixed>
     */
    public function marshal(bool $allData = false): array {
        $result = [
            'tiles' => array_values(array_map(fn ($vt) => $vt->marshal(), $this->tiles)),
            'won_tiles' => array_values(array_map(fn ($wt) => $wt->marshal(), $this->wonTiles)),
            'player_id' => $this->playerId,
            'has_start_player' => $this->hasStartPlayer(),
        ];
        if ($allData) {
            $result['workers'] = $this->workers()->marshal();
            $result['skills'] = $this->skills->marshal();
            $result['winter_tiles'] = array_map(fn ($wt) => $wt->marshal(), $this->winterTiles);
        }
        return $result;
    }

    /**
     * @param VillageTile|MarketLot $tile
     * @param list<WorkerGroup> $moveableBids  keyed by tile_id, though not used at present
     */
    public function canActivate(mixed $tile, array $moveableBids): bool {
        $hasBoat4b = $this->hasTileType(TileType::BOAT4B);
        $pa = $tile->productionActivations();
        if (!$pa->isActivatable()) {
            return false;
        }
        $requiredColor = $tile->requiredColor();
        $workerPmtColor = $tile->type->activationWorkerCost();
        if (!$this->skills->hasSatisfying($tile->type->activationSkillCost())) {
            return false;
        }
        if (!$this->workers->hasSatisfying($workerPmtColor)) {
            return false;
        }
        // TODO: keep track that we might need to take a worker.

        $bidCombos = Arrays::powerset($moveableBids);
        foreach ($bidCombos as $bidCombo) {
            $size = 0;
            $bidcolor = WorkerColor::NONE;
            foreach ($bidCombo as $bid) {
                $size += $bid->size();
                $bidcolor = $bidcolor->plus($bid->color());
            }

            if (!$bidcolor->plus($requiredColor)->satisfies($requiredColor)) {
                if (! $hasBoat4b) {
                    continue;
                }
            }

            if ($size > $pa->maxAllowedToActivate()) {
                continue;
            }
            $stock = WorkerGroup::of(... $this->workers->allItems());
            // if specific color required to pay, remove it here
            if ($workerPmtColor->isConcrete()) {
                if ($stock->takeNWorkersOfColor(1, $workerPmtColor)->isEmpty()) {
                    continue;
                }
            }
            $stockColor = $requiredColor;
            if ($hasBoat4b) {
                $stockColor = ($requiredColor === WorkerColor::ANY) ? WorkerColor::ANY : WorkerColor::MULTI;
            }
            $matchingStockCount = $stock->sizeOfLargestSatisfyingGroup($stockColor);
            // check for "any" worker after grabbing matching
            if ($workerPmtColor === WorkerColor::ANY) {
                if ($matchingStockCount === $stock->size()) {
                    $matchingStockCount--;
                }
            }
            if ($size + $matchingStockCount < $pa->minRequiredToActivate()) {
                continue;
            }
            return true;
        }
        return false;
    }
}