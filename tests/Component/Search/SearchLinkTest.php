<?php

declare(strict_types=1);

namespace App\Tests\Component\Search;

use App\Component\Search\SearchLink;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SearchLinkTest extends TestCase
{
    public function testLinkContainsTheFilter(): void
    {
        $this->assertSame('my/search?get=true&tagid=3', SearchLink::urlFor('tagid', 3));
        $this->assertSame('my/search?get=true&partner=Anna+%2B+Ben&opt[partner]=like', SearchLink::urlFor('partner', 'Anna + Ben', 'like'));
    }

    public function testSearchValuesCannotInjectAdditionalParametersOrAttributes(): void
    {
        $this->assertSame(
            'my/search?get=true&title=Hill+%26+%22trail%22%2Btest&opt[title]=like',
            SearchLink::urlFor('title', 'Hill & "trail"+test', 'like')
        );
    }
}
