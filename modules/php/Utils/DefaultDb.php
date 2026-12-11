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

namespace Bga\Games\keyflowerrewrite\Utils;

use \Bga\GameFramework\Table;

class DefaultDb implements Db
{

    public function __construct() {}

    /** @return array<int|string,array<string,string>> */
    public function getCollectionFromDB(string $sql): array
    {
        /** @phpstan-ignore return.type */
        return Table::getCollectionFromDB($sql);
    }

    /** @return list<array<string,string>> */
    #[\Override]
    public function getObjectList(string $sql): array
    {
        /** @phpstan-ignore return.type */
        return Table::getObjectListFromDB($sql, false);
    }

    /** @return list<string> */
    #[\Override]
    public function getSingleFieldList(string $sql): array
    {
        /** @phpstan-ignore return.type */
        return Table::getObjectListFromDB($sql, true);
    }

    #[\Override]
    public function execute(string $sql): void
    {
        Table::DbQuery($sql);
    }
}
