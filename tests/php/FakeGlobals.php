<?php

declare(strict_types=1);

use Bga\GameFramework\Db\Globals;


final class FakeGlobals extends Globals {
    /** @var array<string,mixed> */
    private array $values = [];

    #[Override]
    public function set(string $name, mixed $value): void
    {
        $this->values[$name] = $value;
    }

    #[Override]
    public function get(string $name, mixed $defaultValue = null, ?string $class = null): mixed
    {
        return $this->values[$name] ?? $defaultValue;
    }
}
