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

    // "summer" boats
    case BOAT1A = "boat1a";
    case BOAT1B = "boat1b";
    case BOAT2A = "boat2a";
    case BOAT2B = "boat2b";
    case BOAT3A = "boat3a";
    case BOAT3B = "boat3b";
    case BOAT4A = "boat4a";
    case BOAT4B = "boat4b";

    // "standard" boats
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
            self::HOME1 => self::HOME1_U,
            self::HOME2 => self::HOME2_U,
            self::HOME3 => self::HOME3_U,
            self::HOME4 => self::HOME4_U,
            self::HOME5 => self::HOME5_U,
            self::HOME6 => self::HOME6_U,

            self::ALEHOUSE => self::ALEHOUSE_U,
            self::APPRENTICEHALL => self::APPRENTICEHALL_U,
            self::GOLDMINE => self::GOLDMINE_U,
            self::KEYMINE => self::KEYMINE_U,
            self::KEYSTONEQUARRY => self::KEYSTONEQUARRY_U,
            self::KEYWOOD => self::KEYWOOD_U,
            self::MINER => self::MINER_U,
            self::QUARRYMAN => self::QUARRYMAN_U,
            self::STABLE => self::STABLE_U,
            self::WOODCUTTER => self::WOODCUTTER_U,
            self::WORKSHOP => self::WORKSHOP_U,
            self::FARRIER => self::FARRIER_U,

            self::BREWER => self::BREWER_U,
            self::CARPENTER => self::CARPENTER_U,
            self::HIRINGFAIR => self::HIRINGFAIR_U,
            self::MASON => self::MASON_U,
            self::PEDDLAR => self::PEDDLAR_U,
            self::SMELTER => self::SMELTER_U,
            self::STORE => self::STORE_U,
            self::TAVERN => self::TAVERN_U,
            self::BOAT1A => self::BOAT1B,
            self::BOAT2A => self::BOAT2B,
            self::BOAT3A => self::BOAT3B,
            self::BOAT4A => self::BOAT4B,

            self::BARN => self::BARN_U,
            self::BLACKSMITH => self::BLACKSMITH_U,
            self::FAIR => self::FAIR_U,
            self::FORGE => self::FORGE_U,
            self::GOLDSMITH => self::GOLDSMITH_U,
            self::INN => self::INN_U,
            self::SAWMILL => self::SAWMILL_U,
            self::SCULPTOR => self::SCULPTOR_U,
            self::STONEYARD => self::STONEYARD_U,
            self::TIMBERYARD => self::TIMBERYARD_U,
            self::WAINWRIGHT => self::WAINWRIGHT_U,
            self::WELL => self::WELL_U,

            self::KEYFLOWER => self::KEYFLOWER_U,
            self::SEABASTION => self::SEABASTION_U,
            self::SEABREESE => self::SEABREESE_U,
            self::FLIPPER => self::FLIPPER_U,
            self::IANVINCIBLE => self::IANVINCIBLE_U,
            self::WHITEWIND => self::WHITEWIND_U,

            default => null,
        };
    }

    /** @return list<ResourceType> */
    public function upgradeResourceCost(): array {
        return match ($this) {
            self::HOME1 => [ResourceType::STONE, ResourceType::WOOD],
            self::HOME2 => [ResourceType::IRON, ResourceType::STONE],
            self::HOME3 => [ResourceType::WOOD, ResourceType::IRON],
            self::HOME4 => [ResourceType::WOOD, ResourceType::STONE],
            self::HOME5 => [ResourceType::STONE, ResourceType::IRON],
            self::HOME6 => [ResourceType::IRON, ResourceType::WOOD],

            self::ALEHOUSE => [ResourceType::WOOD, ResourceType::IRON, ResourceType::STONE],
            self::APPRENTICEHALL => [ResourceType::WOOD, ResourceType::STONE],
            self::GOLDMINE => [ResourceType::IRON, ResourceType::STONE],
            self::PEDDLAR => [ResourceType::GOLD],
            self::STABLE => [ResourceType::WOOD, ResourceType::IRON],
            self::WORKSHOP => [ResourceType::ANY, ResourceType::ANY],

            self::BREWER => [ResourceType::IRON, ResourceType::STONE],
            self::CARPENTER => [ResourceType::WOOD, ResourceType::WOOD, ResourceType::WOOD],
            self::FARRIER => [ResourceType::ANY, ResourceType::ANY],
            self::HIRINGFAIR => [ResourceType::WOOD, ResourceType::IRON],
            self::MASON => [ResourceType::STONE, ResourceType::STONE, ResourceType::STONE],
            self::SMELTER => [ResourceType::IRON, ResourceType::IRON, ResourceType::IRON],
            self::STORE => [ResourceType::GOLD],
            self::TAVERN => [ResourceType::WOOD, ResourceType::IRON, ResourceType::STONE],

            self::FAIR => [ResourceType::GOLD],
            self::FORGE => [ResourceType::IRON, ResourceType::IRON, ResourceType::IRON],
            self::GOLDSMITH => [ResourceType::GOLD, ResourceType::GOLD],
            self::INN => [ResourceType::ANY],
            self::SAWMILL => [ResourceType::WOOD, ResourceType::WOOD, ResourceType::WOOD],
            self::SCULPTOR => [ResourceType::STONE, ResourceType::STONE, ResourceType::STONE],
            self::WAINWRIGHT => [ResourceType::ANY, ResourceType::ANY],
            self::WELL => [ResourceType::ANY, ResourceType::ANY, ResourceType::ANY],
            default => []
        };
    }

    public function upgradeSkillCost(): ?SkillType {
        return match ($this) {
            self::KEYMINE => SkillType::ANVIL,
            self::KEYSTONEQUARRY => SkillType::PICKAXE,
            self::KEYWOOD => SkillType::SAW,
            self::MINER => SkillType::ANVIL,
            self::QUARRYMAN => SkillType::PICKAXE,
            self::WOODCUTTER => SkillType::SAW,

            self::BARN => SkillType::ANY,
            self::BLACKSMITH => SkillType::ANVIL,
            self::INN => SkillType::ANY,
            self::STONEYARD => SkillType::PICKAXE,
            self::TIMBERYARD => SkillType::SAW,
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
            self::FAIR,
            self::PEDDLAR,
            self::BREWER,
            self::CARPENTER,
            self::HIRINGFAIR,
            self::MASON,
            self::SMELTER,
            self::STORE,
            self::TAVERN,
            self::INN,
            self::WAINWRIGHT,
            self::HOME1,
            self::HOME2,
            self::HOME3,
            self::HOME4,
            self::HOME5,
            self::HOME6,
            self::ALEHOUSE,
            self::APPRENTICEHALL,
            self::GOLDMINE,
            self::KEYMINE,
            self::KEYSTONEQUARRY,
            self::KEYWOOD,
            self::MINER,
            self::QUARRYMAN,
            self::STABLE,
            self::WOODCUTTER,
            self::WORKSHOP,
            self::FARRIER => true,
            default => false,
        };
    }

    /** @return non-empty-list<TileType> */
    public static function initialHomeTiles(): array
    {
        return [
            self::HOME1,
            self::HOME2,
            self::HOME3,
            self::HOME4,
            self::HOME5,
            self::HOME6,
        ];
    }

    public function usedInPlayerCount(int $playerCount): bool
    {
        return match ($this) {
            self::SEABREESE => $playerCount >= 3,
            self::FLIPPER => $playerCount >= 4,
            self::IANVINCIBLE => $playerCount >= 5,
            self::WHITEWIND => $playerCount >= 6,
            self::TURN_ORDER_2 => $playerCount == 2,
            self::TURN_ORDER_3 => $playerCount == 3,
            self::TURN_ORDER_36 => $playerCount >= 3,
            self::TURN_ORDER_4 => $playerCount == 4,
            self::TURN_ORDER_46 => $playerCount >= 4,
            self::TURN_ORDER_56A => $playerCount >= 5,
            self::TURN_ORDER_56B => $playerCount >= 5,
            default => true,
        };
    }

    /** @return list<TileType> */
    private const STANDARD_BOATS = [
        self::KEYFLOWER,
        self::SEABASTION,
        self::SEABREESE,
        self::FLIPPER,
        self::IANVINCIBLE,
        self::WHITEWIND,
    ];

    /** @return list<TileType>  is actuall non-empty-list */
    public static function initialStandardBoats(int $playerCount): array
    {
        return array_values(array_filter(self::STANDARD_BOATS, fn($t) => $t->usedInPlayerCount($playerCount)));
    }

    public function isTurnOrder(): bool
    {
        return array_search($this, self::TURN_ORDER_TILES) !== false;
    }

    /** The turn order tiles in the order printed on them (1a, 1b, 2a, 2b, 3a, 3b, 4): the order boats are chosen in. */
    private const TURN_ORDER_TILES = [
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
        return array_values(array_filter(self::TURN_ORDER_TILES, fn($t) => $t->usedInPlayerCount($playerCount)));
    }

    public function activationReward(): ActivationReward
    {
        return match ($this) {
            self::HOME1, self::HOME2, self::HOME3, self::HOME4, self::HOME5, self::HOME6 =>  ActivationReward::UPGRADE_1,
            self::HOME1_U, self::HOME2_U, self::HOME3_U, self::HOME4_U, self::HOME5_U, self::HOME6_U =>  ActivationReward::UPGRADE_2,

            self::ALEHOUSE => ActivationReward::WORKER_ANY,
            self::APPRENTICEHALL => ActivationReward::SKILL_ANY,
            self::GOLDMINE => ActivationReward::GOLD,
            self::KEYMINE => ActivationReward::IRON,
            self::KEYSTONEQUARRY => ActivationReward::STONE,
            self::KEYWOOD => ActivationReward::WOOD,
            self::MINER => ActivationReward::IRON_2,
            self::PEDDLAR => ActivationReward::WORKER_GREEN,
            self::QUARRYMAN => ActivationReward::STONE_2,
            self::STABLE => ActivationReward::UPGRADE_2,
            self::WOODCUTTER => ActivationReward::WOOD_2,
            self::WORKSHOP => ActivationReward::RESOURCE_1,

            self::ALEHOUSE_U => ActivationReward::WORKER_ANY_2,
            self::APPRENTICEHALL_U => ActivationReward::SKILL_ANY_2,
            self::GOLDMINE_U => ActivationReward::GOLD_2,
            self::KEYMINE_U => ActivationReward::IRON_3,
            self::KEYSTONEQUARRY_U => ActivationReward::STONE_3,
            self::KEYWOOD_U => ActivationReward::WOOD_3,
            self::MINER_U => ActivationReward::IRON_GOLD,
            self::PEDDLAR_U => ActivationReward::WORKER_GREEN_2,
            self::QUARRYMAN_U => ActivationReward::STONE_GOLD,
            self::STABLE_U => ActivationReward::UPGRADE_4,
            self::WOODCUTTER_U => ActivationReward::WOOD_GOLD,
            self::WORKSHOP_U => ActivationReward::RESOURCE_3,

            self::BREWER => ActivationReward::WORKER_ANY_2,
            self::CARPENTER => ActivationReward::WOOD_3,
            self::FARRIER => ActivationReward::UPGRADE_3,
            self::HIRINGFAIR => ActivationReward::SKILL_ANY_2,
            self::MASON => ActivationReward::STONE_3,
            self::SMELTER => ActivationReward::IRON_3,
            self::STORE => ActivationReward::WORKER_GREEN,
            self::TAVERN => ActivationReward::WORKER_ANY_2,

            self::BREWER_U => ActivationReward::WORKER_ANY_3,
            self::CARPENTER_U => ActivationReward::GOLD_3,
            self::FARRIER_U => ActivationReward::UPGRADE_5,
            self::HIRINGFAIR_U => ActivationReward::SKILL_ANY_3,
            self::MASON_U => ActivationReward::GOLD_3,
            self::SMELTER_U => ActivationReward::GOLD_3,
            self::STORE_U => ActivationReward::WORKER_GREEN_2,
            self::TAVERN_U => ActivationReward::WORKER_ANY_3,

            self::FAIR => ActivationReward::WORKER_GREEN,
            self::INN => ActivationReward::WORKER_ANY,
            self::WAINWRIGHT => ActivationReward::UPGRADE_4,
            self::FAIR_U => ActivationReward::WORKER_GREEN_2,
            self::INN_U => ActivationReward::WORKER_ANY_3,
            self::WAINWRIGHT_U => ActivationReward::UPGRADE_6,

            default => ActivationReward::NONE,
        };
    }

    public function activationWorkerCost(): WorkerColor
    {
        return match ($this) {
            self::FAIR, self::FAIR_U => WorkerColor::RED,
            self::PEDDLAR, self::PEDDLAR_U => WorkerColor::YELLOW,
            self::STORE, self::STORE_U => WorkerColor::BLUE,
            self::TAVERN, self::TAVERN_U => WorkerColor::ANY,
            default => WorkerColor::NONE
        };
    }

    public function activationSkillCost(): SkillType
    {
        return match ($this) {
            self::BREWER, self::BREWER_U => SkillType::ANY,
            self::CARPENTER, self::CARPENTER_U => SkillType::SAW,
            self::HIRINGFAIR, self::HIRINGFAIR_U => SkillType::ANY,
            self::MASON, self::MASON_U => SkillType::PICKAXE,
            self::SMELTER, self::SMELTER_U => SkillType::ANVIL,
            default => SkillType::NONE
        };
    }

    public function isHome(): bool
    {
        return array_search($this, self::initialHomeTiles()) !== false
            || array_search($this->unflip(), self::initialHomeTiles()) !== false;
    }

    /** @return list<TileType> */
    public static function initialSeasonTiles(Season $season): array
    {
        return array_values(
            array_filter(
                self::cases(),
                fn($t) => $t->season() == $season
                    && ($season == Season::WINTER || $t->flip() !== null)
            )
        );
    }

    public function season(): ?Season
    {
        return match ($this) {
            self::ALEHOUSE,
            self::APPRENTICEHALL,
            self::GOLDMINE,
            self::KEYMINE,
            self::KEYSTONEQUARRY,
            self::KEYWOOD,
            self::MINER,
            self::PEDDLAR,
            self::QUARRYMAN,
            self::STABLE,
            self::WOODCUTTER,
            self::WORKSHOP => Season::SPRING,

            self::BOAT1A,
            self::BOAT2A,
            self::BOAT3A,
            self::BOAT4A,
            self::BREWER,
            self::CARPENTER,
            self::FARRIER,
            self::HIRINGFAIR,
            self::MASON,
            self::SMELTER,
            self::STORE,
            self::TAVERN => Season::SUMMER,

            self::BARN,
            self::BLACKSMITH,
            self::FAIR,
            self::FORGE,
            self::GOLDSMITH,
            self::INN,
            self::SAWMILL,
            self::SCULPTOR,
            self::STONEYARD,
            self::TIMBERYARD,
            self::WAINWRIGHT,
            self::WELL => Season::FALL,

            self::APOTHECARY,
            self::CRAFTSMANSGUILD,
            self::JEWELLER,
            self::KEYGUILD,
            self::KEYMARKET,
            self::KEYTHEDRAL,
            self::MERCERSGUILD,
            self::SCHOLAR,
            self::SCRIBES,
            self::VILLAGEHALL,
            self::WATERMILL,
            self::WINDMILL => Season::WINTER,

            default => $this->unflip() !== null ? $this->unflip()->season() : null,
        };
    }

    public function isBoat(): bool
    {
        return match ($this) {
            self::BOAT1A,
            self::BOAT1B,
            self::BOAT2A,
            self::BOAT2B,
            self::BOAT3A,
            self::BOAT3B,
            self::BOAT4A,
            self::BOAT4B,
            self::KEYFLOWER,
            self::SEABASTION,
            self::SEABREESE,
            self::FLIPPER,
            self::IANVINCIBLE,
            self::WHITEWIND,
            self::KEYFLOWER_U,
            self::SEABASTION_U,
            self::SEABREESE_U,
            self::FLIPPER_U,
            self::IANVINCIBLE_U,
            self::WHITEWIND_U => true,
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
            self::KEYFLOWER => 7,
            self::SEABASTION => 6,
            self::SEABREESE => 6,
            self::FLIPPER => 5,
            self::IANVINCIBLE => 5,
            self::WHITEWIND => 4,

            self::KEYFLOWER_U => 3,
            self::SEABASTION_U => 0,
            self::SEABREESE_U => 4,
            self::FLIPPER_U => 2,
            self::IANVINCIBLE_U => 3,
            self::WHITEWIND_U => 4,
            default => 0,
        };
    }

    public function cargoCapacity(): int
    {
        return match ($this) {
            self::KEYFLOWER => 1,
            self::SEABASTION => 2,
            self::SEABREESE => 1,
            self::FLIPPER => 2,
            self::IANVINCIBLE => 1,
            self::WHITEWIND => 2,

            self::KEYFLOWER_U => 2,
            self::SEABASTION_U => 0,
            self::SEABREESE_U => 1,
            self::FLIPPER_U => 2,
            self::IANVINCIBLE_U => 1,
            self::WHITEWIND_U => 1,
            default => 0,
        };
    }

    public function flipsIn(Season $season): bool
    {
        return match ($this) {
            self::KEYFLOWER => $season == Season::FALL,
            self::SEABASTION => $season == Season::WINTER,
            self::SEABREESE => $season == Season::SUMMER,
            self::FLIPPER => $season == Season::FALL,
            self::IANVINCIBLE => $season == Season::FALL,
            self::WHITEWIND => $season == Season::FALL,
            default => false,
        };
    }

    public function edge(Direction $dir): EdgeType
    {
        return $this->edges()[$dir->value - 1];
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
            foreach (self::cases() as $other) {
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
            self::HOME1, self::HOME1_U => clienttranslate("Home 1"),
            self::HOME2, self::HOME2_U => clienttranslate("Home 2"),
            self::HOME3, self::HOME3_U => clienttranslate("Home 3"),
            self::HOME4, self::HOME4_U => clienttranslate("Home 4"),
            self::HOME5, self::HOME5_U => clienttranslate("Home 5"),
            self::HOME6, self::HOME6_U => clienttranslate("Home 6"),

            // spring
            self::ALEHOUSE, self::ALEHOUSE_U => clienttranslate("Alehouse"),
            self::APPRENTICEHALL, self::APPRENTICEHALL_U => clienttranslate("Apprentice hall"),
            self::GOLDMINE, self::GOLDMINE_U => clienttranslate("Goldmine"),
            self::KEYMINE, self::KEYMINE_U => clienttranslate("Keymine"),
            self::KEYSTONEQUARRY, self::KEYSTONEQUARRY_U => clienttranslate("Keystone quarry"),
            self::KEYWOOD, self::KEYWOOD_U => clienttranslate("Keywood"),
            self::MINER, self::MINER_U => clienttranslate("Miner"),
            self::PEDDLAR, self::PEDDLAR_U => clienttranslate("Peddlar"),
            self::QUARRYMAN, self::QUARRYMAN_U => clienttranslate("Quarryman"),
            self::STABLE, self::STABLE_U => clienttranslate("Stable"),
            self::WOODCUTTER, self::WOODCUTTER_U => clienttranslate("Woodcutter"),
            self::WORKSHOP, self::WORKSHOP_U => clienttranslate("Workshop"),

            // summer
            self::BREWER, self::BREWER_U => clienttranslate("Brewer"),
            self::CARPENTER, self::CARPENTER_U => clienttranslate("Carpenter"),
            self::FARRIER, self::FARRIER_U => clienttranslate("Farrier"),
            self::HIRINGFAIR, self::HIRINGFAIR_U => clienttranslate("Hiring fair"),
            self::MASON, self::MASON_U => clienttranslate("Mason"),
            self::SMELTER, self::SMELTER_U => clienttranslate("Smelter"),
            self::STORE, self::STORE_U => clienttranslate("Store"),
            self::TAVERN, self::TAVERN_U => clienttranslate("Tavern"),

            // fall tiles
            self::BARN, self::BARN_U => clienttranslate("Barn"),
            self::BLACKSMITH, self::BLACKSMITH_U => clienttranslate("Blacksmith"),
            self::FAIR, self::FAIR_U => clienttranslate("Fair"),
            self::FORGE, self::FORGE_U => clienttranslate("Forge"),
            self::GOLDSMITH, self::GOLDSMITH_U => clienttranslate("Goldsmith"),
            self::INN, self::INN_U => clienttranslate("Inn"),
            self::SAWMILL, self::SAWMILL_U => clienttranslate("Sawmill"),
            self::SCULPTOR, self::SCULPTOR_U => clienttranslate("Sculptor"),
            self::STONEYARD, self::STONEYARD_U => clienttranslate("Stoneyard"),
            self::TIMBERYARD, self::TIMBERYARD_U => clienttranslate("Timberyard"),
            self::WAINWRIGHT, self::WAINWRIGHT_U => clienttranslate("Wainwright"),
            self::WELL, self::WELL_U => clienttranslate("Well"),

            // winter
            self::APOTHECARY => clienttranslate("Apothecary"),
            self::CRAFTSMANSGUILD => clienttranslate("Craftsmen's guild"),
            self::JEWELLER => clienttranslate("Jeweller"),
            self::KEYGUILD => clienttranslate("Key guild"),
            self::KEYMARKET => clienttranslate("Key market"),
            self::KEYTHEDRAL => clienttranslate("Keythedral"),
            self::MERCERSGUILD => clienttranslate("Mercer's guild"),
            self::SCHOLAR => clienttranslate("Scholar"),
            self::SCRIBES => clienttranslate("Scribes"),
            self::VILLAGEHALL => clienttranslate("Village hall"),
            self::WATERMILL => clienttranslate("Watermill"),
            self::WINDMILL => clienttranslate("Windmill"),

            // boats
            self::BOAT1A => clienttranslate("Boat 1a"),
            self::BOAT1B => clienttranslate("Boat 1b"),
            self::BOAT2A => clienttranslate("Boat 2a"),
            self::BOAT2B => clienttranslate("Boat 2b"),
            self::BOAT3A => clienttranslate("Boat 3a"),
            self::BOAT3B => clienttranslate("Boat 3b"),
            self::BOAT4A => clienttranslate("Boat 4a"),
            self::BOAT4B => clienttranslate("Boat 4b"),
            self::KEYFLOWER, self::KEYFLOWER_U => clienttranslate("Keyflower"),
            self::SEABASTION, self::SEABASTION_U => clienttranslate("Sea Bastion"),
            self::SEABREESE, self::SEABREESE_U => clienttranslate("Sea Breese"),
            self::FLIPPER, self::FLIPPER_U => clienttranslate("Flipper"),
            self::IANVINCIBLE, self::IANVINCIBLE_U => clienttranslate("Invincible"),
            self::WHITEWIND, self::WHITEWIND_U => clienttranslate("Whitewind"),

            // FIXME: how to translate these?
            self::TURN_ORDER_2 => clienttranslate("Turn order 1a"),
            self::TURN_ORDER_3 => clienttranslate("Turn order 2a"),
            self::TURN_ORDER_36 => clienttranslate("Turn order 1b"),
            self::TURN_ORDER_4 => clienttranslate("Turn order 3a"),
            self::TURN_ORDER_46 => clienttranslate("Turn order 2b"),
            self::TURN_ORDER_56A => clienttranslate("Turn order 3b"),
            self::TURN_ORDER_56B => clienttranslate("Turn order 4"),
        };
    }

    public function marshal(): string
    {
        return $this->value;
    }
}
