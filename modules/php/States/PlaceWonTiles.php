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

use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\keyflowerrewrite\Game;
use Bga\Games\keyflowerrewrite\Model\Direction;
use Bga\Games\keyflowerrewrite\Model\Model;
use Bga\Games\keyflowerrewrite\Model\Season;
use Bga\Games\keyflowerrewrite\Model\StockTile;
use Bga\Games\keyflowerrewrite\Model\VillageTile;

class PlaceWonTiles extends AbstractState
{
    function __construct(Game $game)
    {
        parent::__construct(
            game: $game,
            id: 30,
            type: StateType::PRIVATE,
            description: clienttranslate('Players are placing their won tiles'),
            descriptionMyTurn: clienttranslate('${you}: place your won tiles in your village'),
            updateGameProgression: false,
        );
    }

    /** @return array<mixed> */
    function getArgs(int $current_player_id): array {
        $model = $this->createModel($current_player_id);
        return $this->argsPlus($model);
    }

    /**
     * @param array<mixed> $other
     * @return array<mixed>
     */
    private function argsPlus(Model $model, array $other = []): array {
        $village = $model->village();
        $result = [
            "tiles" => array_merge(
                array_map(
                    function (VillageTile $vt) use (&$village): array {
                        $pss = $village->placeableSpacesFor($vt->type);
                        return [
                            "tile_id" => $vt->tile_id,
                            "tiletype" => $vt->type->marshal(),
                            "rowcol" => $vt->rowcol,
                            "orientation" => $vt->orientation()->marshal(),
                            "placements" => array_map(
                                fn ($ps, $rc) => [
                                    "rowcol" => $rc,
                                    "orientations" => array_map(fn ($d) => $d->marshal(), $ps)
                                ],
                                $pss,
                                array_keys($pss)
                            ),
                            // for each pending tile, what tiles also need to be removed if it is removed
                            "dependencies" => array_map(fn ($d) => $d->tile_id, $village->pendingTilesConnectedOnlyBy($vt->tile_id)),
                            // for each pending tile, what orientations it could be rotated to
                            "orientations" => array_map(fn ($o) => $o->marshal(), $village->placeableOrientations($vt->rowcol, $vt->type))
                        ];
                    },
                    $village->pendingTiles()
                ),
                array_map(
                    function (StockTile $wt) use (&$village): array {
                        $pss = $village->placeableSpacesFor($wt->type);
                        return [
                            "tile_id" => $wt->tile_id,
                            "tiletype" => $wt->type->marshal(),
                            "rowcol" => null,
                            "orientation" => null,
                            "dependencies" => null,
                            "orientations" => null,
                            "placements" => array_map(
                                fn ($ps, $rc) => [
                                    "rowcol" => $rc,
                                    "orientations" => array_map(fn ($d) => $d->marshal(), $ps)
                                ],
                                $pss,
                                array_keys($pss)
                            )
                        ];
                    },
                    $village->wonTiles()
                )
            ),
            // whose placements these are: the player asking, or in a notification, the player who acted
            "player_id" => $village->playerId,
            "pending" => array_map(
                function (VillageTile $vt) use (&$village): array {
                    $pss = $village->placeableSpacesFor($vt->type);
                    return [
                        "tile_id" => $vt->tile_id,
                        "tiletype" => $vt->type->marshal(),
                        "rowcol" => $vt->rowcol,
                        "orientation" => $vt->orientation()->marshal(),
                        "placements" => array_map(
                            fn ($ps, $rc) => [
                                "rowcol" => $rc,
                                "orientations" => array_map(fn ($d) => $d->marshal(), $ps)
                            ],
                            $pss,
                            array_keys($pss)
                        ),
                        // for each pending tile, what tiles also need to be removed if it is removed
                        "dependencies" => array_map(fn ($d) => $d->tile_id, $village->pendingTilesConnectedOnlyBy($vt->tile_id)),
                        // for each pending tile, what orientations it could be rotated to
                        "orientations" => array_map(fn ($o) => $o->marshal(), $village->placeableOrientations($vt->rowcol, $vt->type))
                    ];
                },
                $village->pendingTiles()),
            "unplaced" => array_map(
                function (StockTile $wt) use (&$village): array {
                    $pss = $village->placeableSpacesFor($wt->type);
                    return [
                        "tile_id" => $wt->tile_id,
                        "tiletype" => $wt->type->marshal(),
                        "placements" => array_map(
                            fn ($ps, $rc) => [
                                "rowcol" => $rc,
                                "orientations" => array_map(fn ($d) => $d->marshal(), $ps)
                            ],
                            $pss,
                            array_keys($pss)
                        )
                    ];
                },
                $village->wonTiles()
            )
        ];
        return array_replace($result, $other);
    }

    #[PossibleAction]
    public function actPlaceTile(int $current_player_id, int $tile_id, int $rowcol, int $orientation): void {
        $model = $this->createModel($current_player_id);
        $placement = $model->placePendingTile($tile_id, $rowcol, Direction::from($orientation));
        $this->notify->all('tilePlaced', clienttranslate('${player_name} placed ${tiletype}'),
            $this->argsPlus($model, [
                'tile_id' => $placement->tile_id,
                'tiletype' => $placement->type->marshal(),
                'rowcol' => $placement->rowcol,
                'orientation' => $placement->orientation()->marshal(),
            ])
        );
    }

    #[PossibleAction]
    public function actRotateTile(int $current_player_id, int $tile_id, int $orientation): void {
        $model = $this->createModel($current_player_id);
        $placement = $model->rotatePendingTile($tile_id, Direction::from($orientation));
        $this->notify->all('tileRotate', clienttranslate('${player_name} rotated ${tiletype}'),
            $this->argsPlus($model, [
                'tile_id' => $placement->tile_id,
                'tiletype' => $placement->type->marshal(),
                'rowcol' => $placement->rowcol,
                'orientation' => $placement->orientation()->marshal(),
            ])
        );
    }

    #[PossibleAction]
    public function actUnplaceTile(int $current_player_id, int $tile_id): void {
        $model = $this->createModel($current_player_id);
        $removed = $model->unplacePendingTile($tile_id);
        $tile = $removed["tile"];
        $others = $removed["others"];
        $this->notify->all('tileReturned', clienttranslate('${player_name} took back ${tiletype}'),
            $this->argsPlus($model, [
                'tile_id' => $tile->tile_id,
                'tiletype' => $tile->type->marshal(),
                'others' => array_map(fn ($t) => $t->marshal(), $others)
            ])
        );
    }

    #[PossibleAction]
    public function actConfirm(int $current_player_id): void {
        $model = $this->createModel($current_player_id);
        $confirmedTiles = $model->confirmPlacements();
        $this->notify->all('placementsConfirmed', clienttranslate('${player_name} confirmed their tile placements'),
            $this->argsPlus($model, [
                'tile_ids' => array_map(fn ($t) => $t->tile_id, $confirmedTiles),
            ])
        );

        $nextState = $model->season() == Season::WINTER ? ScoringAllocation::class : SeasonSetup::class;
        $this->gamestate?->setPlayerNonMultiactive($current_player_id, $nextState);
    }

    public function zombie(int $player_id): mixed {
        // FIXME: needs to place all tiles
        $this->actConfirm($player_id);
        return null;
    }
}
