<?php

namespace Runalyze\Calculation\Performance;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Query for performance model
 */
class ModelQuery
{
    /**
     * @var null|int [timestamp]
     */
    protected $From;

    /**
     * @var null|int [timestamp]
     */
    protected $To;

    /**
     * @var null|int
     */
    protected $SportId;

    /**
     * @var array
     */
    protected $Data = [];

    private readonly TranslatorInterface $translator;

    /**
     * @param int|null $from [optional] timestamp
     * @param int|null $to [optional] timestamp
     */
    public function __construct(
        $from = null,
        $to = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->setRange($from, $to);
    }

    /**
     * @param int|null $from
     * @param int|null $to
     */
    public function setRange($from, $to): void
    {
        $this->From = ($from === null) ? null : LocalTime::fromServerTime($from)->setTime(0, 0, 0)->getTimestamp();
        $this->To = ($to === null) ? null : LocalTime::fromServerTime($to)->setTime(23, 59, 50)->getTimestamp();
    }

    /**
     * @param int $id
     */
    public function setSportid($id): void
    {
        $this->SportId = $id;
    }

    /**
     * @return array
     */
    public function data()
    {
        return $this->Data;
    }

    public function execute(\PDOforRunalyze $DB): void
    {
        $this->Data = [];
        $Today = LocalTime::fromString('today 23:59');

        $Statement = $DB->query($this->query());
        while ($row = $Statement->fetch()) {
            // Don't rely on MySQLs timezone => calculate diff based on timestamp
            $index = (int) $Today->diff(new LocalTime($row['time'], $this->translator))->format('%r%a');
            $this->Data[$index] = $row['trimp'];
        }
    }

    private function query(): string
    {
        if ($this->From === null && $this->To === null) {
            $Where = '1';
        } else {
            $Where = '`time` BETWEEN ' . (int) $this->From . ' AND ' . (int) $this->To;
        }

        if ($this->SportId !== null) {
            $Where .= ' AND `sportid`=' . (int) $this->SportId;
        }

        return '
			SELECT
				`time`,
				DATE(FROM_UNIXTIME(`time`)) AS `date`,
				SUM(`trimp`) AS `trimp`
			FROM `' . PREFIX . 'training`
			WHERE ' . $Where . '
			AND `accountid`=' . \SessionAccountHandler::getId() . '
			GROUP BY `date`';
    }
}
