<?php

namespace bdk\Test\Utility\Fixture;

use bdk\Test\Debug\Fixture\SomeInterface;

/**
 * {@inheritDoc}
 */
class PhpDocImplements implements SomeInterface
{
    /**
     * $someProperty summary
     *
     * @var string $someProperty desc
     */
    public $someProperty = 'St. James Place';

    /**
     * {@inheritDoc}
     */
    public function someMethod()
    {
    }

    /**
     * {@inheritDoc}
     *
     * @return \Ding\Dang
     */
    public function someMethod2()
    {
    }

    /**
     * PhpDocImplements summary
     *
     * PhpDocImplements desc
     */
    public function someMethod3()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function someMethod4()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function someMethod5()
    {
    }
}
