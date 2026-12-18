<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Settings;

use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\SportProfileFactory;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Form\Settings\SportType;
use Runalyze\Bundle\CoreBundle\Form\Settings\SportTypeType;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Repository\TypeRepository;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Profile\View\DataBrowserRowProfile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/settings/sport')]
class SportController extends AbstractController
{
    public function __construct(
        private readonly SportRepository $sportRepository,
        private readonly TypeRepository $typeRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '', name: 'settings-sports', methods: ['GET'])]
    public function overviewAction(?Account $account = null, ?TranslatorInterface $translator = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->render('settings/sport/overview.html.twig', [
            'sports' => $this->sportRepository
                ->findAllFor($account),
            'hasTrainings' => array_flip($this->trainingRepository->getSportsWithTraining($account)),
            'freeInternalTypes' => $this->sportRepository
                ->getFreeInternalTypes($account),
            'calendarView' => new DataBrowserRowProfile(),
            'translator' => $translator,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/{sportid}/type/add', name: 'sport-type-add', requirements: [
        'sportid' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function typeAddAction(Request $request, int $sportid, ?Account $account = null): RedirectResponse|Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $sport = $this->sportRepository->findOneBy([
            'id' => $sportid,
            'account' => $account?->getId(),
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
    public function typeEditAction(Request $request, int $id, ?Account $account = null): RedirectResponse|Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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
    ], methods: ['GET', 'POST'])]
    public function deleteSportTypeAction(Request $request, int $id, ?Account $account = null, ?TranslatorInterface $translator = null): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $token = $request->query->get('t') ?? $request->request->get('t');
        if (! $this->isCsrfTokenValid('deleteSportType', $token)) {
            $this->addFlash('error', $translator->trans('Invalid token.'));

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
            $this->addFlash('success', $translator->trans('The object has been deleted.'));
        } else {
            $this->addFlash('error', $translator->trans('Object cannot be deleted.') . ' ' . $translator->trans('You have activities associated with this type.'));
        }

        return $this->redirectToRoute('settings-sports');
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/add/{internalType}', name: 'sport-add', requirements: [
        'internalType' => '\d+',
    ], methods: ['GET', 'POST'])]
    #[Route(path: '/add/custom', name: 'sport-add-custom', methods: ['GET', 'POST'])]
    public function sportAddAction(Request $request, TranslatorInterface $translator, ?Account $account = null, ?string $internalType = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $sport = new Sport();
        $sport->setAccount($account);

        if ($internalType !== null && $this->sportRepository->isInternalTypeFree((int) $internalType, $account)) {
            $profile = SportProfileFactory::get((int) $internalType);
            $sport->setDataFrom($profile, $profile->getName($translator));
            $this->sportRepository
                ->save($sport);

            return $this->redirectToRoute('sport-edit', [
                'id' => $sport->getId(),
            ]);
        }

        $form = $this->createForm(SportType::class, $sport, [
            'action' => $this->generateUrl('sport-add'),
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
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/{id}/edit', name: 'sport-edit', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function sportEditAction(Request $request, int $id, ?Account $account = null, ?TranslatorInterface $translator = null): RedirectResponse|Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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
            'types' => $this->typeRepository
                ->findAllFor($account, $sport),
            'calendarView' => new DataBrowserRowProfile(),
            'hasTrainings' => array_flip($this->trainingRepository->getTypesWithTraining($account)),
            'translator' => $translator,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the requested entity does not exist or does not belong to the account
     */
    #[Route(path: '/{id}/delete', name: 'sport-delete', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function sportDeleteAction(Request $request, int $id, ?Account $account = null, ?TranslatorInterface $translator = null): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $token = $request->query->get('t') ?? $request->request->get('t');
        if (! $this->isCsrfTokenValid('deleteSport', $token)) {
            $this->addFlash('error', $translator->trans('Invalid token.'));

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
            $this->addFlash('success', $translator->trans('The object has been deleted.'));
        } else {
            $this->addFlash('error', $translator->trans('Object cannot be deleted.') . ' ' . $translator->trans('You have activities associated with this sport.'));
        }

        return $this->redirectToRoute('settings-sports');
    }
}
