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

class TilesStock {

    /** @var array<int,StockTile>*/
    private array $tiles = [];

    /** @var array<int,TileType>*/
    private array $discards = [];

    public function __construct() {}

    public function addTile(StockTile $tile): void {
        if (isset($this->tiles[$tile->tile_id])) {
            throw new InvalidArgumentException("can't add duplicate tile");
        }
        if ($tile->type->season() === null) {
            throw new InvalidArgumentException("attempt to add non-season non-turn order tile to TilesStock {$tile->type->value}");
        }
        $this->tiles[$tile->tile_id] = $tile;
    }

    /** @return list<StockTile> */
    public function allTiles(): array {
        return array_values($this->tiles);
    }

    /** @return list<StockTile> */
    public function takeTilesFor(Season $season): array {
        $result = array_values(array_filter($this->tiles, fn ($t) => $t->type->season() === $season));
        $this->tiles = array_filter($this->tiles, fn ($t) => $t->type->season() !== $season);
        return $result;
    }

    public function discard(int $tile_id, TileType $type): void {
        $this->discards[$tile_id] = $type;
    }

    public function take(int $tile_id): ?StockTile {
        $result = $this->tiles[$tile_id] ?? null;
        unset($this->tiles[$tile_id]);
        return $result;
    }

    public function takeFromDiscards(TileType $type): ?StockTile {
        foreach ($this->discards as $tile_id => $tile_type) {
            if ($type === $tile_type) {
                unset($this->discards[$tile_id]);
                return new StockTile($tile_id, $type);
            }
        }
        return null;
    }

    /** @return array<int,TileType> */
    public function discards(): array {
        return $this->discards;
    }

    public static function forNewGame(int $numPlayers): TilesStock {
        $lastId = 1000;
        $stock = new TilesStock();

        $springTypes = TileType::initialSeasonTiles(Season::SPRING);
        shuffle($springTypes);
        $unused = array_splice($springTypes, $numPlayers + 4);

        foreach ($springTypes as $tt) {
            $stock->addTile(new StockTile($lastId++, $tt));
        }

        $summerTypes = TileType::initialSeasonTiles(Season::SUMMER);
        shuffle($summerTypes);
        array_push($unused, ...array_splice($summerTypes, $numPlayers + 4));
        foreach ($summerTypes as $tt) {
            if ($tt->isBoat()) {
                if (random_int(0, 1)) {
                    $tt = $tt->flip();
                    if ($tt === null) {
                        throw new InvalidArgumentException("summer boat should be flippable!");
                    }
                }
            }
            $stock->addTile(new StockTile($lastId++, $tt));
        }

        $fallTypes = TileType::initialSeasonTiles(Season::FALL);
        shuffle($fallTypes);
        array_push($unused, ... array_splice($fallTypes, $numPlayers + 4));
        foreach ($fallTypes as $tt) {
            $stock->addTile(new StockTile($lastId++, $tt));
        }

        $winterTypes = TileType::initialSeasonTiles(Season::WINTER);
        shuffle($winterTypes);
        $perPlayer = $numPlayers < 5 ? 3 : 2;
        array_push($unused, ... array_splice($winterTypes, $numPlayers * $perPlayer));
        foreach ($winterTypes as $tt) {
            $stock->addTile(new StockTile($lastId++, $tt));
        }

        foreach ($unused as $type) {
            $stock->discard($lastId++, $type);
        }
        return $stock;
    }
}