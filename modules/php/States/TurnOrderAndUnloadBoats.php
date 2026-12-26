<?php

/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * babylonia implementation : © Jay Sachs <vagabond@covariant.org>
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

namespace Bga\Games\keyflowerrewrite\States;

use Bga\GameFramework\StateType;
use Bga\Games\keyflowerrewrite\Game;
use Bga\Games\keyflowerrewrite\Model\TileType;

class TurnOrderAndUnloadBoats extends AbstractState
{
    function __construct(Game $game)
    {
        parent::__construct(
            game: $game,
            id: 25,
            type: StateType::GAME,
            description: clienttranslate('Turn order and boats'),
            updateGameProgression: false,
        );
    }

    function onEnteringState(int $active_player_id): mixed {
        $model = $this->createModel(0);
        while (($turnOrderTileData = $model->processNextTurnOrderTile()) !== null) {
            $winningPlayerId = $turnOrderTileData["winningPlayerId"];
            $lot = $turnOrderTileData["lot"];
            $this->notify->all('turnOrderTileWon', clienttranslate('${player_name} won ${tiletype}'), [
                'winning_player_id' => $winningPlayerId,
                'player_id' => $winningPlayerId,
                'tile_id' => $lot->tile_id,
                'tiletype' => $lot->type->marshal(),
                'winning_bid' => $turnOrderTileData["winningBid"]->marshal()
            ]);
            if ($turnOrderTileData["gotStartPlayer"]) {
                $this->notify->all('startPlayerMoved', clienttranslate('Start player passes to ${player_name}'),[
                    'player_id' => $winningPlayerId
                ]);
            }
            if ($turnOrderTileData["needsBoat"]) {
                $this->gamestate?->changeActivePlayer($winningPlayerId);
                return SelectBoat::class;
            }
        }
        if (($nextPlayerNeedingBoat = $model->nextPlayerNeedingBoat()) !== null) {
            $this->gamestate?->changeActivePlayer($nextPlayerNeedingBoat);
            return SelectBoat::class;
        }

        // Done selecting boats and awarding turn order tiles, follow rules End Of Season:5.a.iv:

        // First handle boats 1a/1b. If a player has boat1a or boat1b, they get extra stuff.
        $boat1aStuff = $model->unloadBoat1a();
        if ($boat1aStuff !== null) {
            $boat = $boat1aStuff["boat"];
            $this->notify->all('boatUnloaded', clienttranslate('${player_name} unloaded boat ${tiletype}'), [
                'player_id' => $boat1aStuff["player_id"],
                'boat_id' => $boat->tile_id,
                'tiletype' => $boat->type->marshal(),
                'passengers' => $boat1aStuff["workers"]->marshal(true),
                '_private' => [
                    $boat1aStuff["player_id"] => [
                        'passengers' => $boat1aStuff["workers"]->marshal(),
                    ]
                ]
            ]);
        }

        $boat1bStuff = $model->unloadBoat1b();
        if ($boat1bStuff !== null) {
            $boat = $boat1bStuff["boat"];
            $this->notify->all('boatUnloaded', clienttranslate('${player_name} unloaded boat ${tiletype}'), [
                'player_id' => $boat1bStuff["player_id"],
                'boat_id' => $boat->tile_id,
                'tiletype' => $boat->type->marshal(),
                'passengers' => $boat1bStuff["workers"]->marshal()
            ]);
        }

        // Finally, if no player was awarded start player, after all boats taken,
        //   move start player to next player in table order
        $startPlayerId = $model->moveStartPlayerIfNotAwarded();
        if ($startPlayerId !== null) {
            $this->notify->all('startPlayerMoved', clienttranslate('Start player passes to ${player_name}'),[
                'player_id' => $startPlayerId
            ]);
        }
        return ExpandVillages::class;
    }
}