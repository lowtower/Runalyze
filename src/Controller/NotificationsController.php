<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Account;
use App\Repository\NotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/notifications')]
class NotificationsController extends AbstractController
{
    public function __construct(
        private readonly NotificationRepository $notificationRepository,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '', name: 'notifications-list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function newNotificationsAction(#[CurrentUser] Account $account): Response
    {
        return $this->render('notifications.html.twig', [
            'notifications' => $this->notificationRepository
                ->findAllFor($account),
            'router' => $this->urlGenerator,
            'translator' => $this->translator,
        ]);
    }
}
