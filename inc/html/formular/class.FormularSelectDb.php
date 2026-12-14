<?php

declare(strict_types=1);

class FormularSelectDb extends FormularSelectBox
{
    public function loadOptionsFrom(string $Table, string $Label): void
    {
        $statement = DB::getInstance()->prepare(
            'SELECT `id`, `' . $Label . '` as `value` '
            . 'FROM `' . PREFIX . $Table . '` '
            . 'WHERE `accountid` = :accountId '
            . 'ORDER BY `id` ASC'
        );
        $statement->execute([
            'accountId' => SessionAccountHandler::getId(),
        ]);

        $this->setOptions(array_column($statement->fetchAll(PDO::FETCH_ASSOC), 'value', 'id'));
    }
}
