<?php

declare(strict_types=1);

namespace App\Controller\Settings;

use App\Component\Activity\Intensity\HeartRateThresholds;
use App\Component\Sport\InternalSport;
use App\Component\Sport\Profile\SportProfileFactory;
use App\Entity\Account;
use App\Entity\Sport;
use App\Entity\Type;
use App\Form\Settings\SportType;
use App\Form\Settings\SportTypeType;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Repository\TypeRepository;
use App\Services\AutomaticReloadFlagSetter;
use App\Services\Configuration\ConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/settings/sport')]
#[IsGranted('ROLE_USER')]
class SportController extends AbstractController
{
    public function __construct(
        private readonly SportRepository $sportRepository,
        private readonly TypeRepository $typeRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly ConfigurationManager $configurationManager,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '', name: 'settings-sports', methods: ['GET'])]
    public function overviewAction(#[CurrentUser] Account $account): Response
    {
        return $this->render('settings/sport/overview.html.twig', [
            'sports' => $this->sportRepository
                ->findAllFor($account),
            'hasTrainings' => array_flip($this->trainingRepository->getSportsWithTraining($account)),
            'freeInternalTypes' => $this->sportRepository
                ->getFreeInternalTypes($account),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/{sportid}/type/add', name: 'sport-type-add', requirements: [
        'sportid' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function typeAddAction(Request $request, int $sportid, #[CurrentUser] Account $account): RedirectResponse|Response
    {
        $sport = $this->sportRepository->findOneBy([
            'id' => $sportid,
            'account' => $account->getId(),
        ]);
        if (! $sport instanceof Sport) {
            throw $this->createNotFoundException('Sport not found or access denied.');
        }

        $type = new Type();
        $type->setAccount($sport->getAccount());

        $form = $this->createForm(SportTypeType::class, $type, [
            'action' => $this->generateUrl('sport-type-add', [
                'sportid' => $sportid,
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $type->setSport($sport);
            $this->typeRepository
                ->save($type);
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);

            return $this->redirectToRoute('sport-edit', [
                'id' => $sportid,
            ]);
        }

        return $this->render('settings/sport/form-type.html.twig', [
            'form' => $form->createView(),
            'sport_id' => $sportid,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/type/{id}/edit', name: 'sport-type-edit', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function typeEditAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse|Response
    {
        $type = $this->typeRepository
            ->find($id);
        if (! $type instanceof Type || $type->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException('Type not found or access denied.');
        }

        $form = $this->createForm(SportTypeType::class, $type, [
            'action' => $this->generateUrl('sport-type-edit', [
                'id' => $type->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->typeRepository
                ->save($type);
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER);

            return $this->redirectToRoute('sport-type-edit', [
                'id' => $type->getId(),
            ]);
        }

        return $this->render('settings/sport/form-type.html.twig', [
            'form' => $form->createView(),
            'sport_id' => $type->getSport()
                ->getId(),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/type/{id}/delete', name: 'sport-type-delete', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function deleteSportTypeAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('deleteSportType', $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid token.'));

            return $this->redirectToRoute('settings-sports');
        }

        $type = $this->typeRepository
            ->find($id);
        if (! $type instanceof Type || $type->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException('Type not found or access denied.');
        }

        if ($type->getTrainings()->count() === 0) {
            $this->typeRepository->remove($type);
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER);
            $this->addFlash('success', $this->translator->trans('The object has been deleted.'));
        } else {
            $this->addFlash('error', $this->translator->trans('Object cannot be deleted.') . ' ' . $this->translator->trans('You have activities associated with this type.'));
        }

        return $this->redirectToRoute('settings-sports');
    }

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     */
    #[Route(path: '/add/{internalType}', name: 'sport-add', requirements: [
        'internalType' => '\d+',
    ], methods: ['POST'])]
    public function sportAddInternalAction(Request $request, InternalSport $internalType, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('sport-add', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if (! $this->sportRepository->isInternalTypeFree($internalType, $account)) {
            return $this->redirectToRoute('sport-add-custom');
        }

        $profile = SportProfileFactory::get($internalType);
        $sport = new Sport()
            ->setAccount($account);
        $sport->setDataFrom($profile, $profile->getName($this->translator));
        $this->sportRepository
            ->save($sport);

        return $this->redirectToRoute('sport-edit', [
            'id' => $sport->getId(),
        ]);
    }

    #[Route(path: '/add/custom', name: 'sport-add-custom', methods: ['GET', 'POST'])]
    public function sportAddAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $sport = new Sport();
        $sport->setAccount($account);

        $form = $this->createForm(SportType::class, $sport, [
            'action' => $this->generateUrl('sport-add-custom'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->sportRepository
                ->save($sport);
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER);

            return $this->redirectToRoute('sport-edit', [
                'id' => $sport->getId(),
            ]);
        }

        return $this->render('settings/sport/form-sport.html.twig', [
            'form' => $form->createView(),
            'thresholdEstimate' => $this->thresholdEstimate($account, $sport),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/{id}/edit', name: 'sport-edit', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function sportEditAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse|Response
    {
        $sport = $this->sportRepository
            ->find($id);
        if (! $sport instanceof Sport || $sport->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException('Sport not found or access denied.');
        }

        $form = $this->createForm(SportType::class, $sport, [
            'action' => $this->generateUrl('sport-edit', [
                'id' => $sport->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->sportRepository
                ->save($sport);
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER);

            return $this->redirectToRoute('sport-edit', [
                'id' => $sport->getId(),
            ]);
        }

        return $this->render('settings/sport/form-sport.html.twig', [
            'form' => $form->createView(),
            'thresholdEstimate' => $this->thresholdEstimate($account, $sport),
            'types' => $this->typeRepository
                ->findAllFor($account, $sport),
            'hasTrainings' => array_flip($this->trainingRepository->getTypesWithTraining($account)),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/{id}/delete', name: 'sport-delete', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function sportDeleteAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('deleteSport', $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid token.'));

            return $this->redirectToRoute('settings-sports');
        }

        $sport = $this->sportRepository
            ->find($id);
        if (! $sport instanceof Sport || $sport->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException('Sport not found or access denied.');
        }

        if ($sport->getTrainings()->count() === 0) {
            $this->sportRepository->remove($sport);
            $this->automaticReloadFlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER);
            $this->addFlash('success', $this->translator->trans('The object has been deleted.'));
        } else {
            $this->addFlash('error', $this->translator->trans('Object cannot be deleted.') . ' ' . $this->translator->trans('You have activities associated with this sport.'));
        }

        return $this->redirectToRoute('settings-sports');
    }

    private function thresholdEstimate(Account $account, Sport $sport): ?HeartRateThresholds
    {
        return HeartRateThresholds::estimatedFor(InternalSport::tryFrom((int) $sport->getInternalSportId()), $this->configurationManager->getList($account)->getMaximalHeartRate());
    }
}
