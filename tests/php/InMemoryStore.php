<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    AllGameData,
    PersistentStore,
};

class InMemoryStore implements PersistentStore {
    public int $passes = 0;
    private bool $startPlayerAwarded = false;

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

    #[Override]
    public function incPasses(): void
    {
        $this->passes++;
    }

    #[Override]
    public function numPasses(): int
    {
        return $this->passes;
    }
    #[Override]
    public function clearPasses(): void
    {
        $this->passes = 0;
    }

    #[Override]
    public function setStartPlayerAwarded(bool $awarded): void
    {
        $this->startPlayerAwarded = $awarded;
    }

    #[Override]
    public function getStartPlayerAwarded(): bool
    {
        return $this->startPlayerAwarded;
    }
}
