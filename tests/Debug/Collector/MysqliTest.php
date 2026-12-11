<?php

namespace bdk\Test\Debug\Collector;

use bdk\Debug;
use bdk\Debug\Collector\MySqli;
use bdk\Debug\LogEntry;
use bdk\Test\Debug\DebugTestFramework;
use bdk\Utility\Reflection;

/**
 * Test Mysqli debug collector
 *
 * @covers \bdk\Debug\Abstraction\AbstractObject
 * @covers \bdk\Debug\Abstraction\Object\Subscriber
 * @covers \bdk\Debug\Collector\MySqli
 * @covers \bdk\Debug\Collector\AbstractProxyListener
 * @covers \bdk\Debug\Collector\MySqliProxyListener
 * @covers \bdk\Debug\Collector\MySqli\MySqliStmt
 * @covers \bdk\Debug\Collector\StatementInfo
 * @covers \bdk\Debug\Collector\StatementInfoLogger
 * @covers \bdk\Debug\Plugin\ProxyHooks
 * @covers \bdk\Utility\Sql
 */
class MysqliTest extends DebugTestFramework
{
    private static $client;
    private static $error = false;

    /**
     * setUp is executed before each test
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        Reflection::propSet('bdk\Debug\Collector\StatementInfoLogger', 'id', 0);
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $createDb = <<<'EOD'
        CREATE DATABASE IF NOT EXISTS `test`
        /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */
EOD;
        $createTable = <<<'EOD'
        CREATE TABLE IF NOT EXISTS bob (
            k INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            v BLOB,
            t char(32) NOT NULL,
            e datetime NULL DEFAULT NULL,
            ct INT NULL DEFAULT 0
        )
EOD;

        $error = false;
        \set_error_handler(static function ($errType, $errMsg, $file, $line) use (&$error) {
            $error = true;
            echo \sprintf('Error %s - %s:%s', $errMsg, $file, $line) . "\n";
            \bdk\Debug::varDump('backtrace', \debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
        });
        try {
            self::$client = new MySqli(
                \getenv('MYSQL_HOST'),
                \getenv('MYSQL_USERNAME'),
                \getenv('MYSQL_PASSWORD') ?: null,
                \getenv('MYSQL_DATABASE'),
                \getenv('MYSQL_PORT')
            );
        } catch (\Exception $e) {
            $error = true;
            echo \sprintf(
                '%s: Exception: %s - %s:%s',
                __METHOD__,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ) . "\n";
            echo $e->getTraceAsString() . "\n";
        }

        \restore_error_handler();

        if ($error) {
            self::$error = true;
            return;
        }

        self::$client->query($createDb);
        self::$client->query($createTable);

        \bdk\Utility\Reflection::propSet('bdk\\Debug\\Collector\\StatementInfoLogger', 'constants', array());
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        if (self::$client) {
            $debug = Debug::getInstance();
            $debug->getChannel('MySqli')
                ->eventManager->unsubscribe(Debug::EVENT_OUTPUT, array(self::$client, 'onDebugOutput'));
        }
    }

    /**
     * @doesNotPerformAssertions
     */
    public function testConstruct()
    {
        self::assertPhpClient();

        $client1 = new MySqli(
            \getenv('MYSQL_HOST'),
            \getenv('MYSQL_USERNAME'),
            \getenv('MYSQL_PASSWORD') ?: null,
            \getenv('MYSQL_DATABASE'),
            \getenv('MYSQL_PORT')
        );
        $this->debug->getChannel('MySqli')
            ->eventManager->unsubscribe(Debug::EVENT_OUTPUT, array($client1, 'onDebugOutput'));
        // self::assertTrue($client1->connectionAttempted);

        $client2 = new MySqli();
        $this->debug->getChannel('MySqli')
            ->eventManager->unsubscribe(Debug::EVENT_OUTPUT, array($client2, 'onDebugOutput'));
        // self::assertFalse($client2->connectionAttempted);
    }

    public function testAutocommit()
    {
        self::assertPhpClient();

        self::$client->autocommit(false);
        $logEntry = $this->helper->logEntryToArray($this->debug->data->get('log/__end__'));
        self::assertSame(array(
            'method' => 'info',
            'args' => array('autocommit', false),
            'meta' => array(
                'channel' => 'general.mysqli',
            ),
        ), $logEntry);
    }

    public function testExecuteQuery()
    {
        self::assertPhpClient();
        if (PHP_VERSION_ID < 80200) {
            $this->markTestSkipped('execute_query is php 8.2+');
        }
        $result = self::$client->execute_query(
            'INSERT INTO `bob` (`t`, `e`, `ct`) VALUES (?, ?, ?)',
            [
                'brad was here',
                \gmdate('Y-m-d H:i:s'),
                42,
            ]
        );
        self::assertTrue($result);
        $logEntriesExpectJson = <<<EOD
        {
            "statementInfo1" : {
                "method": "groupCollapsed",
                "args": ["INSERT INTO `bob`\u2026"],
                "meta": {
                    "attribs": {"class":[], "id": "statementInfo1"},
                    "boldLabel": false, "channel": "general.mysqli", "icon": "fa fa-database"
                }
            },
            "0": {
                "method": "log",
                "args": [
                    {
                        "attribs": {
                            "class": [
                                "highlight",
                                "language-sql",
                                "no-quotes"
                            ]
                        },
                        "brief": false,
                        "contentType": "application\/sql",
                        "debug": "\u0000debug\u0000",
                        "prettified": true,
                        "prettifiedTag": false,
                        "type": "string",
                        "typeMore": null,
                        "value": "INSERT INTO `bob` (`t`, `e`, `ct`) \\nVALUES \\n  (?, ?, ?)"
                    }
                ],
                "meta": {
                    "attribs": {"class": ["no-indent"]},
                    "channel": "general.mysqli"
                }
            },
            "1": {
                "method": "log",
                "args": ["parameters", [
                    "brad was here",
                    "%s",
                    42
                ]],
                "meta": {"channel": "general.mysqli"}
            },
            "2": {
                "method": "time",
                "args": ["duration: %s"],
                "meta": {"channel": "general.mysqli"}
            },
            "3": {
                "method": "log",
                "args": ["Memory usage", "%s"],
                "meta": {"channel": "general.mysqli"}
            },
            "4": {
                "method": "log",
                "args": ["rowCount", 1],
                "meta": {"channel": "general.mysqli"}
            },
            "5": {
                "method": "groupEnd",
                "args": [],
                "meta": {"channel": "general.mysqli"}
            }
        }
EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries());
    }

    public function testMultiQuery()
    {
        self::assertPhpClient();

        $query = 'SELECT CURRENT_USER();';
        $query .= 'SELECT `t` from `bob` LIMIT 10';

        self::$client->multi_query($query);
        $file = __FILE__;
        $line = __LINE__ - 2;
        do {
            $result = self::$client->store_result();
            if ($result) {
                while ($result->fetch_row()) {
                    // printf("%s\n", $row[0]);
                }
            }
        } while (self::$client->more_results() && self::$client->next_result());

        $logEntriesExpectJson = <<<EOD
        {
            "statementInfo1": {
                "method": "groupCollapsed",
                "args": ["SELECT CURRENT_USER();SELECT `t` from `bob`\u2026"],
                "meta": {
                    "attribs": {"class":[], "id": "statementInfo1"},
                    "boldLabel": false, "channel": "general.mysqli", "icon": "fa fa-database"
                }
            },
            "0": {
                "method": "log",
                "args": [
                    {
                        "attribs": {
                            "class": [
                                "highlight",
                                "language-sql",
                                "no-quotes"
                            ]
                        },
                        "brief": false,
                        "contentType": "application\/sql",
                        "debug": "\u0000debug\u0000",
                        "prettified": true,
                        "prettifiedTag": false,
                        "type": "string",
                        "typeMore": null,
                        "value": "SELECT \\n  CURRENT_USER(); \\nSELECT \\n  `t` \\nfrom \\n  `bob` \\nLIMIT \\n  10"
                    }
                ],
                "meta": {
                    "attribs": {"class": ["no-indent"] },
                    "channel": "general.mysqli"
                }
            },
            "1": {
                "method": "time",
                "args": ["duration: %s"],
                "meta": {"channel": "general.mysqli"}
            },
            "2": {
                "method": "log",
                "args": ["Memory usage", "%s"],
                "meta": {"channel": "general.mysqli"}
            },
            "3": {
                "method": "warn",
                "args": [
                    "The %%cSELECT%%c statement has no %%cWHERE%%c clause and could examine many more rows than intended",
                    "font-family:monospace",
                    "",
                    "font-family:monospace",
                    ""
                ],
                "meta": {
                    "channel": "general.mysqli",
                    "file": "{$file}",
                    "line": {$line},
                    "uncollapse": false
                }
            },
            "4": {
                "method": "warn",
                "args": ["%%cLIMIT%%c without %%cORDER BY%%c causes non-deterministic results", "font-family:monospace", "", "font-family:monospace", ""],
                "meta": {
                    "channel": "general.mysqli",
                    "file": "{$file}",
                    "line": {$line},
                    "uncollapse": false
                }
            },
            "5": {
                "method": "groupEnd",
                "args": [],
                "meta": {"channel": "general.mysqli"}
            }
        }
EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries(9));
    }

    public function testDebugMysqliObj()
    {
        $this->debug->log('mysqli', new \mysqli());
        $logEntry = $this->debug->data->get('log/__end__');
        self::assertTrue($logEntry instanceof LogEntry);
    }

    public function testPrepareBindExecute()
    {
        self::assertPhpClient();

        $stmt = self::$client->prepare('INSERT INTO `bob` (`t`, `e`, `ct`) VALUES (?, ?, ?)');
        $stmt->bind_param('ssi', $text, $datetime, $int);
        $text = 'brad was here';
        $datetime = \gmdate('Y-m-d H:i:s');
        $int = 42;
        $stmt->execute();
        $logEntriesExpectJson = <<<'EOD'
        {
            "statementInfo1": {
                "method": "groupCollapsed",
                "args": ["INSERT INTO `bob`\u2026"],
                "meta": {
                    "attribs": {"class":[], "id": "statementInfo1"},
                    "boldLabel": false, "channel": "general.mysqli", "icon": "fa fa-database"
                }
            },
            "0": {
                "method": "log",
                "args": [
                    {"attribs": {"class": ["highlight", "language-sql", "no-quotes"] }, "brief": false, "contentType": "application\/sql", "debug": "\u0000debug\u0000", "prettified": true, "prettifiedTag": false, "type": "string", "typeMore": null, "value": "INSERT INTO `bob` (`t`, `e`, `ct`) \nVALUES \n  (?, ?, ?)"}
                ],
                "meta": {"attribs": {"class": ["no-indent"] }, "channel": "general.mysqli"}
            },
            "1": {
                "method": "table",
                "args": [
                    {
                        "caption": "parameters",
                        "debug": "\u0000debug\u0000",
                        "header": [ "", "value", "type" ],
                        "meta": {
                            "class": null,
                            "columns": [
                                {
                                    "attribs": {
                                        "class": [ "t_key" ],
                                        "scope": "row"
                                    },
                                    "key": "\u0000index\u0000",
                                    "tagName": "th"
                                },
                                { "key": "value" },
                                { "key": "type" }
                            ],
                            "sortable": true
                        },
                        "rows": [
                            [
                                0,
                                "brad was here",
                                "s"
                            ],
                            [
                                1,
                                "%s",
                                "s"
                            ],
                            [
                                2,
                                42,
                                "i"
                            ]
                        ],
                        "type": "table",
                        "value":  null
                    }
                ],
                "meta": {"channel": "general.mysqli"}
            },
            "2": {
                "method": "time",
                "args": ["duration: %s"],
                "meta": {"channel": "general.mysqli"}
            },
            "3": {
                "method": "log",
                "args": ["Memory usage", "%s"],
                "meta": {"channel": "general.mysqli"}
            },
            "4": {
                "method": "log",
                "args": ["rowCount", 1 ],
                "meta": {"channel": "general.mysqli"}
            },
            "5": {
                "method": "groupEnd",
                "args": [],
                "meta": {"channel": "general.mysqli"}
            }
        }
EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries(8));
    }

    public function testRealQuery()
    {
        self::assertPhpClient();

        $success = self::$client->real_query('SELECT * from `bob`');
        $line = __LINE__ - 1;
        if ($success) {
            do {
                $result = self::$client->store_result();
                if ($result) {
                    $result->free();
                }
            } while (self::$client->more_results() && self::$client->next_result());
        }
        $logEntriesExpectJson = <<<EOD
        {
            "statementInfo1": {
                "method": "groupCollapsed",
                "args": ["SELECT * from `bob`"],
                "meta": {
                    "attribs": {"class":[], "id": "statementInfo1"},
                    "boldLabel": false, "channel": "general.mysqli", "icon": "fa fa-database"
                }
            },
            "0": {
                "method": "time",
                "args": ["duration: %s"],
                "meta": {"channel": "general.mysqli"}
            },
            "1": {
                "method": "log",
                "args": ["Memory usage", "%s"],
                "meta": {"channel": "general.mysqli"}
            },
            "2": {
                "method": "warn",
                "args": ["Use %%cSELECT *%%c only if you need all columns from table", "font-family:monospace", ""],
                "meta": {
                    "channel": "general.mysqli",
                    "file": "%s",
                    "line": {$line},
                    "uncollapse": false
                }
            },
            "3": {
                "method": "warn",
                "args": [
                    "The %%cSELECT%%c statement has no %%cWHERE%%c clause and could examine many more rows than intended",
                    "font-family:monospace",
                    "",
                    "font-family:monospace",
                    ""
                ],
                "meta": {
                    "channel": "general.mysqli",
                    "file": "%s",
                    "line": {$line},
                    "uncollapse": false
                }
            },
            "4": {
                "method": "log",
                "args": ["rowCount", -1 ],
                "meta": {"channel": "general.mysqli"}
            },
            "5": {
                "method": "groupEnd",
                "args": [],
                "meta": {"channel": "general.mysqli"}
            }
        }

EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries(9));
    }

    public function testRealConnect()
    {
        self::assertPhpClient();

        $result = self::$client->real_connect(
            \getenv('MYSQL_HOST'),
            \getenv('MYSQL_USERNAME'),
            \getenv('MYSQL_PASSWORD') ?: null,
            \getenv('MYSQL_DATABASE'),
            \getenv('MYSQL_PORT')
        );
        self::assertTrue($result);
    }

    public function testReleaseSavepoint()
    {
        self::assertPhpClient();

        $result1 = self::$client->begin_transaction();
        $result2 = self::$client->savepoint('Sally');
        $logEntry = $this->helper->logEntryToArray($this->debug->data->get('log/__end__'));
        self::assertSame(array(
            'method' => 'info',
            'args' => array('savepoint', 'Sally'),
            'meta' => array(
                'channel' => 'general.mysqli',
            ),
        ), $logEntry);
        $result3 = self::$client->release_savepoint('Sally');
        self::assertTrue($result1);
        self::assertTrue($result2);
        self::assertTrue($result3);

        $result4 = null;
        try {
            $result4 = self::$client->release_savepoint('Sally');
            $line = __LINE__ - 1;
        } catch (\mysqli_sql_exception $e) {
            $line = $e->getLine();
        }
        /*
        if (PHP_VERSION_ID < 70000 || \mysqli_get_client_version() <= 50082) {
            \bdk\Debug::varDump('client version', \mysqli_get_client_version());
            // https://bugs.mysql.com/bug.php?id=26288
            self::assertTrue($result4);
            return;
        }
        self::assertFalse($result4);
        */
        if ($result4 === false) {
            $logEntry = $this->helper->logEntryToArray($this->debug->data->get('log/__end__'));
            self::assertSame(array(
                'method' => 'warn',
                'args' => array('SAVEPOINT Sally does not exist'),
                'meta' => array(
                    'channel' => 'general.mysqli',
                    // 'evalLine' => null,
                    'file' => __FILE__,
                    'line' => $line,
                    'uncollapse' => true,
                ),
            ), $logEntry);
        }
    }

    public function testRollback()
    {
        self::assertPhpClient();

        self::$client->begin_transaction();
        self::$client->query('INSERT INTO `bob` (`t`) VALUES ("rollback test")');
        self::$client->rollback();

        $logEntriesExpectJson = <<<'EOD'
            [
                {
                    "method": "info",
                    "args": ["rollBack"],
                    "meta": {
                        "channel": "general.mysqli",
                        "icon": "fa fa-database"
                    }
                }
            ]
EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries(1));
    }

    /*
    public function testRollbackError()
    {
        self::assertPhpClient();

        $result = self::$client->rollback(0, 'Jimbo');

        $logEntries = $this->getLogEntries(2);
        self::assertFalse($result);
    }
    */

    public function testRollbackName()
    {
        self::assertPhpClient();

        self::$client->begin_transaction(MYSQLI_TRANS_START_READ_WRITE, 'Sally');
        self::$client->rollback(0, 'Sally');
        $line = __LINE__ - 1;
        $logEntries = $this->getLogEntries(2);
        self::assertSame(array(
            array(
                'method' => 'warn',
                'args' => array(
                    'passing $name param to %cmysqli::rollback()%c does not %cROLLBACK TO name%c as you would expect!',
                    'font-family:monospace;',
                    '',
                    'font-family:monospace;',
                    '',
                ),
                'meta' => array(
                    'channel' => 'general.mysqli',
                    // 'evalLine' => null,
                    'file' => __FILE__,
                    'line' => $line,
                    'uncollapse' => true,
                ),
            ),
            /*
            array(
                'method' => 'groupEndValue',
                'args' => array(
                    'return',
                    'rolled back',
                ),
                'meta' => array(
                    'channel' => 'general.mysqli',
                ),
            ),
            */
            array(
                'method' => 'info',
                'args' => array('rollBack'),
                'meta' => array(
                    'channel' => 'general.mysqli',
                    'icon' => 'fa fa-database',
                ),
            ),
        ), $logEntries);
    }

    public function testSavepoint()
    {
        self::assertPhpClient();

        $result = self::$client->savepoint('Sally');
        $result = self::$client->savepoint('Sally');
        self::assertTrue($result);
        $logEntry = $this->helper->logEntryToArray($this->debug->data->get('log/__end__'));
        self::assertSame(array(
            'method' => 'info',
            'args' => array('savepoint', 'Sally'),
            'meta' => array(
                'channel' => 'general.mysqli',
            ),
        ), $logEntry);
    }

    public function testStmtInit()
    {
        self::assertPhpClient();

        if (PHP_VERSION_ID >= 80600) {
            self::markTestSkipped('stmt_init() is deprecated in PHP 8.6+');
        }

        $stmt = self::$client->stmt_init();
        self::assertInstanceOf('bdk\\Debug\\Collector\\MySqli\\MySqliStmt', $stmt);
    }

    public function testTransaction()
    {
        self::assertPhpClient();

        self::$client->begin_transaction();
        self::$client->query('INSERT INTO `bob` (`t`) VALUES ("test")');
        self::$client->commit();

        $logEntriesExpectJson = <<<'EOD'
            {
                "0": {
                    "method": "info",
                    "args": ["begin_transaction"],
                    "meta": {"channel": "general.mysqli", "icon": "fa fa-database"}
                },
                "statementInfo1": {
                    "method": "groupCollapsed",
                    "args": ["INSERT INTO `bob`\u2026"],
                    "meta": {
                        "attribs": {"class":[], "id": "statementInfo1"},
                        "boldLabel": false, "channel": "general.mysqli", "icon": "fa fa-database"
                    }
                },
                "1": {
                    "method": "log",
                    "args": [
                        {
                            "attribs": {
                                "class": ["highlight", "language-sql", "no-quotes"]
                            },
                            "brief": false,
                            "contentType": "application\/sql",
                            "debug": "\u0000debug\u0000",
                            "prettified": true,
                            "prettifiedTag": false,
                            "type": "string",
                            "typeMore": null,
                            "value": "INSERT INTO `bob` (`t`) \nVALUES \n  (\"test\")"
                        }
                    ],
                    "meta": {"attribs": {"class": ["no-indent"] }, "channel": "general.mysqli"}
                },
                "2": {
                    "method": "time",
                    "args": ["duration: %s"],
                    "meta": {"channel": "general.mysqli"}
                },
                "3": {
                    "method": "log",
                    "args": ["Memory usage", "%s"],
                    "meta": {"channel": "general.mysqli"}
                },
                "4": {
                    "method": "log",
                    "args": ["rowCount", 1 ],
                    "meta": {"channel": "general.mysqli"}
                },
                "5": {
                    "method": "groupEnd",
                    "args": [],
                    "meta": {"channel": "general.mysqli"}
                },
                "6": {
                    "method": "info",
                    "args": ["commit"],
                    "meta": {"channel": "general.mysqli", "icon": "fa fa-database"}
                }
            }
EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries(9));
    }

    public function testTransactionNamed()
    {
        self::assertPhpClient();

        self::$client->begin_transaction(MYSQLI_TRANS_START_READ_WRITE, 'Billy');
        self::$client->query('INSERT INTO `bob` (`t`) VALUES ("test")');
        self::$client->commit(0, 'Billy');
        $line = __LINE__ - 1;
        $logEntriesExpectJson = <<<EOD
        {
            "0": {
                "method": "info",
                "args": ["begin_transaction", "Billy"],
                "meta": {
                    "channel": "general.mysqli",
                    "icon": "fa fa-database"
                }
            },
            "statementInfo1": {
                "method": "groupCollapsed",
                "args": ["INSERT INTO `bob`…"],
                "meta": {
                    "attribs": {"class":[], "id": "statementInfo1"},
                    "boldLabel": false,
                    "channel": "general.mysqli",
                    "icon": "fa fa-database"
                }
            },
            "1": {
                "method": "log",
                "args": [
                    {
                        "attribs": {
                            "class": ["highlight", "language-sql", "no-quotes"]
                        },
                        "brief": false,
                        "contentType": "application/sql",
                        "debug": "\u0000debug\u0000",
                        "prettified": true,
                        "prettifiedTag": false,
                        "type": "string",
                        "typeMore": null,
                        "value": "INSERT INTO `bob` (`t`) \\nVALUES \\n  (\"test\")"
                    }
                ],
                "meta": {
                    "attribs": {
                        "class": ["no-indent"]
                    },
                    "channel": "general.mysqli"
                }
            },
            "2": {
                "method": "time",
                "args": ["duration: %s"],
                "meta": {"channel": "general.mysqli"}
            },
            "3": {
                "method": "log",
                "args": ["Memory usage", "%s"],
                "meta": {"channel": "general.mysqli"}
            },
            "4": {
                "method": "log",
                "args": ["rowCount", 1],
                "meta": {"channel": "general.mysqli"}
            },
            "5": {
                "method": "groupEnd",
                "args": [],
                "meta": {"channel": "general.mysqli"}
            },
            "6": {
                "method": "warn",
                "args": ["passing \$name param to mysqli::commit() does nothing!"],
                "meta": {
                    "channel": "general.mysqli",
                    "file": "%s",
                    "line": $line,
                    "uncollapse": true
                }
            },
            "7": {
                "method": "info",
                "args": ["commit"],
                "meta": {"channel": "general.mysqli", "icon": "fa fa-database"}
            }
        }
EOD;
        self::assertLogEntries($logEntriesExpectJson, $this->getLogEntries());
    }

    public function testDebugOutput()
    {
        self::assertPhpClient();

        $mysqli = new MySqli(
            \getenv('MYSQL_HOST'),
            \getenv('MYSQL_USERNAME'),
            \getenv('MYSQL_PASSWORD') ?: null,
            \getenv('MYSQL_DATABASE'),
            \getenv('MYSQL_PORT')
        );

        $mySqliChannel = $this->debug->getChannel('MySqli');
        $mySqliChannel->output();

        // self::$client->onDebugOutput(new Event($mySqliChannel));
        $logEntriesExpectJson = <<<'EOD'
        [
            {
                "method": "groupCollapsed",
                "args": ["MySqli info", "%s"],
                "meta": {
                    "argsAsParams": false,
                    "channel": "general.mysqli",
                    "icon": "fa fa-database",
                    "level": "info"
                }
            },
            {
                "method": "log",
                "args": ["Connection string", "mysql://root:█████████@%s:3306/test"],
                "meta": {
                    "channel": "general.mysqli",
                    "redact": true
                }
            },
            {
                "method": "log",
                "args": ["Logged operations: ", 4],
                "meta": {
                    "channel": "general.mysqli"
                }
            },
            {
                "method": "time",
                "args": ["Total time: %s"],
                "meta": {
                    "channel": "general.mysqli"
                }
            },
            {
                "method": "log",
                "args": [
                    "Server info",
                    {
                        "Flush tables": 1,
                        "Open tables": 1417,
                        "Opens": 2039,
                        "Queries per second avg": 0.019,
                        "Questions": 28865,
                        "Slow queries": 0,
                        "Threads": 3,
                        "Uptime": 1473778,
                        "Version": "5.7.36"
                    }
                ],
                "meta": {
                    "channel": "general.mysqli"
                }
            },
            {
                "method": "groupEnd",
                "args": [],
                "meta": {
                    "channel": "general.mysqli"
                }
            }
        ]
EOD;
        /*
        // memory not logged when 0
            {
                "method": "log",
                "args": ["Peak memory usage", "%s"],
                "meta": {
                    "channel": "general.mysqli"
                }
            },
        */
        $logEntriesExpect = \json_decode($logEntriesExpectJson, true);
        $logEntries = $this->getLogEntries(null, 'logSummary.0');
        // \bdk\Debug::varDump('logEntries', $this->helper->deObjectifyData($logEntries));
        // total operations
        $logEntriesExpect[2]['args'][1] = $logEntries[2]['args'][1];
        // server info
        $logEntriesExpect[4]['args'][1] = $logEntries[4]['args'][1];
        self::assertLogEntries($logEntriesExpect, $logEntries);
    }

    protected function assertPhpClient()
    {
        if (PHP_VERSION_ID < 50600) {
            // self::markTestSkipped('Our MysqliStmt implementation requires PHP 5.6');
        }
        if (self::$error === true) {
            self::markTestSkipped('Error initiating client');
        }
    }
}
