<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Account;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

#[IsGranted('ROLE_USER')]
class PluginController extends AbstractPluginsAwareController
{
    /**
     * @throws Throwable if a plugin throws
     */
    #[Route(path: '/plugin/{id}', name: 'plugin-display', requirements: [
        'id' => '\d+',
    ], methods: ['GET', 'POST'])]
    public function pluginDisplayAction(int $id, Request $request, #[CurrentUser] Account $account): Response
    {
        return $this->getResponseFor($id, $request, $account);
    }
}
