<?php

declare(strict_types=1);

namespace Runalyze\Tests\Profile\View;

use Runalyze\Profile\View\DatasetPrivacyProfile;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class DatasetPrivacyProfileTest extends \PHPUnit\Framework\TestCase
{
    public function testStringForPrivate(): void
    {
        $this->assertSame('private', DatasetPrivacyProfile::stringFor(new FakeTranslator(), DatasetPrivacyProfile::PRIVATE_KEY));
    }

    public function testStringForPublic(): void
    {
        $this->assertSame('public', DatasetPrivacyProfile::stringFor(new FakeTranslator(), DatasetPrivacyProfile::PUBLIC_KEY));
    }

    public function testStringForInvalidId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DatasetPrivacyProfile::stringFor(new FakeTranslator(), 42);
    }

    public function testChoices(): void
    {
        $this->assertSame([
            'private' => DatasetPrivacyProfile::PRIVATE_KEY,
            'public' => DatasetPrivacyProfile::PUBLIC_KEY,
        ], DatasetPrivacyProfile::getChoices(new FakeTranslator()));
    }

    public function testChoicesWithRegistryFallback(): void
    {
        $choices = DatasetPrivacyProfile::getChoices();

        $this->assertSame(
            [DatasetPrivacyProfile::PRIVATE_KEY, DatasetPrivacyProfile::PUBLIC_KEY],
            array_values($choices)
        );
        $this->assertNotContains('', array_keys($choices));
    }
}
