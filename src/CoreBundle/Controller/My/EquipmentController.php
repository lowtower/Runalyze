<?php

namespace Runalyze\Bundle\CoreBundle\Controller\My;

use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Form;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentTypeRepository;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/my/equipment')]
class EquipmentController extends AbstractController
{
    public function __construct(
        private readonly EquipmentRepository $equipmentRepository,
        private readonly EquipmentTypeRepository $equipmentTypeRepository,
        private readonly ConfigurationManager $configurationManager,
        private readonly AutomaticReloadFlagSetter $automaticReloadFlagSetter,
        private readonly ClockInterface $clock
    ) {}

    #[Route(path: '/category/{typeid}/table', name: 'equipment-category-table', requirements: [
        'typeid' => '\d+',
    ], methods: ['GET'])]
    public function categoryTableAction(int $typeid, ?Account $account = null, ?TranslatorInterface $translator = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $equipmentType = $this->findCategory($typeid, $account);
        if (! $equipmentType instanceof EquipmentType) {
            $this->addFlash('error', $translator->trans('EquipmentType not found or access denied.'));
            return $this->redirectToRoute('equipment-overview');
        }

        $unitSystem = $this->configurationManager
            ->getList()
            ->getUnitSystem();

        if ($equipmentType->getSport()->count() === 1) {
            $unitSystem->setPaceUnitFromSport($equipmentType->getSport()->first());
        }

        return $this->render('my/equipment/category/table.html.twig', [
            'unitSystem' => $unitSystem,
            'category' => $equipmentType,
            'statistics' => $this->equipmentRepository->getStatisticsForType($typeid, $account),
        ]);
    }

    #[Route(path: '/overview', name: 'equipment-overview', methods: ['GET'])]
    public function overviewAction(?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->render('my/equipment/overview.html.twig', [
            'equipmentTypes' => $this->equipmentTypeRepository
                ->findAllFor($account),
            'unitSystem' => $this->configurationManager
                ->getList()
                ->getUnitSystem(),
        ]);
    }

    #[Route(path: '/category/add', name: 'equipment-category-add', methods: ['GET', 'POST'])]
    public function typeAddAction(Request $request, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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

        return $this->render('my/equipment/form-category.html.twig', [
            'form' => $form->createView(),
            'unitSystem' => $this->configurationManager
                ->getList()
                ->getUnitSystem(),
        ]);
    }

    #[Route(path: '/category/{id}/edit', name: 'equipment-category-edit', methods: ['GET', 'POST'])]
    public function typeEditAction(Request $request, int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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

        return $this->render('my/equipment/form-category.html.twig', [
            'form' => $form->createView(),
            'equipment' => $this->equipmentRepository
                ->findForTypeId($equipmentType->getId(), $account),
            'unitSystem' => $this->configurationManager
                ->getList()
                ->getUnitSystem(),
        ]);
    }

    #[Route(path: '/category/{id}/delete', name: 'equipment-category-delete', methods: ['GET', 'POST'])]
    public function deleteEquipmentTypeAction(Request $request, int $id, ?Account $account = null, ?TranslatorInterface $translator = null): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $token = $request->query->get('t') ?? $request->request->get('t');
        if (! $this->isCsrfTokenValid('deleteEquipmentCategory', $token)) {
            $this->addFlash('error', $translator->trans('Invalid token.'));

            return $this->redirectToRoute('equipment-overview');
        }

        $equipmentType = $this->getCategoryOrFail($id, $account);

        $this->equipmentTypeRepository
            ->remove($equipmentType);

        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);
        $this->addFlash('success', $translator->trans('The category has been deleted.'));

        return $this->redirectToRoute('equipment-overview');
    }

    #[Route(path: '/add/{id}', name: 'equipment-add', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function equipmentAddAction(Request $request, int $id, ?Account $account = null): RedirectResponse|Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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

        return $this->render('my/equipment/form-equipment.html.twig', [
            'form' => $form->createView(),
            'category_id' => $equipmentType->getId(),
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'equipment-edit', methods: ['GET', 'POST'])]
    public function equipmentEditAction(Request $request, int $id, ?Account $account = null): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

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

        return $this->render('my/equipment/form-equipment.html.twig', [
            'form' => $form->createView(),
            'category_id' => $equipment->getType()
                ->getId(),
        ]);
    }

    #[Route(path: '/{id}/delete', name: 'equipment-delete', methods: ['GET', 'POST'])]
    public function deleteEquipmentAction(Request $request, int $id, ?Account $account = null, ?TranslatorInterface $translator = null): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $token = $request->query->get('t') ?? $request->request->get('t');
        if (! $this->isCsrfTokenValid('deleteEquipment', $token)) {
            $this->addFlash('error', $translator->trans('Invalid token.'));

            return $this->redirectToRoute('equipment-overview');
        }

        $equipment = $this->getEquipmentOrFail($id, $account);

        $this->equipmentRepository
            ->remove($equipment);
        $this->automaticReloadFlagSetter
            ->set(AutomaticReloadFlagSetter::FLAG_PLUGINS);
        $this->addFlash('success', $translator->trans('The object has been deleted.'));

        return $this->redirectToRoute('equipment-category-edit', [
            'id' => $equipment->getType()
                ->getId(),
        ]);
    }

    private function findCategory(int $id, ?Account $account): ?EquipmentType
    {
        return $this->equipmentTypeRepository->findOneBy([
            'id' => $id,
            'account' => $account,
        ]);
    }

    private function getCategoryOrFail(int $id, ?Account $account): EquipmentType
    {
        return $this->findCategory($id, $account)
            ?? throw $this->createNotFoundException('EquipmentType not found or access denied.');
    }

    private function getEquipmentOrFail(int $id, ?Account $account): Equipment
    {
        return $this->equipmentRepository->findOneBy([
            'id' => $id,
            'account' => $account,
        ]) ?? throw $this->createNotFoundException('Equipment not found or access denied.');
    }
}
