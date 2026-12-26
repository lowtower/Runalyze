<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

abstract class Job
{
    /**
     * @var list<string|Markup>
     */
    private array $Messages = [];

    /**
     * @param array<string, bool|string|null> $RequestData
     */
    public function __construct(
        private array $RequestData,
        protected int $AccountId,
        protected readonly TranslatorInterface $translator
    ) {}

    protected function isRequested(string $enum): bool
    {
        return isset($this->RequestData[$enum]) && $this->RequestData[$enum] === true;
    }

    abstract public function run(): void;

    final protected function addMessage(string $text): void
    {
        $this->Messages[] = $text;
    }

    /**
     * @param string $html is not escaped
     */
    final protected function addHtmlMessage(string $html): void
    {
        $this->Messages[] = new Markup($html, 'UTF-8');
    }

    /**
     * @param string $what is not escaped
     */
    final protected function addSuccessMessage(string $what, int|string $oldValue, int|string $newValue): void
    {
        $this->addHtmlMessage(sprintf(
            $this->translator->trans('%s has been recalculated. New value: <strong>%s</strong> (old value: %s)'),
            $what,
            $newValue,
            $oldValue
        ));
    }

    /**
     * @return list<string|Markup>
     */
    final public function messages(): array
    {
        return $this->Messages;
    }
}
