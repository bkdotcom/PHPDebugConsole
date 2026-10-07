<?php

namespace bdk\Test\Debug\Fixture\Utility;

/**
 * I'm a class comment with the mixin tag
 *
 * @property array $things a bunch of things
 *
 * @mixin \bdk\Test\Debug\Fixture\Utility\Mixin
 */
class PhpDocMixinTag
{
    /** @var string Defined in PhpDocMixinTag */
    public $bibbidi = 'foo';

    protected $bobbidi = 'bar';

    private $boo = 'baz';

    /**
     * I'm a public method
     *
     * @return bool
     */
    public function live()
    {
        return true;
    }

    /**
     * I'm a public method
     *
     * @return bool
     */
    protected function perish()
    {
        return true;
    }

    /**
     * I'm a private method
     *
     * @return bool
     */
    private function repeat()
    {
        return true;
    }
}
