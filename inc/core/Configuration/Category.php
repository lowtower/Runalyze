<?php

/**
 * This file contains class::Category
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

use Closure;
use DB;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration category
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
abstract class Category
{
    /**
     * Handles
     * @var \Runalyze\Configuration\Handle[]
     */
    private ?array $Handles = null;

    /**
     * User id
     * @todo use instead a user object
     */
    private ?int $UserID = null;

    private bool $readOnly = false;

    protected readonly TranslatorInterface $translator;

    /**
     * To load values from database, make sure to call
     * <code>$Category->setUserID($id);</code>
     *
     * Otherwise this object will only contain default values
     *
     * @todo require database as parameter
     */
    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->createHandles();
        $this->registerOnchangeEvents();
    }

    /**
     * @param array $data values from database
     */
    final public function setUserID(?int $id, ?array $data = null, bool $readOnly = false): void
    {
        $this->readOnly = $readOnly;

        if ($id !== $this->UserID && $id >= 0) {
            $this->UserID = $id;
            $this->loadValues($data);
        }
    }

    public function setValues(array $data): void
    {
        foreach ($data as $key => $value) {
            if (isset($this->Handles[$key])) {
                $this->Handles[$key]->object()->setFromString($value);
            }
        }
    }

    /**
     * Has user ID?
     */
    private function hasUserID(): bool
    {
        return is_numeric($this->UserID);
    }

    private function userID(): ?int
    {
        return $this->UserID;
    }

    final public function keys(): array
    {
        return array_keys($this->Handles);
    }

    /**
     * @return array<string, string>
     */
    final public function getTableReferences(): array
    {
        $references = [];

        foreach ($this->Handles as $handle) {
            $parameter = $handle->object();
            if ($parameter instanceof Parameter\SelectRow) {
                $references[$handle->key()] = $parameter->table();
            }
        }

        return $references;
    }

    /**
     * Internal key
     */
    abstract protected function key(): string;

    /**
     * Create values
     */
    abstract protected function createHandles();

    protected function registerOnchangeEvents() {}

    public function Fieldset(): ?\Runalyze\Configuration\Fieldset
    {
        return null;
    }

    final protected function addHandle(Handle $Handle): void
    {
        $this->Handles[$Handle->key()] = $Handle;
    }

    /**
     * Add handle
     */
    final protected function createHandle(string $key, Parameter $Parameter): void
    {
        $this->Handles[$key] = new Handle($key, $Parameter);
    }

    /**
     * Get value
     * @throws \InvalidArgumentException
     */
    final protected function get(string $key): mixed
    {
        return $this->object($key)
            ->value();
    }

    /**
     * Get value object
     * @throws \InvalidArgumentException
     */
    final protected function object(string $key): Parameter
    {
        if (isset($this->Handles[$key])) {
            return $this->Handles[$key]->object();
        }

        throw new \InvalidArgumentException('Asked for unknown value key "' . $key . '" in configuration category.');
    }

    /**
     * Get handle object
     * @throws \InvalidArgumentException
     */
    final protected function handle(string $key): \Runalyze\Configuration\Handle
    {
        if (isset($this->Handles[$key])) {
            return $this->Handles[$key];
        }

        throw new \InvalidArgumentException('Asked for unknown value key "' . $key . '" in configuration category.');
    }

    /**
     * @param array<string, mixed>|null $postData
     * @param (Closure(string, string, string): void)|null $persist
     */
    final public function updateFromPost(?array $postData = null, ?Closure $persist = null): int
    {
        $postData ??= $_POST;
        $flag = ReloadFlag::NONE;
        foreach ($this->Handles as $Handle) {
            $flag = ReloadFlag::combine($flag, $this->updateValueFromPost($Handle, $postData, $persist));
        }

        return $flag;
    }

    /**
     * @param array<string, bool|int|float|string|null> $values
     * @param (Closure(string, string, string): void)|null $persist
     * @param (Closure(Handle): int)|null $processChange Receives a changed handle after persistence, instead of running its callback immediately.
     */
    final public function updateFromValidatedValues(array $values, ?Closure $persist = null, ?Closure $processChange = null): int
    {
        $flag = ReloadFlag::NONE;
        foreach ($this->Handles as $handle) {
            if (! array_key_exists($handle->key(), $values)) {
                continue;
            }

            $previous = $handle->value();
            $handle->object()->set($values[$handle->key()]);
            $flag = ReloadFlag::combine($flag, $this->persistChangedValue($handle, $previous, $persist, $processChange));
        }

        return $flag;
    }

    final protected function updateValue(Handle $Handle): void
    {
        if ($this->hasUserID() && ! $this->readOnly) {
            $where = '`accountid`=' . $this->userID();
            $where .= ' AND `key`=' . DB::getInstance()->escape($Handle->key());

            DB::getInstance()->updateWhere('conf', $where, 'value', $Handle->object()->valueAsString());
        }
    }

    /**
     * @param array<string, mixed> $postData
     * @param (Closure(string, string, string): void)|null $persist
     */
    private function updateValueFromPost(Handle $Handle, array $postData, ?Closure $persist): int
    {
        $key = $Handle->key();

        if (isset($postData[$key]) || isset($postData[$key . '_sent'])) {
            $value = $Handle->value();

            if ($Handle->object() instanceof Parameter\Boolean) {
                $Handle->object()
                    ->set(isset($postData[$key]));
            } else {
                $Handle->object()
                    ->setFromString($postData[$key] ?? '');
            }

            return $this->persistChangedValue($Handle, $value, $persist);
        }

        return ReloadFlag::NONE;
    }

    /**
     * @param (Closure(string, string, string): void)|null $persist
     * @param (Closure(Handle): int)|null $processChange
     */
    private function persistChangedValue(Handle $handle, mixed $previous, ?Closure $persist, ?Closure $processChange = null): int
    {
        if ($previous == $handle->value()) {
            return ReloadFlag::NONE;
        }

        if ($persist instanceof Closure && ! $this->readOnly) {
            $persist($this->key(), $handle->key(), $handle->object()->valueAsString());
        } else {
            $this->updateValue($handle);
        }

        return $processChange instanceof Closure ? $processChange($handle) : $handle->processOnchangeEvents();
    }

    /**
     * @param array $data values from database
     */
    private function loadValues(?array $data = null)
    {
        $KeysInDatabase = [];
        $Values = $data ?? $this->fetchValues();

        foreach ($Values as $Value) {
            if (! isset($Value['category']) || $Value['category'] == $this->key()) {
                $KeysInDatabase[] = $Value['key'];

                if (isset($this->Handles[$Value['key']])) {
                    $this->Handles[$Value['key']]->object()->setFromString($Value['value']);
                }
            }
        }

        if ($this->hasUserID() && ! $this->readOnly) {
            $this->correctDatabaseFor($KeysInDatabase);
        }
    }

    private function fetchValues(): array
    {
        return DB::getInstance()->query('SELECT `key`,`value` FROM ' . PREFIX . 'conf WHERE `accountid`="' . $this->userID() . '" AND `category`="' . $this->key() . '"')->fetchAll();
    }

    /**
     * Correct database
     */
    private function correctDatabaseFor(array $KeysInDatabase): void
    {
        $WantedKeys = array_keys($this->Handles);
        $UnusedKeys = array_diff($KeysInDatabase, $WantedKeys);
        $MissingKeys = array_diff($WantedKeys, $KeysInDatabase);

        foreach ($UnusedKeys as $Key) {
            $this->deleteKeyFromDatabase($Key);
        }

        foreach ($MissingKeys as $Key) {
            $this->insertKeyToDatabase($Key);
        }
    }

    private function deleteKeyFromDatabase(string $Key): void
    {
        DB::getInstance()->exec('DELETE FROM ' . PREFIX . 'conf WHERE `accountid`="' . $this->userID() . '" AND `category`="' . $this->key() . '" AND `key`="' . $Key . '"');
    }

    private function insertKeyToDatabase(string $Key): void
    {
        DB::getInstance()->insert(
            'conf',
            ['key', 'value', 'category', 'accountid'],
            [
                $this->Handles[$Key]->key(),
                $this->Handles[$Key]->object()->valueAsString(),
                $this->key(),
                $this->userID(),
            ]
        );
    }
}
