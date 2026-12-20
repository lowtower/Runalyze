<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Settings;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Form\Settings\TagType;
use Runalyze\Bundle\CoreBundle\Repository\TagRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/settings/tags')]
class TagsController extends AbstractController
{
    public function __construct(
        private readonly TagRepository $tagRepository
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '', name: 'settings-tags', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function overviewAction(#[CurrentUser] Account $account): Response
    {
        return $this->render('settings/tag/overview.html.twig', [
            'tags' => $this->tagRepository
                ->findAllFor($account),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the tag does not exist or belongs to another account
     */
    #[Route(path: '/{id}/edit', name: 'settings-tags-edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function tagEditAction(Request $request, int $id, #[CurrentUser] Account $account): Response
    {
        $tag = $this->getTagForAccount($id, $account);

        $form = $this->createForm(TagType::class, $tag, [
            'action' => $this->generateUrl('settings-tags-edit', [
                'id' => $tag->getId(),
            ]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->tagRepository
                ->save($tag);

            return $this->redirectToRoute('settings-tags');
        }

        return $this->render('settings/tag/form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException if the tag does not exist or belongs to another account
     */
    #[Route(path: '/{id}/delete', name: 'settings-tags-delete', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function tagDeleteAction(Request $request, TranslatorInterface $translator, int $id, #[CurrentUser] Account $account): RedirectResponse
    {
        $token = $request->query->get('t') ?? $request->request->get('t');
        if (! $this->isCsrfTokenValid('deleteTag', $token)) {
            $this->addFlash('notice', $translator->trans('Invalid token.'));

            return $this->redirectToRoute('settings-tags');
        }

        $tag = $this->getTagForAccount($id, $account);

        $this->tagRepository
            ->remove($tag);

        $this->addFlash('notice', $translator->trans('Tag has been deleted.'));

        return $this->redirectToRoute('settings-tags');
    }

    /**
     * @throws NotFoundHttpException if the tag does not exist or belongs to another account
     */
    private function getTagForAccount(int $id, Account $account): Tag
    {
        $tag = $this->tagRepository->findOneBy([
            'id' => $id,
            'account' => $account->getId(),
        ]);
        if (! $tag instanceof Tag) {
            throw $this->createNotFoundException('Tag not found or access denied.');
        }

        return $tag;
    }
}
