<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use App\Entity\Account;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\User\UserInterface;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[CoversNothing]
final class RouteSmokeTest extends WebTestCase
{
    public KernelBrowser $client;

    public Container $container;

    private UserInterface $user;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->container = self::getContainer();

        $this->user = $this->getOrCreateTestUser('test@test.com');
    }

    private function getOrCreateTestUser(string $email): UserInterface
    {
        $userProvider = $this->container->get('security.user.provider.concrete.runalyzeuser');

        try {
            return $userProvider->loadUserByIdentifier($email);
        } catch (\Exception) {
            $em = $this->container->get('doctrine')->getManager();
            $user = new Account(1_700_000_000)
                ->setMail($email)
                ->setPassword('');

            $em->persist($user);
            $em->flush();

            return $userProvider->loadUserByIdentifier($email);
        }
    }

    #[DataProvider('routesProvider')]
    public function testPublicRouteNoServerErrors(
        string $label,
        string $path,
        string $method,
        int $expectedStatus,
        bool $requiresAuth
    ): void {
        $resolvedPath = preg_replace('/\{[^}]+\}/', '1', $path);
        $this->assertNotNull($resolvedPath);
        $this->client->request($method, $resolvedPath);

        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertSame(
            $expectedStatus,
            $statusCode,
            "{$label} ({$method} {$resolvedPath}): expected {$expectedStatus}, got {$statusCode}"
        );
    }

    #[DataProvider('routesProvider')]
    public function testAuthenticatedRouteAccessible(
        string $label,
        string $path,
        string $method,
        int $expectedStatus,
        bool $requiresAuth = true
    ): void {
        $userProvider = $this->container->get('security.user.provider.concrete.runalyzeuser');
        $userProvider->loadUserByIdentifier('test@test.com');

        $this->client->loginUser($this->user);
        $resolvedPath = preg_replace('/\{[^}]+\}/', '1', $path);
        $this->assertNotNull($resolvedPath);

        $this->client->request($method, $resolvedPath);

        $statusCode = $this->client->getResponse()->getStatusCode();
        // 200 = OK
        // 301/302 = redirect (e.g. to login)
        // 401/403 = auth necessary
        // 404 = route exists, but placeholder parameter is missing
        $this->assertNotEquals(401, $statusCode, "{$label} ({$method} {$resolvedPath}): not authenticated");
        $this->assertNotEquals(403, $statusCode, "{$label} ({$method} {$resolvedPath}): forbidden");
        $this->assertNotEquals(500, $statusCode, "{$label} ({$method} {$resolvedPath}): server error");
    }

    public static function routesProvider(): \Generator
    {
        yield ['account_delete_confirmed', '/{_locale}/account/delete/{hash}/confirmed', 'POST', 404, false];
        yield ['account_delete', '/{_locale}/account/delete/{hash}', 'GET', 404, false];
        yield ['account_recover_hash', '/{_locale}/account/recover/{hash}', 'GET', 404, false];
        yield ['account_recover', '/{_locale}/account/recover', 'GET', 200, false];
        yield ['account_activate', '/{_locale}/account/activate/{hash}', 'GET', 404, false];
        yield ['account_activate_with_username', '/{_locale}/account/activate/{hash}/{username}', 'GET', 404, false];
        yield ['activity-add', '/activity/add', 'GET', 302, false];
        yield ['activity-upload', '/activity/upload', 'GET', 302, false];
        yield ['activity-multi-importer', '/activity/multi-import', 'POST', 302, false];
        yield ['activity-new', '/activity/new', 'GET', 302, false];
        yield ['activity-new_post', '/activity/new', 'POST', 302, false];
        yield ['activity-edit', '/activity/{id}/edit', 'GET', 302, true];
        yield ['multi-editor', '/activity/multi-editor', 'GET', 302, true];
        yield ['activity-elevation-correction', '/activity/{id}/elevation-correction', 'POST', 302, true];
        yield ['activity-route-name', '/activity/{id}/route-name', 'POST', 302, true];
        yield ['app_activity_export_exporterexport', '/activity/{id}/export/social/{typeid}', 'GET', 302, true];
        yield ['app_activity_export_fileexport', '/activity/{id}/export/file/{typeid}', 'GET', 302, true];
        yield ['ActivityShow', '/activity/{id}', 'GET', 302, true];
        yield ['app_activity_view_vo2maxinfo', '/activity/{id}/vo2max-info', 'GET', 302, true];
        yield ['app_activity_view_splitsinfo', '/activity/{id}/splits-info', 'GET', 302, true];
        yield ['app_activity_view_splitsinfo_post', '/activity/{id}/splits-info', 'POST', 302, true];
        yield ['app_activity_view_elevationinfo', '/activity/{id}/elevation-info', 'GET', 302, true];
        yield ['activity-use-calculated-elevation', '/activity/{id}/use-calculated-elevation', 'POST', 302, true];
        yield ['activity-tool-time-series-info', '/activity/{id}/time-series-info', 'GET', 302, true];
        yield ['activity-tool-sub-segments-info', '/activity/{id}/sub-segments-info', 'GET', 302, true];
        yield ['activity-tool-climb-score', '/activity/{id}/climb-score', 'GET', 404, true];
        yield ['databrowser', '/databrowser', 'GET', 302, false];
        yield ['settings', '/settings', 'GET', 302, true];
        yield ['settings-general', '/settings/general', 'GET', 302, true];
        yield ['settings-plugins', '/settings/plugins', 'GET', 302, true];
        yield ['my-search', '/search', 'GET', 302, true];
        yield ['my-search_post', '/search', 'POST', 302, true];
        yield ['my-search-legacy', '/my/search', 'GET', 302, true];
        yield ['my-search-legacy_post', '/my/search', 'POST', 302, true];
        yield ['activity-sum', '/my/activity-sum', 'GET', 302, false];
        yield ['activities', '/activities', 'GET', 302, false];
        yield ['activities-list', '/activities/list', 'GET', 302, false];
        yield ['analysis', '/analysis', 'GET', 302, false];
        yield ['calendar', '/calendar', 'GET', 302, false];
        yield ['dashboard', '/dashboard', 'GET', 302, false];
        yield ['base_url', '/', 'GET', 302, false];
        yield ['register', '/{_locale}/register', 'GET', 200, false];
        yield ['login', '/{_locale}/login', 'GET', 200, false];
        yield ['login_check', '/{_locale}/login_check', 'POST', 400, false];
        yield ['logout', '/logout', 'GET', 302, false];
        yield ['app_default_loginphp', '/login.php', 'GET', 302, false];
        yield ['unsubscribe-mail', '/unsubscribe/{mail}/{hash}', 'GET', 200, false];
        yield ['unsubscribe-mail-confirm', '/unsubscribe/{mail}/{hash}/confirm', 'POST', 200, false];
        yield ['feedback', '/feedback', 'GET', 302, false];
        yield ['app_externalrestapi_importactivity_postimportactivity', '/api/import/activity', 'POST', 401, true];
        // the installer is one-shot: on an instance that already has accounts,
        // /install answers with 404 (see InstallController)
        yield ['install', '/install', 'GET', 404, false];
        // Starting installation requires POST and is unavailable on an existing instance.
        yield ['install_start_get', '/install/start', 'GET', 405, false];
        yield ['install_start', '/install/start', 'POST', 404, false];
        yield ['install_finish', '/install/finish', 'GET', 302, false];
        yield ['internal-data-race-results-all', '/_internal/data/race-results/all', 'GET', 302, true];
        // Notification write routes require CSRF tokens and are covered by NotificationsControllerTest.
        yield ['internal-notifications-list', '/_internal/notifications', 'GET', 302, true];
        yield ['internal-sport-panel', '/_internal/panel/sport', 'GET', 302, true];
        yield ['internal-plugin-all-panels', '/_internal/plugin/all-panels', 'GET', 302, true];
        yield ['internal-service-weather', '/_internal/service/weather', 'GET', 302, true];
        yield ['internal-activity-upload', '/_internal/upload', 'POST', 302, true];
        yield ['body-values-add', '/my/body-values/add', 'GET', 302, true];
        yield ['body-values-edit', '/my/body-values/{id}/edit', 'GET', 302, true];
        yield ['body-values-delete', '/my/body-values/{id}/delete', 'GET', 405, true];
        yield ['body-values-table', '/my/body-values/table', 'GET', 302, true];
        yield ['equipment-category-table', '/settings/equipment/category/{typeid}/table', 'GET', 302, true];
        yield ['equipment-overview', '/settings/equipment', 'GET', 302, true];
        yield ['equipment-overview-legacy', '/my/equipment/overview', 'GET', 302, true];
        yield ['equipment-category-add', '/settings/equipment/category/add', 'GET', 302, true];
        yield ['equipment-category-edit', '/settings/equipment/category/{id}/edit', 'GET', 302, true];
        yield ['equipment-category-delete', '/settings/equipment/category/{id}/delete', 'POST', 302, true];
        yield ['equipment-add', '/settings/equipment/add/{id}', 'GET', 302, true];
        yield ['equipment-edit', '/settings/equipment/{id}/edit', 'GET', 302, true];
        yield ['equipment-delete', '/settings/equipment/{id}/delete', 'POST', 302, true];
        yield ['raceresult-form', '/my/raceresult/{activityId}', 'GET', 302, true];
        yield ['raceresult-delete', '/my/raceresult/{activityId}/delete', 'GET', 405, true];
        yield ['race-results-performance-chart', '/my/raceresult/performance-chart', 'GET', 302, true];
        yield ['tools-backup-download', '/tools/backup/download/{filename}', 'GET', 302, true];
        yield ['tools-backup-download-legacy-path', '/my/tools/backup/download/{filename}', 'GET', 302, true];
        yield ['tools-backup', '/tools/backup', 'GET', 302, true];
        yield ['tools-backup-legacy-path', '/my/tools/backup', 'GET', 302, true];
        yield ['tools-backup-json-upload', '/tools/backup-import/upload', 'POST', 302, true];
        yield ['tools-backup-json-upload-legacy-path', '/my/tools/backup-import/upload', 'POST', 302, true];
        yield ['tools-backup-json-import', '/tools/backup-import/import', 'GET', 302, true];
        yield ['tools-backup-json-import-legacy-path', '/my/tools/backup-import/import', 'GET', 302, true];
        yield ['tools-backup-json-import-do', '/tools/backup-import/import/do', 'POST', 302, true];
        yield ['tools-backup-json-import-do-legacy-path', '/my/tools/backup-import/import/do', 'POST', 302, true];
        yield ['tools-backup-json', '/tools/backup-import', 'GET', 302, true];
        yield ['tools-backup-json-legacy-path', '/my/tools/backup-import', 'GET', 302, true];
        yield ['tools-cleanup', '/tools/cleanup', 'GET', 302, true];
        yield ['tools-cleanup-legacy-path', '/my/tools/cleanup', 'GET', 302, true];
        yield ['tools-tables-vo2max-pace', '/tools/tables/vo2max-pace', 'GET', 302, true];
        yield ['tools-tables-vo2max-pace-legacy-path', '/my/tools/tables/vo2max-pace', 'GET', 302, true];
        yield ['tools-tables-general-pace', '/tools/tables/general-pace', 'GET', 302, true];
        yield ['tools-tables-general-pace-legacy-path', '/my/tools/tables/general-pace', 'GET', 302, true];
        yield ['tools-tables-vo2max', '/tools/tables/vo2max', 'GET', 302, true];
        yield ['tools-tables-vo2max-legacy-path', '/my/tools/tables/vo2max', 'GET', 302, true];
        yield ['tools-tables', '/tools/tables', 'GET', 302, true];
        yield ['tools-tables-legacy-path', '/my/tools/tables', 'GET', 302, true];
        yield ['tools-vo2max-analysis', '/tools/vo2max-analysis', 'GET', 302, true];
        yield ['tools-vo2max-analysis-legacy-path', '/my/tools/vo2max-analysis', 'GET', 302, true];
        yield ['tools-anova', '/tools/anova', 'GET', 302, true];
        yield ['tools-anova-legacy-path', '/my/tools/anova', 'GET', 302, true];
        yield ['tools-trend-analysis', '/tools/trend-analysis', 'GET', 302, true];
        yield ['tools-trend-analysis-legacy-path', '/my/tools/trend-analysis', 'GET', 302, true];
        yield ['poster', '/tools/poster', 'GET', 302, true];
        yield ['poster-legacy-path', '/my/tools/poster', 'GET', 302, true];
        yield ['poster-download', '/tools/poster/{name}', 'GET', 302, true];
        yield ['poster-download-legacy-path', '/my/tools/poster/{name}', 'GET', 302, true];
        yield ['tools', '/tools', 'GET', 302, true];
        yield ['tools-legacy-path', '/my/tools', 'GET', 302, true];
        yield ['notifications-list', '/notifications', 'GET', 302, true];
        yield ['plugin-install', '/settings/plugins/install', 'POST', 302, true];
        yield ['plugin-display', '/my/plugin/{id}', 'GET', 302, true];
        yield ['plugin-config', '/settings/plugins/config', 'GET', 302, true];
        yield ['settings-privacy', '/settings/privacy', 'GET', 302, true];
        yield ['settings-account', '/settings/account', 'GET', 302, true];
        yield ['settings-password', '/settings/password', 'GET', 302, true];
        yield ['settings-mail', '/settings/mail', 'GET', 302, true];
        yield ['settings-account-delete', '/settings/account/delete', 'GET', 302, true];
        yield ['settings-dataset-update', '/settings/dataset', 'POST', 302, true];
        yield ['settings-dataset', '/settings/dataset', 'GET', 302, true];
        yield ['settings-sports', '/settings/sport', 'GET', 302, true];
        yield ['sport-type-add', '/settings/sport/{sportid}/type/add', 'GET', 302, true];
        yield ['sport-type-edit', '/settings/sport/type/{id}/edit', 'GET', 302, true];
        yield ['sport-type-delete', '/settings/sport/type/{id}/delete', 'POST', 302, true];
        yield ['sport-add', '/settings/sport/add/{internalType}', 'POST', 302, true];
        yield ['sport-add-custom', '/settings/sport/add/custom', 'GET', 302, true];
        yield ['sport-edit', '/settings/sport/{id}/edit', 'GET', 302, true];
        yield ['sport-delete', '/settings/sport/{id}/delete', 'POST', 302, true];
        yield ['settings-tags', '/settings/tags', 'GET', 302, true];
        yield ['settings-tags-edit', '/settings/tags/{id}/edit', 'GET', 302, true];
        yield ['settings-tags-delete', '/settings/tags/{id}/delete', 'POST', 302, true];
        yield ['app_shared_sharedtraining', '/shared/{activityHash}', 'GET', 200, false];
        yield ['app_shared_sharedtraining_1', '/shared/{activityHash}', 'GET', 200, false];
        yield ['app_shared_sharedtraining_2', '/shared/{activityHash}', 'GET', 200, false];
        yield ['shared-activity', '/shared/{activityHash}', 'GET', 200, false];
        yield ['app_shared_oldshareduser', '/shared/{username}/', 'GET', 301, false];
        yield ['shared-athlete', '/athlete/{username}', 'GET', 200, false];
        yield ['shared-athlete-feed', '/athlete/{username}/feed', 'GET', 200, false];
        yield ['help', '/dashboard/help', 'GET', 302, false];
        yield ['help-calculations', '/dashboard/help-calculations', 'GET', 302, false];
        yield ['update', '/update', 'GET', 302, false];
        yield ['update_start', '/update/start', 'POST', 302, false];
    }
}
