<?php

namespace bdk\Debug\Collector;

use bdk\Debug;
use bdk\Proxy\ListenerInterface;
use bdk\PubSub\Event;
use Exception;

/**
 * Base ProxyListener class.. Consistently handle afterCall method
 */
abstract class AbstractProxyListener implements ListenerInterface
{
    /** @var array arguments passed to method */
    protected $arguments = [];

    /** @var Debug */
    protected $debug;

    /** @var Exception|null */
    protected $exception = null;

    /**
     * Information about the current method call, including memory usage and timestamp.
     *
     * example: ['memoryStart' => 12345, 'timeStart' => 1656657586.4849].
     *
     * @var array<string,mixed>
     */
    protected $initValues = array();

    /** @var array<string,mixed> */
    protected $options = array(
        'channelKey' => 'unnamedProxy',
        'channelOptions' => array(),
    );

    /** @var object */
    protected $proxy;

    /** @var mixed method return value */
    protected $result = null;

    /** @var object */
    protected $subject;

    /**
     * Constructor
     *
     * @param Debug|null $debug   (optional) Debug instance
     * @param array      $options (optional) debug & listener options
     */
    public function __construct($debug = null, array $options = array())
    {
        $this->options = \array_merge(array(
            'channelKey' => null,
            'channelOptions' => array(),
        ), $this->options, $options);
        if (!$debug) {
            $debug = Debug::getChannel($this->options['channelKey'], $this->options['channelOptions']);
        } elseif ($debug === $debug->rootInstance) {
            $debug = $debug->getChannel($this->options['channelKey'], $this->options['channelOptions']);
        }
        $this->debug = $debug;
    }

    /**
     * {@inheritDoc}
     */
    public function afterCall($methodName, array $arguments, $result, array $initValues, $exception = null)
    {
        $listenerMethod = 'afterCall' . \str_replace(' ', '', \ucwords(\str_replace('_', ' ', $methodName)));
        if (\method_exists($this, $listenerMethod)) {
            $this->arguments = $arguments;
            $this->exception = $exception;
            $this->initValues = $initValues;
            $this->result = $result;
            $this->$listenerMethod();
            return $this->result;
        }
        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function init($subject, $proxy)
    {
        $this->subject = $subject;
        $this->proxy = $proxy;
        $this->debug->eventManager->subscribe(Debug::EVENT_OUTPUT, [$this, 'onDebugOutput'], 1);
    }

    /**
     * Debug::EVENT_OUTPUT subscriber
     *
     * Override me
     *
     * @param Event $event Event instance
     *
     * @return void
     */
    public function onDebugOutput(Event $event)
    {
    }
}
