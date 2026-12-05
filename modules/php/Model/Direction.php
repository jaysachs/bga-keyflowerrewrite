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

enum Direction: int {
    // case UNKNOWN = 0;

    case NORTH = 1;
    case NORTHEAST = 2;
    case SOUTHEAST = 3;
    case SOUTH = 4;
    case SOUTHWEST = 5;
    case NORTHWEST = 6;

    /** Rotates so initial NORTH points to $orientation  ("clockwise") */
    public function orientedTo(Direction $orientation): Direction {
        return Direction::from(1 + ($this->value + $orientation->value - 2) % 6);
    }

    /** Rotates so $orientation points to initial NORTH ("counterclockwise")  */
    public function deorientedTo(Direction $orientation): Direction {
        $v = $this->value - $orientation->value;
        if ($v < 0) {
            $v += 6;
        }
        return Direction::from(1 + $v);
    }

    public function opposite(): Direction {
        return $this->orientedTo(self::SOUTH);
    }

    public function marshal(): int {
        return $this->value;
    }
}