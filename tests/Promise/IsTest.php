<?php

namespace bdk\Test\Promise;

use bdk\Promise;
use bdk\Promise\FulfilledPromise;
use bdk\Promise\TestIs;
use bdk\Promise\RejectedPromise;
use PHPUnit\Framework\TestCase;

/**
 * @covers bdk\Promise\TestIs
 */
class IsTest extends TestCase
{
    public function testKnowsIfFulfilled()
    {
        $p = new FulfilledPromise(null);

        $this->assertTrue(TestIs::fulfilled($p));
        $this->assertFalse(TestIs::rejected($p));

        $this->assertTrue(Promise::isFulfilled($p));
        $this->assertFalse(Promise::isRejected($p));

        $this->assertTrue($p->isFulfilled());
        $this->assertFalse($p->isRejected());
    }

    public function testKnowsIfRejected()
    {
        $p = new RejectedPromise(null);

        $this->assertTrue(TestIs::rejected($p));
        $this->assertFalse(TestIs::fulfilled($p));

        $this->assertTrue(Promise::isRejected($p));
        $this->assertFalse(Promise::isFulfilled($p));

        $this->assertTrue($p->isRejected());
        $this->assertFalse($p->isFulfilled());
    }

    public function testKnowsIfSettled()
    {
        $p = new RejectedPromise(null);

        $this->assertTrue(TestIs::settled($p));
        $this->assertFalse(TestIs::pending($p));

        $this->assertTrue(Promise::isSettled($p));
        $this->assertFalse(Promise::isPending($p));

        $this->assertTrue($p->isSettled());
        $this->assertFalse($p->isPending());
    }

    public function testKnowsIfPending()
    {
        $p = new Promise();

        $this->assertFalse(TestIs::settled($p));
        $this->assertTrue(TestIs::pending($p));

        $this->assertFalse(Promise::isSettled($p));
        $this->assertTrue(Promise::isPending($p));

        $this->assertFalse($p->isSettled());
        $this->assertTrue($p->isPending());
    }
}
