<?php

namespace Runalyze\Bundle\CoreBundle\Controller\My;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Form\BodyValuesType;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Metrics\HeartRate\Unit\BeatsPerMinute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route(path: '/my/body-values')]
class BodyValuesController extends AbstractController
{
    public function __construct(
        private readonly ConfigurationManager $configurationManager,
        public AutomaticReloadFlagSetter $reloadFlagSetter,
        private readonly UserRepository $userRepository,
        private readonly ClockInterface $clock,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {}

    #[Route(path: '/add', name: 'body-values-add', methods: ['GET', 'POST'])]
    public function addAction(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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

        return $this->render('my/body-values/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => true,
            'reloadRequested' => true,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'body-values-edit', methods: ['GET', 'POST'])]
    public function editAction(Request $request, int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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

        return $this->render('my/body-values/form.html.twig', [
            'form' => $form->createView(),
            'isNew' => false,
            'reloadRequested' => true,
        ]);
    }

    /**
     * @throws NotFoundHttpException if the entry does not belong to the account or does not exist
     */
    /**
     * @throws NotFoundHttpException if the entry does not belong to the account or does not exist
     * @throws AccessDeniedHttpException if the user is not authorized or the request does not contain a valid CSRF token
     */
    #[Route(path: '/{id}/delete', name: 'body-values-delete', methods: ['POST'])]
    public function deleteAction(Request $request, int $id, ?Account $account = null): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('body-values-delete', $request->request->getString('_token')))) {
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

    #[Route(path: '/table', name: 'body-values-table', methods: ['GET'])]
    public function tableAction(?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->render('my/body-values/table.html.twig', [
            'values' => $this->userRepository
                ->findAllFor($account),
            'unitWeight' => $this->configurationManager
                ->getList()
                ->getUnitSystem()
                ->getWeightUnit(),
            'unitHeartRate' => new BeatsPerMinute(),
            'reloadRequested' => false,
        ]);
    }
}
