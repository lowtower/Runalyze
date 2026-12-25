<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Runalyze\Bundle\CoreBundle\Services\FailedJobs\FailedJobManager;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/system/failed-jobs')]
#[IsGranted(AdministrationVoter::ACCESS)]
final class AdminFailedJobController extends AbstractAdminController
{
    private const int LIMIT = 50;

    public function __construct(
        private readonly FailedJobManager $failedJobs,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route('', name: 'admin_system_failed_jobs', methods: ['GET'])]
    public function list(): Response
    {
        try {
            $jobs = $this->failedJobs->findAll(self::LIMIT + 1);
        } catch (TransportException) {
            $jobs = null;
        }

        $visibleJobs = array_slice($jobs ?? [], 0, self::LIMIT);
        $retryForms = [];
        $removeForms = [];
        foreach ($visibleJobs as $job) {
            $retryForms[$job->id] = $this->createJobForm($job->id, 'retry')->createView();
            $removeForms[$job->id] = $this->createJobForm($job->id, 'remove')->createView();
        }

        return $this->renderPrivate('admin/failed_jobs.html.twig', [
            'available' => $jobs !== null,
            'jobs' => $visibleJobs,
            'limit' => self::LIMIT,
            'hasMore' => count($jobs ?? []) > self::LIMIT,
            'retryForms' => $retryForms,
            'removeForms' => $removeForms,
        ]);
    }

    #[Route('/{id}/retry', name: 'admin_system_failed_job_retry', requirements: [
        'id' => '\\d{1,19}',
    ], methods: ['POST'])]
    public function retry(string $id, Request $request): RedirectResponse
    {
        $this->requireSubmitted($this->createJobForm($id, 'retry'), $request);

        try {
            return $this->redirectWithResult($this->failedJobs->retry($id), 'The job has been queued again.');
        } catch (ExceptionInterface) {
            $this->addFlash('error', $this->translator->trans('The job could not be queued again.'));

            return $this->redirectToList();
        }
    }

    #[Route('/{id}/remove', name: 'admin_system_failed_job_remove', requirements: [
        'id' => '\\d{1,19}',
    ], methods: ['POST'])]
    public function remove(string $id, Request $request): RedirectResponse
    {
        $this->requireSubmitted($this->createJobForm($id, 'remove'), $request);

        return $this->redirectWithResult($this->failedJobs->remove($id), 'The job has been removed.');
    }

    /**
     * @return FormInterface<null>
     */
    private function createJobForm(string $id, string $action): FormInterface
    {
        return $this->createActionForm('admin_system_failed_job_' . $action, [
            'id' => $id,
        ], $action . '-failed-job-' . $id);
    }

    private function redirectWithResult(bool $found, string $success): RedirectResponse
    {
        $this->addFlash(
            $found ? 'success' : 'error',
            $this->translator->trans($found ? $success : 'The job is no longer in the list.')
        );

        return $this->redirectToList();
    }

    private function redirectToList(): RedirectResponse
    {
        return $this->redirectToRoute('admin_system_failed_jobs', status: Response::HTTP_SEE_OTHER);
    }
}
