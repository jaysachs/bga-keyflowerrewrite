<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class TestBase extends TestCase
{
    protected function assertThrows(Closure $c, ?string $expectedMessage = null): void {
        try {
            $c();
            $this->assertFalse(false, "no exception thrown (expected msg {$expectedMessage})");
        } catch (InvalidArgumentException $e) {
            if ($expectedMessage) {
                $this->assertEquals($expectedMessage, $e->getMessage(), "exception thrown but not expected message");
            } else {
                $this->assertTrue(true, "exception thrown");
            }
        }
    }

    /**  @param array<mixed> $a */
    protected function assertAllTrue(array $a, \Closure $c, string $msg): void {
        $this->assertTrue(self::allTrue($a, $c), $msg);
    }

    /** @param array<mixed> $a */
    protected static function allTrue(array $a, \Closure $c): bool {
        return array_reduce($a, fn ($carry, $t) => $carry && $c($t), true);
    }


}
