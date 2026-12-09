<?php

/**
 * This file contains class::Configuration
 * @package Runalyze
 */

namespace Runalyze\Dataset;

use Runalyze\Profile\View\DatasetPrivacyProfile;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Dataset configuration from database
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset
 */
class Configuration
{
    /**
     * Complete data from database, sorted by position
     * @var array array('keyid' => array('active' => 0/1, 'style' => '...'), ...)
     */
    protected $Data;

    /**
     * @var bool
     */
    protected $ShowAllKeys = false;

    private bool $isShared = false;

    private readonly TranslatorInterface $translator;

    /**
     * Load dataset configuration from database
     * @param \PDO $pdo database connection
     * @param int $accountID
     * @param bool $fallbackToDefault
     */
    public function __construct(
        \PDO $pdo,
        $accountID,
        $fallbackToDefault = true,
        bool $isShared = false,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if ($this->Data === null) {
            $this->isShared = $isShared;
            $completeData = $pdo->query('SELECT `keyid`, `active`, `style`, `privacy` FROM `' . PREFIX . 'dataset` WHERE `accountid`="' . $accountID . '" ORDER BY `position` ASC')->fetchAll();

            if ($completeData === [] && $fallbackToDefault) {
                $this->Data = new DefaultConfiguration($this->translator)->data();
            } else {
                foreach ($completeData as $data) {
                    $this->Data[$data['keyid']] = $data;
                }
            }
        }
    }

    public function isDefault(): bool
    {
        return false;
    }

    /**
     * @return array
     */
    public function data()
    {
        return $this->Data;
    }

    /**
     * Set internal flag to activate all keys
     */
    public function activateAllKeys(): void
    {
        $this->ShowAllKeys = true;
    }

    /**
     * Remove internal flag to activate all keys
     */
    public function deactivateAllKeys(): void
    {
        $this->ShowAllKeys = false;
    }

    public function isEmpty(): bool
    {
        return empty($this->Data);
    }

    /**
     * Get all active keys
     * @return array active keys in dataset, sorted by position
     */
    public function activeKeys(): array
    {
        if ($this->ShowAllKeys) {
            return $this->allKeys();
        }

        $activeKeys = [];

        foreach ($this->Data as $keyid => $keyData) {
            if (($keyData['privacy'] != DatasetPrivacyProfile::PRIVATE_KEY || ! $this->isShared) && $keyData['active'] == 1) {
                $activeKeys[] = $keyid;
            }
        }

        return $activeKeys;
    }

    /**
     * Get all keys
     * @return array all keys in dataset, sorted by position
     */
    public function allKeys(): array
    {
        return array_keys($this->Data);
    }

    /**
     * Does this key exist in configuration?
     * @param int $keyid enum, see \Runalyze\Dataset\Keys
     */
    public function exists($keyid): bool
    {
        return isset($this->Data[$keyid]);
    }

    /**
     * Is this dataset active?
     * @param int $keyid enum, see \Runalyze\Dataset\Keys or $this->allKeys()
     * @throws \InvalidArgumentException
     */
    public function isActive($keyid): bool
    {
        if (! isset($this->Data[$keyid])) {
            throw new \InvalidArgumentException('Unknown dataset key "' . $keyid . '".');
        }

        return ($this->Data[$keyid]['active'] == 1) || $this->ShowAllKeys;
    }

    /**
     * Get CSS inline style for dataset
     * @param int $keyid enum, see \Runalyze\Dataset\Keys or $this->allKeys()
     * @return string
     * @throws \InvalidArgumentException
     */
    public function getStyle($keyid)
    {
        if (! isset($this->Data[$keyid])) {
            throw new \InvalidArgumentException('Unknown dataset key "' . $keyid . '".');
        }

        return $this->Data[$keyid]['style'];
    }

    /**
     * Get privacy for dataset
     * @param int $keyid enum, see \Runalyze\Dataset\Keys or $this->allKeys()
     * @return int
     * @throws \InvalidArgumentException
     */
    public function getPrivacy($keyid)
    {
        if (! isset($this->Data[$keyid])) {
            throw new \InvalidArgumentException('Unknown dataset key "' . $keyid . '".');
        }

        return $this->Data[$keyid]['privacy'];
    }
}
