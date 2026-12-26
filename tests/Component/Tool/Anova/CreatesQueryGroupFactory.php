<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\Anova;

use App\Component\Tool\Anova\QueryGroup\QueryGroupFactory;
use App\Repository\EquipmentRepository;
use App\Repository\SportRepository;
use App\Repository\TypeRepository;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\TestCase;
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
