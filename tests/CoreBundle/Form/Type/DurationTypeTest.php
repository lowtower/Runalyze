<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form\Type;

use Runalyze\Bundle\CoreBundle\Form\Type\DurationType;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Forms;

final class DurationTypeTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var DurationType
     */
    protected $Type;

    protected function setUp(): void
    {
        $this->Type = new DurationType();
    }

    public function testTransform(): void
    {
        $this->assertEquals('0:00', $this->Type->transform(null));
        $this->assertEquals('0:00', $this->Type->transform(0));
        $this->assertEquals('0:27', $this->Type->transform(27));
        $this->assertEquals('1:00:00', $this->Type->transform(3600));
        $this->assertEquals('1d 00:00:12', $this->Type->transform(86412));
    }

    public function testThatNullIsNotPossible(): void
    {
        $this->expectException(TransformationFailedException::class);

        $this->Type->setRequired(true);
        $this->Type->reverseTransform(null);
    }

    public function testRequiredOptionIsIsolatedPerField(): void
    {
        $formFactory = Forms::createFormFactory();
        $required = $formFactory->create(DurationType::class, null, [
            'required' => true,
        ]);
        $optional = $formFactory->create(DurationType::class, null, [
            'required' => false,
        ]);

        $required->submit('');
        $optional->submit('');

        $this->assertFalse($required->isSynchronized());
        $this->assertTrue($optional->isSynchronized());
        $this->assertNull($optional->getData());
    }

    public function testReverseTransform(): void
    {
        $this->assertEquals(0, $this->Type->reverseTransform('0:00'));
        $this->assertEquals(194, $this->Type->reverseTransform('3:14'));
        $this->assertEquals(10799, $this->Type->reverseTransform('2:59:59'));
        $this->assertEquals(310500, $this->Type->reverseTransform('3d 14:15:00'));
        $this->assertEqualsWithDelta(234.2, $this->Type->reverseTransform('3:54,2'), 1e-9);
        $this->assertEqualsWithDelta(10.05, $this->Type->reverseTransform('0:10.05'), 1e-9);
        $this->assertEqualsWithDelta(3723.456, $this->Type->reverseTransform('1:02:03,456'), 1e-9);
        $this->assertEqualsWithDelta(86412.5, $this->Type->reverseTransform('1d 00:00:12,5'), 1e-9);
        $this->assertEquals(86400, $this->Type->reverseTransform('24:00:00'));
        $this->assertEquals(97988, $this->Type->reverseTransform('27:13:08'));
        $this->assertEquals(360000, $this->Type->reverseTransform('100:00:00'));
    }
}
