<?php

namespace Runalyze\Bundle\CoreBundle\Controller\My;

use Doctrine\DBAL\Connection;
use Frontend;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormFields;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchResults;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SearchController extends AbstractController
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly ParameterBagInterface $parameterBag,
        private readonly ConfigurationManager $configurationManager,
        private readonly Connection $searchConnection,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly TranslatorInterface $translator
    ) {}

    #[Route(path: '/my/search', name: 'my-search', methods: ['GET', 'POST'])]
    public function searchAction(
        Request $request,
        SharedActivityUrlGenerator $sharedActivityUrls,
        SearchFormOptions $searchFormOptions,
        TrainingRepository $trainingRepository,
        ?Account $account = null
    ): RedirectResponse|Response {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $accountId = $account?->getId();
        if ($accountId === null) {
            throw $this->createAccessDeniedException();
        }

        $configuration = $this->configurationManager->getList($account);

        $query = $request->query->all();
        $filters = $request->request->all();
        $legacyLink = ($query['get'] ?? null) === 'true';

        new Frontend($this->tokenStorage, $this->parameterBag, translator: $this->translator);

        if ($legacyLink) {
            $filters = $this->normalizeLegacyFilters(array_merge($filters, $query));
        }

        $showResults = $filters !== [];
        $page = $showResults ? (int) ($request->query->get('page') ?? $request->request->get('page') ?? 0) : 0;
        $searchResults = new SearchResults($this->searchConnection, $configuration, $accountId, $this->databasePrefix, $filters, $this->translator, $page, $showResults);

        if ($showResults && $searchResults->multiEditorRequested()) {
            return $this->redirectToRoute('multi-editor', [
                'ids' => implode(',', $searchResults->getIdsForMultiEditor()),
            ]);
        }

        $showForm = ! $showResults || $legacyLink;
        if ($showForm) {
            $filters['date-from'] ??= date('d.m.Y', $trainingRepository->getStartTime($account) ?? time());
            $filters['date-to'] ??= date('d.m.Y');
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

        return $filters;
    }
}
