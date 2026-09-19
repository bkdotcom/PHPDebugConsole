<?php

namespace bdk\Table;

use bdk\Table\FactoryHelper;
use bdk\Table\TableRow;

/**
 * Create Table structure via iterable (array or object)
 */
class Factory
{
    const KEY_CLASS_NAME = '___class_name';
    const KEY_INDEX = "\x00index\x00";
    const KEY_SCALAR = "\x00scalar\x00";
    const VAL_UNDEFINED = "\x00undefined\x00";

    /** @var array|object $data Data being processed */
    private $data;

    /** @var FactoryHelper */
    private $helper;

    /** @var array<string, mixed> */
    private $options = array(
        'columnLabels' => array(
            self::KEY_CLASS_NAME => '',
            self::KEY_INDEX => '',
            self::KEY_SCALAR => 'value',
        ),
        'columnMeta' => array(
            self::KEY_INDEX => array(
                'attribs' => array(
                    'class' => ['t_key'],
                    'scope' => 'row',
                ),
                'tagName' => 'th',
            ),
        ), // key => meta array
        'columns' => [], // list of keys
        'getValInfo' => null, // callable to get type info
        'inclIndex' => true,
        'totalCols' => [], // list of column keys to total..  get's moved to column meta
    );

    /** @var array<string, mixed> */
    private $meta = array(
        'class' => null,
        'columns' => array(
            // array(
            //    'attribs' => array()
            //    'class' => null,
            //    'key' => int|string,
            //    'total' => null,
            // )
        ),
        'haveObjectRow' => false, // temporary (not stored in table's meta)
        'rowTypes' => array(
            'array' => 0,
            'object' => 0,
            'objectWithScalar' => 0,
            'scalar' => 0,
        ),
    );

    /** @var array<string, mixed> */
    private $optionsDefault = array();

    /** @var Table */
    private $table;

    /**
     * Constructor
     *
     * @param array $options Default options
     */
    public function __construct(array $options = array())
    {
        $this->optionsDefault = \array_replace_recursive($this->options, $options);
        $this->helper = new FactoryHelper($this->options, $this->meta);
    }

    /**
     * Create Table
     *
     * @param array|object $data    Data to populate table
     * @param array        $options Options
     *
     * @return Table
     */
    public function create($data, array $options = array())
    {
        $this->data = $data;
        $this->table = new Table();
        $this->options = \array_replace_recursive($this->optionsDefault, $options);
        $this->initMeta();
        $this->preProcess(); // Convert data to array of arrays
        // data is now array of arrays,
        //  keys/cols not yet determined or in consistent order
        $this->determineToString();
        $columnKeys = $this->columnKeys();
        $this->initMeta($columnKeys);
        $this->processRows($columnKeys);
        $this->addHeader();
        $this->addFooter();
        $this->meta['columns'] = \array_map(static function ($columnMeta) {
            if (empty($columnMeta['class'])) {
                unset($columnMeta['class']);
            }
            unset($columnMeta['total']);
            unset($columnMeta['totalShow']);
            return $columnMeta;
        }, $this->meta['columns']);
        unset($this->meta['haveObjectRow']);
        unset($this->meta['rowTypes']);
        $this->table->setMeta($this->meta);
        $this->data = [];
        return $this->table;
    }

    /**
     * Add footer row to table
     *
     * @return void
     */
    private function addFooter()
    {
        $totalCells = 0;
        $footerCells = array();
        foreach ($this->meta['columns'] as $columnMeta) {
            $totalCells += (int) $columnMeta['totalShow'];
            $footerCells[] = $columnMeta['totalShow']
                ? new TableCell($columnMeta['total'])
                : (new TableCell())->setHtml('');
        }
        if ($totalCells > 0) {
            $this->table->setFooter(new TableRow($footerCells));
        }
    }

    /**
     * Add header row to table
     *
     * @return void
     */
    private function addHeader()
    {
        $headerCells = array();
        foreach ($this->meta['columns'] as $columnMeta) {
            $key = $columnMeta['key'];
            $label = isset($this->options['columnLabels'][$key])
                ? $this->options['columnLabels'][$key]
                : $key;
            $headerCells[] = new TableCell($label);
        }
        $this->table->setHeader(new TableRow($headerCells));
    }

    /**
     * Merge current row's keys with merged keys
     *
     * @param list<array-key> $curRowKeys current row's keys
     * @param list<array-key> $colKeys    all col keys
     *
     * @return list<array-key>
     */
    private static function colKeysMerge(array $curRowKeys, array $colKeys)
    {
        /** @var list<array-key> */
        $newKeys = array();
        $count = \count($curRowKeys);
        for ($i = 0; $i < $count; $i++) {
            $curKey = $curRowKeys[$i];
            $position = \array_search($curKey, $colKeys, true);
            if ($position !== false) {
                $segment = \array_splice($colKeys, 0, (int) $position + 1);
                /** @psalm-var list<array-key> $newKeys */
                \array_splice($newKeys, \count($newKeys), 0, $segment);
            } elseif (\in_array($curKey, $newKeys, true) === false) {
                /** @psalm-var list<array-key> $newKeys */
                $newKeys[] = $curKey;
            }
        }
        // put on remaining colKeys
        \array_splice($newKeys, \count($newKeys), 0, $colKeys);
        /** @psalm-var list<array-key> */
        return \array_values(\array_unique($newKeys));
    }

    /**
     * Return table's column keys
     *
     * @return list<array-key>
     */
    private function columnKeys()
    {
        $colsIncl = \array_filter([
            $this->options['inclIndex'] ? self::KEY_INDEX : null,
            $this->meta['haveObjectRow'] ? self::KEY_CLASS_NAME : null,
        ]);
        if ($this->options['columns']) {
            return \array_merge($colsIncl, $this->options['columns']);
        }
        $colKeys = array();
        foreach ($this->data as $row) {
            $curRowKeys = \array_keys($row);
            if ($curRowKeys !== $colKeys) {
                $colKeys = self::colKeysMerge($curRowKeys, $colKeys);
            }
        }
        $colsRemove = \array_diff([
            self::KEY_INDEX,
            self::KEY_CLASS_NAME,
        ], $colsIncl);
        return \array_diff($colKeys, $colsRemove);
    }

    /**
     * Clean up rows with __toString KEY_SCALAR value
     *
     * whether using __toString or not or the iterable object properties
     *
     * @return void
     */
    private function determineToString()
    {
        if ($this->meta['rowTypes']['objectWithScalar'] === 0) {
            return;
        }
        $useToString = $this->meta['rowTypes']['scalar'] > 0;
        foreach ($this->data as $key => $row) {
            if ($row[self::KEY_CLASS_NAME] === self::VAL_UNDEFINED) {
                continue;
            }
            // we are an object row
            if ($useToString === false || empty($row[self::KEY_SCALAR])) {
                unset($this->data[$key][self::KEY_SCALAR]);
                continue;
            }
            $this->data[$key] = \array_intersect_key($row, \array_flip([
                self::KEY_INDEX,
                self::KEY_CLASS_NAME,
                self::KEY_SCALAR,
            ]));
        }
    }

    /**
     * Initialize temporary meta info
     *
     * @param array $columnKeys column keys
     *
     * @return void
     */
    private function initMeta(array $columnKeys = [])
    {
        if (empty($columnKeys)) {
            $this->meta = array(
                'class' => null, // if table derived from object, store class name here
                'columns' => array(
                    // array(
                    //    'class' => null,
                    //    'key' => int|string,
                    //    'total' => null,
                    //    'totalShow' => false,
                    // )
                ),
                'haveObjectRow' => false,
                'rowTypes' => \array_fill_keys(['array', 'object', 'objectWithScalar', 'scalar'], 0),
            );
        }
        foreach ($columnKeys as $key) {
            $columnMeta = isset($this->options['columnMeta'][$key]) && \is_array($this->options['columnMeta'][$key])
                ? $this->options['columnMeta'][$key]
                : array();
            $columnMeta = \array_merge(array(
                'class' => null, // if all values in column are objects of same class, store class name here
                'key' => $key,
                'total' => null, // temporary total value for column
                'totalShow' => false,
            ), $columnMeta);
            $columnMeta['totalShow'] = \in_array($key, $this->options['totalCols'], true) || $columnMeta['total'] !== null;
            \ksort($columnMeta);
            $this->meta['columns'][] = $columnMeta;
        }
    }

    /**
     * Convert data to array of arrays
     *
     * @return void
     */
    private function preProcess()
    {
        if (\is_object($this->data)) {
            $this->meta['class'] = \get_class($this->data);
            $this->data = $this->helper->getObjectValues($this->data);
        }
        if (\is_array($this->data) === false) {
            $this->data = [];
        }
        // $data is now array of unknowns (objects, arrays, or scalars)
        foreach ($this->data as $key => $row) {
            $values = $this->helper->getRowValues($row, $key);
            $this->meta['haveObjectRow'] = $this->meta['haveObjectRow'] || (isset($values[self::KEY_CLASS_NAME]) && $values[self::KEY_CLASS_NAME] !== self::VAL_UNDEFINED);
            $this->data[$key] = $values;
        }
    }

    /**
     * Process data... add table rows
     *
     * @param array $columnKeys column keys
     *
     * @return void
     */
    private function processRows(array $columnKeys)
    {
        $defaultValues = \array_fill_keys($columnKeys, self::VAL_UNDEFINED);
        foreach ($this->data as $row) {
            $values = \array_replace($defaultValues, \array_intersect_key($row, $defaultValues));
            $this->updateColumnMeta($values);
            $row = new TableRow(\array_map(static function ($val) {
                return new TableCell($val);
            }, $values));
            $this->table->appendRow($row);
        }
    }

    /**
     * Collect column meta info
     *
     *  + Test if column values are all of same class
     *  + total values for columns that require it
     *
     * @param array $values Row key=>value array
     *
     * @return void
     */
    private function updateColumnMeta(array $values)
    {
        $values = \array_values($values);
        \array_walk($values, function ($val, $i) {
            $columnMeta = $this->meta['columns'][$i];
            $columnClass = $columnMeta['class'];
            if ($columnClass === false || \in_array($val, [self::VAL_UNDEFINED, null], true)) {
                return;
            }
            $valInfo = $this->helper->getValInfo($val);
            $this->meta['columns'][$i]['class'] = $valInfo['type'] === 'object' && \in_array($columnClass, [$valInfo['className'], null], true)
                ? $valInfo['className']
                : false;
        });
        $this->updateTotals($values);
    }

    /**
     * Update totals with current row's values
     *
     * @param array $values Row values
     *
     * @return void
     */
    private function updateTotals(array $values)
    {
        foreach ($this->meta['columns'] as $i => $columnMeta) {
            $value = $values[$i];
            if ($columnMeta['totalShow'] && \is_numeric($value)) {
                $this->meta['columns'][$i]['total'] += $value;
            }
        }
    }
}
