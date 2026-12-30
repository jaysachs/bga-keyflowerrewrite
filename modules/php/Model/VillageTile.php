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
use Override;

class VillageTile {
    public function __construct(
        public readonly int $tile_id,
        public TileType $type,
        public readonly int $rowcol,
        Direction $orientation,
        private bool $pending = false)
    {
        $this->orientation = $orientation;
        $this->productionActivations = new ProductionActivations($type);
        $this->resources = new ResourceSet();
    }

    public function shortName(): string {
        return "{$this->tile_id}:{$this->type->value}@{$this->rowcol}/{$this->orientation->value}";
    }

    public function upgrade(): void {
        $newtype = $this->type->flip();
        if ($newtype === null) {
            throw new InvalidArgumentException("Cannot upgrade tile {$this->shortName()}");
        }
        $this->type = $newtype;
    }

    private Direction $orientation;
    private ResourceSet $resources;
    private ProductionActivations $productionActivations;

    public function resources(): ResourceSet { return $this->resources; }

    public function orientation(): Direction {
        return $this->orientation;
    }

    public function setOrientation(Direction $newOrientation): void {
        if (!$this->isPending()) {
            throw new InvalidArgumentException("Can't change orientation of non-pending tile");
        }
        $this->orientation = $newOrientation;
    }

    public function isPending(): bool { return $this->pending; }
    public function confirmPlaced(): void {
        if (!$this->isPending()) {
            throw new InvalidArgumentException("can only confirm placement on a pending tile {$this->tile_id}");
        }
        $this->pending = false;
    }

    public function addResource(Resource $res): void {
        $this->resources->add($res);
    }

    public function requiredColor(): WorkerColor {
        return $this->productionActivations->requiredColor();
    }

    public function productionActivations(): ProductionActivations { return $this->productionActivations; }

    /** @return array<string,mixed> */
    public function marshal(): array
    {
        return [
            'tile_id' => $this->tile_id,
            'tiletype' => $this->type->marshal(),
            'rowcol' => $this->rowcol,
            'orientation' => $this->orientation->marshal(),
            'resources' => $this->resources->marshal(),
            'activations' => $this->productionActivations()->marshal(),
            'pending' => $this->pending,
        ];
    }
}
