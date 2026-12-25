<?php

declare(strict_types=1);

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class VO2maxTest extends \PHPUnit\Framework\TestCase
{
    protected VO2max $object;

    protected function setUp(): void
    {
        $this->object = new VO2max(new FakeTranslator());
    }

    public function testKeysReturnsAllRegisteredHandlesInDeclarationOrder(): void
    {
        $this->assertSame([
            'VO2MAX_DAYS',
            'VO2MAX_MANUAL_CORRECTOR',
            'VO2MAX_MANUAL_VALUE',
            'VO2MAX_USE_CORRECTION_FOR_ELEVATION',
            'VO2MAX_CORRECTION_POSITIVE_ELEVATION',
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION',
        ], $this->object->keys());
    }

    public function testValidatedManualValueChangeRequestsPluginReload(): void
    {
        $this->assertSame(ReloadFlag::PLUGINS, $this->object->updateFromValidatedValues([
            'VO2MAX_MANUAL_VALUE' => '60',
        ]));
    }
}
