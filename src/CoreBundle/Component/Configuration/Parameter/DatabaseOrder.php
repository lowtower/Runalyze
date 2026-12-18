<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use ArrayIterator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Runalyze\Bundle\CoreBundle\Entity\Common\IdentifiableEntityInterface;
use Runalyze\Bundle\CoreBundle\Entity\Common\NamedEntityInterface;
use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 */
class DatabaseOrder extends Select
{
    /**
     * ID: ascending
     */
    public const string ASC = 'id-asc';

    /**
     * ID: descending
     */
    public const string DESC = 'id-desc';

    /**
     * Alphabetical
     */
    public const string ALPHA = 'alpha';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::ASC, [
            'options' => [
                self::ASC => $translator->trans('id (oldest first)'),
                self::DESC => $translator->trans('id (latest first)'),
                self::ALPHA => $translator->trans('alphabetical'),
            ],
        ]);
    }

    /**
     * As mysql query-string
     */
    public function asQuery(): string
    {
        return match ($this->value()) {
            self::ALPHA => 'ORDER BY `name` ASC',
            self::DESC => 'ORDER BY `id` DESC',
            default => 'ORDER BY `id` ASC',
        };
    }

    /**
     * @template TKey of array-key
     * @template TRow of array<string, mixed>
     * @param array<TKey, TRow> $data
     */
    public function sort(array &$data): void
    {
        $key = ($this->value() == self::ALPHA) ? 'name' : 'id';
        $desc = ($this->value() == self::DESC) ? -1 : 1;

        uasort($data, function (array $a, array $b) use ($key, $desc): int {
            if ($a[$key] == $b[$key]) {
                return 0;
            }

            if ($a[$key] < $b[$key]) {
                return -1 * $desc;
            }

            return $desc;
        });
    }

    /**
     * @template TKey of array-key
     * @template TValue
     * @param Collection<TKey, TValue> $collection
     * @return Collection<TKey, TValue>
     */
    public function sortCollection(Collection $collection): Collection
    {
        $key = ($this->value() == self::ALPHA) ? 'name' : 'id';
        $desc = ($this->value() == self::DESC) ? -1 : 1;

        /** @var ArrayIterator<TKey, TValue> $iterator */
        $iterator = $collection->getIterator();
        $iterator->uasort(function ($a, $b) use ($key, $desc): int {
            if ($key === 'name' && $a instanceof NamedEntityInterface && $b instanceof NamedEntityInterface) {
                if ($a->getName() === $b->getName()) {
                    return 0;
                }

                return ($a->getName() < $b->getName()) ? -1 * $desc : $desc;
            }

            if ($key === 'id' && $a instanceof IdentifiableEntityInterface && $b instanceof IdentifiableEntityInterface) {
                if ($a->getId() == $b->getId()) {
                    return 0;
                }

                return ($a->getId() < $b->getId()) ? -1 * $desc : $desc;
            }

            return 0;
        });

        return new ArrayCollection(iterator_to_array($iterator));
    }
}
