<?php

namespace App\Controller\Settings;

use App\Entity\Account;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Entity\Sport;
use App\Form;
use App\Model\Equipment\EquipmentSorting;
use App\Repository\EquipmentRepository;
use App\Repository\EquipmentTypeRepository;
use App\Services\AutomaticReloadFlagSetter;
use App\Services\Configuration\ConfigurationManager;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class EquipmentController extends AbstractController
{
    public function __construct(
        private readonly EquipmentRepository $equipmentRepository,
        private readonly EquipmentTypeRepository $equipmentTypeRepository,
        private readonly ConfigurationManager $configurationManager,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator
    ) {}

    #[Route(path: '/settings/equipment/category/{typeid}/table', name: 'equipment-category-table', requirements: [
        'typeid' => '\d+',
    ], methods: ['GET'])]
    public function categoryTableAction(
        int $typeid,
        #[CurrentUser]
        Account $account,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        EquipmentSorting $sort = EquipmentSorting::DefaultOrder,
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        bool $ascending = true,
    ): Response {
        $equipmentType = $this->findCategory($typeid, $account);
        if (! $equipmentType instanceof EquipmentType) {
            $this->addFlash('error', $this->translator->trans('EquipmentType not found or access denied.'));
            return $this->redirectToRoute('equipment-overview');
        }

        $unitSystem = $this->configurationManager
            ->getList()
            ->getUnitSystem();

        $sport = $equipmentType->getSport()->count() === 1 ? $equipmentType->getSport()->first() : null;
        if ($sport instanceof Sport) {
            $unitSystem->setPaceUnitFromSport($sport);
        }

        $statistics = $this->equipmentRepository->getStatisticsForType($typeid, $account);

        return $this->render('settings/equipment/category/table.html.twig', [
            'unitSystem' => $unitSystem,
            'category' => $equipmentType,
            'rows' => $sort->sort($statistics->getStatistics(), $ascending, $unitSystem->getPaceUnit()),
            'sort' => $sort->value,
            'ascending' => $ascending,
        ]);
    }

    #[Route(path: '/settings/equipment', name: 'equipment-overview', methods: ['GET'])]
    public function overviewAction(#[CurrentUser] Account $account): Response
    {
        return $this->render('settings/equipment/overview.html.twig', [
            'equipmentTypes' => $this->equipmentTypeRepository
                ->findAllFor($account),
            'unitSystem' => $this->configurationManager
                ->getList()
                ->getUnitSystem(),
        ]);
    }

    #[Route(path: '/settings/equipment/category/add', name: 'equipment-category-add', methods: ['GET', 'POST'])]
    public function typeAddAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $equipmentType = new EquipmentType();
        $equipmentType->setAccount($account);

        $form = $this->createForm(Form\EquipmentCategoryType::class, $equipmentType, [
            'action' => $this->generateUrl('equipment-category-add'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->equipmentTypeRepository
                ->save($equipmentType);
            $this->automaticReloadFlagSetter
                ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);

            return $this->redirectToRoute('equipment-category-edit', [
                'id' => $equipmentType->getId(),
            ]);
        }

        return $this->render('settings/equipment/form-category.html.twig', [
            'form' => $form->createView(),
            'unitSystem' => $this->configurationManager
                ->getList()
                ->getUnitSystem(),
        ]);
    }

    #[Route(path: '/settings/equipment/category/{id}/edit', name: 'equipment-category-edit', methods: ['GET', 'POST'])]
    public function typeEditAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        $equipmentType = $this->getCategoryOrFail($id, $account);

        $form = $this->createForm(Form\EquipmentCategoryType::class, $equipmentType, [
            'action' => $this->generateUrl('equipment-category-edit', [
                'id' => $equipmentType->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->equipmentTypeRepository
                ->save($equipmentType);
            $this->automaticReloadFlagSetter
                ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);

            return $this->redirectToRoute('equipment-category-edit', [
                'id' => $equipmentType->getId(),
            ]);
        }

        return $this->render('settings/equipment/form-category.html.twig', [
            'form' => $form->createView(),
            'equipment' => $this->equipmentRepository
                ->findForTypeId($equipmentType->requireId(), $account),
            'unitSystem' => $this->configurationManager
                ->getList()
                ->getUnitSystem(),
        ]);
    }

    #[Route(path: '/settings/equipment/category/{id}/delete', name: 'equipment-category-delete', methods: ['POST'])]
    public function deleteEquipmentTypeAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('deleteEquipmentCategory', $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid token.'));

            return $this->redirectToRoute('equipment-overview');
        }

        $equipmentType = $this->getCategoryOrFail($id, $account);

        $this->equipmentTypeRepository
            ->remove($equipmentType);

        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);
        $this->addFlash('success', $this->translator->trans('The category has been deleted.'));

        return $this->redirectToRoute('equipment-overview');
    }

    #[Route(path: '/settings/equipment/add/{id}', name: 'equipment-add', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function equipmentAddAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse|Response
    {
        $equipmentType = $this->getCategoryOrFail($id, $account);

        $equipment = new Equipment();
        $equipment->setAccount($account);
        $equipment->setType($equipmentType);
        $equipment->setDateStart($this->clock->now()->setTimezone(new DateTimeZone(date_default_timezone_get())));

        $form = $this->createForm(Form\EquipmentType::class, $equipment, [
            'action' => $this->generateUrl('equipment-add', [
                'id' => $equipmentType->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->equipmentRepository
                ->save($equipment);
            $this->automaticReloadFlagSetter
                ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);

            return $this->redirectToRoute('equipment-category-edit', [
                'id' => $equipment->getType()
                    ->getId(),
            ]);
        }

        return $this->render('settings/equipment/form-equipment.html.twig', [
            'form' => $form->createView(),
            'category_id' => $equipmentType->getId(),
        ]);
    }

    #[Route(path: '/settings/equipment/{id}/edit', name: 'equipment-edit', methods: ['GET', 'POST'])]
    public function equipmentEditAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        $equipment = $this->getEquipmentOrFail($id, $account);

        $form = $this->createForm(Form\EquipmentType::class, $equipment, [
            'action' => $this->generateUrl('equipment-edit', [
                'id' => $equipment->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->equipmentRepository
                ->save($equipment);
            $this->automaticReloadFlagSetter
                ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);

            return $this->redirectToRoute('equipment-category-edit', [
                'id' => $equipment->getType()
                    ->getId(),
            ]);
        }

        return $this->render('settings/equipment/form-equipment.html.twig', [
            'form' => $form->createView(),
            'category_id' => $equipment->getType()
                ->getId(),
        ]);
    }

    #[Route(path: '/settings/equipment/{id}/delete', name: 'equipment-delete', methods: ['POST'])]
    public function deleteEquipmentAction(Request $request, int $id, #[CurrentUser] Account $account): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('deleteEquipment', $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid token.'));

            return $this->redirectToRoute('equipment-overview');
        }

        $equipment = $this->getEquipmentOrFail($id, $account);

        $this->equipmentRepository
            ->remove($equipment);
        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);
        $this->addFlash('success', $this->translator->trans('The object has been deleted.'));

        return $this->redirectToRoute('equipment-category-edit', [
            'id' => $equipment->getType()
                ->getId(),
        ]);
    }

    private function findCategory(int $id, Account $account): ?EquipmentType
    {
        return $this->equipmentTypeRepository->findOneBy([
            'id' => $id,
            'account' => $account,
        ]);
    }

    private function getCategoryOrFail(int $id, Account $account): EquipmentType
    {
        return $this->findCategory($id, $account)
            ?? throw $this->createNotFoundException('EquipmentType not found or access denied.');
    }

    private function getEquipmentOrFail(int $id, Account $account): Equipment
    {
        return $this->equipmentRepository->findOneBy([
            'id' => $id,
            'account' => $account,
        ]) ?? throw $this->createNotFoundException('Equipment not found or access denied.');
    }
}
