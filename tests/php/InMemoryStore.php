<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    AllGameData,
    PersistentStore,
};

class InMemoryStore implements PersistentStore {

    function __construct(public AllGameData $allData = new AllGameData([], null)) {}

    #[Override]
    public function readAllData(): AllGameData
    {
        return $this->allData;
    }

    #[Override]
    public function saveAllData(AllGameData $data): void
    {
        /** @phpstan-ignore assign.propertyType */
        $this->allData = unserialize(serialize($data));
    }
}
