<?php

namespace App\Controller;

use App\Component\Account\BodyValueSorting;
use App\Component\Unit\HeartRateUnit;
use App\Entity\Account;
use App\Entity\User;
use App\Form\BodyValuesType;
use App\Repository\UserRepository;
use App\Services\AutomaticReloadFlagSetter;
use App\Services\Configuration\ConfigurationManager;
use SortDirection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/body-values')]
#[IsGranted('ROLE_USER')]
class BodyValuesController extends AbstractController
{
    private const array PAGE_SIZES = [10, 20, 30, 40, 50];

    public function __construct(
        private readonly ConfigurationManager $configurationManager,
        public AutomaticReloadFlagSetter $reloadFlagSetter,
        private readonly UserRepository $userRepository,
        private readonly ClockInterface $clock,
    ) {}

    #[Route(path: '/add', name: 'body-values-add', methods: ['GET', 'POST'])]
    public function addAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $oldUser = $this->userRepository->getLatestEntryFor($account);
        $timestamp = $this->clock->now()->getTimestamp();
        $user = $oldUser instanceof User
            ? $oldUser->copyForNewEntry($timestamp)
            : new User()->setAccount($account)->setTime($timestamp);

        $form = $this->createForm(BodyValuesType::class, $user, [
            'action' => $this->generateUrl('body-values-add'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->userRepository
                ->save($user, $account);
            $this->reloadFlagSetter
                ->set(AutomaticReloadFlagSetter::FLAG_ALL);
            return $this->redirectToRoute('body-values-table');
        }

        return $this->render('body-values/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => true,
            'reloadRequested' => true,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'body-values-edit', methods: ['GET', 'POST'])]
    public function editAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        $user = $this->userRepository->find($id);
        if ($user === null || $user->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException('No user entry found.');
        }

        $form = $this->createForm(BodyValuesType::class, $user, [
            'action' => $this->generateUrl('body-values-edit', [
                'id' => $user->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->userRepository->save($user, $account);
            $this->reloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_ALL);
            return $this->redirectToRoute('body-values-table');
        }

        return $this->render('body-values/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => false,
            'reloadRequested' => true,
        ]);
    }

    /**
     * @throws AccessDeniedHttpException if the user is not authorized or the request does not contain a valid CSRF token
     */
    #[Route(path: '/{id}/delete', name: 'body-values-delete', methods: ['POST'])]
    public function deleteAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('body-values-delete', $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException();
        }

        $user = $this->userRepository->find($id);
        if ($user === null || $user->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException('No user entry found.');
        }

        $this->userRepository->remove($user);
        $this->reloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_ALL);

        return $this->redirectToRoute('body-values-table');
    }

    /**
     * @throws BadRequestHttpException if the requested page size is unsupported
     */
    #[Route(path: '/table', name: 'body-values-table', methods: ['GET'])]
    public function tableAction(
        #[CurrentUser]
        Account $account,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        BodyValueSorting $sort = BodyValueSorting::Date,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        bool $ascending = false,
        #[MapQueryParameter(options: [
            'min_range' => 1,
        ], validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        int $page = 1,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        int $size = 20,
    ): Response {
        if (! in_array($size, self::PAGE_SIZES, true)) {
            throw new BadRequestHttpException('Unsupported page size.');
        }

        $pages = max(1, (int) ceil($this->userRepository->count([
            'account' => $account,
        ]) / $size));
        $page = min($page, $pages);
        $direction = $ascending ? SortDirection::Ascending : SortDirection::Descending;

        return $this->render('body-values/table.html.twig', [
            'values' => $this->userRepository->findPageFor($account, $sort, $direction, ($page - 1) * $size, $size),
            'sort' => $sort->value,
            'ascending' => $ascending,
            'page' => $page,
            'pages' => $pages,
            'size' => $size,
            'sizes' => self::PAGE_SIZES,
            'unitWeight' => $this->configurationManager
                ->getList()
                ->getUnitSystem()
                ->getWeightUnit(),
            'unitHeartRate' => HeartRateUnit::beatsPerMinute(),
            'reloadRequested' => false,
        ]);
    }
}
