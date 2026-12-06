<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Model\{
    ActivationPayment,
    AllGameData,
    MarketLot,
    PersistentStore,
    ProductionResult,
    VillageTile,
    WorkerGroup
};

class InMemoryStore implements PersistentStore {
    public int $passes = 0;
    private bool $startPlayerAwarded = false;

    function __construct(public AllGameData $allData = new AllGameData([], null)) {}

    public function readAllData(): AllGameData
    {
        return $this->allData;
    }

    public function saveAllData(AllGameData $data): void
    {
        /** @phpstan-ignore assign.propertyType */
        $this->allData = unserialize(serialize($data));
    }

    #[Override]
    public function updateBidWorkerLocations(int $player_id, MarketLot $bidTile, WorkerGroup $newBid): void
    {
    }

    public function updateActivation(
        int $player_id,
        int $tile_id,
        int $activationPos,
        WorkerGroup $group,
        ProductionResult $productionResult,
        ActivationPayment $payment,
        ?VillageTile $destTile): void
    {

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

    public function setStartPlayerAwarded(bool $awarded): void
    {
        $this->startPlayerAwarded = $awarded;
    }

    public function getStartPlayerAwarded(): bool
    {
        return $this->startPlayerAwarded;
    }
}
