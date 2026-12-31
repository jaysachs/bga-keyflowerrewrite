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

class MovedResource {
    public function __construct(
        public readonly ResourceType $resourceType,
        public readonly int $from_tile_id,
        public readonly TileType $from_tile_type,
        public readonly int $to_tile_id,
        public readonly TileType $to_tile_type,
    ) { }

    /** @return array<string,mixed> */
    public function marshal(): array {
        return [
            'from_tile_id' => $this->from_tile_id,
            'to_tile_id' => $this->to_tile_id,
            'resource' => $this->resourceType->marshal()
        ];
    }
}