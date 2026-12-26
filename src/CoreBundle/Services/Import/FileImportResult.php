<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Exception;
use OutOfBoundsException;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\DamagedFileException;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\ParserException;
use Throwable;

class FileImportResult
{
    /**
     * @param ActivityDataContainer[] $Container
     */
    public function __construct(
        protected array $Container,
        protected string $FileName,
        protected string $OriginalFileName,
        protected ?Exception $Exception = null,
        private readonly ?string $relatedOriginalFileName = null
    ) {}

    /**
     * @return ActivityDataContainer[]
     */
    public function getContainers(): array
    {
        return $this->Container;
    }

    /**
     * @throws OutOfBoundsException
     */
    public function getContainer(int $index): ActivityDataContainer
    {
        return $this->Container[$index]
            ?? throw new OutOfBoundsException(sprintf('Import result has no activity with index %d.', $index));
    }

    public function getNumberOfActivities(): int
    {
        if ($this->isFailed()) {
            return 0;
        }

        return count($this->Container);
    }

    public function getFileName(): string
    {
        return $this->FileName;
    }

    public function getOriginalFileName(): string
    {
        return $this->OriginalFileName;
    }

    /**
     * @return list<string>
     */
    public function getSourceFileNames(): array
    {
        if ($this->relatedOriginalFileName === null || $this->relatedOriginalFileName === $this->OriginalFileName) {
            return [$this->OriginalFileName];
        }

        return [$this->OriginalFileName, $this->relatedOriginalFileName];
    }

    public function isFailed(): bool
    {
        return $this->Exception instanceof Exception;
    }

    public function getException(): ?Exception
    {
        return $this->Exception;
    }

    public function completeAndFilterContainer(ActivityDataContainerFilter $filter): void
    {
        if ($this->isFailed()) {
            return;
        }

        $indicesToRemove = [];
        $lastException = null;

        foreach ($this->Container as $index => $container) {
            try {
                $container->completeContinuousData();
                $filter->filter($container);
                $container->completeActivityData();
            } catch (ParserException $e) {
                $indicesToRemove[] = $index;
                $lastException = $e;
            } catch (Throwable $throwable) {
                $indicesToRemove[] = $index;
                $lastException = new DamagedFileException($throwable);
            }
        }

        if ($lastException instanceof ParserException) {
            $this->Exception = $lastException;

            foreach ($indicesToRemove as $index) {
                unset($this->Container[$index]);
            }

            $this->Container = array_values($this->Container);
        }
    }
}
