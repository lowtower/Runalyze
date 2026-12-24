<?php

namespace Runalyze\Bundle\CoreBundle\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[\Symfony\Component\Console\Attribute\AsCommand(name: 'runalyze:install:check', description: 'Check requirements for installing RUNALYZE.')]
class InstallCheckCommand extends Command
{
    /**
     * PHP branch that composer.json allows.
     */
    public const string REQUIRED_PHP_BRANCH = '8.5';

    /**
     * Earlier releases of the branch contain known bugs.
     */
    public const string RECOMMENDED_PHP_VERSION = '8.5.14';

    /**
     * @var int exit code
     */
    public const int CHECK_FAILED = 1;

    /**
     * @var int bit flag for return code
     */
    public const int OKAY = 0x00;

    /**
     * @var int bit flag for return code
     */
    public const int WARNING = 0x01;

    /**
     * @var int bit flag for return code
     */
    public const int ERROR = 0x10;

    /**
     * @var int current return code
     */
    protected int $ReturnCode = 0x00;

    /**
     * @var list<array{method: string, message: string, hint?: string|string[]}>
     */
    protected array $Checks = [
        [
            'method' => 'checkPhpVersion',
            'message' => 'Check PHP version',
            'hint' => [
                'RUNALYZE requires PHP ' . self::REQUIRED_PHP_BRANCH . '.',
                'Use PHP ' . self::RECOMMENDED_PHP_VERSION . ' or later, because earlier releases contain known bugs.',
            ],
        ],
        [
            'method' => 'prefixIsNotUsed',
            'message' => 'Check that database prefix is not used',
            'hint' => [
                'There must not exist any tables with the chosen prefix.',
                'Maybe RUNALYZE is already installed.',
            ],
        ],
        [
            'method' => 'directoriesAreWritable',
            'message' => 'Check that directories for cache, log and import are writable',
            'hint' => [
                'Respective directories in data/ and var/ must be writable.',
            ],
        ],
    ];

    /**
     * @var list<string>
     */
    protected array $DirectoriesThatMustBeWritable = [
        'data/backup-tool/backup/',
        'data/backup-tool/import/',
        'data/cache/',
        'data/import/',
        'data/poster/',
        'data/sessions/',
        'var/cache/',
        'var/log/',
        'var/poster/',
        'var/queue/',
        'var/tmp/',
    ];

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDirectory,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly Connection $connection
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->ReturnCode = self::OKAY;
        $output->writeln('<info>Check requirements...</info>');
        $output->writeln('');

        foreach ($this->Checks as $check) {
            $returnCode = $this->{$check['method']}();
            $this->ReturnCode |= $returnCode;

            $output->writeln(sprintf('  * %s ... %s', $check['message'], $this->styleReturnCode($returnCode)));

            if ($returnCode != self::OKAY && isset($check['hint'])) {
                $check['hint'] = ! is_array($check['hint']) ? [$check['hint']] : $check['hint'];

                foreach ($check['hint'] as $hint) {
                    $output->writeln('    <comment>' . $hint . '</comment>');
                }
            }

            $output->writeln('');
        }

        $output->writeln('  ' . $this->getFinalMessage());

        if ($this->ReturnCode & self::ERROR) {
            return self::CHECK_FAILED;
        }

        return \Symfony\Component\Console\Command\Command::SUCCESS;
    }

    protected function getFinalMessage(): string
    {
        if ($this->ReturnCode & self::ERROR) {
            return '<error>Not all requirements are fulfilled, installation not possible.</error>';
        }

        if ($this->ReturnCode & self::WARNING) {
            return '<comment>There were some warnings, installation may still be possible.</comment>';
        }

        return '<info>All requirements are fulfilled.</info>';
    }

    protected function styleReturnCode(int $returnCode, ?string $message = null): string
    {
        switch ($returnCode) {
            case self::WARNING:
                $tag = 'comment';
                $message = $message ?: 'warning';
                break;
            case self::ERROR:
                $tag = 'error';
                break;
            case self::OKAY:
            default:
                $tag = 'info';
                $message = $message ?: $tag;
        }

        return '<' . $tag . '>' . ($message ?: $tag) . '</' . $tag . '>';
    }

    protected function checkPhpVersion(): int
    {
        return $this->evaluatePhpVersion(PHP_VERSION);
    }

    protected function evaluatePhpVersion(string $runningVersion): int
    {
        if (! str_starts_with($runningVersion, self::REQUIRED_PHP_BRANCH . '.')) {
            return self::ERROR;
        }

        if (version_compare($runningVersion, self::RECOMMENDED_PHP_VERSION, '<')) {
            return self::WARNING;
        }

        return self::OKAY;
    }

    protected function prefixIsNotUsed(): int
    {
        if ($this->connection->executeQuery('SHOW TABLES LIKE "' . $this->databasePrefix . '%"')->rowCount() !== 0) {
            return self::ERROR;
        }

        return self::OKAY;
    }

    protected function directoriesAreWritable(): int
    {
        $root = $this->projectDirectory . '/';

        foreach ($this->DirectoriesThatMustBeWritable as $directory) {
            if (! is_writable($root . $directory)) {
                return self::WARNING;
            }
        }

        return self::OKAY;
    }
}
