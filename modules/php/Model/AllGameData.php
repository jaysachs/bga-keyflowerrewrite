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


class AllGameData {
    /** @param list<int> $playerIds */
    public function __construct(public readonly array $playerIds)
    {
        $this->workerStock = new WorkerStock();
        $this->skillPile = new SkillSet();
        $this->resourceStock = new ResourceSet();
        $this->tilesStock = new TilesStock();
        $this->villages = [];
        foreach ($this->playerIds as $pid) {
            $this->villages[$pid] = new Village($pid);
        }

        $this->market = new Market();
        $this->dock = new Dock();
        $this->season = null;
    }

    public ?Season $season;

    public WorkerStock $workerStock;

    public SkillSet $skillPile;

    public ResourceSet $resourceStock;

    public TilesStock $tilesStock;

    // TODO: would like too make readonly
    /** @var array<int,Village> */
    public array $villages;

    public Market $market;
    public Dock $dock;

    /** @var array<int,TileType>  id => type */
    public array $discardedTiles = [];

    public int $playerPassCount = 0;
    public bool $startPlayerAwarded = false;
}