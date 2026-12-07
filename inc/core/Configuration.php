<?php

namespace Runalyze;

use Runalyze\Configuration\Category\General;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @deprecated since v3.1
 */
class Configuration
{
    /**
     * @var \Runalyze\Configuration\Category[]
     */
    private static array $Categories = [];

    private static ?array $ValuesFromDB = null;

    private static ?int $AccountID = null;

    private static bool $readOnly = false;

    /**
     * @param mixed $accountid
     */
    public static function loadAll(?TranslatorInterface $translator = null, $accountid = 'auto', bool $readOnly = false): void
    {
        self::$readOnly = $readOnly;

        if ($accountid === 'auto') {
            self::$AccountID = self::loadAccountID();
        } else {
            self::$AccountID = $accountid;
        }

        self::fetchAllValues();
        self::initAllCategories($translator);
    }

    private static function initAllCategories(?TranslatorInterface $translator): void
    {
        self::ActivityForm($translator);
        self::ActivityView($translator);
        self::Data($translator);
        self::DataBrowser($translator);
        self::Design($translator);
        self::General($translator);
        self::Privacy($translator);
        self::Trimp($translator);
        self::VO2max($translator);
        self::BasicEndurance($translator);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function resetConfiguration(?TranslatorInterface $translator, mixed $accountid = 'auto'): void
    {
        if ($accountid !== 'auto' && ! is_numeric($accountid)) {
            throw new \InvalidArgumentException('Invalid accountid: ' . $accountid);
        }

        if ($accountid === 'auto') {
            if (self::$AccountID === null) {
                throw new \InvalidArgumentException('Configuration does not know any accountid.');
            }

            $accountid = self::$AccountID;
        }

        \DB::getInstance()->exec('DELETE FROM `' . PREFIX . 'conf` WHERE `accountid`="' . $accountid . '" AND `category` != "general" AND `category` != "data"');

        if (self::$AccountID !== null && $accountid == self::$AccountID) {
            self::fetchAllValues();
            self::initAllCategories($translator);
        }
    }

    private static function fetchAllValues(): void
    {
        self::$Categories = [];

        if (self::$AccountID !== null) {
            self::$ValuesFromDB = \DB::getInstance()->query('SELECT `key`,`value`,`category` FROM ' . PREFIX . 'conf WHERE `accountid`="' . self::$AccountID . '"')->fetchAll();
        } else {
            self::$ValuesFromDB = [];
        }
    }

    private static function loadAccountID(): ?int
    {
        if (defined('RUNALYZE_TEST')) {
            return null;
        }

        return \SessionAccountHandler::getId();
    }

    private static function get(?TranslatorInterface $translator, string $categoryName): \Runalyze\Configuration\Category
    {
        $translator ??= TranslatorRegistry::translator();

        if (! isset(self::$Categories[$categoryName])) {
            $className = 'Runalyze\\Configuration\\Category\\' . $categoryName;
            $Category = new $className($translator);
            $Category->setUserID(self::$AccountID, self::$ValuesFromDB, self::$readOnly);

            self::$Categories[$categoryName] = $Category;
        }

        return self::$Categories[$categoryName];
    }

    public static function General(?TranslatorInterface $translator = null): General
    {
        /** @var \Runalyze\Configuration\Category\General $return */
        $return = self::get($translator, 'General');
        return $return;
    }

    public static function ActivityView(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\ActivityView
    {
        /** @var \Runalyze\Configuration\Category\ActivityView $return */
        $return = self::get($translator, 'ActivityView');
        return $return;
    }

    public static function ActivityForm(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\ActivityForm
    {
        /** @var \Runalyze\Configuration\Category\ActivityForm $return */
        $return = self::get($translator, 'ActivityForm');
        return $return;
    }

    public static function DataBrowser(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\DataBrowser
    {
        /** @var \Runalyze\Configuration\Category\DataBrowser $return */
        $return = self::get($translator, 'DataBrowser');
        return $return;
    }

    public static function Privacy(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\Privacy
    {
        /** @var \Runalyze\Configuration\Category\Privacy $return */
        $return = self::get($translator, 'Privacy');
        return $return;
    }

    public static function Design(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\Design
    {
        /** @var \Runalyze\Configuration\Category\Design $return */
        $return = self::get($translator, 'Design');
        return $return;
    }

    public static function Data(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\Data
    {
        /** @var \Runalyze\Configuration\Category\Data $return */
        $return = self::get($translator, 'Data');
        return $return;
    }

    public static function VO2max(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\VO2max
    {
        /** @var \Runalyze\Configuration\Category\VO2max $return */
        $return = self::get($translator, 'VO2max');
        return $return;
    }

    public static function Trimp(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\Trimp
    {
        /** @var \Runalyze\Configuration\Category\Trimp $return */
        $return = self::get($translator, 'Trimp');
        return $return;
    }

    public static function BasicEndurance(?TranslatorInterface $translator = null): \Runalyze\Configuration\Category\BasicEndurance
    {
        /** @var \Runalyze\Configuration\Category\BasicEndurance $return */
        $return = self::get($translator, 'BasicEndurance');
        return $return;
    }
}
