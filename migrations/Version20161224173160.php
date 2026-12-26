<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Runalyze\Bundle\CoreBundle\Component\Map\GeohashLine;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

class Version20161224173160 extends AbstractMigration
{
    private const int BATCH_SIZE = 100;

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix
    ) {
        parent::__construct($connection, $logger);
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Refactoring geohashes in route table.';
    }

    public function up(Schema $schema): void
    {
        $table = '`' . $this->DatabasePrefix . 'route`';

        do {
            $geohashesByRoute = $this->connection->fetchAllKeyValue(sprintf(
                'SELECT `id`, `geohashes` FROM %s WHERE `lock` = 1 ORDER BY `id` LIMIT %d',
                $table,
                self::BATCH_SIZE
            ));

            foreach ($geohashesByRoute as $routeId => $geohashes) {
                $this->connection->executeStatement(sprintf('UPDATE %s SET `geohashes` = ?, `lock` = 0 WHERE `id` = ?', $table), [
                    implode('|', GeohashLine::shorten(explode('|', (string) $geohashes))),
                    $routeId,
                ]);
            }
        } while ($geohashesByRoute !== []);
    }

    public function down(Schema $schema): void
    {
    }
}
