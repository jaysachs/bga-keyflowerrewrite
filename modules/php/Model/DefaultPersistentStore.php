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

use Bga\Games\keyflowerrewrite\Utils\Db;
use InvalidArgumentException;
use Override;

enum PieceType: string {
    case WORKER = "worker";
    case RESOURCE = "resource";
    case SKILL = "skill";
    case TILE = "tile";
    case GLOBAL = "global";
}

enum LocType: string {
    case VILLAGE = "village";
    case MARKET = "market";
    case DOCK = "dock";
    case BAG = "bag";
    case TILE = "tile";
    case GREENS = "greens";
    case SKILLPILE = "skillpile";
    case STOCK = "stock";
    case BOAT = "boat";
    case WON = "won";
    case BOX = "box";
    case WINTER = "winter";
    case GAME = "game";
}

class Row {
    public function __construct(
        public readonly int $id,
        public readonly PieceType $piece_type,
        public readonly LocType $loc_type,
        public readonly string $subtype = "",
        public readonly int $loc_id = 0,
        public readonly int $loc_pos = 0,
        public readonly int $pid = 0) {}

    public function sqlValues(): string {
        return '('  . implode(',',
            [
                $this->id,
                self::stringVal($this->piece_type->value),
                self::stringVal($this->subtype),
                self::stringVal($this->loc_type->value),
                $this->loc_id,
                $this->loc_pos,
                $this->pid
            ])
        . ')';
    }

    private static function stringVal(?string $s): string {
        // Don't need to escape because universe of values is well-known.
        return "'{$s}'";
    }
}

class Rows {
    public function __construct(private Db $db) {}

    /** @var array<int,Row> */
    public array $data = [];
    /** @var list<int> */
    private array $changed = [];

    public function readAll(): void {
        $rawRows = $this->db->getCollectionFromDB(
            "SELECT id, piece_type, piece_subtype, loc_type, loc_id, loc_pos, player_id
             FROM pieces
             ORDER BY CASE WHEN piece_type = '" . PieceType::TILE->value . "' THEN '' ELSE piece_type END ASC,
                      CASE WHEN loc_type = '" . LocType::WINTER->value . "' THEN '' ELSE loc_type END ASC,
                      loc_id ASC,
                      loc_pos ASC");
        $this->data = [];
        $rawRows = $this->db->getCollectionFromDB(
            "SELECT id, piece_type, piece_subtype, loc_type, loc_id, loc_pos, player_id
             FROM pieces
             ORDER BY CASE WHEN piece_type = '" . PieceType::TILE->value . "' THEN '' ELSE piece_type END ASC,
                      CASE WHEN loc_type = '" . LocType::WINTER->value . "' THEN '' ELSE loc_type END ASC,
                      loc_id ASC,
                      loc_pos ASC");
        foreach($rawRows as $raw) {
            $id = intval($raw['id']);
            $this->data[$id] = new Row(
                $id,
                PieceType::from($raw['piece_type']),
                LocType::from($raw['loc_type']),
                $raw['piece_subtype'],
                intval($raw['loc_id']),
                intval($raw['loc_pos']),
                intval($raw['player_id'])
            );
        }
    }


    public function addVals(
        int $id,
        PieceType $piece_type,
        LocType $loc_type,
        string $subtype = "",
        int $loc_id = 0,
        int $loc_pos = 0,
        int $pid = 0): void {
        $row = new Row($id, $piece_type, $loc_type, $subtype, $loc_id, $loc_pos, $pid);
        if (!isset($this->data[$id]) || $row != $this->data[$id]) {
            $this->changed[] = $id;
            $this->data[$id] = $row;
        }
    }

    public function saveChanges(): void {
        if (count($this->changed) === 0) {
            return;
        }
        $sql = "REPLACE INTO `pieces` (id, piece_type, piece_subtype, loc_type, loc_id, loc_pos, player_id)
                VALUES "
                . implode(",\n",
                          array_map(fn ($id) => $this->data[$id]->sqlValues(), $this->changed));

        $this->db->execute($sql);
        $this->changed = [];
    }

    public function addWorkerVals(LocType $loc, WorkerGroup $wg, int $loc_id = 0, int $pid = 0): void {
        foreach ($wg->allItems() as $pos => $w) {
            $this->addVals($w->id, PieceType::WORKER, $loc, $w->color->value, $loc_id, $pos, $pid);
        }
    }

    public function addSkillVals(LocType $loc, SkillSet $ss, int $loc_id = 0, int $pid = 0): void {
        foreach ($ss->allItems() as $pos => $w) {
            $this->addVals($w->id, PieceType::SKILL, $loc, $w->type->value, $loc_id, $pos, $pid);
        }
    }

    public function addActivationVals(ProductionActivations $productionActivations, int $tile_id): void {
        foreach ($productionActivations->activations() as $apos => $activation) {
            // FIXME: use workervals ?
            foreach ($activation->allItems() as $worker) {
                $this->addVals($worker->id, PieceType::WORKER, LocType::TILE, $worker->color->value, $tile_id, $apos);
            }
        }
    }

    /**
     * @param list<Resource> $resources
     */
    public function addResourceVals(array $resources, int $tile_id = 0, int $pid = 0): void {
        $loc_type = $tile_id ? LocType::TILE : LocType::STOCK;
        $loc_id = $tile_id ? $tile_id : 0;
        foreach ($resources as $r) {
            $this->addVals($r->id, PieceType::RESOURCE, $loc_type, $r->type->value, $loc_id, 0, $pid);
        }
    }
}

class DefaultPersistentStore implements PersistentStore {
    private Rows $rows;

    /** @param list<int> $playerIds */
    public function __construct(private Db $db, private array $playerIds) {
        $this->rows = new Rows($db);
    }

    private const ID_START_PLAYER = 42;
    private const ID_SEASON = 43;
    private const ID_PASSES = 44;
    private const ID_START_AWARDED = 45;

    #[Override]
    public function readAllData(): AllGameData {
        $result = new AllGameData($this->playerIds);

        /** @var array<int,array<int,list<Worker>>> tile x playerid x workers */
        $bids = [];

        /** @var array<int,array<int,list<Worker>>> tile x activation row x workers */
        $acts = [];

        /** @var array<int,TileType> */
        $tileTypes = [];

        /** @var array<int,list<VillageTile>> */
        $villageTiles = array_fill_keys($this->playerIds, []);

        /** @var array<int,array<int,list<Resource>>> pid * tileid -> resources */
        $tileResources = array_fill_keys($this->playerIds, []);

        $this->rows->readAll();

        // FIXME: this insistence on single-pass through is unwiedly and maybe silly.
        // Instead, break the incoming array in pieces by piece type and then loc_type
        //   and process the pieces in the "right" order. It's just an array (of arrays ...).
        // Now that we have the Rows class, this is more feasible.
        foreach ($this->rows->data as $row) {
            switch ($row->piece_type) {
                case PieceType::GLOBAL:
                    switch ($row->id) {
                        case self::ID_SEASON:
                            $result->season = $row->subtype == "" ? null : Season::from($row->subtype);
                            break;
                        case self::ID_PASSES:
                            $result->playerPassCount = intval($row->loc_id);
                            break;
                        case self::ID_START_AWARDED:
                            $result->startPlayerAwarded = boolval($row->loc_id);
                            break;
                        case self::ID_START_PLAYER:
                            $result->villages[$row->pid]->setHasStartPlayer(true);
                            break;
                        default:
                            throw new InvalidArgumentException("unknown global subtype {$row->subtype}");
                    }
                    break;
                case PieceType::TILE:
                    $type = TileType::from($row->subtype);
                    $tileTypes[$row->id] = $type;
                    switch ($row->loc_type) {
                        case LocType::BOX:
                            $result->discardedTiles[$row->id] = $type;
                            break;
                        case LocType::VILLAGE:
                            $villageTiles[$row->pid][] = new VillageTile($row->id, $type, $row->loc_id, Direction::from($row->loc_pos));
                            $acts[$row->id] = [[],[],[]];
                            break;
                        case LocType::MARKET:
                            $bids[$row->id] = array_fill_keys($this->playerIds, []);
                            $acts[$row->id] = [];
                            $result->market->addLot(new MarketLot($row->id, $type));
                            break;
                        case LocType::DOCK:
                            $result->dock->add(new DockTile($row->id, $type, $row->pid));
                            break;
                        case LocType::WON:
                            if ($row->loc_id == 0) {
                                $result->villages[$row->pid]->addWonTile(new StockTile($row->id, $type));
                            }
                            else {
                                $villageTiles[$row->pid][] = new VillageTile($row->id, $type, $row->loc_id, Direction::from($row->loc_pos), true);
                            }
                            break;
                        case LocType::STOCK:
                            $result->tilesStock->addTile(new StockTile($row->id, $type));
                            break;
                        case LocType::WINTER:
                            $result->villages[$row->pid]->addWinterTile(new StockTile($row->id, $type));
                            break;
                    }
                    break;
                case PieceType::WORKER:
                    $worker = new Worker($row->id, WorkerColor::from($row->subtype));
                    switch ($row->loc_type) {
                        case LocType::BAG:
                            $result->workerStock->putInBag($worker);
                            break;
                        case LocType::GREENS:
                            $result->workerStock->putGreen($worker);
                            break;
                        case LocType::BOAT:
                            $boat_id = $row->loc_id;
                            $boat = $result->dock->boatById($boat_id);
                            if ($boat === null) {
                                throw new InvalidArgumentException("couldn't find boat {$boat_id}");
                            }
                            $boat->addPassenger($worker);
                            break;
                        case LocType::TILE:
                            // activations
                            $acts[$row->loc_id][$row->loc_pos][] = $worker;
                            break;
                        case LocType::VILLAGE:
                            $result->villages[$row->pid]->addWorker($worker);
                            break;
                        case LocType::MARKET:
                            if (!$row->pid)  {
                                throw new InvalidArgumentException("bid worker not attached to player");
                            }
                            $bids[$row->loc_id][$row->pid][] = $worker;
                            break;
                        default:
                            throw new InvalidArgumentException("unknown loc_type {$row->loc_type->value} for worker piece");
                    }
                    break;
                case PieceType::SKILL:
                    $skill = new Skill($row->id, SkillType::from($row->subtype));
                    switch ($row->loc_type) {
                        case LocType::VILLAGE:
                            $result->villages[$row->pid]->addSkill($skill);
                            break;
                        case LocType::SKILLPILE:
                            $result->skillPile->add($skill);
                            break;
                        case LocType::BOAT:
                            $boat_id = $row->loc_id;
                            $boat = $result->dock->boatById($boat_id);
                            if ($boat === null) {
                                throw new InvalidArgumentException("couldn't find boat {$boat_id}");
                            }
                            $boat->addCargo($skill);
                            break;
                        // case 'scoring':
                        default:
                            throw new InvalidArgumentException("unknown loc_type {$row->loc_type->value} for skill piece");
                    }
                    break;
                case PieceType::RESOURCE:
                    $resource = new Resource($row->id, ResourceType::from($row->subtype));
                    switch ($row->loc_type) {
                        case LocType::STOCK:
                            $result->resourceStock->add($resource);
                            break;
                        case LocType::TILE:
                            $tileResources[$row->pid][$row->loc_id] ??= [];
                            $tileResources[$row->pid][$row->loc_id][] = $resource;
                            break;
                        // case 'scoring':
                        default:
                            throw new InvalidArgumentException("unknown loc_type {$row->loc_type->value} for resource");
                    }
                    break;
            }
        }

        foreach ($villageTiles as $pid => $tiles) {
            usort($tiles,
                  fn ($t1, $t2) => RowCol::distance($t1->rowcol, Village::$origin) - RowCol::distance($t2->rowcol, Village::$origin));
            foreach ($tiles as $tile) {
                $result->villages[$pid]->placeTile($tile);
            }
        }

        foreach ($tileResources as $pid => $trs) {
            foreach ($trs as $tile_id => $resources) {
                $vt = $result->villages[$pid]->tileById($tile_id);
                if ($vt === null) {
                    throw new InvalidArgumentException("tile {$tile_id} for resource not found");
                }
                foreach ($resources as $res) {
                    $vt->addResource($res);
                }
            }
        }

        foreach ($bids as $mid => $pbids) {
            // sort bids low to high
            $lot = $result->market->lotByTileId($mid);
            if ($lot === null) {
                throw new InvalidArgumentException("no market lot {$mid}");
            }
            uasort($pbids, fn ($pb1, $pb2) => count($pb1) - count($pb2));
            foreach ($pbids as $pid => $wrks)  {
                if (count($wrks) > 0) {
                    $lot->bid($pid, WorkerGroup::of(...$wrks));
                }
            }
        }
        foreach ($acts as $tid => $pacts) {
            $v = $result->market->lotByTileId($tid);
            if ($v === null) {
                foreach ($result->villages as $village) {
                    $v = $village->tileById($tid);
                    if ($v !== null) {
                        break;
                    }
                }
            }
            if ($v === null) {
                throw new InvalidArgumentException("couldn't find tile {$tid}");
            }
            foreach ($pacts as $a) {
                if (count($a) > 0) {
                    $v->productionActivations()->add(new WorkerGroup($a));
                }
            }
        }
        return $result;
    }

    #[Override]
    public function saveAllData(AllGameData $data): void {
        $this->rows->addWorkervals(LocType::GREENS, $data->workerStock->greens());
        $this->rows->addWorkervals(LocType::BAG, $data->workerStock->bag());
        $this->rows->addSkillVals(LocType::SKILLPILE, $data->skillPile);
        foreach ($data->market->lots() as $pos => $mt) {
            $this->rows->addVals($mt->tile_id, PieceType::TILE, LocType::MARKET, $mt->type->value, 0, $pos, 0);
            $this->rows->addActivationVals($mt->productionActivations(), $mt->tile_id);
            foreach ($mt->bids() as $pid => $bid) {
                foreach ($bid->allItems() as $bpos => $worker) {
                    $this->rows->addVals($worker->id, PieceType::WORKER, LocType::MARKET, $worker->color->value, $mt->tile_id, $bpos, $pid);
                }
            }
        }
        $this->rows->addResourceVals($data->resourceStock->allItems());
        foreach ($data->dock->boats() as $pos => $boat) {
            $this->rows->addVals($boat->id, PieceType::TILE, LocType::DOCK, $boat->type->value, 0, $pos, $boat->takenByPlayer());
            $this->rows->addWorkervals(LocType::BOAT, $boat->passengers(), $boat->id);
            $this->rows->addSkillVals(LocType::BOAT, $boat->cargo(), $boat->id);
        }
        foreach ($data->villages as $pid => $village) {
            foreach ($village->tiles() as $pos => $vt) {
                $locType = $vt->isPending() ? LocType::WON : LocType::VILLAGE;
                $this->rows->addVals($vt->tile_id, PieceType::TILE, $locType, $vt->type->value, $vt->rowcol, $vt->orientation()->value, $village->playerId);
                $this->rows->addActivationVals($vt->productionActivations(), $vt->tile_id);
                $this->rows->addResourceVals($vt->resources()->allItems(), $vt->tile_id, $pid);
            }
            $this->rows->addWorkervals(LocType::VILLAGE, $village->workers(), 0, $village->playerId);
            $this->rows->addSkillVals(LocType::VILLAGE, $village->skills(), 0, $village->playerId);
            if ($village->hasStartPlayer()) {
                $this->rows->addVals(self::ID_START_PLAYER, PieceType::GLOBAL, LocType::GAME, "", 0, 0, $village->playerId);
            }
            foreach ($village->wonTiles() as $pos => $tile) {
                $this->rows->addVals($tile->tile_id, PieceType::TILE, LocType::WON, $tile->type->value, 0, $pos, $village->playerId);
            }
            foreach ($village->winterTiles() as $pos => $tile) {
                $this->rows->addVals($tile->tile_id, PieceType::TILE, LocType::WINTER, $tile->type->value, 0, $pos, $village->playerId);
            }
        }
        foreach ($data->tilesStock->allTiles() as $pos => $tile) {
            $this->rows->addVals($tile->tile_id, PieceType::TILE, LocType::STOCK, $tile->type->value, 0, $pos, 0);
        }
        foreach ($data->discardedTiles as $id => $type) {
            $this->rows->addVals($id, PieceType::TILE, LocType::BOX, $type->value, 0, 0, 0);
        }

        $this->rows->addVals(self::ID_SEASON, PieceType::GLOBAL, LocType::GAME, $data->season ? $data->season->value : "", 0, 0, 0);
        $this->rows->addVals(self::ID_PASSES, PieceType::GLOBAL, LocType::GAME, "", $data->playerPassCount, 0, 0);
        $this->rows->addVals(self::ID_START_AWARDED, PieceType::GLOBAL, LocType::GAME, "", intval($data->startPlayerAwarded), 0, 0);

        $this->rows->saveChanges();
    }
}