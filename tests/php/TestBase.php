<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class TestBase extends TestCase
{
    protected function assertThrows(Closure $c, ?string $expectedMessage = null): void {
        $threw = false;
        try {
            $c();
        } catch (Exception $e) {
            $threw = true;
            if ($expectedMessage) {
                $this->assertEquals($expectedMessage, $e->getMessage(), "exception thrown but not expected message");
            } else {
                $this->assertTrue(true, "exception thrown");
            }
        }
        $this->assertTrue($threw, "no exception thrown (expected msg {$expectedMessage})");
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
