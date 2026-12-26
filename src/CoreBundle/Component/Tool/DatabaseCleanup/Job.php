<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Symfony\Contracts\Translation\TranslatorInterface;

abstract class Job
{
    /**
     * @var string[]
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

    /**
     * @param string $html is not escaped
     */
    final protected function addMessage(string $html): void
    {
        $this->Messages[] = $html;
    }

    final protected function addSuccessMessage(string $what, mixed $oldValue, mixed $newValue): void
    {
        $this->Messages[] = sprintf(
            $this->translator->trans('%s has been recalculated. New value: <strong>%s</strong> (old value: %s)'),
            $what,
            $newValue,
            $oldValue
        );
    }

    /**
     * @return string[]
     */
    final public function messages(): array
    {
        return $this->Messages;
    }
}
