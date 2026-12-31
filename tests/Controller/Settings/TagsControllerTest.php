<?php

declare(strict_types=1);

namespace App\Tests\Controller\Settings;

use App\Entity\Account;
use App\Entity\Tag;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class TagsControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
    }

    /**
     * @throws RuntimeException if no form's name attribute contains $partialFormName
     */
    private function getFormByName(Crawler $crawler, string $partialFormName): Form
    {
        $forms = $crawler->filter('form');

        for ($i = 0; $i < $forms->count(); $i++) {
            $formNode = $forms->eq($i);
            $name = $formNode->attr('name') ?? '';

            if (str_contains($name, $partialFormName)) {
                return $formNode->form();
            }
        }

        if ($forms->count() === 1) {
            return $forms->eq(0)->form();
        }

        $availableNames = $forms->each(fn ($node) => $node->attr('name') ?? '(no name)');
        throw new RuntimeException(sprintf(
            'No form with name attribute containing "%s" found. Available forms: %s',
            $partialFormName,
            implode(', ', $availableNames)
        ));
    }

    /**
     * @throws RuntimeException if no field name contains $partialName
     */
    private function findFieldName(Form $form, string $partialName): string
    {
        foreach (array_keys($form->all()) as $name) {
            if (str_contains($name, $partialName)) {
                return $name;
            }
        }

        throw new RuntimeException(sprintf(
            'No field containing "%s" found. Available fields: %s',
            $partialName,
            implode(', ', array_keys($form->all()))
        ));
    }

    /**
     * @throws RuntimeException if the overview page renders no delete form to read a token from
     */
    private function extractDeleteTagCsrfToken(): string
    {
        $this->persistTagForAccount($this->Account, 'token-source-tag');

        $crawler = $this->Client->request('GET', '/settings/tags');
        $input = $crawler->filter('form[action$="/delete"] input[name="_token"]')
            ->first();

        if ($input->count() === 0) {
            throw new RuntimeException('Expected the tags overview to render at least one delete form to extract a valid CSRF token from.');
        }

        return (string) $input->attr('value');
    }

    private function persistTagForAccount(Account $account, string $name = 'test-tag'): Tag
    {
        $tag = new Tag()
            ->setAccount($account)
            ->setTag($name);

        $this->getEntityManager()
            ->persist($tag);
        $this->getEntityManager()
            ->flush();
        $this->getEntityManager()
            ->refresh($tag);

        return $tag;
    }

    public function testOverviewActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/tags');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testOverviewActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/tags');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testOverviewActionListsExistingTags(): void
    {
        $this->persistTagForAccount($this->Account, 'zebra-tag');
        $this->persistTagForAccount($this->Account, 'alpha-tag');
        $this->persistTagForAccount($this->getEmptyAccount(), 'other-account-tag');

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/tags');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('alpha-tag', $crawler->filter('main#page')->text());
        $this->assertCount(2, $crawler->filter('#tags form[data-confirm]:not(.ajax)'));
        $this->assertCount(2, $crawler->filter('#tags a[href$="/edit"]:not(.window)'));
        $this->assertStringContainsString('zebra-tag', $crawler->filter('body')->text());
        $this->assertStringNotContainsString('other-account-tag', $crawler->filter('body')->text());
    }

    public function testTagEditActionRequiresAuthentication(): void
    {
        $tag = $this->persistTagForAccount($this->Account);

        $this->Client->request('GET', '/settings/tags/' . $tag->getId() . '/edit');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testTagEditActionReturns404ForUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/tags/314159/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testTagEditActionReturns404ForTagOwnedByAnotherAccount(): void
    {
        $otherTag = $this->persistTagForAccount($this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/tags/' . $otherTag->getId() . '/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testSubmittingValidTagEditFormPersistsChanges(): void
    {
        $tag = $this->persistTagForAccount($this->Account, 'original-tag');

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/tags/' . $tag->getId() . '/edit');
        $form = $this->getFormByName($crawler, 'tag');

        $form[$this->findFieldName($form, '[tag]')] = 'updated-tag';

        $this->Client->submit($form);
        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/settings/tags', $this->Client->getResponse()->headers->get('Location'));

        $reloaded = $this->findFresh(Tag::class, $this->idOf($tag));
        $this->assertInstanceOf(Tag::class, $reloaded);
        $this->assertSame('updated-tag', $reloaded->getTag());
    }

    public function testSubmittingTagEditFormWithBlankTagShowsValidationErrorInsteadOfCrashing(): void
    {
        $tag = $this->persistTagForAccount($this->Account, 'original-tag');

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/tags/' . $tag->getId() . '/edit');
        $form = $this->getFormByName($crawler, 'tag');

        $form[$this->findFieldName($form, '[tag]')] = '';

        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $reloaded = $this->findFresh(Tag::class, $this->idOf($tag));
        $this->assertInstanceOf(Tag::class, $reloaded);
        $this->assertSame('original-tag', $reloaded->getTag());
    }

    public function testTagDeleteActionRequiresAuthentication(): void
    {
        $tag = $this->persistTagForAccount($this->Account);

        $this->Client->request('POST', '/settings/tags/' . $tag->getId() . '/delete');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testTagDeleteActionReturns404ForUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteTagCsrfToken();

        $this->Client->request('POST', '/settings/tags/314159/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $this->Client);
    }

    public function testTagDeleteActionReturns404ForTagOwnedByAnotherAccount(): void
    {
        $otherTag = $this->persistTagForAccount($this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteTagCsrfToken();

        $this->Client->request('POST', '/settings/tags/' . $otherTag->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $this->Client);
        $this->assertInstanceOf(Tag::class, $this->findFresh(Tag::class, $this->idOf($otherTag)));
    }

    public function testTagDeleteActionWithInvalidCsrfTokenDoesNotDelete(): void
    {
        $tag = $this->persistTagForAccount($this->Account);
        $tagId = $this->idOf($tag);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('POST', '/settings/tags/' . $tagId . '/delete', [
            '_token' => 'invalid-token',
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertInstanceOf(Tag::class, $this->findFresh(Tag::class, $tagId));
    }

    public function testTagDeleteActionDeletesTag(): void
    {
        $tag = $this->persistTagForAccount($this->Account, 'tag-to-be-deleted');
        $tagId = $this->idOf($tag);

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/tags');

        $this->Client->submit($crawler->filter(sprintf('form[action$="/settings/tags/%d/delete"]', $tagId))->form());

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/settings/tags', $this->Client->getResponse()->headers->get('Location'));
        $this->assertNull($this->findFresh(Tag::class, $tagId));
    }
}
