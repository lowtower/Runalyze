<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Search;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchLink;

#[Group('default')]
final class SearchLinkTest extends TestCase
{
    public function testEmptyLinkAndEquipmentLink(): void
    {
        $this->assertSame('my/search?get=true', new SearchLink()->url());
        $this->assertSame(
            '<a data-size="big" class="window" href="my/search?get=true&equipmentid=12">Shoes &amp; socks</a>',
            SearchLink::to('equipmentid', 12, 'Shoes &amp; socks')
        );
    }

    public function testSearchValuesCannotInjectAdditionalParametersOrAttributes(): void
    {
        $link = new SearchLink();
        $link->addParam('title', 'Hill & "trail"+test', 'like');

        $this->assertSame('my/search?get=true&title=Hill+%26+%22trail%22%2Btest&opt[title]=like', $link->url());
    }

    public function testArrayFiltersAndSortingRetainLegacyParameterNames(): void
    {
        $link = new SearchLink();
        $link->addParam('sportid[]', [1, 2]);
        $link->fromTo(new DateTimeImmutable('2025-01-02 12:00')->getTimestamp(), new DateTimeImmutable('2025-01-03 12:00')->getTimestamp());
        $link->sortBy('distance', true);
        $link->sendToMultiEditor();

        $this->assertSame(
            'my/search?get=true&sportid[]=1&sportid[]=2&date-from=02.01.2025&date-to=03.01.2025&search-sort-by=distance&search-sort-order=ASC&send-to-multi-editor=1',
            $link->url()
        );
        $this->assertSame('my/search?get=true&tagid=3', SearchLink::urlFor('tagid', 3));
        $this->assertSame('my/search?get=true&partner=Anna+%2B+Ben&opt[partner]=like', SearchLink::urlFor('partner', 'Anna + Ben', 'like'));
    }
}
