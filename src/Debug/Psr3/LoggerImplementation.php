<?php

/**
 * @package   bdk/debug
 * @author    Brad Kent <bkfake-github@yahoo.com>
 * @license   http://opensource.org/licenses/MIT MIT
 * @copyright 2014-2026 Brad Kent
 * @since     3.6
 */

namespace bdk\Debug\Psr3;

use bdk\Debug;
use bdk\Debug\LogEntry;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use Stringable;

/**
 * PSR-3 Logger implementation
 *
 * LoggerInterface methods without implementing LoggerInterface / strict signatures
 * This class can be used in conjunction with proxy to support LoggerInterface v1 - v3
 */
class LoggerImplementation
{
    /** @var Debug */
    protected $debug;

    /** @var array<string,mixed> */
    protected $cfg = array(
        // phpcs:ignore SlevomatCodingStandard.Arrays.AlphabeticallySortedByKeys.IncorrectKeyOrder
        'levelMap' => array(
            LogLevel::EMERGENCY => 'error',
            LogLevel::ALERT => 'alert',
            LogLevel::CRITICAL => 'error',
            LogLevel::ERROR => 'error',
            LogLevel::WARNING => 'warn',
            LogLevel::NOTICE => 'warn',
            LogLevel::INFO => 'info',
            LogLevel::DEBUG => 'log',
        ),
    );

    /**
     * Constructor
     *
     * @param Debug|null $debug Debug instance
     *
     * @SuppressWarnings(PHPMD.StaticAccess)
     */
    public function __construct($debug = null)
    {
        \bdk\Utility\PhpType::assertType($debug, 'bdk\Debug|null', 'debug');

        if (!$debug) {
            $debug = Debug::getInstance();
        }
        $this->debug = $debug;
        $this->cfg = $debug->arrayUtil->mergeDeep(
            $this->cfg,
            $debug->getCfg('psr3', Debug::CONFIG_DEBUG) ?: array()
        );
        $debug->backtrace->addInternalClass([
            'Monolog\\Logger',
            'Psr_Log_LoggerInterfaceProxy',
        ]);
    }

    /**
     * System is unusable.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function emergency($message, array $context = [])
    {
        $this->log(LogLevel::EMERGENCY, $message, $context);
    }

    /**
     * Action must be taken immediately.
     *
     * Example: Entire website down, database unavailable, etc. This should
     * trigger the SMS alerts and wake you up.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function alert($message, array $context = [])
    {
        $this->log(LogLevel::ALERT, $message, $context);
    }

    /**
     * Critical conditions.
     *
     * Example: Application component unavailable, unexpected exception.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function critical($message, array $context = [])
    {
        $this->log(LogLevel::CRITICAL, $message, $context);
    }

    /**
     * Runtime errors that do not require immediate action but should typically
     * be logged and monitored.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function error($message, array $context = [])
    {
        $this->log(LogLevel::ERROR, $message, $context);
    }

    /**
     * Exceptional occurrences that are not errors.
     *
     * Example: Use of deprecated APIs, poor use of an API, undesirable things
     * that are not necessarily wrong.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function warning($message, array $context = [])
    {
        $this->log(LogLevel::WARNING, $message, $context);
    }

    /**
     * Normal but significant events.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function notice($message, array $context = [])
    {
        $this->log(LogLevel::NOTICE, $message, $context);
    }

    /**
     * Interesting events.
     *
     * Example: User logs in, SQL logs.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function info($message, array $context = [])
    {
        $this->log(LogLevel::INFO, $message, $context);
    }

    /**
     * Detailed debug information.
     *
     * @param string|Stringable $message Message to log
     * @param array             $context Message substitution values and other values
     *
     * @return void
     */
    public function debug($message, array $context = [])
    {
        $this->log(LogLevel::DEBUG, $message, $context);
    }

    /**
     * Logs with an arbitrary level.
     *
     * @param string            $level   One of the LogLevel constants
     * @param string|Stringable $message Message to log
     * @param array             $context Any extraneous information that does not fit well in a string and/or message substitution values
     *
     * @return void
     *
     * @throws InvalidArgumentException
     */
    public function log($level, $message, array $context = [])
    {
        $this->assertValidLevel($level);
        /*
            Check if logging exception
        */
        if ($this->handleException($level, $context)) {
            return;
        }
        /*
            Lets create a LogEntry obj to pass around
        */
        $logEntry = new LogEntry(
            $this->debug,
            $this->cfg['levelMap'][$level],
            [
                (string) $message,
                $context,
            ],
            array(
                'psr3level' => $level,
            )
        );
        $this->setMeta($logEntry);
        $this->setArgs($logEntry);
        $args = $logEntry['args'];
        $args[] = $this->debug->meta($logEntry['meta']);
        \call_user_func_array(
            [$logEntry->getSubject(), $logEntry['method']],
            $args
        );
    }

    /**
     * Check if level is valid
     *
     * @param mixed $level debug level
     *
     * @return void
     *
     * @throws InvalidArgumentException
     */
    protected function assertValidLevel($level)
    {
        if (\in_array($level, $this->validLevels(), true) === false) {
            throw new InvalidArgumentException($this->debug->i18n->trans('psr3.invalid-level', array(
                'level' => $level,
            )));
        }
    }

    /**
     * Checks if table data was passed in context and convert logEntry to table
     *
     * @param LogEntry $logEntry LogEntry instance
     * @param array    $context  Context values
     *
     * @return void
     */
    private function checkTableContext(LogEntry $logEntry, $context)
    {
        if (
            \in_array($logEntry['method'], ['info', 'log'], true)
            && isset($context['table'])
            && \is_array($context['table'])
        ) {
            /*
                context['table'] is table data
                context may contain other meta values
            */
            $caption = $logEntry['args'][0];
            $logEntry['args'] = [$context['table']];
            $logEntry['method'] = 'table';
            $logEntry->setMeta('caption', $caption);
            $meta = \array_intersect_key($context, \array_flip([
                'caption',
                'columns',
                'sortable',
                'totalCols',
            ]));
            $logEntry->setMeta($meta);
        }
    }

    /**
     * Handle as exception if Error or Exception attached to context
     *
     * @param string $level   Psr3 log level
     * @param array  $context log entry context
     *
     * @return bool whether handled as exception
     */
    protected function handleException($level, $context)
    {
        if (!isset($context['exception'])) {
            return false;
        }
        if (!$this->debug->php->isThrowable($context['exception'])) {
            return false;
        }
        $fatalLevels = [
            LogLevel::EMERGENCY,
            LogLevel::ALERT,
            LogLevel::CRITICAL,
            LogLevel::ERROR,
        ];
        if (\in_array($level, $fatalLevels, true) === false) {
            return false;
        }
        $exception = $context['exception'];
        $method = $this->cfg['levelMap'][$level];
        $this->debug->{$method}($exception);
        return true;
    }

    /**
     * Interpolates message and context.
     * Switches to table if context['table'] is set
     *
     * @param LogEntry $logEntry LogEntry instance
     *
     * @return void
     */
    private function setArgs(LogEntry $logEntry)
    {
        list($message, $context) = $logEntry['args'];
        $placeholders = [];
        $args = [
            $this->debug->stringUtil->interpolate($message, $context, $placeholders),
        ];
        if (\is_array($context)) {
            // remove interpolated values from context
            $context = \array_diff_key($context, \array_flip($placeholders));
            $this->checkTableContext($logEntry, $context);
            if ($logEntry['method'] === 'table') {
                return;
            }
        }
        if ($context) {
            $args[] = $context;
            $logEntry->setMeta('glue', ', ');
            $logEntry->setMeta('cfg', array(
                'maxDepth' => 6,
                'methodCollect' => false,
            ));
        }
        $logEntry['args'] = $args;
    }

    /**
     * Extract potential meta values from context array
     *
     * @param LogEntry $logEntry LogEntry instance
     *
     * @return void
     */
    private function setMeta(LogEntry $logEntry)
    {
        list($message, $context) = $logEntry['args'];
        $meta = \array_intersect_key($context, \array_flip(['channel', 'file', 'line']));
        // remove meta from context
        $context = \array_diff_key($context, $meta);
        $logEntry->setMeta($meta);
        $logEntry['args'] = [
            $message,
            $context,
        ];
    }

    /**
     * Get list of valid levels
     *
     * @return array list of levels
     */
    protected function validLevels()
    {
        return [
            LogLevel::EMERGENCY,
            LogLevel::ALERT,
            LogLevel::CRITICAL,
            LogLevel::ERROR,
            LogLevel::WARNING,
            LogLevel::NOTICE,
            LogLevel::INFO,
            LogLevel::DEBUG,
        ];
    }
}
