<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class StaticController extends AbstractController
{
    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/dashboard/help', name: 'help', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function dashboardHelpAction(): Response
    {
        return $this->render('static/help.html.twig', [
            'version' => $this->getParameter('RUNALYZE_VERSION'),
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/dashboard/help-calculations', name: 'help-calculations', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function dashboardHelpCalculationsAction(): Response
    {
        return $this->render('static/help_calculations.html.twig');
    }
}
