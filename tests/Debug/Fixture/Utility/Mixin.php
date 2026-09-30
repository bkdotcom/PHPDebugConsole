<?php

namespace bdk\Test\Debug\Fixture\Utility;

/**
 * @property string $magic magic prop
 *
 * @method bool magicMethod(bool $param) I'm a magic method
 */
class Mixin
{
    /** @var string Defined in Mixin */
    public $foo = 'foo';

    /** @var string Defined in Mixin */
    public $bibbidi = 'foo';

    protected $bar = 'bar';

    private $baz = 'baz';

    /**
     * I'm a public method
     *
     * Defined in Mixin
     *
     * @return bool
     */
    public function eat()
    {
        return true;
    }

    /**
     * I'm a public method
     *
     * Defined in Mixin
     *
     * @return bool
     */
    public function live()
    {
        return true;
    }

    /**
     * I'm a protected method
     *
     * @return bool
     */
    protected function pray()
    {
        return true;
    }

    /**
     * I'm a private method
     *
     * @return bool
     */
    private function love()
    {
        return true;
    }
}
