<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * For templates of whole pages, which depend on a request
 */
trait RendersPagesTrait
{
    use RendersApplicationTemplatesTrait;

    /**
     * @param array<string, mixed> $data
     */
    private function renderPage(string $template, array $data): Crawler
    {
        $request = Request::create('/');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);

        return new Crawler($this->renderTemplate($template, $data));
    }

    /**
     * @return list<string>
     */
    private function cellTexts(Crawler $page): array
    {
        return $page->filter('td')->each(static fn (Crawler $cell): string => $cell->text());
    }
}
