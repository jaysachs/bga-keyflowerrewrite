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

interface PersistentStore {
    public function readAllData(): AllGameData;
    public function saveAllData(AllGameData $data): void;
    public function updateBidWorkerLocations(int $player_id, MarketLot $bidTile, WorkerGroup $newBid): void;
    public function updateActivation(
        int $player_id,
        int $tile_id,
        int $activationPos,
        WorkerGroup $group,
        ProductionResult $productionResult,
        ActivationPayment $payment,
        ?VillageTile $destTile): void;
    public function clearPasses(): void;
    public function incPasses(): void;
    public function numPasses(): int;

    /** @param list<int> $playerIds */
    public function setPlayersNeedingBoats(array $playerIds): void;
    /** @return list<int> $playerIds */
    public function getPlayersNeedingBoats(): array;

    public function setStartPlayerAwarded(bool $awarded): void;
    public function getStartPlayerAwarded(): bool;
}