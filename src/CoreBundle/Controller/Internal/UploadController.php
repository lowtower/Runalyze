<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Internal;

use Normalizer;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityUploadDirectory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[Route(path: '/_internal/upload')]
class UploadController extends AbstractController
{
    public function __construct(
        private readonly ActivityUploadDirectory $uploadDirectory
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '', name: 'internal-activity-upload', methods: ['GET', 'POST'])]
    public function uploadAction(Request $request, ?Account $account = null): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (! $account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        if ($request->files->has('qqfile')) {
            $file = $request->files->get('qqfile');

            if (! $file instanceof UploadedFile) {
                return new JsonResponse([
                    'error' => 'No file given.',
                ]);
            }

            $newFileName = basename(str_replace('\\', '/', str_replace(';', '_-_', $file->getClientOriginalName())));

            if (! $this->isValidFileName($newFileName)) {
                return new JsonResponse([
                    'error' => 'The given file name is not valid.',
                ]);
            }

            if (class_exists('Normalizer')) {
                $normalizedFileName = Normalizer::normalize($newFileName);

                if ($normalizedFileName === false) {
                    return new JsonResponse([
                        'error' => 'The given file name is not valid UTF-8 and could not be normalized.',
                    ]);
                }

                $newFileName = $normalizedFileName;
            }

            try {
                $file->move(
                    $this->uploadDirectory->create($account),
                    $newFileName
                );

                return new JsonResponse([
                    'success' => true,
                ]);
            } catch (FileException|IOException $fileException) {
                return new JsonResponse([
                    'error' => $fileException->getMessage(),
                ]);
            }
        }

        return new JsonResponse([
            'error' => 'No file given.',
        ]);
    }

    private function isValidFileName(string $fileName): bool
    {
        return
            $fileName !== ''
            && ! in_array($fileName, ['.', '..'], true)
            && $fileName === basename($fileName)
            && ! str_contains($fileName, '\\')
            && ! str_contains($fileName, "\0")
        ;
    }
}
