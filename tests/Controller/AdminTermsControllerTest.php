<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\UserRole;
use App\Component\Legal\LegalDocument;
use App\Services\LegalDocumentStore;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class AdminTermsControllerTest extends AbstractFixturesAwareWebTestCase
{
    private function terms(): LegalDocumentStore
    {
        $terms = self::getContainer()->get(LegalDocumentStore::class);
        $this->assertInstanceOf(LegalDocumentStore::class, $terms);

        return $terms;
    }

    protected function tearDown(): void
    {
        foreach (['en', 'de', 'fr'] as $language) {
            $this->terms()->save(LegalDocument::Terms, $language, 'text', '');
            $this->terms()->save(LegalDocument::Privacy, $language, 'text', '');
        }
        parent::tearDown();
    }

    public function testAnonymousAndRegularAccountsCannotEditTerms(): void
    {
        $this->Client->request('GET', '/admin/terms?language=en');
        $this->isSuccessful($this->Client->getResponse(), false);
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');
        $this->Client->request('POST', '/admin/terms?language=en', [
            'form' => [
                'content' => 'Unauthorized',
            ],
        ]);
        $this->assertStatusCode(403, $this->Client);
        $this->assertSame('', $this->terms()->load(LegalDocument::Terms, 'en')['content']);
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
        $this->assertSame('', $this->terms()->load(LegalDocument::Terms, 'en')['content']);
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
        $this->Client->request('POST', '/admin/terms?language=en', [
            'form' => [
                'format' => 'text',
                'content' => 'Forged submission',
            ],
        ]);
        $this->assertStatusCode(422, $this->Client);
        $this->assertStringContainsString('<h2>Terms</h2>', $this->terms()->load(LegalDocument::Terms, 'en')['content']);
    }

    public function testOversizedSanitizedTermsDoNotReplaceTheExistingTerms(): void
    {
        $this->loginAdministrator();
        $this->terms()->save(LegalDocument::Terms, 'en', 'text', 'Previous terms.');
        $page = $this->Client->request('GET', '/admin/terms?language=en');
        $this->Client->submit($page->filter('form[name="form"]')->form([
            'form[format]' => 'html',
            'form[content]' => str_repeat('&', LegalDocumentStore::MAX_LENGTH),
        ]));
        $this->assertStatusCode(422, $this->Client);
        $this->assertSame('Previous terms.', $this->terms()->load(LegalDocument::Terms, 'en')['content']);
    }

    public function testMultipleLanguagesAndPrivacyPolicyArePublishedIndependently(): void
    {
        $this->loginAdministrator();
        $this->saveTerms('text', 'English terms.', 'en');
        $this->saveTerms('text', 'Deutsche Bedingungen.', 'de');
        $this->saveTerms('text', 'English privacy policy.', 'en', 'privacy');
        $editor = $this->Client->request('GET', '/admin/privacy?language=de');
        $this->assertCount(8, $editor->filter('#legal-document-language option'));
        $this->assertSame('de', $editor->filter('#legal-document-language option[selected]')->attr('value'));
        $this->assertSame('', $editor->filter('textarea[name="form[content]"]')->text());
        $editor = $this->Client->submit($editor->filter('#legal-document-language-form')->form([
            'language' => 'en',
        ]));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('en', $editor->filter('#legal-document-language option[selected]')->attr('value'));
        $this->assertSame('English privacy policy.', $editor->filter('textarea[name="form[content]"]')->text());
        $this->assertSame('', $this->terms()->load(LegalDocument::Privacy, 'de')['content']);
        $editor = $this->Client->request('GET', '/admin/terms?language=en');
        $editor = $this->Client->submit($editor->filter('#legal-document-language-form')->form([
            'language' => 'de',
        ]));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('de', $editor->filter('#legal-document-language option[selected]')->attr('value'));
        $this->assertSame('Deutsche Bedingungen.', $editor->filter('textarea[name="form[content]"]')->text());
        $this->saveTerms('html', '<h2>Datenschutz</h2><script>alert(1)</script><p>Informationen.</p>', 'de', 'privacy');

        $visitor = $this->makeClient();
        $page = $visitor->request('GET', '/de/privacy');
        $this->assertSame('de', $page->filter('#privacy-content')->attr('lang'));
        $this->assertStringContainsString('Informationen.', $page->filter('#privacy-content')->text());
        $this->assertCount(0, $page->filter('#privacy-content script'));
        $page = $visitor->request('GET', '/fr/privacy');
        $this->assertSame('en', $page->filter('#privacy-content')->attr('lang'));
        $this->assertStringContainsString('This document is shown in English', $page->filter('.d-alert-info')->text());
        $this->assertStringContainsString('English privacy policy.', $page->filter('#privacy-content')->text());
        $page = $visitor->request('GET', '/de/terms');
        $this->assertStringContainsString('Deutsche Bedingungen.', $page->filter('#terms-content')->text());
        $this->saveTerms('text', '', 'de', 'privacy');
        $this->assertSame('English privacy policy.', $this->terms()->resolve(LegalDocument::Privacy, 'de')['content']);
        $this->assertSame('Deutsche Bedingungen.', $this->terms()->load(LegalDocument::Terms, 'de')['content']);
    }

    public function testPrivacyPolicyCannotBeOverwrittenWithAnotherLanguageOrDocumentToken(): void
    {
        $this->loginAdministrator();
        $this->saveTerms('text', 'German privacy policy.', 'de', 'privacy');
        $page = $this->Client->request('GET', '/admin/terms?language=en');
        $token = $page->filter('input[name="form[_token]"]')->attr('value');
        $this->Client->request('POST', '/admin/privacy?language=de', [
            'form' => [
                'format' => 'text',
                'content' => 'Forged change',
                '_token' => $token,
            ],
        ]);
        $this->assertStatusCode(422, $this->Client);
        $this->assertSame('German privacy policy.', $this->terms()->load(LegalDocument::Privacy, 'de')['content']);
    }

    public function testInvalidAdminLanguageAndMissingPrivacyPolicy(): void
    {
        $this->loginAdministrator();
        $this->Client->request('GET', '/admin/privacy?language=invalid');
        $this->assertStatusCode(404, $this->Client);
        $page = $this->makeClient()->request('GET', '/en/privacy');
        $this->assertStringContainsString('No privacy policy is configured.', $page->text());
    }

    private function loginAdministrator(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
    }

    private function saveTerms(string $format, string $content, string $language = 'en', string $document = 'terms'): void
    {
        $page = $this->Client->request('GET', '/admin/' . $document . '?language=' . $language);
        $this->assertStatusCode(200, $this->Client);
        $this->Client->submit($page->filter('form[name="form"]')->form([
            'form[format]' => $format,
            'form[content]' => $content,
        ]));
        $this->assertStatusCode(303, $this->Client);
        $this->Client->followRedirect();
    }
}
