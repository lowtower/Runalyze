<?php

declare(strict_types=1);

namespace App\Controller;

use App\Component\Licensing\ComponentInventory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class StaticController extends AbstractController
{
    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/dashboard/help', name: 'help', methods: ['GET'])]
    public function dashboardHelpAction(ComponentInventory $inventory): Response
    {
        return $this->render('static/help.html.twig', [
            'version' => $this->getParameter('RUNALYZE_VERSION'),
            'php_packages' => $inventory->phpPackages(),
            'frontend_packages' => $inventory->frontendPackages(),
        ]);
    }

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '/dashboard/help-calculations', name: 'help-calculations', methods: ['GET'])]
    public function dashboardHelpCalculationsAction(): Response
    {
        return $this->render('static/help_calculations.html.twig');
    }
}
