<?php

declare(strict_types=1);

use PHPUnit\Framework\ExpectationFailedException;

class TestException extends Exception {}

class TestBaseTest extends TestBase {
    public function testAssertThrows_exception(): void {
        $this->assertThrows(function () { throw new TestException("here"); } );
    }

    public function testAssertThrows_exception_message(): void {
        $this->assertThrows(function () { throw new TestException("here"); }, "here");
    }

    public function testAssertThrows_noException(): void {
        $fellThrough = false;
        try {
            $this->assertThrows(fn () => 3);
            $fellThrough = true;
        } catch (ExpectationFailedException $e) {
            // OK
        }
        $this->assertFalse($fellThrough, "assertThrows should have failed");
    }
}
