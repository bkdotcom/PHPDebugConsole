<?php

namespace bdk\Test\Table\Fixture;

class Stringable
{
    private $message;

    public $foo = 'foo';

    public $bar = 'bar';

    public function __construct($message)
    {
        $this->message = $message;
    }

    public function __toString()
    {
        return $this->message;
    }
}
