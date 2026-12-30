<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\UserRole;
use App\Services\TermsOfUseStore;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class AdminTermsControllerTest extends AbstractFixturesAwareWebTestCase
{
    private function terms(): TermsOfUseStore
    {
        $terms = self::getContainer()->get(TermsOfUseStore::class);
        $this->assertInstanceOf(TermsOfUseStore::class, $terms);

        return $terms;
    }

    protected function tearDown(): void
    {
        $this->terms()->save('text', '');
        parent::tearDown();
    }

    public function testAnonymousAndRegularAccountsCannotEditTerms(): void
    {
        $this->Client->request('GET', '/admin/terms');
        $this->isSuccessful($this->Client->getResponse(), false);
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');
        $this->Client->request('POST', '/admin/terms', [
            'form' => [
                'content' => 'Unauthorized',
            ],
        ]);
        $this->assertStatusCode(403, $this->Client);
        $this->assertSame('', $this->terms()->load()['content']);
    }

    public function testAdministratorCanSaveAndClearPlainText(): void
    {
        $this->loginAdministrator();
        $this->saveTerms('text', "Terms <b>as text</b>\nSecond line");
        $page = $this->makeClient()->request('GET', '/en/terms');
        $this->assertStringContainsString('Terms <b>as text</b>', $page->text());
        $this->assertCount(0, $page->filter('#terms-content b'));
        $this->assertCount(1, $page->filter('#terms-content br'));
        $this->saveTerms('text', '');
        $this->assertSame('', $this->terms()->load()['content']);
        $page = $this->makeClient()->request('GET', '/en/terms');
        $this->assertStringContainsString('No terms of use are configured.', $page->text());
    }

    public function testAdministratorCanSaveSanitizedHtmlAndCannotBypassCsrf(): void
    {
        $this->loginAdministrator();
        $this->saveTerms('html', '<section><div><h2>Terms</h2><p onclick="alert(1)">Valid <strong>text</strong><script>alert(1)</script><a href="javascript:alert(1)">unsafe</a><a href="https://example.test/">safe</a><img src="https://example.test/track"></p></div></section>');
        $page = $this->makeClient()->request('GET', '/en/terms');
        $this->assertCount(1, $page->filter('#terms-content h2'));
        $this->assertCount(1, $page->filter('#terms-content strong'));
        $this->assertStringNotContainsString('alert(1)', $page->filter('#terms-content')->text());
        $this->assertCount(0, $page->filter('#terms-content script, #terms-content img, #terms-content [onclick], #terms-content a[href^="javascript:"]'));
        $this->assertCount(1, $page->filter('#terms-content a[href="https://example.test/"]'));
        $this->Client->request('POST', '/admin/terms', [
            'form' => [
                'format' => 'text',
                'content' => 'Forged submission',
            ],
        ]);
        $this->assertStatusCode(422, $this->Client);
        $this->assertStringContainsString('<h2>Terms</h2>', $this->terms()->load()['content']);
    }

    public function testOversizedSanitizedTermsDoNotReplaceTheExistingTerms(): void
    {
        $this->loginAdministrator();
        $this->terms()->save('text', 'Previous terms.');
        $page = $this->Client->request('GET', '/admin/terms');
        $this->Client->submit($page->filter('form[name="form"]')->form([
            'form[format]' => 'html',
            'form[content]' => str_repeat('&', TermsOfUseStore::MAX_LENGTH),
        ]));
        $this->assertStatusCode(422, $this->Client);
        $this->assertSame('Previous terms.', $this->terms()->load()['content']);
    }

    private function loginAdministrator(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
    }

    private function saveTerms(string $format, string $content): void
    {
        $page = $this->Client->request('GET', '/admin/terms');
        $this->assertStatusCode(200, $this->Client);
        $this->Client->submit($page->filter('form[name="form"]')->form([
            'form[format]' => $format,
            'form[content]' => $content,
        ]));
        $this->assertStatusCode(303, $this->Client);
        $this->Client->followRedirect();
    }
}
