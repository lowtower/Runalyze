<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\My;

use Doctrine\DBAL\Connection;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormFields;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchResults;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class SearchController extends AbstractController
{
    public function __construct(
        private readonly ConfigurationManager $configurationManager,
        private readonly Connection $searchConnection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock
    ) {}

    #[Route(path: '/my/search', name: 'my-search', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function searchAction(
        Request $request,
        SharedActivityUrlGenerator $sharedActivityUrls,
        SearchFormOptions $searchFormOptions,
        TrainingRepository $trainingRepository,
        #[CurrentUser]
        Account $account
    ): RedirectResponse|Response {
        $accountId = $account->requireId();

        $configuration = $this->configurationManager->getList($account);

        $query = $request->query->all();
        $filters = $request->request->all();
        $legacyLink = ($query['get'] ?? null) === 'true';

        if ($legacyLink) {
            $filters = $this->normalizeLegacyFilters(array_merge($filters, $query));
        }

        $showResults = $filters !== [];
        $page = $showResults ? (int) ($request->query->get('page') ?? $request->request->get('page') ?? 0) : 0;
        $now = $this->clock->now()->getTimestamp();
        $searchResults = new SearchResults($this->searchConnection, $configuration, $accountId, $this->databasePrefix, $filters, $this->translator, $now, $page, $showResults);

        if ($showResults && $searchResults->multiEditorRequested()) {
            return $this->redirectToRoute('multi-editor', [
                'ids' => implode(',', $searchResults->getIdsForMultiEditor()),
            ]);
        }

        $showForm = ! $showResults || $legacyLink;
        if ($showForm) {
            $filters['date-from'] ??= date('Y-m-d', $trainingRepository->getStartTime($account) ?? $now);
            $filters['date-to'] ??= date('Y-m-d', $now);
        }

        return $this->render('my/search.html.twig', [
            'showForm' => $showForm,
            'fields' => $showForm ? new SearchFormFields($configuration, $searchFormOptions->forAccount($accountId), $filters, $this->translator)->fields() : [],
            'results' => $searchResults->templateData($sharedActivityUrls),
        ]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normalizeLegacyFilters(array $filters): array
    {
        if (isset($filters['val']) && is_array($filters['val'])) {
            foreach ($filters['val'] as $key => $value) {
                $filters[$key] = $value;
            }
        }

        $oldToNewParamMap = [
            'time-gt' => 'date-from',
            'time-lt' => 'date-to',
            'order' => 'search-sort-by',
            'sort' => 'search-sort-order',
        ];

        foreach ($oldToNewParamMap as $oldParam => $newParam) {
            if (isset($filters[$oldParam])) {
                $filters[$newParam] = $filters[$oldParam];
            }
        }

        foreach (['date-from', 'date-to'] as $key) {
            if (isset($filters[$key]) && is_string($filters[$key])) {
                $filters[$key] = preg_replace_callback(
                    '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D',
                    static fn (array $date): string => sprintf('%s-%02d-%02d', $date[3], $date[2], $date[1]),
                    $filters[$key]
                );
            }
        }

        return $filters;
    }
}
