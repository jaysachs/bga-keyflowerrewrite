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

enum TileType: string implements Translatable
{
    case HOME1 = "home1";
    case HOME2 = "home2";
    case HOME3 = "home3";
    case HOME4 = "home4";
    case HOME5 = "home5";
    case HOME6 = "home6";

    case HOME1_U = "home1_u";
    case HOME2_U = "home2_u";
    case HOME3_U = "home3_u";
    case HOME4_U = "home4_u";
    case HOME5_U = "home5_u";
    case HOME6_U = "home6_u";

        // spring
    case ALEHOUSE = "alehouse";
    case APPRENTICEHALL = "apprenticehall";
    case GOLDMINE = "goldmine";
    case KEYMINE = "keymine";
    case KEYSTONEQUARRY = "keystonequarry";
    case KEYWOOD = "keywood";
    case MINER = "miner";
    case PEDDLAR = "peddlar";
    case QUARRYMAN = "quarryman";
    case STABLE = "stable";
    case WOODCUTTER = "woodcutter";
    case WORKSHOP = "workshop";

    case ALEHOUSE_U = "alehouse_u";
    case APPRENTICEHALL_U = "apprenticehall_u";
    case GOLDMINE_U = "goldmine_u";
    case KEYMINE_U = "keymine_u";
    case KEYSTONEQUARRY_U = "keystonequarry_u";
    case KEYWOOD_U = "keywood_u";
    case MINER_U = "miner_u";
    case PEDDLAR_U = "peddlar_u";
    case QUARRYMAN_U = "quarryman_u";
    case STABLE_U = "stable_u";
    case WOODCUTTER_U = "woodcutter_u";
    case WORKSHOP_U = "workshop_u";

        // summer
    case BREWER = "brewer";
    case CARPENTER = "carpenter";
    case FARRIER = "farrier";
    case HIRINGFAIR = "hiringfair";
    case MASON = "mason";
    case SMELTER = "smelter";
    case STORE = "store";
    case TAVERN = "tavern";

    case BREWER_U = "brewer_u";
    case CARPENTER_U = "carpenter_u";
    case FARRIER_U = "farrier_u";
    case HIRINGFAIR_U = "hiringfair_u";
    case MASON_U = "mason_u";
    case SMELTER_U = "smelter_u";
    case STORE_U = "store_u";
    case TAVERN_U = "tavern_u";

        // fall tiles
    case BARN = "barn";
    case BLACKSMITH = "blacksmith";
    case FAIR = "fair";
    case FORGE = "forge";
    case GOLDSMITH = "goldsmith";
    case INN = "inn";
    case SAWMILL = "sawmill";
    case SCULPTOR = "sculptor";
    case STONEYARD = "stoneyard";
    case TIMBERYARD = "timberyard";
    case WAINWRIGHT = "wainwright";
    case WELL = "well";

    case BARN_U = "barn_u";
    case BLACKSMITH_U = "blacksmith_u";
    case FAIR_U = "fair_u";
    case FORGE_U = "forge_u";
    case GOLDSMITH_U = "goldsmith_u";
    case INN_U = "inn_u";
    case SAWMILL_U = "sawmill_u";
    case SCULPTOR_U = "sculptor_u";
    case STONEYARD_U = "stoneyard_u";
    case TIMBERYARD_U = "timberyard_u";
    case WAINWRIGHT_U = "wainwright_u";
    case WELL_U = "well_u";

        // winter
    case APOTHECARY = "apothecary";
    case CRAFTSMANSGUILD = "craftsmansguild";
    case JEWELLER = "jeweller";
    case KEYGUILD = "keyguild";
    case KEYMARKET = "keymarket";
    case KEYTHEDRAL = "keythedral";
    case MERCERSGUILD = "mercersguild";
    case SCHOLAR = "scholar";
    case SCRIBES = "scribes";
    case VILLAGEHALL = "villagehall";
    case WATERMILL = "watermill";
    case WINDMILL = "windmill";

        // boats
    case BOAT1A = "boat1a";
    case BOAT1B = "boat1b";
    case BOAT2A = "boat2a";
    case BOAT2B = "boat2b";
    case BOAT3A = "boat3a";
    case BOAT3B = "boat3b";
    case BOAT4A = "boat4a";
    case BOAT4B = "boat4b";
    case KEYFLOWER = "keyflower";
    case SEABASTION = "seabastion";
    case SEABREESE = "seabreese";
    case FLIPPER = "flipper";
    case IANVINCIBLE = "ianvincible";
    case WHITEWIND = "whitewind";

    case KEYFLOWER_U = "keyflower_u";
    case SEABASTION_U = "seabastion_u";
    case SEABREESE_U = "seabreese_u";
    case FLIPPER_U = "flipper_u";
    case IANVINCIBLE_U = "ianvincible_u";
    case WHITEWIND_U = "whitewind_u";

    case TURN_ORDER_2 = "turnorder2";
    case TURN_ORDER_3 = "turnorder3";
    case TURN_ORDER_36 = "turnorder36";
    case TURN_ORDER_4 = "turnorder4";
    case TURN_ORDER_46 = "turnorder46";
    case TURN_ORDER_56A = "turnorder56a";
    case TURN_ORDER_56B = "turnorder56b";

    public function flip(): ?TileType
    {
        return match ($this) {
            TileType::PEDDLAR => TileType::PEDDLAR_U,
            TileType::BREWER => TileType::BREWER_U,
            TileType::CARPENTER => TileType::CARPENTER_U,
            TileType::HIRINGFAIR => TileType::HIRINGFAIR_U,
            TileType::MASON => TileType::MASON_U,
            TileType::SMELTER => TileType::SMELTER_U,
            TileType::STORE => TileType::STORE_U,
            TileType::TAVERN => TileType::TAVERN_U,
            TileType::BOAT1A => TileType::BOAT1B,
            TileType::BOAT2A => TileType::BOAT2B,
            TileType::BOAT3A => TileType::BOAT3B,
            TileType::BOAT4A => TileType::BOAT4B,

            TileType::HOME1 => TileType::HOME1_U,
            TileType::HOME2 => TileType::HOME2_U,
            TileType::HOME3 => TileType::HOME3_U,
            TileType::HOME4 => TileType::HOME4_U,
            TileType::HOME5 => TileType::HOME5_U,
            TileType::HOME6 => TileType::HOME6_U,

            TileType::ALEHOUSE => TileType::ALEHOUSE_U,
            TileType::APPRENTICEHALL => TileType::APPRENTICEHALL_U,
            TileType::GOLDMINE => TileType::GOLDMINE_U,
            TileType::KEYMINE => TileType::KEYMINE_U,
            TileType::KEYSTONEQUARRY => TileType::KEYSTONEQUARRY_U,
            TileType::KEYWOOD => TileType::KEYWOOD_U,
            TileType::MINER => TileType::MINER_U,
            TileType::QUARRYMAN => TileType::QUARRYMAN_U,
            TileType::STABLE => TileType::STABLE_U,
            TileType::WOODCUTTER => TileType::WOODCUTTER_U,
            TileType::WORKSHOP => TileType::WORKSHOP_U,
            TileType::FARRIER => TileType::FARRIER_U,

            TileType::BARN => TileType::BARN_U,
            TileType::BLACKSMITH => TileType::BLACKSMITH_U,
            TileType::FAIR => TileType::FAIR_U,
            TileType::FORGE => TileType::FORGE_U,
            TileType::GOLDSMITH => TileType::GOLDSMITH_U,
            TileType::INN => TileType::INN_U,
            TileType::SAWMILL => TileType::SAWMILL_U,
            TileType::SCULPTOR => TileType::SCULPTOR_U,
            TileType::STONEYARD => TileType::STONEYARD_U,
            TileType::TIMBERYARD => TileType::TIMBERYARD_U,
            TileType::WAINWRIGHT => TileType::WAINWRIGHT_U,
            TileType::WELL => TileType::WELL_U,

            TileType::KEYFLOWER => TileType::KEYFLOWER_U,
            TileType::SEABASTION => TileType::SEABASTION_U,
            TileType::SEABREESE => TileType::SEABREESE_U,
            TileType::FLIPPER => TileType::FLIPPER_U,
            TileType::IANVINCIBLE => TileType::IANVINCIBLE_U,
            TileType::WHITEWIND => TileType::WHITEWIND_U,
            default => null,
        };
    }

    /**
     * This is different than "flippable"; standard boats can be flipped but not upgraded.
     * Technically, this is
     *   (a) initial home tiles
     *   (b) initial spring, summer and fall tiles excluding boats
     */
    public function isUpgradable(): bool
    {
        return match ($this) {
            TileType::FAIR,
            TileType::PEDDLAR,
            TileType::BREWER,
            TileType::CARPENTER,
            TileType::HIRINGFAIR,
            TileType::MASON,
            TileType::SMELTER,
            TileType::STORE,
            TileType::TAVERN,
            TileType::INN,
            TileType::WAINWRIGHT,
            TileType::HOME1,
            TileType::HOME2,
            TileType::HOME3,
            TileType::HOME4,
            TileType::HOME5,
            TileType::HOME6,
            TileType::ALEHOUSE,
            TileType::APPRENTICEHALL,
            TileType::GOLDMINE,
            TileType::KEYMINE,
            TileType::KEYSTONEQUARRY,
            TileType::KEYWOOD,
            TileType::MINER,
            TileType::QUARRYMAN,
            TileType::STABLE,
            TileType::WOODCUTTER,
            TileType::WORKSHOP,
            TileType::FARRIER => true,
            default => false,
        };
    }

    /** @return non-empty-list<TileType> */
    public static function initialHomeTiles(): array
    {
        return [
            TileType::HOME1,
            TileType::HOME2,
            TileType::HOME3,
            TileType::HOME4,
            TileType::HOME5,
            TileType::HOME6,
        ];
    }

    public function usedInPlayerCount(int $playerCount): bool
    {
        return match ($this) {
            TileType::SEABREESE => $playerCount >= 3,
            TileType::FLIPPER => $playerCount >= 4,
            TileType::IANVINCIBLE => $playerCount >= 5,
            TileType::WHITEWIND => $playerCount >= 6,
            TileType::TURN_ORDER_2 => $playerCount == 2,
            TileType::TURN_ORDER_3 => $playerCount == 3,
            TileType::TURN_ORDER_36 => $playerCount >= 3,
            TileType::TURN_ORDER_4 => $playerCount == 4,
            TileType::TURN_ORDER_46 => $playerCount >= 4,
            TileType::TURN_ORDER_56A => $playerCount >= 5,
            TileType::TURN_ORDER_56B => $playerCount >= 5,
            default => true,
        };
    }

    /** @return list<TileType> */
    private static function allStandardBoats(): array
    {
        return [
            TileType::KEYFLOWER,
            TileType::SEABASTION,
            TileType::SEABREESE,
            TileType::FLIPPER,
            TileType::IANVINCIBLE,
            TileType::WHITEWIND,
        ];
    }

    /** @return list<TileType>  is actuall non-empty-list */
    public static function initialStandardBoats(int $playerCount): array
    {
        return array_values(array_filter(self::allStandardBoats(), fn($t) => $t->usedInPlayerCount($playerCount)));
    }

    public function isTurnOrder(): bool
    {
        return match ($this) {
            TileType::TURN_ORDER_2 => true,
            TileType::TURN_ORDER_3 => true,
            TileType::TURN_ORDER_36 => true,
            TileType::TURN_ORDER_4 => true,
            TileType::TURN_ORDER_46 => true,
            TileType::TURN_ORDER_56A => true,
            TileType::TURN_ORDER_56B => true,
            default => false,
        };
    }

    /** The turn order tiles in the order printed on them (1a, 1b, 2a, 2b, 3a, 3b, 4): the order boats are chosen in. */
    private const TURN_ORDER = [
        self::TURN_ORDER_2,
        self::TURN_ORDER_36,
        self::TURN_ORDER_3,
        self::TURN_ORDER_46,
        self::TURN_ORDER_4,
        self::TURN_ORDER_56A,
        self::TURN_ORDER_56B,
    ];

    /** @return list<TileType>  is actuall non-empty-list, in the printed order */
    public static function turnOrderTiles(int $playerCount): array
    {
        return array_values(array_filter(self::TURN_ORDER, fn($t) => $t->usedInPlayerCount($playerCount)));
    }

    public function activationReward(): ActivationReward
    {
        return match ($this) {
            TileType::FAIR => ActivationReward::WORKER_GREEN,
            TileType::INN => ActivationReward::WORKER_ANY,
            TileType::WAINWRIGHT => ActivationReward::UPGRADE_4,
            TileType::HOME1 =>  ActivationReward::UPGRADE_1,
            TileType::HOME2 =>  ActivationReward::UPGRADE_1,
            TileType::HOME3 =>  ActivationReward::UPGRADE_1,
            TileType::HOME4 =>  ActivationReward::UPGRADE_1,
            TileType::HOME5 =>  ActivationReward::UPGRADE_1,
            TileType::HOME6 =>  ActivationReward::UPGRADE_1,
            TileType::ALEHOUSE => ActivationReward::WORKER_ANY,
            TileType::APPRENTICEHALL => ActivationReward::SKILL_ANY,
            TileType::GOLDMINE => ActivationReward::GOLD,
            TileType::KEYMINE => ActivationReward::IRON,
            TileType::KEYSTONEQUARRY => ActivationReward::STONE,
            TileType::KEYWOOD => ActivationReward::WOOD,
            TileType::MINER => ActivationReward::IRON_2,
            TileType::PEDDLAR => ActivationReward::WORKER_GREEN,
            TileType::QUARRYMAN => ActivationReward::STONE_2,
            TileType::STABLE => ActivationReward::UPGRADE_2,
            TileType::WOODCUTTER => ActivationReward::WOOD_2,
            TileType::WORKSHOP => ActivationReward::RESOURCE_1,
            TileType::BREWER => ActivationReward::SKILL_ANY_2,
            TileType::CARPENTER => ActivationReward::WOOD_3,
            TileType::FARRIER => ActivationReward::UPGRADE_3,
            TileType::HIRINGFAIR => ActivationReward::SKILL_ANY_3,
            TileType::MASON => ActivationReward::STONE_3,
            TileType::SMELTER => ActivationReward::IRON_3,
            TileType::STORE => ActivationReward::WORKER_GREEN,
            TileType::TAVERN => ActivationReward::WORKER_ANY_2,

            TileType::HOME1_U => ActivationReward::UPGRADE_2,
            TileType::HOME2_U => ActivationReward::UPGRADE_2,
            TileType::HOME3_U => ActivationReward::UPGRADE_2,
            TileType::HOME4_U => ActivationReward::UPGRADE_2,
            TileType::HOME5_U => ActivationReward::UPGRADE_2,
            TileType::HOME6_U => ActivationReward::UPGRADE_2,
            TileType::FAIR_U => ActivationReward::WORKER_GREEN_2,
            TileType::INN_U => ActivationReward::WORKER_ANY_3,
            TileType::WAINWRIGHT_U => ActivationReward::UPGRADE_6,
            TileType::ALEHOUSE_U => ActivationReward::WORKER_ANY_2,
            TileType::APPRENTICEHALL_U => ActivationReward::SKILL_ANY_2,
            TileType::GOLDMINE_U => ActivationReward::GOLD_2,
            TileType::KEYMINE_U => ActivationReward::IRON_3,
            TileType::KEYSTONEQUARRY_U => ActivationReward::STONE_3,
            TileType::KEYWOOD_U => ActivationReward::WOOD_3,
            TileType::MINER_U => ActivationReward::IRON_GOLD,
            TileType::PEDDLAR_U => ActivationReward::WORKER_GREEN_2,
            TileType::QUARRYMAN_U => ActivationReward::STONE_GOLD,
            TileType::STABLE_U => ActivationReward::UPGRADE_4,
            TileType::WOODCUTTER_U => ActivationReward::WOOD_GOLD,
            TileType::WORKSHOP_U => ActivationReward::RESOURCE_3,
            TileType::BREWER_U => ActivationReward::WORKER_ANY_3,
            TileType::CARPENTER_U => ActivationReward::GOLD_3,
            TileType::FARRIER_U => ActivationReward::UPGRADE_5,
            TileType::HIRINGFAIR_U => ActivationReward::SKILL_ANY_3,
            TileType::MASON_U => ActivationReward::GOLD_3,
            TileType::SMELTER_U => ActivationReward::GOLD_3,
            TileType::STORE_U => ActivationReward::WORKER_GREEN_2,
            TileType::TAVERN_U => ActivationReward::WORKER_ANY_3,

            default => ActivationReward::NONE,
        };
    }

    public function activationCost(): ActivationCost
    {
        return match ($this) {
            TileType::FAIR => ActivationCost::WORKER_RED,
            TileType::PEDDLAR => ActivationCost::WORKER_YELLOW,
            TileType::BREWER => ActivationCost::SKILL_ANY,
            TileType::CARPENTER => ActivationCost::SKILL_SAW,
            TileType::HIRINGFAIR => ActivationCost::SKILL_ANY,
            TileType::MASON => ActivationCost::SKILL_PICKAXE,
            TileType::SMELTER => ActivationCost::SKILL_PICKAXE,
            TileType::STORE => ActivationCost::WORKER_BLUE,
            TileType::TAVERN => ActivationCost::WORKER_ANY,

            TileType::INN => ActivationCost::NONE,
            TileType::WAINWRIGHT => ActivationCost::NONE,
            TileType::HOME1 => ActivationCost::NONE,
            TileType::HOME2 => ActivationCost::NONE,
            TileType::HOME3 => ActivationCost::NONE,
            TileType::HOME4 => ActivationCost::NONE,
            TileType::HOME5 => ActivationCost::NONE,
            TileType::HOME6 => ActivationCost::NONE,
            TileType::ALEHOUSE => ActivationCost::NONE,
            TileType::APPRENTICEHALL => ActivationCost::NONE,
            TileType::GOLDMINE => ActivationCost::NONE,
            TileType::KEYMINE => ActivationCost::NONE,
            TileType::KEYSTONEQUARRY => ActivationCost::NONE,
            TileType::KEYWOOD => ActivationCost::NONE,
            TileType::MINER => ActivationCost::NONE,
            TileType::QUARRYMAN => ActivationCost::NONE,
            TileType::STABLE => ActivationCost::NONE,
            TileType::WOODCUTTER => ActivationCost::NONE,
            TileType::WORKSHOP => ActivationCost::NONE,
            TileType::FARRIER => ActivationCost::NONE,

            TileType::FAIR_U => ActivationCost::WORKER_RED,
            TileType::PEDDLAR_U => ActivationCost::WORKER_YELLOW,
            TileType::BREWER_U => ActivationCost::SKILL_ANY,
            TileType::CARPENTER_U => ActivationCost::SKILL_SAW,
            TileType::HIRINGFAIR_U => ActivationCost::SKILL_ANY,
            TileType::MASON_U => ActivationCost::SKILL_PICKAXE,
            TileType::SMELTER_U => ActivationCost::SKILL_PICKAXE,
            TileType::STORE_U => ActivationCost::WORKER_BLUE,
            TileType::TAVERN_U => ActivationCost::WORKER_ANY,
            TileType::INN_U => ActivationCost::NONE,
            TileType::WAINWRIGHT_U => ActivationCost::NONE,
            TileType::HOME1_U => ActivationCost::NONE,
            TileType::HOME2_U => ActivationCost::NONE,
            TileType::HOME3_U => ActivationCost::NONE,
            TileType::HOME4_U => ActivationCost::NONE,
            TileType::HOME5_U => ActivationCost::NONE,
            TileType::HOME6_U => ActivationCost::NONE,
            TileType::ALEHOUSE_U => ActivationCost::NONE,
            TileType::APPRENTICEHALL_U => ActivationCost::NONE,
            TileType::GOLDMINE_U => ActivationCost::NONE,
            TileType::KEYMINE_U => ActivationCost::NONE,
            TileType::KEYSTONEQUARRY_U => ActivationCost::NONE,
            TileType::KEYWOOD_U => ActivationCost::NONE,
            TileType::MINER_U => ActivationCost::NONE,
            TileType::QUARRYMAN_U => ActivationCost::NONE,
            TileType::STABLE_U => ActivationCost::NONE,
            TileType::WOODCUTTER_U => ActivationCost::NONE,
            TileType::WORKSHOP_U => ActivationCost::NONE,
            TileType::FARRIER_U => ActivationCost::NONE,

            default => ActivationCost::NONE,
        };
    }

    public function isHome(): bool
    {
        return match ($this) {
            TileType::HOME1,
            TileType::HOME2,
            TileType::HOME3,
            TileType::HOME4,
            TileType::HOME5,
            TileType::HOME6,
            TileType::HOME1_U,
            TileType::HOME2_U,
            TileType::HOME3_U,
            TileType::HOME4_U,
            TileType::HOME5_U,
            TileType::HOME6_U => true,
            default => false,
        };
    }

    /** @return list<TileType> */
    public static function initialSeasonTiles(Season $season): array
    {
        return array_values(
            array_filter(
                TileType::cases(),
                fn($t) => $t->season() == $season
                    && ($season == Season::WINTER || $t->flip() !== null)
            )
        );
    }

    public function season(): ?Season
    {
        return match ($this) {
            TileType::ALEHOUSE,
            TileType::APPRENTICEHALL,
            TileType::GOLDMINE,
            TileType::KEYMINE,
            TileType::KEYSTONEQUARRY,
            TileType::KEYWOOD,
            TileType::MINER,
            TileType::PEDDLAR,
            TileType::QUARRYMAN,
            TileType::STABLE,
            TileType::WOODCUTTER,
            TileType::WORKSHOP => Season::SPRING,

            TileType::BOAT1A,
            TileType::BOAT2A,
            TileType::BOAT3A,
            TileType::BOAT4A,
            TileType::BREWER,
            TileType::CARPENTER,
            TileType::FARRIER,
            TileType::HIRINGFAIR,
            TileType::MASON,
            TileType::SMELTER,
            TileType::STORE,
            TileType::TAVERN => Season::SUMMER,

            TileType::BARN,
            TileType::BLACKSMITH,
            TileType::FAIR,
            TileType::FORGE,
            TileType::GOLDSMITH,
            TileType::INN,
            TileType::SAWMILL,
            TileType::SCULPTOR,
            TileType::STONEYARD,
            TileType::TIMBERYARD,
            TileType::WAINWRIGHT,
            TileType::WELL => Season::FALL,

            TileType::APOTHECARY,
            TileType::CRAFTSMANSGUILD,
            TileType::JEWELLER,
            TileType::KEYGUILD,
            TileType::KEYMARKET,
            TileType::KEYTHEDRAL,
            TileType::MERCERSGUILD,
            TileType::SCHOLAR,
            TileType::SCRIBES,
            TileType::VILLAGEHALL,
            TileType::WATERMILL,
            TileType::WINDMILL => Season::WINTER,

            default => $this->unflip() !== null ? $this->unflip()->season() : null,
        };
    }

    public function isBoat(): bool
    {
        return match ($this) {
            TileType::BOAT1A,
            TileType::BOAT1B,
            TileType::BOAT2A,
            TileType::BOAT2B,
            TileType::BOAT3A,
            TileType::BOAT3B,
            TileType::BOAT4A,
            TileType::BOAT4B,
            TileType::KEYFLOWER,
            TileType::SEABASTION,
            TileType::SEABREESE,
            TileType::FLIPPER,
            TileType::IANVINCIBLE,
            TileType::WHITEWIND,
            TileType::KEYFLOWER_U,
            TileType::SEABASTION_U,
            TileType::SEABREESE_U,
            TileType::FLIPPER_U,
            TileType::IANVINCIBLE_U,
            TileType::WHITEWIND_U => true,
            default => false,
        };
    }

    public function isStandardBoat(): bool
    {
        return array_find(self::initialStandardBoats(6), fn($t) => $t == $this || $t->flip() == $this) !== null;
    }

    public function passengerCapacity(): int
    {
        return match ($this) {
            TileType::KEYFLOWER => 7,
            TileType::SEABASTION => 6,
            TileType::SEABREESE => 6,
            TileType::FLIPPER => 5,
            TileType::IANVINCIBLE => 5,
            TileType::WHITEWIND => 4,

            TileType::KEYFLOWER_U => 3,
            TileType::SEABASTION_U => 0,
            TileType::SEABREESE_U => 4,
            TileType::FLIPPER_U => 2,
            TileType::IANVINCIBLE_U => 3,
            TileType::WHITEWIND_U => 4,
            default => 0,
        };
    }

    public function cargoCapacity(): int
    {
        return match ($this) {
            TileType::KEYFLOWER => 1,
            TileType::SEABASTION => 2,
            TileType::SEABREESE => 1,
            TileType::FLIPPER => 2,
            TileType::IANVINCIBLE => 1,
            TileType::WHITEWIND => 2,

            TileType::KEYFLOWER_U => 2,
            TileType::SEABASTION_U => 0,
            TileType::SEABREESE_U => 1,
            TileType::FLIPPER_U => 2,
            TileType::IANVINCIBLE_U => 1,
            TileType::WHITEWIND_U => 1,
            default => 0,
        };
    }

    public function flipsIn(Season $season): bool
    {
        return match ($this) {
            TileType::KEYFLOWER => $season == Season::FALL,
            TileType::SEABASTION => $season == Season::WINTER,
            TileType::SEABREESE => $season == Season::SUMMER,
            TileType::FLIPPER => $season == Season::FALL,
            TileType::IANVINCIBLE => $season == Season::FALL,
            TileType::WHITEWIND => $season == Season::FALL,
            default => false,
        };
    }

    public function edge(Direction $dir): EdgeType {
        return $this->edges()[$dir->value-1];
    }

    /** @return list<EdgeType> */
    public function edges(): array
    {
        $open = EdgeType::OPEN;
        $road = EdgeType::ROAD;
        $water = EdgeType::WATER;
        $result = match ($this) {
            self::HOME1 => [$road, $road, $road, $water, $road, $road],
            self::HOME2 => [$road, $road, $road, $road, $water, $road],
            self::HOME3 => [$water, $road, $road, $road, $road, $road],
            self::HOME4 => [$road, $road, $road, $road, $road, $water],
            self::HOME5 => [$road, $water, $road, $road, $road, $road],
            self::HOME6 => [$road, $road, $water, $road, $road, $road],
            self::ALEHOUSE => [$road, $open, $open, $road, $road, $road],
            self::APPRENTICEHALL => [$road, $road, $open, $road, $road, $open],
            self::GOLDMINE => [$road, $open, $road, $road, $open, $road],
            self::KEYMINE => [$road, $road, $road, $road, $open, $open],
            self::KEYSTONEQUARRY => [$road, $road, $open, $road, $open, $road],
            self::KEYWOOD => [$road, $road, $open, $road, $road, $open],
            self::MINER => [$road, $open, $road, $road, $road, $open],
            self::PEDDLAR => [$road, $road, $open, $road, $open, $road],
            self::QUARRYMAN => [$road, $open, $road, $road, $open, $road],
            self::STABLE => [$road, $open, $road, $road, $road, $open],
            self::WOODCUTTER => [$road, $open, $open, $road, $road, $road],
            self::WORKSHOP => [$road, $road, $road, $road, $open, $open],
            self::BREWER => [$open, $road, $open, $open, $road, $road],
            self::CARPENTER => [$road, $road, $open, $open, $road, $open],
            self::FARRIER => [$open, $open, $road, $road, $open, $road],
            self::HIRINGFAIR => [$road, $open, $road, $open, $open, $road],
            self::MASON => [$open, $open, $road, $open, $road, $road],
            self::SMELTER => [$road, $open, $open, $road, $road, $open],
            self::STORE => [$road, $open, $road, $road, $open, $open],
            self::TAVERN => [$open, $road, $road, $open, $road, $open],
            self::BARN => [$open, $open, $open, $road, $road, $open],
            self::BLACKSMITH => [$road, $open, $open, $open, $open, $road],
            self::FAIR => [$open, $road, $road, $open, $open, $open],
            self::FORGE => [$open, $open, $open, $road, $open, $road],
            self::GOLDSMITH => [$open, $road, $open, $open, $road, $open],
            self::INN => [$open, $road, $open, $road, $open, $open],
            self::SAWMILL => [$road, $open, $open, $road, $open, $open],
            self::SCULPTOR => [$open, $open, $road, $open, $open, $road],
            self::STONEYARD => [$road, $open, $open, $open, $road, $open],
            self::TIMBERYARD => [$open, $open, $road, $open, $road, $open],
            self::WAINWRIGHT => [$open, $road, $open, $open, $open, $road],
            self::WELL => [$road, $open, $road, $open, $open, $open],
            self::APOTHECARY => [$open, $open, $open, $open, $road, $open],
            self::CRAFTSMANSGUILD => [$open, $open, $open, $open, $road, $open],
            self::JEWELLER => [$open, $open, $road, $open, $open, $open],
            self::KEYGUILD => [$open, $road, $open, $open, $open, $open],
            self::KEYMARKET => [$open, $open, $open, $open, $open, $road],
            self::KEYTHEDRAL => [$open, $open, $road, $open, $open, $open],
            self::MERCERSGUILD => [$open, $open, $open, $road, $open, $open],
            self::SCHOLAR => [$road, $open, $open, $open, $open, $open],
            self::SCRIBES => [$open, $open, $open, $open, $open, $road],
            self::VILLAGEHALL => [$road, $open, $open, $open, $open, $open],
            self::WATERMILL => [$open, $road, $open, $open, $open, $open],
            self::WINDMILL => [$open, $open, $open, $road, $open, $open],
            self::BOAT1A => [$water, $open, $open, $water, $open, $open],
            self::BOAT1B => [$water, $open, $open, $water, $open, $open],
            self::BOAT2A => [$water, $open, $open, $water, $open, $open],
            self::BOAT2B => [$water, $open, $open, $water, $open, $open],
            self::BOAT3A => [$water, $open, $open, $water, $open, $open],
            self::BOAT3B => [$water, $open, $open, $water, $open, $open],
            self::BOAT4A => [$water, $open, $open, $water, $open, $open],
            self::BOAT4B => [$water, $open, $open, $water, $open, $open],
            self::KEYFLOWER => [$water, $open, $open, $water, $open, $open],
            self::SEABASTION => [$water, $open, $open, $water, $open, $open],
            self::SEABREESE => [$water, $open, $open, $water, $open, $open],
            self::FLIPPER => [$water, $open, $open, $water, $open, $open],
            self::IANVINCIBLE => [$water, $open, $open, $water, $open, $open],
            self::WHITEWIND => [$water, $open, $open, $water, $open, $open],
            self::TURN_ORDER_2 => [$road, $open, $open, $open, $open, $open],
            self::TURN_ORDER_3 => [$road, $open, $open, $road, $open, $open],
            self::TURN_ORDER_36 => [$road, $open, $open, $open, $open, $open],
            self::TURN_ORDER_4 => [$road, $open, $road, $open, $road, $open],
            self::TURN_ORDER_46 => [$road, $open, $open, $road, $open, $open],
            self::TURN_ORDER_56A => [$road, $open, $road, $open, $road, $open],
            self::TURN_ORDER_56B => [$open, $road, $road, $open, $road, $road],
            default => null
        };
        if ($result === null) {
            $f = $this->unflip();
            if ($f !== null) {
                $result = $f->edges();
            }
        }
        return $result ?? [];
    }

    public function unflip(): ?TileType
    {
        /** @var array<string,TileType>|null */
        static $unflipped = null;
        if ($unflipped === null) {
            $unflipped = [];
            foreach (TileType::cases() as $other) {
                $f = $other->flip();
                if ($f !== null) {
                    $unflipped[$f->value] = $other;
                }
            }
        }
        return isset($unflipped[$this->value]) ? $unflipped[$this->value] : null;
    }

    public function awardsStartPlayer(): bool
    {
        return match ($this) {
            self::TURN_ORDER_2, self::TURN_ORDER_3, self::TURN_ORDER_4, self::TURN_ORDER_56B => true,
            default => false
        };
    }

    public function translatedName(): string
    {
        return match ($this) {
            TileType::HOME1, TileType::HOME1_U => clienttranslate("Home 1"),
            TileType::HOME2, TileType::HOME2_U => clienttranslate("Home 2"),
            TileType::HOME3, TileType::HOME3_U => clienttranslate("Home 3"),
            TileType::HOME4, TileType::HOME4_U => clienttranslate("Home 4"),
            TileType::HOME5, TileType::HOME5_U => clienttranslate("Home 5"),
            TileType::HOME6, TileType::HOME6_U => clienttranslate("Home 6"),

            // spring
            TileType::ALEHOUSE, TileType::ALEHOUSE_U => clienttranslate("Alehouse"),
            TileType::APPRENTICEHALL, TileType::APPRENTICEHALL_U => clienttranslate("Apprentice hall"),
            TileType::GOLDMINE, TileType::GOLDMINE_U => clienttranslate("Goldmine"),
            TileType::KEYMINE, TileType::KEYMINE_U => clienttranslate("Keymine"),
            TileType::KEYSTONEQUARRY, TileType::KEYSTONEQUARRY_U => clienttranslate("Keystone quarry"),
            TileType::KEYWOOD, TileType::KEYWOOD_U => clienttranslate("Keywood"),
            TileType::MINER, TileType::MINER_U => clienttranslate("Miner"),
            TileType::PEDDLAR, TileType::PEDDLAR_U => clienttranslate("Peddlar"),
            TileType::QUARRYMAN, TileType::QUARRYMAN_U => clienttranslate("Quarryman"),
            TileType::STABLE, TileType::STABLE_U => clienttranslate("Stable"),
            TileType::WOODCUTTER, TileType::WOODCUTTER_U => clienttranslate("Woodcutter"),
            TileType::WORKSHOP, TileType::WORKSHOP_U => clienttranslate("Workshop"),

            // summer
            TileType::BREWER, TileType::BREWER_U => clienttranslate("Brewer"),
            TileType::CARPENTER, TileType::CARPENTER_U => clienttranslate("Carpenter"),
            TileType::FARRIER, TileType::FARRIER_U => clienttranslate("Farrier"),
            TileType::HIRINGFAIR, TileType::HIRINGFAIR_U => clienttranslate("Hiring fair"),
            TileType::MASON, TileType::MASON_U => clienttranslate("Mason"),
            TileType::SMELTER, TileType::SMELTER_U => clienttranslate("Smelter"),
            TileType::STORE, TileType::STORE_U => clienttranslate("Store"),
            TileType::TAVERN, TileType::TAVERN_U => clienttranslate("Tavern"),

            // fall tiles
            TileType::BARN, TileType::BARN_U => clienttranslate("Barn"),
            TileType::BLACKSMITH, TileType::BLACKSMITH_U => clienttranslate("Blacksmith"),
            TileType::FAIR, TileType::FAIR_U => clienttranslate("Fair"),
            TileType::FORGE, TileType::FORGE_U => clienttranslate("Forge"),
            TileType::GOLDSMITH, TileType::GOLDSMITH_U => clienttranslate("Goldsmith"),
            TileType::INN, TileType::INN_U => clienttranslate("Inn"),
            TileType::SAWMILL, TileType::SAWMILL_U => clienttranslate("Sawmill"),
            TileType::SCULPTOR, TileType::SCULPTOR_U => clienttranslate("Sculptor"),
            TileType::STONEYARD, TileType::STONEYARD_U => clienttranslate("Stoneyard"),
            TileType::TIMBERYARD, TileType::TIMBERYARD_U => clienttranslate("Timberyard"),
            TileType::WAINWRIGHT, TileType::WAINWRIGHT_U => clienttranslate("Wainwright"),
            TileType::WELL, TileType::WELL_U => clienttranslate("Well"),

            // winter
            TileType::APOTHECARY => clienttranslate("Apothecary"),
            TileType::CRAFTSMANSGUILD => clienttranslate("Craftsmen's guild"),
            TileType::JEWELLER => clienttranslate("Jeweller"),
            TileType::KEYGUILD => clienttranslate("Key guild"),
            TileType::KEYMARKET => clienttranslate("Key market"),
            TileType::KEYTHEDRAL => clienttranslate("Keythedral"),
            TileType::MERCERSGUILD => clienttranslate("Mercer's guild"),
            TileType::SCHOLAR => clienttranslate("Scholar"),
            TileType::SCRIBES => clienttranslate("Scribes"),
            TileType::VILLAGEHALL => clienttranslate("Village hall"),
            TileType::WATERMILL => clienttranslate("Watermill"),
            TileType::WINDMILL => clienttranslate("Windmill"),

            // boats
            TileType::BOAT1A => clienttranslate("Boat 1a"),
            TileType::BOAT1B => clienttranslate("Boat 1b"),
            TileType::BOAT2A => clienttranslate("Boat 2a"),
            TileType::BOAT2B => clienttranslate("Boat 2b"),
            TileType::BOAT3A => clienttranslate("Boat 3a"),
            TileType::BOAT3B => clienttranslate("Boat 3b"),
            TileType::BOAT4A => clienttranslate("Boat 4a"),
            TileType::BOAT4B => clienttranslate("Boat 4b"),
            TileType::KEYFLOWER, TileType::KEYFLOWER_U => clienttranslate("Keyflower"),
            TileType::SEABASTION, TileType::SEABASTION_U => clienttranslate("Sea Bastion"),
            TileType::SEABREESE, TileType::SEABREESE_U => clienttranslate("Sea Breese"),
            TileType::FLIPPER, TileType::FLIPPER_U => clienttranslate("Flipper"),
            TileType::IANVINCIBLE, TileType::IANVINCIBLE_U => clienttranslate("Invincible"),
            TileType::WHITEWIND, TileType::WHITEWIND_U => clienttranslate("Whitewind"),

            // FIXME: how to translate these?
            TileType::TURN_ORDER_2 => clienttranslate("Turn order 1a"),
            TileType::TURN_ORDER_3 => clienttranslate("Turn order 2a"),
            TileType::TURN_ORDER_36 => clienttranslate("Turn order 1b"),
            TileType::TURN_ORDER_4 => clienttranslate("Turn order 3a"),
            TileType::TURN_ORDER_46 => clienttranslate("Turn order 2b"),
            TileType::TURN_ORDER_56A => clienttranslate("Turn order 3b"),
            TileType::TURN_ORDER_56B => clienttranslate("Turn order 4"),
        };
    }

    public function marshal(): string
    {
        return $this->value;
    }
}
