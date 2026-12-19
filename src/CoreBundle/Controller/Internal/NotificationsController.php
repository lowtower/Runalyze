<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageFactory;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/_internal/notifications')]
class NotificationsController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly RouterInterface $router,
        private readonly NotificationRepository $notificationRepository
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/read/all', name: 'internal-notifications-read-all', methods: ['POST'])]
    public function readAllNotificationsAction(Request $request): JsonResponse
    {
        $account = $this->getAccountForReadRequest($request);

        $this->notificationRepository
            ->markAllAsRead($account);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     */
    #[Route(path: '/read/{id}', name: 'internal-notifications-read', methods: ['POST'])]
    public function readNotificationAction(int $id, Request $request): JsonResponse
    {
        $account = $this->getAccountForReadRequest($request);

        $notification = $this->notificationRepository->find($id);
        if ($notification === null || $notification->getAccount()->getId() != $account->getId()) {
            throw $this->createNotFoundException();
        }

        $this->notificationRepository
            ->markAsRead($notification);

        return new JsonResponse();
    }

    /**
     * @throws AccessDeniedException
     */
    private function getAccountForReadRequest(Request $request): Account
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $account = $this->getUser();
        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        if (! $this->isCsrfTokenValid('notifications-read', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        return $account;
    }

    #[Route(path: '', name: 'internal-notifications-list', methods: ['GET'])]
    public function newNotificationsAction(
        #[MapQueryParameter(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        int $last_request = 0,
        ?Account $account = null
    ): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $messages = [];
        $factory = new MessageFactory();
        $notifications = $this->notificationRepository
            ->findAllSince($last_request, $account);

        foreach ($notifications as $notification) {
            $message = $factory->getMessage($notification);
            $messages[] = [
                'id' => $notification->getId(),
                'link' => $message->hasLink() ? $message->getLink($this->router) : '',
                'text' => $message->getText($this->translator),
                'size' => $message->isLinkInternal() ? $message->getWindowSizeForInternalLink() : 'external',
                'createdAt' => $notification->getCreatedAt(),
            ];
        }

        return new JsonResponse($messages);
    }
}
