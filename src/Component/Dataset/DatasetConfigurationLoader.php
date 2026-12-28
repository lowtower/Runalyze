<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DatasetConfigurationLoader
{
    public function __construct(
        private Connection $connection,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.database_prefix')]
        private string $tablePrefix
    ) {}

    public function load(int $accountId, bool $fallbackToDefault = true, bool $isShared = false): DatasetConfiguration
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `keyid`, `active`, `style`, `privacy` FROM `' . $this->tablePrefix . 'dataset` WHERE `accountid` = ? ORDER BY `position` ASC',
            [$accountId],
            [ParameterType::INTEGER]
        );

        return DatasetConfiguration::fromRows($rows, $this->translator, $fallbackToDefault, $isShared);
    }
}
