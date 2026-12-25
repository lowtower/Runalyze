<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\File;

use DateTimeInterface;
use DOMDocument;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\AbstractExporter;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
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
        return 'far fa-file-alt';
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
