<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Component\Tool\UploadFilename;
use App\Entity\Account;
use App\Services\Import\ActivityUploadDirectory;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/_internal/upload')]
class UploadController extends AbstractController
{
    public function __construct(
        private readonly ActivityUploadDirectory $uploadDirectory,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws AccessDeniedException if the CSRF token is invalid
     */
    #[Route(path: '', name: 'internal-activity-upload', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function uploadAction(Request $request, #[CurrentUser] Account $account): JsonResponse
    {
        $file = $request->files->get('file');

        if (! $file instanceof UploadedFile) {
            return new JsonResponse([
                'error' => $this->translator->trans('No file given.'),
            ]);
        }

        if (! $this->isCsrfTokenValid('activity-upload', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $newFileName = UploadFilename::fromClientOriginalName(str_replace(';', '_-_', $file->getClientOriginalName()));

        if ($newFileName === null) {
            return new JsonResponse([
                'error' => $this->translator->trans('The given file name is not valid.'),
            ]);
        }

        $newFileName = UploadFilename::normalize($newFileName);
        if ($newFileName === null) {
            return new JsonResponse([
                'error' => $this->translator->trans('The given file name is not valid UTF-8 and could not be normalized.'),
            ]);
        }

        try {
            if (! $this->uploadDirectory->store($account, $file, $newFileName)) {
                return new JsonResponse([
                    'error' => $this->translator->trans('An upload with this name is already pending.'),
                ]);
            }

            return new JsonResponse([
                'success' => true,
            ]);
        } catch (FileException|IOException $fileException) {
            $this->logger->error('Activity upload failed.', [
                'exception' => $fileException,
            ]);

            return new JsonResponse([
                'error' => $this->translator->trans('Moving file did not work.'),
            ]);
        }
    }
}
