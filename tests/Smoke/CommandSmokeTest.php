<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
final class CommandSmokeTest extends KernelTestCase
{
    /**
     * @param array<string, bool> $arguments Argument names in order and whether each is required
     * @param list<string> $options
     */
    #[DataProvider('commands')]
    public function testRegisteredCommandDefinition(string $name, array $arguments, array $options): void
    {
        $command = new Application(self::bootKernel())->get($name);
        $this->assertSame($name, $command->getName());
        $this->assertNotSame('', $command->getDescription());

        $definition = $command->getDefinition();
        $this->assertSame(array_keys($arguments), array_keys($definition->getArguments()));
        foreach ($arguments as $argument => $required) {
            $this->assertSame($required, $definition->getArgument($argument)->isRequired(), $argument);
        }

        foreach ($options as $option) {
            $this->assertTrue($definition->hasOption($option), 'Missing --' . $option);
        }
    }

    /**
     * @return iterable<array{string, array<string, bool>, list<string>}>
     */
    public static function commands(): iterable
    {
        yield ['runalyze:account:disable-two-factor', [
            'username' => true,
        ], []];
        yield ['runalyze:activity:bulk-import', [
            'username' => true,
            'path' => true,
        ], ['sport', 'move']];
        yield ['runalyze:activity:bulk-routeval', [
            'username' => true,
            'id' => true,
        ], ['nexted', 'override']];
        yield ['runalyze:admin:promote', [
            'username' => true,
        ], []];
        yield ['runalyze:cleanup', [], []];
        yield ['runalyze:cleanup:backups', [
            'days' => false,
        ], []];
        yield ['runalyze:cleanup:imports', [
            'days' => true,
        ], []];
        yield ['runalyze:cleanup:posters', [
            'days' => false,
        ], []];
        yield ['runalyze:cleanup:registrations', [
            'days' => false,
        ], []];
        yield ['runalyze:install', [], ['skip', 'dry-run', 'username', 'email', 'password-file']];
        yield ['runalyze:install:admin', [], ['username', 'email', 'password-file', 'validate-only']];
        yield ['runalyze:install:check', [], []];
        yield ['runalyze:install:database', [], ['prepare-admin']];
        yield ['runalyze:install:filesystem', [], []];

        $filters = [
            'lang',
            'exclude-lang',
            'account',
            'force',
            'last-action-before',
            'last-action-after',
            'registration-before',
            'registration-after',
        ];
        yield ['runalyze:mails:send', [
            'template' => true,
        ], ['subject', ...$filters]];
        yield ['runalyze:notifications:clear', [], []];
        yield ['runalyze:notifications:create', [
            'template' => true,
        ], ['lifetime', ...$filters]];
        yield ['runalyze:system:status', [], ['format']];
        yield ['runalyze:update', [], ['dry-run']];
    }

    public function testInstallationOptionModes(): void
    {
        $application = new Application(self::bootKernel());
        $skip = $application->get('runalyze:install')->getDefinition()->getOption('skip');
        $this->assertTrue($skip->isArray());
        $this->assertTrue($skip->isValueOptional());

        $update = $application->get('runalyze:update')->getDefinition();
        $this->assertFalse($update->getOption('dry-run')->acceptValue());

        $database = $application->get('runalyze:install:database')->getDefinition();
        $this->assertFalse($database->getOption('prepare-admin')->acceptValue());

        $admin = $application->get('runalyze:install:admin')->getDefinition();
        $this->assertFalse($admin->getOption('validate-only')->acceptValue());
        foreach (['username', 'email', 'password-file'] as $name) {
            $this->assertTrue($admin->getOption($name)->isValueRequired(), $name);
        }
    }
}
