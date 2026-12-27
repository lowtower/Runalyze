<?php

declare(strict_types=1);

namespace App\Component\Activity\Export\File;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Export\AbstractExporter;
use App\Component\Date\LocalTime;
use DateTimeInterface;
use DOMDocument;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Create exporter for given type
 *
 * @author Hannes Christiansen
 */
abstract class AbstractFileExporter extends AbstractExporter
{
    public const URL = 'activity/{id}/export/file/{enum}';

    protected string $FileContent = '';

    public function __construct(
        ActivityPresentationContext $context,
        protected readonly TranslatorInterface $translator
    ) {
        parent::__construct($context);
    }

    abstract public function extension(): string;

    abstract protected function createFile(): void;

    abstract public function enum(): int;

    public function iconClass(): string
    {
        return 'fa-file-alt';
    }

    public function url(): string
    {
        return str_replace(
            ['{id}', '{enum}'],
            [(string) $this->Context->activity()->id(), (string) $this->enum()],
            self::URL
        );
    }

    final protected function formatFileContentAsXML(): void
    {
        $XML = new DOMDocument('1.0');
        $XML->preserveWhiteSpace = false;
        $XML->loadXML($this->FileContent);
        $XML->formatOutput = true;

        $this->FileContent = (string) $XML->saveXML();
    }

    final protected function title(): string
    {
        return $this->withoutInvalidCharacters($this->Context->activity()->title());
    }

    final protected function notes(): string
    {
        return $this->withoutInvalidCharacters((string) $this->Context->activity()->notes());
    }

    /**
     * Name that other programs can recognize, or the name chosen by the user for sports without a profile.
     */
    final protected function sportName(): string
    {
        $sport = $this->Context->sport();

        return $this->withoutInvalidCharacters($sport->internalSport->englishName() ?? $sport->name);
    }

    /**
     * XML 1.0 does not allow most control characters, not even escaped.
     */
    private function withoutInvalidCharacters(string $text): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
    }

    /**
     * Activities store their local time as if it was UTC, but files contain the actual point in time.
     */
    final protected function timeToString(int $secondsSinceStart = 0): string
    {
        $activity = $this->Context->activity();
        $start = new LocalTime($activity->timestamp())->toInstant($activity->timezoneOffset(), $this->Context->accountTimezone());

        return $start->setTimestamp($start->getTimestamp() + $secondsSinceStart)->format(DateTimeInterface::ATOM);
    }

    final public function fileContent(): string
    {
        return $this->FileContent;
    }

    final public function createFileWithoutDirectDownload(): void
    {
        $this->createFile();
    }

    final public function toResponse(): Response
    {
        $this->createFile();

        $response = new Response($this->fileContent());
        $response->headers->set('Content-Type', $this->mimeType());
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->filename())
        );

        return $response;
    }

    /**
     * @see https://svn.apache.org/repos/asf/httpd/httpd/trunk/docs/conf/mime.types
     */
    abstract protected function mimeType(): string;

    final public function filename(): string
    {
        return $this->Context->accountId() . '-Activity_'
            . gmdate('Y-m-d_H-i', $this->Context->activity()->timestamp())
            . '_' . $this->Context->activity()->id() . '.' . $this->extension();
    }
}
