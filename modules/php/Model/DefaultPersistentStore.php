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

class Rows {
    /** @param array<string,array{id:string,piece_type:string,piece_subtype:string|null,loc_type:string,loc_id:string|null,loc_pos:string|null,player_id:string|null}> $data */
    public function __construct(public array &$data = []) {
    }

    public function addVals(
        int $id,
        PieceType $piece_type,
        LocType $loc_type,
        ?string $subtype = null,
        ?int $loc_id = null,
        ?int $loc_pos = null,
        ?int $pid = null): void {
        $idval = strval($id);
        /** @phpstan-ignore assign.propertyType */
        $this->data[$idval] = [
            "id" => $idval,
            "piece_type" => $piece_type->value,
            "piece_subtype" => $subtype,
            "loc_type" => $loc_type->value,
            "loc_id" => $loc_id === null ? null : strval($loc_id),
            "loc_pos" => $loc_pos === null ? null : strval($loc_pos),
            "player_id" => $pid === null ? null : strval($pid)
        ];
    }

    /** @return list<array{id:string,piece_type:string,piece_subtype:string|null,loc_type:string,loc_id:string|null,loc_pos:string|null,player_id:string|null}> $data */
    public function update(Rows $other): array {
        $changed = [];
        foreach ($other->data as $id => $rowData) {
            if (($this->data[$id] ?? []) != $rowData) {
                $changed[] = $rowData;
                $this->data[$id] = $rowData;
            }
        }
        return $changed;
    }

    public function addWorkerVals(LocType $loc, WorkerGroup $wg, ?int $loc_id = null, ?int $pid = null): void {
        foreach ($wg->allItems() as $pos => $w) {
            $this->addVals($w->id, PieceType::WORKER, $loc, $w->color->value, $loc_id, $pos, $pid);
        }
    }

    public function addSkillVals(LocType $loc, SkillSet $ss, ?int $loc_id = null, ?int $pid = null): void {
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
    public function addResourceVals(array $resources, ?int $tile_id = null, ?int $pid = null): void {
        $loc_type = $tile_id ? LocType::TILE : LocType::STOCK;
        $loc_id = $tile_id ? $tile_id : null;
        foreach ($resources as $r) {
            $this->addVals($r->id, PieceType::RESOURCE, $loc_type, $r->type->value, $loc_id, null, $pid);
        }
    }
}

class DefaultPersistentStore implements PersistentStore {
    private Rows $rows;

    /** @param list<int> $playerIds */
    public function __construct(private Db $db, private array $playerIds) {
        $this->rows = new Rows();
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

        $dbRows = $this->db->getCollectionFromDB(
            "SELECT id, piece_type, piece_subtype, loc_type, loc_id, loc_pos, player_id
             FROM pieces
             ORDER BY CASE WHEN piece_type = '" . PieceType::TILE->value . "' THEN '' ELSE piece_type END ASC,
                      CASE WHEN loc_type = '" . LocType::WINTER->value . "' THEN '' ELSE loc_type END ASC,
                      loc_id ASC,
                      loc_pos ASC");
        /** @phpstan-ignore argument.type */
        $this->rows = new Rows($dbRows);
        // FIXME: this insistence on single-pass through is unwiedly and maybe silly.
        // Instead, break the incoming array in pieces by piece type and then loc_type
        //   and process the pieces in the "right" order. It's just an array (of arrays ...).
        // Now that we have the Rows class, this is more feasible.
        foreach ($this->rows->data as $row) {
            $loc_type = LocType::from($row['loc_type']);
            $piece_type = PieceType::from($row['piece_type']);
            $subtype = $row['piece_subtype'];
            $id = intval($row['id']);
            $pid = intval($row['player_id']);
            $loc_id = intval($row['loc_id']);
            $loc_pos = intval($row['loc_pos']);

            switch ($piece_type) {
                case PieceType::GLOBAL:
                    switch ($id) {
                        case self::ID_SEASON:
                            $result->season = $subtype == null ? null : Season::from($subtype);
                            break;
                        case self::ID_PASSES:
                            $result->playerPassCount = $loc_id;
                            break;
                        case self::ID_START_AWARDED:
                            $result->startPlayerAwarded = boolval($loc_id);
                            break;
                        case self::ID_START_PLAYER:
                            $result->villages[$pid]->setHasStartPlayer(true);
                            break;
                        default:
                            throw new InvalidArgumentException("unknown global subtype {$subtype}");
                    }
                    break;
                case PieceType::TILE:
                    $type = TileType::from($subtype ?? "");
                    $tileTypes[$id] = $type;
                    switch ($loc_type) {
                        case LocType::BOX:
                            $result->discardedTiles[$id] = $type;
                            break;
                        case LocType::VILLAGE:
                            $villageTiles[$pid][] = new VillageTile($id, $type, $loc_id, Direction::from($loc_pos));
                            $acts[$id] = [[],[],[]];
                            break;
                        case LocType::MARKET:
                            $bids[$id] = array_fill_keys($this->playerIds, []);
                            $acts[$id] = [];
                            $result->market->addLot(new MarketLot($id, $type));
                            break;
                        case LocType::DOCK:
                            $result->dock->add(new DockTile($id, $type, $pid));
                            break;
                        case LocType::WON:
                            if ($loc_id == 0) {
                                $result->villages[$pid]->addWonTile(new StockTile($id, $type));
                            }
                            else {
                                $villageTiles[$pid][] = new VillageTile($id, $type, $loc_id, Direction::from($loc_pos), true);
                            }
                            break;
                        case LocType::STOCK:
                            $result->tilesStock->addTile(new StockTile($id, $type));
                            break;
                        case LocType::WINTER:
                            $result->villages[$pid]->addWinterTile(new StockTile($id, $type));
                            break;
                    }
                    break;
                case PieceType::WORKER:
                    $worker = new Worker($id, WorkerColor::from($subtype ?? ""));
                    switch ($loc_type) {
                        case LocType::BAG:
                            $result->workerStock->putInBag($worker);
                            break;
                        case LocType::GREENS:
                            $result->workerStock->putGreen($worker);
                            break;
                        case LocType::BOAT:
                            $boat_id = $loc_id;
                            $boat = $result->dock->boatById($boat_id);
                            if ($boat === null) {
                                throw new InvalidArgumentException("couldn't find boat {$boat_id}");
                            }
                            $boat->addPassenger($worker);
                            break;
                        case LocType::TILE:
                            // activations
                            $acts[$loc_id][$loc_pos][] = $worker;
                            break;
                        case LocType::VILLAGE:
                            $result->villages[$pid]->addWorker($worker);
                            break;
                        case LocType::MARKET:
                            if (!$pid)  {
                                throw new InvalidArgumentException("bid worker not attached to player");
                            }
                            $bids[$loc_id][$pid][] = $worker;
                            break;
                        default:
                            throw new InvalidArgumentException("unknown loc_type {$loc_type->value} for worker piece");
                    }
                    break;
                case PieceType::SKILL:
                    $skill = new Skill($id, SkillType::from($subtype ?? ""));
                    switch ($loc_type) {
                        case LocType::VILLAGE:
                            $result->villages[$pid]->addSkill($skill);
                            break;
                        case LocType::SKILLPILE:
                            $result->skillPile->add($skill);
                            break;
                        case LocType::BOAT:
                            $boat_id = $loc_id;
                            $boat = $result->dock->boatById($boat_id);
                            if ($boat === null) {
                                throw new InvalidArgumentException("couldn't find boat {$boat_id}");
                            }
                            $boat->addCargo($skill);
                            break;
                        // case 'scoring':
                        default:
                            throw new InvalidArgumentException("unknown loc_type {$loc_type->value} for skill piece");
                    }
                    break;
                case PieceType::RESOURCE:
                    $resource = new Resource($id, ResourceType::from($subtype ?? ""));
                    switch ($loc_type) {
                        case LocType::STOCK:
                            $result->resourceStock->add($resource);
                            break;
                        case LocType::TILE:
                            $tileResources[$pid][$loc_id] ??= [];
                            $tileResources[$pid][$loc_id][] = $resource;
                            break;
                        // case 'scoring':
                        default:
                            throw new InvalidArgumentException("unknown loc_type {$loc_type->value} for resource");
                    }
                    break;
                default:
                    // FIXME: this should not be needed!
                    /** @phpstan-ignore encapsedStringPart.nonString */
                    throw new InvalidArgumentException("Unexpected piece type {$piece_type->value} for piece");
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

    private function stringVal(?string $s): string {
        return $s === null ? "NULL" : "'{$s}'";
    }

    private function intVal(?string $i): string {
        return $i === null ? "NULL" : "{$i}";
    }

    #[Override]
    public function saveAllData(AllGameData $data): void {
        $rows = new Rows();

        $rows->addWorkervals(LocType::GREENS, $data->workerStock->greens());
        $rows->addWorkervals(LocType::BAG, $data->workerStock->bag());
        $rows->addSkillVals(LocType::SKILLPILE, $data->skillPile);
        foreach ($data->market->lots() as $pos => $mt) {
            $rows->addVals($mt->tile_id, PieceType::TILE, LocType::MARKET, $mt->type->value, null, $pos, null);
            $rows->addActivationVals($mt->productionActivations(), $mt->tile_id);
            foreach ($mt->bids() as $pid => $bid) {
                foreach ($bid->allItems() as $bpos => $worker) {
                    $rows->addVals($worker->id, PieceType::WORKER, LocType::MARKET, $worker->color->value, $mt->tile_id, $bpos, $pid);
                }
            }
        }
        $rows->addResourceVals($data->resourceStock->allItems());
        foreach ($data->dock->boats() as $pos => $boat) {
            $rows->addVals($boat->id, PieceType::TILE, LocType::DOCK, $boat->type->value, null, $pos, $boat->takenByPlayer());
            $rows->addWorkervals(LocType::BOAT, $boat->passengers(), $boat->id);
            $rows->addSkillVals(LocType::BOAT, $boat->cargo(), $boat->id);
        }
        foreach ($data->villages as $pid => $village) {
            foreach ($village->tiles() as $pos => $vt) {
                $locType = $vt->isPending() ? LocType::WON : LocType::VILLAGE;
                $rows->addVals($vt->tile_id, PieceType::TILE, $locType, $vt->type->value, $vt->rowcol, $vt->orientation()->value, $village->playerId);
                $rows->addActivationVals($vt->productionActivations(), $vt->tile_id);
                $rows->addResourceVals($vt->resources()->allItems(), $vt->tile_id, $pid);
            }
            $rows->addWorkervals(LocType::VILLAGE, $village->workers(), null, $village->playerId);
            $rows->addSkillVals(LocType::VILLAGE, $village->skills(), null, $village->playerId);
            if ($village->hasStartPlayer()) {
                $rows->addVals(self::ID_START_PLAYER, PieceType::GLOBAL, LocType::GAME, null, null, null, $village->playerId);
            }
            foreach ($village->wonTiles() as $pos => $tile) {
                $rows->addVals($tile->tile_id, PieceType::TILE, LocType::WON, $tile->type->value, null, $pos, $village->playerId);
            }
            foreach ($village->winterTiles() as $pos => $tile) {
                $rows->addVals($tile->tile_id, PieceType::TILE, LocType::WINTER, $tile->type->value, null, $pos, $village->playerId);
            }
        }
        foreach ($data->tilesStock->allTiles() as $pos => $tile) {
            $rows->addVals($tile->tile_id, PieceType::TILE, LocType::STOCK, $tile->type->value, null, $pos, null);
        }
        foreach ($data->discardedTiles as $id => $type) {
            $rows->addVals($id, PieceType::TILE, LocType::BOX, $type->value, null, null, null);
        }

        $rows->addVals(self::ID_SEASON, PieceType::GLOBAL, LocType::GAME, $data->season?->value, null, null, null);
        $rows->addVals(self::ID_PASSES, PieceType::GLOBAL, LocType::GAME, null, $data->playerPassCount, null, null);
        $rows->addVals(self::ID_START_AWARDED, PieceType::GLOBAL, LocType::GAME, null, intval($data->startPlayerAwarded), null, null);

        $toUpdate = $this->rows->update($rows);
        if (count($toUpdate) === 0) {
            return;
        }
        $sql = "REPLACE INTO `pieces` (id, piece_type, piece_subtype, loc_type, loc_id, loc_pos, player_id)
                VALUES " . implode(",\n", array_map(
                    fn (array $vals) =>
                        '('  . implode(',',
                            [
                                $vals["id"],
                                $this->stringVal($vals["piece_type"]),
                                $this->stringVal($vals["piece_subtype"]),
                                $this->stringVal($vals["loc_type"]),
                                $this->intVal($vals["loc_id"]),
                                $this->intVal($vals["loc_pos"]),
                                $this->intVal($vals["player_id"])
                            ])
                        . ')',
                $toUpdate));
        $this->db->execute($sql);
    }
}