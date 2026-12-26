<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Settings;

use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Controller\Settings\SettingsController;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Dataset;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Mime\Email;
use Symfony\Component\Process\Process;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class SettingsControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
    }

    /**
     * @throws RuntimeException if the page does not contain exactly one form
     */
    private function getSingleForm(Crawler $crawler): Form
    {
        $forms = $crawler->filter('form');

        if ($forms->count() !== 1) {
            throw new RuntimeException(sprintf('Expected exactly one form on the page, found %d.', $forms->count()));
        }

        return $forms->form();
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

    private function getChoiceField(Form $form, string $name): ChoiceFormField
    {
        /** @var ChoiceFormField $field */
        $field = $form[$name];

        return $field;
    }

    public function testLoadedAccountHasNoValidationViolations(): void
    {
        $validator = self::getContainer()->get('validator');
        $this->assertInstanceOf(ValidatorInterface::class, $validator);

        $violations = [];

        foreach ($validator->validate($this->Account) as $violation) {
            $violations[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
        }

        $this->assertSame([], $violations);
    }

    private function fieldVisibilityToken(): string
    {
        $crawler = $this->Client->request('POST', '/activity/new');
        $this->assertStatusCode(200, $this->Client);
        $token = $crawler->filter('#activity')->attr('data-activity-form-visibility-token');
        $this->assertNotNull($token);
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testFieldVisibilityRequiresAuthentication(): void
    {
        $this->Client->request('POST', '/settings/activity-form/field-visibility', [
            'key' => 'SPORT',
            'value' => 'false',
        ]);

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testFieldVisibilityPersistsBothStatesAndRendersTheUpdatedForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->fieldVisibilityToken();

        foreach (['false', 'true'] as $value) {
            $this->Client->request('POST', '/settings/activity-form/field-visibility', [
                'key' => 'SPORT',
                'value' => $value,
                '_token' => $token,
            ]);
            $this->assertStatusCode(204, $this->Client);

            $configuration = self::getContainer()->get(ConfRepository::class)
                ->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT');
            $this->assertNotNull($configuration);
            $this->assertSame($value, $configuration->getValue());
            $crawler = $this->Client->request('POST', '/activity/new');
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame($value, $crawler->filter('#fieldset-sports legend button')->attr('aria-expanded'));
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidFieldVisibilityRequests')]
    public function testFieldVisibilityRejectsInvalidRequests(string $method, array $parameters, int $status): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->fieldVisibilityToken();
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_SPORT', 'true');

        $this->Client->request($method, '/settings/activity-form/field-visibility', array_merge([
            'key' => 'SPORT',
            'value' => 'false',
            '_token' => $token,
        ], $parameters));

        $this->assertStatusCode($status, $this->Client);
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT')?->getValue());
        $this->assertNull($repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_UNKNOWN'));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, int}>
     */
    public static function invalidFieldVisibilityRequests(): iterable
    {
        yield 'GET is not allowed' => ['GET', [], 405];
        yield 'empty token' => ['POST', [
            '_token' => '',
        ], 403];
        yield 'invalid token' => ['POST', [
            '_token' => 'invalid',
        ], 403];
        yield 'unknown key' => ['POST', [
            'key' => 'UNKNOWN',
        ], 400];
        yield 'invalid visibility' => ['POST', [
            'value' => '1',
        ], 400];
        yield 'empty visibility' => ['POST', [
            'value' => '',
        ], 400];
        yield 'array key' => ['POST', [
            'key' => ['SPORT'],
        ], 400];
        yield 'array visibility' => ['POST', [
            'value' => ['false'],
        ], 400];
    }

    private function mapLayerToken(): string
    {
        $crawler = $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/settings/activity-view/map-layer', $crawler->filter('meta[name="runalyze-map-layer-url"]')->attr('content'));
        $token = $crawler->filter('meta[name="runalyze-map-layer-token"]')->attr('content');
        $this->assertNotNull($token);
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testActivitySettingsAcceptOnlyFormTokensForTheMatchingAction(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_SPORT', 'true');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_LEAFLET_LAYER', 'OpenStreetMap');

        $this->loginClient($this->Client, $this->Account, 'default');
        $fieldToken = $this->fieldVisibilityToken();
        $layerToken = $this->mapLayerToken();
        foreach ([
            [
                '/settings/activity-form/field-visibility', $fieldToken, $layerToken, [
                    'key' => 'SPORT',
                    'value' => 'false',
                ]],
            [
                '/settings/activity-view/map-layer', $layerToken, $fieldToken, [
                    'value' => 'MapboxOutdoor',
                ]],
        ] as [$url, $token, $otherToken, $fields]) {
            $this->Client->request('POST', $url . '?_token=' . rawurlencode($token), $fields);
            $this->assertStatusCode(403, $this->Client);
            $this->Client->jsonRequest('POST', $url, $fields + [
                '_token' => $token,
            ]);
            $this->assertStatusCode(403, $this->Client);
            $this->Client->request('POST', $url, $fields + [
                '_token' => $otherToken,
            ]);
            $this->assertStatusCode(403, $this->Client);
        }

        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT')?->getValue());
        $this->assertSame('OpenStreetMap', $repository->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER')?->getValue());
    }

    public function testMapLayerRequiresAuthentication(): void
    {
        $this->Client->request('POST', '/settings/activity-view/map-layer', [
            'value' => 'OpenStreetMap (de)',
        ]);

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testMapLayerPersistsValidSelections(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->mapLayerToken();

        foreach (['OpenStreetMap (de)', 'MapboxOutdoor'] as $layer) {
            $this->Client->request('POST', '/settings/activity-view/map-layer', [
                'value' => $layer,
                '_token' => $token,
            ]);
            $this->assertStatusCode(204, $this->Client);

            $configuration = self::getContainer()->get(ConfRepository::class)
                ->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER');
            $this->assertNotNull($configuration);
            $this->assertSame($layer, $configuration->getValue());
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidMapLayerRequests')]
    public function testMapLayerRejectsInvalidRequests(string $method, array $parameters, int $status): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->mapLayerToken();
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_LEAFLET_LAYER', 'OpenStreetMap');

        $this->Client->request($method, '/settings/activity-view/map-layer', array_merge([
            'value' => 'OpenStreetMap (de)',
            '_token' => $token,
        ], $parameters));

        $this->assertStatusCode($status, $this->Client);
        $this->assertSame('OpenStreetMap', $repository->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER')?->getValue());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, int}>
     */
    public static function invalidMapLayerRequests(): iterable
    {
        yield 'GET is not allowed' => ['GET', [], 405];
        yield 'empty token' => ['POST', [
            '_token' => '',
        ], 403];
        yield 'invalid token' => ['POST', [
            '_token' => 'invalid',
        ], 403];
        yield 'empty layer' => ['POST', [
            'value' => '',
        ], 400];
        yield 'unsafe layer' => ['POST', [
            'value' => 'x");alert(1);//',
        ], 400];
        yield 'oversized layer' => ['POST', [
            'value' => str_repeat('a', 65),
        ], 400];
        yield 'array layer' => ['POST', [
            'value' => ['OpenStreetMap'],
        ], 400];
    }

    public function testSettingsAccountActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/account');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSettingsAccountActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/account');

        $this->assertStatusCode(200, $this->Client);

        $this->assertSame('2027', $crawler->filter('input[name="account[birthyear]"]')->attr('max'));

        for ($i = 0; $i < 6; ++$i) {
            $id = 'legend' . $i;
            $expanded = $i < 2 ? 'true' : 'false';
            $legend = $crawler->filter('#' . $id . ' > legend[data-runalyze-fieldset-toggle=""]');
            $this->assertCount(1, $legend);
            $this->assertNull($legend->attr('onclick'));
            $this->assertCount(1, $legend->filter('button[type="button"][aria-expanded="' . $expanded . '"][aria-controls="' . $id . '"]'));
            $this->assertCount($expanded === 'false' ? 1 : 0, $crawler->filter('#' . $id . '.collapsed'));
        }
    }

    public function testSubmittingValidAccountFormPersistsNameAndPrefillsFormOnNextLoad(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/settings/account');
        $form = $this->getSingleForm($crawler);

        $nameField = $this->findFieldName($form, '[name]');
        $form[$nameField] = 'Updated Test Name';

        $this->Client->submit($form);
        $this->assertStatusCode(200, $this->Client);

        $secondCrawler = $this->Client->request('GET', '/settings/account');
        $secondForm = $this->getSingleForm($secondCrawler);

        $this->assertSame('Updated Test Name', $secondForm->getValues()[$nameField] ?? null);
    }

    public function testSubmittingAccountLanguageChangesTranslationInCurrentResponseAndNextRequest(): void
    {
        $previousNumericLocale = setlocale(LC_NUMERIC, '0');
        $previousDefaultLocale = Locale::getDefault();

        try {
            $this->loginClient($this->Client, $this->Account, 'default');

            $crawler = $this->Client->request('GET', '/settings/account?lang=en');
            $form = $this->getSingleForm($crawler);
            $languageField = $this->findFieldName($form, '[language]');
            $form[$languageField] = 'de';

            $crawler = $this->Client->submit($form);

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('de', $this->Client->getRequest()->getLocale());
            $this->assertSame('de', $this->Client->getRequest()->attributes->get('_locale'));
            $this->assertSame('de', $this->Client->getCookieJar()->get('lang')?->getValue());
            $this->assertStringContainsString('Deine Änderungen wurden gespeichert!', $crawler->filter('body')->text());
            $this->assertSame('Kontoeinstellungen', $crawler->filter('h1')->text());

            $nextCrawler = $this->Client->request('GET', '/settings/account');
            $nextForm = $this->getSingleForm($nextCrawler);

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('de', $nextForm->getValues()[$languageField] ?? null);
            $this->assertSame('de', $this->Client->getRequest()->getLocale());
            $this->assertSame('de', $this->Client->getRequest()->attributes->get('_locale'));
            $this->assertSame('Kontoeinstellungen', $nextCrawler->filter('h1')->text());
        } finally {
            if ($previousNumericLocale !== false) {
                setlocale(LC_NUMERIC, $previousNumericLocale);
            }

            Locale::setDefault($previousDefaultLocale);
        }
    }

    public function testSubmittingAccountFormStoresTheGender(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/settings/account');
        $form = $this->getSingleForm($crawler);
        $gender = $this->findFieldName($form, 'gender');
        $this->assertSame(
            ['not set', 'male', 'female'],
            $crawler->filter('select[name="' . $gender . '"] option')->extract(['_text'])
        );
        $form[$gender] = '2';
        $this->Client->submit($form);

        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertSame(Gender::Female, $reloaded->getGender());
    }

    public function testSubmittingAccountFormWithResetConfigurationFlagShowsSuccessMessage(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/settings/account');
        $form = $this->getSingleForm($crawler);
        $resetField = $this->findFieldName($form, 'reset_configuration');

        $this->getChoiceField($form, $resetField)
            ->tick();
        $crawler = $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Default configuration has been restored', $crawler->filter('body')->text());
    }

    public function testSettingsPasswordActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/password');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSettingsPasswordActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/password');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testSubmittingPasswordFormWithWrongCurrentPasswordDoesNotChangeIt(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $originalPasswordHash = $this->Account->getPassword();

        $crawler = $this->Client->request('GET', '/settings/password');
        $form = $this->getSingleForm($crawler);

        $currentPasswordField = $this->findFieldName($form, '[password]');
        $newPasswordFirstField = $this->findFieldName($form, 'plainPassword][first]');
        $newPasswordSecondField = $this->findFieldName($form, 'plainPassword][second]');

        $form[$currentPasswordField] = 'definitely-the-wrong-password';
        $form[$newPasswordFirstField] = 'brand-new-password-123';
        $form[$newPasswordSecondField] = 'brand-new-password-123';

        $this->Client->submit($form);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Entity\Account::class, $reloadedAccount);

        $this->assertSame($originalPasswordHash, $reloadedAccount->getPassword());
    }

    public function testSubmittingPasswordFormWithMismatchedNewPasswordsDoesNotChangeIt(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $originalPasswordHash = $this->Account->getPassword();

        $crawler = $this->Client->request('GET', '/settings/password');
        $form = $this->getSingleForm($crawler);

        $newPasswordFirstField = $this->findFieldName($form, 'plainPassword][first]');
        $newPasswordSecondField = $this->findFieldName($form, 'plainPassword][second]');

        $form[$newPasswordFirstField] = 'brand-new-password-123';
        $form[$newPasswordSecondField] = 'does-not-match';

        $this->Client->submit($form);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Entity\Account::class, $reloadedAccount);

        $this->assertSame($originalPasswordHash, $reloadedAccount->getPassword());
    }

    public function testSubmittingValidPasswordFormChangesThePasswordHash(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $originalPasswordHash = $this->Account->getPassword();

        $crawler = $this->Client->request('GET', '/settings/password');
        $form = $this->getSingleForm($crawler);

        $currentPasswordField = $this->findFieldName($form, '[password]');
        $newPasswordFirstField = $this->findFieldName($form, 'plainPassword][first]');
        $newPasswordSecondField = $this->findFieldName($form, 'plainPassword][second]');

        $form[$currentPasswordField] = 'defaultPassword';
        $form[$newPasswordFirstField] = 'brand-new-password-123';
        $form[$newPasswordSecondField] = 'brand-new-password-123';

        $this->Client->submit($form);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Entity\Account::class, $reloadedAccount);

        $this->assertNotSame($originalPasswordHash, $reloadedAccount->getPassword());
    }

    /**
     * @param array<string, string|array<string, string>> $changes
     */
    #[DataProvider('credentialChanges')]
    public function testLinksRequestedEarlierAreInvalidAfterChangingCredentials(string $uri, array $changes): void
    {
        $now = time();
        $this->Account->setNewChangePasswordHash($now)->setNewDeletionHash($now);
        $this->getEntityManager()->flush();
        $accountId = $this->Account->getId();
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->getSingleForm($this->Client->request('GET', $uri));
        $values = $form->getPhpValues();
        $values[$form->getName()] = [...$values[$form->getName()], ...$changes];
        $this->Client->request('POST', $uri, $values);

        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $account = $this->getEntityManager()->find(Account::class, $accountId);
        $this->assertInstanceOf(Account::class, $account);
        $this->assertNull($account->getChangepwHash());
        $this->assertNull($account->getChangepwTimelimit());
        $this->assertNull($account->getDeletionHash());
    }

    /**
     * @return iterable<string, array{string, array<string, string|array<string, string>>}>
     */
    public static function credentialChanges(): iterable
    {
        yield 'password' => ['/settings/password', [
            'password' => 'defaultPassword',
            'plainPassword' => [
                'first' => 'brand-new-password-123',
                'second' => 'brand-new-password-123',
            ],
        ]];
        yield 'mail address' => ['/settings/mail', [
            'password' => 'defaultPassword',
            'mail' => 'new-address@example.test',
        ]];
    }

    public function testSettingsMailActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/mail');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSettingsMailActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/mail');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testSubmittingMailFormWithoutCurrentPasswordDoesNotChangeMailAddress(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $originalMail = $this->Account->getMail();

        $crawler = $this->Client->request('GET', '/settings/mail');
        $form = $this->getSingleForm($crawler);

        $values = $form->getPhpValues();
        $values[$form->getName()]['mail'] = 'new-address@example.test';

        $this->Client->request('POST', '/settings/mail', $values);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Entity\Account::class, $reloadedAccount);

        $this->assertSame($originalMail, $reloadedAccount->getMail());
    }

    public function testSubmittingMailFormWithCorrectPasswordChangesTheMailAddress(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/settings/mail');
        $form = $this->getSingleForm($crawler);
        $this->findFieldName($form, 'password');

        $values = $form->getPhpValues();
        $values[$form->getName()]['password'] = 'defaultPassword';
        $values[$form->getName()]['mail'] = 'new-address@example.test';

        $this->Client->request('POST', '/settings/mail', $values);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedAccount = $this->getEntityManager()
            ->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Entity\Account::class, $reloadedAccount);

        $this->assertSame('new-address@example.test', $reloadedAccount->getMail());
    }

    public function testWindowDeleteActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/account/delete');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    private function requestDeletion(string $password): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->getSingleForm($this->Client->request('GET', '/settings/account/delete'));
        $form[$this->findFieldName($form, 'password')] = $password;

        $this->Client->submit($form);
        $this->assertStatusCode(200, $this->Client);
    }

    public function testOpeningTheDeletionWindowSendsNoMail(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/account/delete');

        $this->assertStatusCode(200, $this->Client);
        $this->assertEmailCount(0);
        $this->assertNull($this->findFresh(Account::class, $this->idOf($this->Account))?->getDeletionHash());
    }

    #[TestWith([''])]
    #[TestWith(['wrong-password'])]
    public function testDeletionCannotBeRequestedWithoutTheCurrentPassword(string $password): void
    {
        $this->requestDeletion($password);

        $this->assertEmailCount(0);
        $this->assertCount(1, $this->Client->getCrawler()->filter('form input[type="password"]'));
        $this->assertNull($this->findFresh(Account::class, $this->idOf($this->Account))?->getDeletionHash());
    }

    public function testDeletionLinkIsSentAfterEnteringTheCurrentPassword(): void
    {
        $this->requestDeletion('defaultPassword');

        $hash = $this->findFresh(Account::class, $this->idOf($this->Account))?->getDeletionHash();
        $this->assertNotNull($hash);
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailHtmlBodyContains($email, '/account/delete/' . $hash);
    }

    /**
     * @param array<string, string|null> $fields field name => new value
     * @return array<string, mixed>
     */
    private function withDatasetFieldsSet(Form $form, int $keyId, array $fields): array
    {
        $values = $form->getPhpValues();
        $formName = $form->getName();

        $datasets = $values[$formName]['datasets'] ?? null;

        if (! is_array($datasets)) {
            throw new RuntimeException('Expected a "datasets" collection in the form values.');
        }

        foreach ($datasets as $index => $entry) {
            if ((int) ($entry['keyId'] ?? -1) === $keyId) {
                foreach ($fields as $field => $value) {
                    if ($value === null) {
                        unset($values[$formName]['datasets'][$index][$field]);
                    } else {
                        $values[$formName]['datasets'][$index][$field] = $value;
                    }
                }

                return $values;
            }
        }

        throw new RuntimeException(sprintf('No dataset entry found for keyId=%d.', $keyId));
    }

    private function findDatasetForAccount(Account $account, int $keyId): ?Dataset
    {
        $this->getEntityManager()
            ->clear();

        return $this->getEntityManager()
            ->getRepository(Dataset::class)
            ->find([
                'account' => $account->getId(),
                'keyid' => $keyId,
            ]);
    }

    public function testDatasetActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/dataset');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDatasetActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/dataset');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testDatasetPreviewUsesOneClockTimestamp(): void
    {
        $controller = self::getContainer()->get(SettingsController::class);
        $this->assertInstanceOf(SettingsController::class, $controller);
        $example = new ReflectionMethod(SettingsController::class, 'getExampleTraining')->invoke($controller, $this->Account);
        $this->assertIsArray($example);

        $expected = gmmktime(12, 0, 0, 1, 1, 2027);
        $this->assertSame($expected, $example['time']);
        $this->assertSame($expected, $example['created']);
        $this->assertSame($expected, $example['edited']);
    }

    public function testDatasetSettingsRenderAllExamplesWithoutLegacyFrontend(): void
    {
        $entityManager = $this->getEntityManager();
        $account = $this->getDefaultAccount();
        $foreignAccount = $this->getEmptyAccount();

        $entityManager->persist(new Tag()->setAccount($account)->setTag('cold-preview'));
        $entityManager->persist(new Tag()->setAccount($foreignAccount)->setTag('foreign-preview'));
        $entityManager->flush();

        $configuration = self::getContainer()->get(ConfRepository::class);
        $configuration->updateOrInsert($account, 'general', 'HEART_RATE_UNIT', 'bpm');
        $configuration->updateOrInsert($account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $configuration->updateOrInsert($account, 'data', 'VO2MAX_FORM', '42.75');

        $script = <<<'PHP_WRAP'
        use App\Kernel;
        use PHPUnit\Framework\Assert;
        use Runalyze\Bundle\CoreBundle\Entity\Account;
        use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
        use Symfony\Component\Dotenv\Dotenv;

        require 'vendor/autoload.php';
        new Dotenv()->bootEnv('.env');

        $assertCold = static function (): void {
            Assert::assertFalse(defined('RUNALYZE'));
            Assert::assertFalse(defined('FRONTEND_PATH'));
            Assert::assertFalse(defined('PREFIX'));
            Assert::assertFalse(defined('DAY_IN_S'));
        };

        $assertCold();
        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $account = $container->get('doctrine')->getRepository(Account::class)->find((int) $argv[1]);
            Assert::assertInstanceOf(Account::class, $account);
            $client = $container->get('test.client');
            $client->disableReboot();
            $client->catchExceptions(false);
            $client->loginUser($account, 'default');
            $assertCold();

            $page = $client->request('GET', '/settings/dataset');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            $rows = $page->filter('#conf-tab-dataset tbody tr');
            Assert::assertCount(count(DatasetKey::cases()), $rows);
            $examples = [];

            foreach ($rows as $node) {
                $row = new \Symfony\Component\DomCrawler\Crawler($node);
                $keyId = (int) $row->filter('input[name$="[keyId]"]')->attr('value');
                $examples[$keyId] = $row->filter('td')->last()->text();
            }

            Assert::assertCount(count(DatasetKey::cases()), $examples);
            Assert::assertSame('10.000m', $examples[DatasetKey::Distance->value]);
            Assert::assertStringContainsString('186', $examples[DatasetKey::HeartrateAverage->value]);
            Assert::assertStringContainsString('bpm', $examples[DatasetKey::HeartrateAverage->value]);
            Assert::assertSame('7', $examples[DatasetKey::RPE->value]);
            Assert::assertSame('43.00', $examples[DatasetKey::FitVO2maxEstimate->value]);
            Assert::assertSame('#cold-preview', $examples[DatasetKey::Tags->value]);
            Assert::assertStringNotContainsString('foreign-preview', $page->filter('#conf-tab-dataset')->text());
            Assert::assertCount(1, $page->filter('#conf-tab-dataset tbody i.fa-cubes'));
            $assertCold();
        } finally {
            $kernel->shutdown();
        }

        echo 'Dataset settings without legacy bootstrap passed.';
        PHP_WRAP;

        $process = new Process([
            PHP_BINARY,
            '-d',
            'display_errors=stderr',
            '-r',
            $script,
            (string) $account->getId(),
        ], dirname(__DIR__, 4), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
            'TEST_SQLITE_PATH' => (string) $entityManager->getConnection()->getParams()['path'],
            'XDEBUG_MODE' => 'off',
        ]);
        $process->mustRun();
        $this->assertSame('Dataset settings without legacy bootstrap passed.', $process->getOutput());
    }

    public function testDatasetPostActionRequiresAuthentication(): void
    {
        $this->Client->request('POST', '/settings/dataset');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSubmittingDatasetFormActivatesAPreviouslyInactiveKeyAndChangesItsStyle(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/settings/dataset');
        $form = $this->getSingleForm($crawler);

        $keyId = DatasetKey::Tools->value;
        $this->assertNull(
            $this->findDatasetForAccount($this->Account, $keyId),
            'Test assumes DatasetKey::Tools has no pre-existing row for the default account fixture.'
        );

        $values = $this->withDatasetFieldsSet($form, $keyId, [
            'active' => '1',
            'style' => 'my-custom-style',
        ]);

        $this->Client->request('POST', '/settings/dataset', $values);
        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/settings/dataset', $this->Client->getResponse()->headers->get('Location'));

        $persisted = $this->findDatasetForAccount($this->Account, $keyId);

        $this->assertInstanceOf(\Runalyze\Bundle\CoreBundle\Entity\Dataset::class, $persisted);
        $this->assertTrue($persisted->getActive());
        $this->assertSame('my-custom-style', $persisted->getStyle());
    }

    public function testSubmittingDatasetFormWithNonNumericPositionDoesNotPersistChanges(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/settings/dataset');
        $form = $this->getSingleForm($crawler);

        $keyId = DatasetKey::Tools->value;
        $this->assertNull(
            $this->findDatasetForAccount($this->Account, $keyId),
            'Test assumes DatasetKey::Tools has no pre-existing row for the default account fixture.'
        );

        $values = $this->withDatasetFieldsSet($form, $keyId, [
            'active' => '1',
            'position' => 'not-a-number',
        ]);

        $this->Client->request('POST', '/settings/dataset', $values);

        $this->assertStatusCode(302, $this->Client);
        $this->assertNull(
            $this->findDatasetForAccount($this->Account, $keyId),
            'An invalid form submission must not persist any dataset changes.'
        );
    }
}
