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

// TODO: Rename to Boat? need to distinguish from summer boats though. Boats & SummerBoats ?
class DockTile implements Marshalable {

    public function __construct(public readonly int $id, public TileType $type, private int $takenBy = 0, private WorkerGroup $passengers = new WorkerGroup(), private SkillSet $cargo = new SkillSet()) {
        if (!$this->type->isStandardBoat()) {
            throw new InvalidArgumentException("only standard boats permitted at docks {$this->type->value}");
        }
    }

    public function passengers(): WorkerGroup {
        return $this->passengers;
    }

    public function cargo(): SkillSet {
        return $this->cargo;
    }

    public function addPassenger(Worker $worker): void {
        $this->passengers->add($worker);
    }

    public function addCargo(Skill $skill): void {
        $this->cargo->add($skill);
    }

    public function takeAllPassengers(): WorkerGroup {
        $result = $this->passengers();
        $this->passengers = new WorkerGroup();
        return $result;
    }

    public function takeAllCargo(): SkillSet {
        return $this->cargo->takeN(100);
    }

    public function replenish(WorkerStock $workerStock, SkillSet $skillPile): void {
        if (!$this->passengers->isEmpty() || !$this->cargo->isEmpty()) {
            throw new InvalidArgumentException("boat {$this->type->value} not empty");
        }
        $this->takenBy = 0;
        $this->passengers = $workerStock->takeFromBag($this->type->passengerCapacity());
        $this->cargo->addSet($skillPile->takeN($this->type->cargoCapacity()));
    }

    public function flip(): void {
        $next = $this->type->flip();
        if ($next === null) {
            throw new InvalidArgumentException("can't flip {$this->type->value}");
        }
        $this->type = $next;
    }

    public function setTakenByPlayer(int $playerId): void {
        $this->takenBy = $playerId;
    }

    public function takenByPlayer(): int {
        return $this->takenBy;
    }

    /** @return array<string,mixed> */
    public function marshal(): array {
        return [
            'id' => $this->id,
            'boattype' => $this->type->marshal(),
            'taken_by' => $this->takenBy,
            'passengers' => $this->passengers()->marshal(),
            'cargo' => $this->cargo()->marshal()
        ];
    }
}
