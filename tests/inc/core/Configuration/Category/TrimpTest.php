<?php

declare(strict_types=1);

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TrimpTest extends \PHPUnit\Framework\TestCase
{
    protected Trimp $object;

    protected function setUp(): void
    {
        $this->object = new Trimp(new FakeTranslator());
    }

    public function testKeysReturnsAllRegisteredHandlesInDeclarationOrder(): void
    {
        $this->assertSame([
            'ATL_DAYS',
            'CTL_DAYS',
            'TRIMP_MODEL_IN_PERCENT',
            'TSB_IN_PERCENT',
        ], $this->object->keys());
    }

    public function testValidatedPercentFlagChangesRequestPluginReload(): void
    {
        $this->assertSame(ReloadFlag::PLUGINS, $this->object->updateFromValidatedValues([
            'TSB_IN_PERCENT' => true,
        ]));
    }
}
