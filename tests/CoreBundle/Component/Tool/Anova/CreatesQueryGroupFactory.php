<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Anova;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\QueryGroupFactory;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TypeRepository;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @mixin TestCase
 */
trait CreatesQueryGroupFactory
{
    private function createQueryGroupFactory(?TranslatorInterface $translator = null): QueryGroupFactory
    {
        return new QueryGroupFactory(
            $this->createStub(SportRepository::class),
            $this->createStub(TypeRepository::class),
            $this->createStub(EquipmentRepository::class),
            $translator ?? new FakeTranslator()
        );
    }
}
