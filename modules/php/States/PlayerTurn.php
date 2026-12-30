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

namespace Bga\Games\keyflowerrewrite\States;

use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\Types\JsonParam;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\keyflowerrewrite\Game;
use Bga\Games\keyflowerrewrite\Model\MarketLot;
use Bga\Games\keyflowerrewrite\Model\MovedBid;
use Bga\Games\keyflowerrewrite\Model\ResourceMove;
use Bga\Games\keyflowerrewrite\Model\ResourceType;
use Bga\Games\keyflowerrewrite\Model\SkillType;
use Bga\Games\keyflowerrewrite\Model\TileType;
use Bga\Games\keyflowerrewrite\Model\TileUpgrade;
use Bga\Games\keyflowerrewrite\Model\Village;
use Bga\Games\keyflowerrewrite\Model\VillageTile;
use Bga\Games\keyflowerrewrite\Model\WorkerColor;
use Bga\Games\keyflowerrewrite\Model\WorkerGroup;
use Deprecated;

class PlayerTurn extends AbstractState {
    public function __construct(Game $game)
    {
        parent::__construct(
            game: $game,
            id: 22,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} bids on a tile, uses one, or passes'),
            descriptionMyTurn: clienttranslate('${you}: bid on a tile, use one, or pass'),
            updateGameProgression: true);
    }

    public function onEnteringState(int $active_player_id): void {
        $this->game->giveExtraTime($active_player_id);
    }

    /**
     * @param VillageTile|MarketLot $tile
     * @param list<WorkerGroup> $moveableBids
     * @return array<string,mixed>
     */
    private function activateableInfo(Village $village, array $moveableBids, mixed $tile, bool $hasBoat4b): ?array {
        if (!$village->canActivate($tile, $moveableBids)) {
            return null;
        }
        $a = $tile->productionActivations();
        return [
            "must_match" => !$hasBoat4b,
            "tile_id" => $tile->tile_id,
            // FIXME: client should handle ANY/NONE
            "color" => $tile->requiredColor() === WorkerColor::ANY ? null : $tile->requiredColor()->marshal(),
            "min" => $a->minRequiredToActivate(),
            "max" => $a->maxAllowedToActivate(),
            // note that client handles ANY/NONE here fine.
            "skill_cost" => $tile->type->activationSkillCost()->marshal(),
            "worker_cost" => $tile->type->activationWorkerCost()->marshal(),
            "reward" => $tile->type->activationReward()->marshal($village->hasTileType(TileType::BOAT2B)),
        ];
    }

    /** @return mixed[] */
    public function getArgs(int $active_player_id): array {
        /*
           For bidding, we return info on each tile in the market, indicating
            (1) what color is required (or null if no color is fixed or the player has boat4a)
            (2) the minimum number of workers for a legal bid
            (3) whether the player's current bid on the tile is movable
            (4) TODO: also include the color/size of the player's current bid?
        */
        $model = $this->createModel($active_player_id);
        $village = $model->village();
        $hasBoat4a = $village->hasTileType(TileType::BOAT4A);
        $hasBoat4b = $village->hasTileType(TileType::BOAT4B);
        /** @var list<WorkerGroup> */
        $moveableBids = $model->market()->losingBidsFor($active_player_id);

        /** @var array<array<string,mixed>> */
        $activationInfo = [];
        foreach ($model->market()->lots() as $tile) {
            $ai = $this->activateableInfo($village, $moveableBids, $tile, $hasBoat4b);
            if ($ai) {
                $activationInfo[$tile->tile_id] = $ai;
            }
        }
        foreach ($model->villages() as $v) {
            foreach ($v->tiles() as $tile) {
                $ai = $this->activateableInfo($village, $moveableBids, $tile, $hasBoat4b);
                if ($ai) {
                    $activationInfo[$tile->tile_id] = $ai;
                }
            }
        }

        $lots = $model->market()->lots();
        $marshalLot =
            function (MarketLot $lot) use (&$active_player_id, $hasBoat4a): array {
                $bc = $lot->requiredColor();
                $bid = $lot->bidBy($active_player_id);
                return [
                    "must_match" => !$hasBoat4a  || $bc === WorkerColor::GREEN,
                    "tile_id" => $lot->tile_id,
                    // FIXME: client should handle ANY/NONE
                    "color" => $bc->isConcrete() ? $bc->marshal() : null,
                    "min" => $lot->highBid()->size()+1,
                    "moveable" => $lot->hasNonWinningBid($active_player_id),
                    // TODO: determine if this is needed
                    "current_bid" => $bid === null ? null : [
                        "color" => $bid->color()->marshal(),
                        "num" => $bid->size(),
                        "workers" => $bid->marshal(),
                    ]
                ];
            };
        $bidding_info = array_combine(
            array_map(fn ($t) => $t->tile_id, $lots),
            array_map($marshalLot, $lots)
        );

        $vtiles = array_values($village->tiles());
        $upgradeables = array_values(array_filter($vtiles, fn ($t) => $t->type->isUpgradable()));

        return [
            "bidding_info" => $bidding_info,
            "activation_info" => $activationInfo,
            "tile_adjacencies" =>
                array_combine(
                    array_map(fn ($t) => $t->tile_id, $vtiles),
                    array_map(
                        fn ($t) => array_map(fn ($nt) => $nt->tile_id, $village->reachableNeighborTiles($t->rowcol)),
                        $vtiles
                    )
                ),
            "upgradeable_tiles" =>
                array_combine(
                    array_map(fn ($t) => $t->tile_id, $upgradeables),
                    array_map(
                        fn ($t) => [
                            "resources" => array_map(fn ($rt) => $rt->marshal(), $t->type->upgradeResourceCost()),
                            "skill" => $t->type->upgradeSkillCost()->marshal(),
                        ],
                        $upgradeables
                    )
                )
        ];
    }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     * @param list<string> $from_stock worker colors played from the player's stock
     * @param list<array{resource:string,from_tile_id:int,to_tile_id:int}> $resource_moves
     * @param list<array{tile_id:int,payment:array{resources:list<string>,skill:string|null}}> $tile_upgrades
     */
    #[PossibleAction]
    public function actActivateUpgrade(
        int $active_player_id,
        int $tile_id,
        #[IntArrayParam()] ?array $moved_bid_ids,
        #[JsonParam()] array $from_stock,
        #[JsonParam()] ?array $resource_moves = null,
        #[JsonParam()] ?array $tile_upgrades = null
    ): mixed {

        $resourceMoves = array_map(ResourceMove::fromJsonArray(...), $resource_moves ?? []);
        $tileUpgrades = array_map(TileUpgrade::fromJsonArray(...), $tile_upgrades ?? []);

        $model = $this->createModel($active_player_id);
        $upgradeResult = $model->activateUpgrade(
            $tile_id,
            $moved_bid_ids ?? [],
            array_map(WorkerColor::from(...), $from_stock),
            $resourceMoves,
            $tileUpgrades
        );

        $this->notifyMovedBids($active_player_id, $upgradeResult->movedBids);
        $this->notify->all('tileActivated', clienttranslate('${player_name} activated tile ${tiletype}'), [
            'tile_id' => $tile_id,
            'tiletype' => $upgradeResult->activatedTile->type->marshal(),
            'player_id' => $active_player_id,
            'workers' => $upgradeResult->activatingWorkerGroup->marshal(),
            'from_stock' => $upgradeResult->fromStock->marshal(),
            // the tiles the moved bids (bidMoved, just before) leave, as in bidMade
            'moved_from' => array_map(fn ($mb) => $mb->sourceTile->tile_id, $upgradeResult->movedBids),
        ]);


        // TODO?: should this be a single notification?
        foreach ($upgradeResult->movedResources as $movedResource) {
            $this->notify->all('resourceMoved', clienttranslate('${player_name} moved resource ${resource} from ${from_tiletype} to ${to_tiletype}'), [
                'player_id' => $active_player_id,
                'resource' => $movedResource->resourceType->marshal(),
                'from_tile_id' => $movedResource->from_tile_id,
                'from_tiletype' => $model->village()->tileById($movedResource->from_tile_id)->type->marshal(),
                'to_tile_id' => $movedResource->to_tile_id,
                'to_tiletype' => $model->village()->tileById($movedResource->to_tile_id)->type->marshal(),
            ]);
        }
        $this->notify->all('resourcesMoved', '', [
                'player_id' => $active_player_id,
                'moves' => array_map(fn ($mr) => $mr->marshal(), $upgradeResult->movedResources),
            ]);
        foreach ($upgradeResult->upgradedTiles as $upgradedTile) {
            // TODO?: include payment in message?
            $this->notify->all('tileUpgraded', clienttranslate('${player_name} upgraded tile ${tiletype}'), [
                'player_id' => $active_player_id,
                'tiletype' => $upgradedTile->tile->type->unflip(),
                'resources' => array_map(fn ($r) => $r->marshal(), $upgradedTile->resourceTypes),
                'skill' => $upgradedTile->skill->marshal(),
            ]);
        }
        $this->notify->all('tilesUpgraded', '', [
            'player_id' => $active_player_id,
            'upgrades' => array_map(fn ($up) => [
                'tile_id' => $up->tile->tile_id,
                'payment' => [
                    'resources' => array_map(fn ($r) => $r->marshal(), $up->resourceTypes),
                    'skill' => $up->skill->marshal(),
                ]
            ], $upgradeResult->upgradedTiles),
        ]);
        return NextPlayer::class;
    }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     * @param list<string> $from_stock worker colors played from the player's stock
     */
    #[PossibleAction]
    public function actActivateProduce(
        int $active_player_id,
        int $tile_id,
        #[IntArrayParam()] ?array $moved_bid_ids,
        #[JsonParam()] array $from_stock,
        ?string $skill_pmt,
        ?string $worker_pmt,
        ?string $resource_type_reward,
    ): mixed {

        $model = $this->createModel($active_player_id);
        $requested_resource = $resource_type_reward ? ResourceType::from($resource_type_reward): null;
        $activationResult = $model->activateProduce(
            $tile_id,
            $moved_bid_ids ?? [],
            array_map(WorkerColor::from(...), $from_stock),
            $skill_pmt ? SkillType::from($skill_pmt) : SkillType::NONE,
            $worker_pmt ? WorkerColor::from($worker_pmt) : WorkerColor::NONE,
            $requested_resource,
        );

        $this->notifyMovedBids($active_player_id, $activationResult->movedBids);
        $this->notify->all('tileActivated', clienttranslate('${player_name} activated tile ${tiletype}'), [
            'tile_id' => $tile_id,
            'tiletype' => $activationResult->tile->type->marshal(),
            'player_id' => $active_player_id,
            'workers' => $activationResult->activatingWorkerGroup->marshal(),
            'from_stock' => $activationResult->fromStock->marshal(),
            // the tiles the moved bids (bidMoved, just before) leave, as in bidMade
            'moved_from' => array_map(fn ($mb) => $mb->sourceTile->tile_id, $activationResult->movedBids),
            'worker_pmt' => $activationResult->maskedWorkerPayment()->marshal(),
            'skill_pmt' => $activationResult->maskedSkillPayment()->marshal(),
            'produced' => [
                'workers' => $activationResult->maskedWorkersMarshaled(),
                // always public
                'resources' => $activationResult->resources->marshal(),
                'skills' => $activationResult->maskedSkillsMarshaled(),
                // where produced resources go (either activated tile or home tile)
                'dest_tile_id' => $activationResult->destTile?->tile_id
            ],
            '_private' => [
                // Active player gets full information
                $active_player_id => [
                    'worker_pmt' => $activationResult->worker_pmt->marshal(),
                    'skill_pmt' => $activationResult->skill_pmt->marshal(),
                    'produced' => [
                        'workers' => $activationResult->workers->marshal(),
                        'resources' => $activationResult->resources->marshal(),
                        'skills' => $activationResult->skills->marshal(),
                        'dest_tile_id' => $activationResult->destTile?->tile_id
                    ],
                ]
            ]
        ]);
        return NextPlayer::class;
    }

    /** @param list<MovedBid> $movedBids */
    private function notifyMovedBids(int $active_player_id, array $movedBids): void {
        foreach ($movedBids as $mb) {
            $this->game->notify->all('bidMoved', clienttranslate('${player_name} moved bid of ${num} ${color} from ${tiletype}'), [
                'num' => $mb->bid->size(),
                'color' => $mb->bid->color()->marshal(),
                'tile_id' => $mb->sourceTile->tile_id,
                'tiletype' => $mb->sourceTile->type->value,
                'player_id' => $active_player_id,
            ]);
        }
    }

    /**
     * @param list<int> $moved_bid_ids the tiles to move bids from
     */
    #[PossibleAction]
    public function actBid(int $active_player_id, int $market_tile_id, #[IntArrayParam()] ?array $moved_bid_ids, int $num_workers_from_stock, string $color): mixed {
        $model = $this->createModel($active_player_id);
        $workerColor = WorkerColor::from($color);
        $bidResult = $model->bid($market_tile_id, $moved_bid_ids ?? [], $num_workers_from_stock, $workerColor);
        $fullBid = $bidResult->resultingBid;

        $this->notifyMovedBids($active_player_id, $bidResult->movedBids);
        $this->game->notify->all('bidMade', clienttranslate('${player_name} bid ${num} ${color} on ${tiletype}'), [
            'player_id' => $active_player_id,
            'marketlot_id' => $market_tile_id,
            'num' => $fullBid->size(),
            'color' => $fullBid->color()->marshal(),
            'tiletype' => $model->market()->marketLotById($market_tile_id)->type->value,
            // the tiles the moved bids (bidMoved, just before) leave, so the client can show the whole bid in one step
            'moved_from' => array_map(fn ($mb) => $mb->sourceTile->tile_id, $bidResult->movedBids),
            'full_bid' => $fullBid->marshal(),
            'bid_from_stock' => $bidResult->newlyBid->marshal(),
        ]);
        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actPass(int $active_player_id): mixed {
        $this->createModel($active_player_id)->passTurn();
        $this->notify->all('playerPassed', clienttranslate('${player_name} passed their turn'), [
            'player_id' => $active_player_id
        ]);
        return NextPlayer::class;
    }

    public function zombie(int $player_id): mixed {
        return $this->actPass($player_id);
    }

}