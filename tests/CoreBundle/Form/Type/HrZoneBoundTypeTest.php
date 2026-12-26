<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form\Type;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Form\Type\HrZoneBoundType;
use Symfony\Component\Form\Forms;

final class HrZoneBoundTypeTest extends TestCase
{
    public function testRequiredOptionIsIsolatedPerField(): void
    {
        $formFactory = Forms::createFormFactory();
        $required = $formFactory->create(HrZoneBoundType::class, null, [
            'required' => true,
        ]);
        $optional = $formFactory->create(HrZoneBoundType::class, null, [
            'required' => false,
        ]);

        $required->submit('');
        $optional->submit('');

        $this->assertFalse($required->isSynchronized());
        $this->assertTrue($optional->isSynchronized());
        $this->assertNull($optional->getData());
    }

    #[DataProvider('submittedBounds')]
    public function testOnlyValidBoundsAreAccepted(string $bound, bool $isValid): void
    {
        $form = Forms::createFormFactory()->create(HrZoneBoundType::class);

        $form->submit($bound);

        $this->assertSame($isValid, $form->isSynchronized());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function submittedBounds(): iterable
    {
        yield 'valid' => ['Easy:130:#00ff00', true];
        yield 'missing heart rate' => ['Easy', false];
    }
}
