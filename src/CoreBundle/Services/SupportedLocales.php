<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class SupportedLocales
{
    /**
     * @param array<string, array{name: string, locale: string}> $locales
     */
    public function __construct(
        #[Autowire(param: 'locales')]
        private array $locales
    ) {}

    /**
     * @return list<string>
     */
    public function getCodes(): array
    {
        return array_keys($this->locales);
    }

    public function resolve(mixed $locale): ?string
    {
        return is_string($locale) && isset($this->locales[$locale]) ? $locale : null;
    }

    /**
     * @return array<string, string>
     */
    public function getChoices(): array
    {
        $choices = [];

        foreach ($this->locales as $code => $definition) {
            $choices[$definition['name']] = $code;
        }

        return $choices;
    }
}
