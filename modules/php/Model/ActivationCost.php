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


enum ActivationCost: string {
    case WORKER_RED = "workerred";
    case WORKER_BLUE = "workerblue";
    case WORKER_YELLOW = "workeryellow";
    case WORKER_ANY = "workerany";

    case SKILL_PICKAXE = "skillpickaxe";
    case SKILL_SAW = "skillsaw";
    case SKILL_ANVIL = "skillanvil";
    case SKILL_ANY = "skillany";

    case NONE = "none";

    public function workerColor(): WorkerColor {
        return match ($this) {
            self::WORKER_BLUE => WorkerColor::BLUE,
            self::WORKER_RED => WorkerColor::RED,
            self::WORKER_YELLOW => WorkerColor::YELLOW,
            self::WORKER_ANY => WorkerColor::ONE,
            default => WorkerColor::NONE
        };
    }

    public function skillType(): SkillType {
        return match ($this) {
            self::SKILL_ANVIL => SkillType::ANVIL,
            self::SKILL_PICKAXE => SkillType::PICKAXE,
            self::SKILL_SAW => SkillType::SAW,
            self::SKILL_ANY => SkillType::ANY,
            default => SkillType::NONE
        };
    }
}