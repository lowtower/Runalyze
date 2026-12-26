<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\AnnouncementMessage;
use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageType;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Form\AnnouncementType;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/notifications')]
#[IsGranted(AdministrationVoter::ACCESS)]
final class AdminNotificationController extends AbstractAdminController
{
    private const int LIMIT = 50;

    /**
     * Seconds in which the same text is not sent twice, for example after a double click.
     */
    private const int REPEAT_PROTECTION = 60;

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route('', name: 'admin_notifications', methods: ['GET', 'POST'])]
    public function list(Request $request, ClockInterface $clock): Response
    {
        $form = $this->createForm(AnnouncementType::class, null, [
            'action' => $this->generateUrl('admin_notifications'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{text: string, link: string|null, language: string|null, lifetime: int} $data */
            $data = $form->getData();

            return $this->send(
                new AnnouncementMessage($data['text'], (string) $data['link'], $data['lifetime']),
                $data['language'],
                $clock->now()->getTimestamp()
            );
        }

        $notifications = $this->notifications->findGlobal(self::LIMIT);
        $entries = [];
        $deleteForms = [];
        foreach ($notifications as $notification) {
            $deleteForms[$notification['id']] = $this->createDeletionForm($notification['id'])->createView();
            // Other notifications are only described by the name of their template, which may be missing by now.
            $message = $notification['messageType'] === MessageType::Announcement->value
                ? AnnouncementMessage::fromData($notification['data'])
                : new AnnouncementMessage($notification['data']);
            $entries[] = [
                ...$notification,
                'text' => $message->getText(),
                'link' => $message->getLink(),
            ];
        }

        $response = $this->renderPrivate('admin/notifications.html.twig', [
            'form' => $form->createView(),
            'notifications' => $entries,
            'delete_forms' => $deleteForms,
        ]);

        return $form->isSubmitted() ? $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY) : $response;
    }

    #[Route('/{id}/delete', name: 'admin_notification_delete', requirements: [
        'id' => '\\d{1,10}',
    ], methods: ['POST'])]
    public function delete(int $id, Request $request): RedirectResponse
    {
        $this->requireSubmitted($this->createDeletionForm($id), $request);
        $deleted = $this->notifications->deleteGlobal($id);

        return $this->redirectWithResult(
            $deleted > 0,
            $deleted > 0 ? 'The notification has been deleted for all accounts.' : 'The notification does not exist anymore.'
        );
    }

    private function send(AnnouncementMessage $message, ?string $language, int $now): RedirectResponse
    {
        $notification = Notification::createUnassignedFromMessage($message, $now);

        if ($this->notifications->existsSince($notification, $now - self::REPEAT_PROTECTION)) {
            return $this->redirectWithResult(false, 'The same notification has just been sent.');
        }

        $recipients = $this->notifications->saveForAllAccounts($notification, $language);

        return $this->redirectWithResult(
            $recipients > 0,
            $recipients > 0 ? 'The notification has been sent. Recipients: %count%' : 'There is no account with this language.',
            [
                '%count%' => $recipients,
            ]
        );
    }

    /**
     * @return FormInterface<null>
     */
    private function createDeletionForm(int $id): FormInterface
    {
        return $this->createActionForm('admin_notification_delete', [
            'id' => $id,
        ], 'delete-notification-' . $id);
    }

    /**
     * @param array<string, int> $parameters
     */
    private function redirectWithResult(bool $success, string $message, array $parameters = []): RedirectResponse
    {
        $this->addFlash($success ? 'success' : 'error', $this->translator->trans($message, $parameters));

        return $this->redirectToRoute('admin_notifications', status: Response::HTTP_SEE_OTHER);
    }
}
