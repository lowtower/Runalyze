<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\MessageHandler;

use Exception;
use InvalidArgumentException;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\PosterGeneratedMessage;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Converter\AbstractSvgToPngConverter;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Converter\RsvgConverter;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\FileHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GenerateJsonData;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GeneratePoster;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\PosterGenerationStateResolver;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use RuntimeException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;

#[AsMessageHandler]
class PosterGenerationMessageHandler
{
    private readonly string $dataDir;

    /**
     * @throws InvalidArgumentException if the data directory does not exist
     */
    public function __construct(
        #[WithMonologChannel('queue')]
        private readonly LoggerInterface $logger,
        private readonly AccountRepository $accountRepository,
        private readonly SportRepository $sportRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly GenerateJsonData $generateJsonData,
        private readonly GeneratePoster $generatePoster,
        private readonly FileHandler $fileHandler,
        private readonly MessageBusInterface $bus,
        private readonly PosterGenerationStateResolver $stateResolver,
        #[Autowire(param: 'app.data_directory')]
        string $dataDirectory,
        #[Autowire(param: 'app.rsvg_path')]
        private readonly string $rsvgPath,
        private readonly ClockInterface $clock
    ) {
        $realDataDirectory = realpath($dataDirectory);

        if ($realDataDirectory === false) {
            throw new InvalidArgumentException(sprintf('Data directory "%s" does not exist.', $dataDirectory));
        }

        $this->dataDir = $realDataDirectory;
    }

    public function __invoke(PosterGenerationMessage $message): void
    {
        $account = $this->accountRepository->find($message->getAccountId());
        $sport = $this->sportRepository->find($message->getSportId());

        if ($account === null || $sport === null || $sport->getAccount()->getId() !== $account->getId()) {
            return;
        }

        try {
            $this->generateJsonData->createJsonFilesFor($account, $sport, $message->getYear());

            $generatedFiles = $this->generatePosters($message, $account, $sport);

            $state = $this->stateResolver->resolve($generatedFiles, count($message->getTypes()));
            $this->notificationRepository->save(
                Notification::createFromMessage(new PosterGeneratedMessage($state), $account, $this->clock->now()->getTimestamp())
            );

            if ($state !== PosterGeneratedMessage::STATE_FAILED) {
                $this->bus->dispatch(new PosterReadyMail($message->getAccountId(), $state));
            }
        } finally {
            $this->generateJsonData->deleteGeneratedFiles();
            gc_collect_cycles();
        }
    }

    private function generatePosters(PosterGenerationMessage $message, Account $account, Sport $sport): int
    {
        $jsonFiles = new Finder()->files()
            ->in($this->generateJsonData->getPathToJsonFiles());

        if ($jsonFiles->count() === 0) {
            return 0;
        }

        $generatedFiles = 0;
        $filesystem = new Filesystem();

        foreach ($message->getTypes() as $type) {
            $temporaryFile = null;

            try {
                $this->generatePoster->buildCommand(
                    $type,
                    $this->generateJsonData->getPathToJsonFiles(),
                    $message->getYear(),
                    $account,
                    $sport,
                    $message->getTitle(),
                    $message->getBackgroundColor(),
                    $message->getTrackColor(),
                    $message->getTextColor(),
                    $message->getRaceColor()
                );

                $finalName = $this->fileHandler->buildFinalFileName($account, $sport, $message->getYear(), $type, $message->getSize());
                $finalFile = $this->exportDirectory() . $finalName;
                $converter = $this->getConverter();
                $converter->setHeight($message->getSize());
                $svgFile = $this->generatePoster->generate();
                $temporaryFile = $this->exportDirectory() . 'poster-tmp-' . bin2hex(random_bytes(16)) . '.png';

                if (! file_exists($svgFile)) {
                    throw new RuntimeException('Generated SVG file does not exist: ' . $svgFile);
                }

                $exitCode = $converter->callConverter($svgFile, $temporaryFile);

                if ($exitCode > 0) {
                    throw new RuntimeException('Error while converting with error-code=' . $exitCode);
                }

                $filesystem->rename($temporaryFile, $finalFile, true);

                if ($filesystem->exists($finalFile)) {
                    $generatedFiles++;
                }
            } catch (Exception $e) {
                $this->logPosterFailure($type, $e);
            } finally {
                try {
                    $this->generatePoster->deleteSvg();
                } catch (Exception $e) {
                    $this->logPosterFailure($type, $e);
                }

                if ($temporaryFile !== null) {
                    try {
                        $filesystem->remove($temporaryFile);
                    } catch (Exception $e) {
                        $this->logPosterFailure($type, $e);
                    }
                }
            }
        }

        return $generatedFiles;
    }

    private function logPosterFailure(string $type, Exception $e): void
    {
        $context = [
            'type' => $type,
            'exception' => $e,
        ];

        if ($e instanceof ProcessFailedException) {
            $context['processErrorOutput'] = $e->getProcess()->getErrorOutput();
        }

        $this->logger->error('Poster creation failed', $context);
    }

    private function getConverter(): AbstractSvgToPngConverter
    {
        return new RsvgConverter($this->rsvgPath);
    }

    private function exportDirectory(): string
    {
        return $this->dataDir . '/poster/';
    }
}
