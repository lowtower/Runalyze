<?php

declare(strict_types=1);

namespace Runalyze\Configuration;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Parameter\SelectRow;
use Runalyze\Tests\DatabaseTestCase;
use Runalyze\Tests\Fake\LegacyAccountFixture;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
#[Group('dependsOnOldDatabase')]
final class FieldFactoryDatabaseTest extends DatabaseTestCase
{
    public function testLegacyRowOptionsAreReloadedForEachAccount(): void
    {
        $database = $this->DB;
        $factory = new FieldFactory();
        $insert = $database->prepare('INSERT INTO ' . PREFIX . 'sport (accountid, name) VALUES (?, ?)');
        $insert->execute([0, 'First account sport']);
        $firstId = (string) $database->lastInsertId();
        $insert->execute([1, 'Second account sport']);
        $secondId = (string) $database->lastInsertId();

        $handle = new Handle('MAINSPORT', new SelectRow($firstId, [
            'table' => 'sport',
            'column' => 'name',
        ]));
        $render = fn (int $accountId): Crawler => LegacyAccountFixture::runWithId(
            $accountId,
            fn (): Crawler => new Crawler($factory->FieldFor($handle)->getCode())
        );

        $first = $render(0);
        $this->assertSame('First account sport', $first->filter('option[value="' . $firstId . '"]')->text());
        $this->assertCount(0, $first->filter('option[value="' . $secondId . '"]'));

        $second = $render(1);
        $this->assertSame('Second account sport', $second->filter('option[value="' . $secondId . '"]')->text());
        $this->assertCount(0, $second->filter('option[value="' . $firstId . '"]'));

        $insert->execute([0, 'New first account sport']);
        $newId = (string) $database->lastInsertId();
        $updated = $render(0);
        $this->assertSame('New first account sport', $updated->filter('option[value="' . $newId . '"]')->text());
        $this->assertCount(0, $updated->filter('option[value="' . $secondId . '"]'));
    }
}
