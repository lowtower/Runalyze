<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\AccountAccessEvent;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class AccountAccessEventTest extends TestCase
{
    public function testEventExposesOperationalMetadata(): void
    {
        $event = new AccountAccessEvent(11, 22, AccountAccessEvent::ACTION_SUSPENDED, 1_700_000_000);

        $this->assertNull($event->getId());
        $this->assertSame(11, $event->getAccountId());
        $this->assertSame(22, $event->getActorId());
        $this->assertSame(AccountAccessEvent::ACTION_SUSPENDED, $event->getAction());
        $this->assertSame(1_700_000_000, $event->getCreatedAt());
    }
}
