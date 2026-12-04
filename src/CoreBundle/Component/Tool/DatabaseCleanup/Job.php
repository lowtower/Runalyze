<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class Job
{
    /**
     * @var string[]
     */
    private array $Messages = [];

    private readonly TranslatorInterface $translator;

    public function __construct(
        private array $RequestData,
        protected \PDO $PDO,
        protected int $AccountId,
        protected string $DatabasePrefix,
        protected int $RunningSportId,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * Is task requested?
     *
     * @param string $enum
     */
    protected function isRequested($enum): bool
    {
        return isset($this->RequestData[$enum]) && $this->RequestData[$enum] === true;
    }

    abstract public function run();

    final protected function addMessage(string $string): void
    {
        $this->Messages[] = $string;
    }

    /**
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    final protected function addSuccessMessage(string $what, $oldValue, $newValue): void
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
