<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class ExportController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ActivityPresentationContextFactory $contextFactory
    ) {}

    private function getContext(int $id, Account $account): ActivityPresentationContext
    {
        try {
            return $this->contextFactory->create($id, $account);
        } catch (ActivityPresentationNotFoundException $activityPresentationNotFoundException) {
            throw $this->createNotFoundException('Activity not found.', $activityPresentationNotFoundException);
        }
    }

    #[Route(path: '/activity/{id}/export/social/{typeid}', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function exporterExportAction(int $id, int $typeid, Request $request, SharedActivityUrlGenerator $sharedActivityUrls, #[CurrentUser] Account $account): Response
    {
        if (! Share\Types::isValidValue($typeid)) {
            return new Response();
        }

        $context = $this->getContext($id, $account);
        $exporter = Share\Types::get($typeid, $context, translator: $this->translator);

        $activityUrl = $sharedActivityUrls->generate($context->activity()->id() ?? 0);
        $isLocalhost = $request->getHost() === 'localhost';

        if ($exporter instanceof Share\Html) {
            return $this->render('activity/export/snippet.html.twig', [
                'code' => str_replace(["\r", "\n", "\t"], ['', '', ''], $exporter->codeSnippet($activityUrl, $isLocalhost)),
                'is_iframe' => false,
                'is_private' => ! $context->activity()->isPublic(),
                'is_localhost' => $isLocalhost,
            ]);
        }

        if ($exporter instanceof Share\IFrame) {
            $input = $request->isMethod('POST') ? $request->request->all() : $request->query->all();
            $width = $this->snippetDimension($input['width'] ?? null, Share\IFrame::DEFAULT_WIDTH);
            $height = $this->snippetDimension($input['height'] ?? null, Share\IFrame::DEFAULT_HEIGHT);

            return $this->render('activity/export/snippet.html.twig', [
                'code' => $exporter->codeSnippet($activityUrl, $width, $height),
                'is_iframe' => true,
                'is_private' => ! $context->activity()->isPublic(),
                'is_localhost' => $isLocalhost,
                'width' => $width,
                'height' => $height,
                'action' => $this->generateUrl('runalyze_core_activity_export_exporterexport', [
                    'id' => $id,
                    'typeid' => $typeid,
                ]),
            ]);
        }

        return new Response();
    }

    private function snippetDimension(mixed $value, int $default): int
    {
        $dimension = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 200,
                'max_range' => 600,
            ],
        ]);

        return $dimension === false ? $default : $dimension;
    }

    #[Route(path: '/activity/{id}/export/file/{typeid}', requirements: [
        'id' => '\d+',
    ], methods: ['GET'])]
    public function fileExportAction(int $id, int $typeid, #[CurrentUser] Account $account): Response
    {
        if (File\Types::isValidValue($typeid)) {
            $context = $this->getContext($id, $account);
            $exporter = File\Types::get($typeid, $context, $this->translator);

            if (! $exporter->isPossible()) {
                throw $this->createNotFoundException('The activity cannot be exported in this format.');
            }

            return $exporter->toResponse();
        }

        return new Response();
    }
}
