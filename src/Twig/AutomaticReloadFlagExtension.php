<?php

declare(strict_types=1);

namespace App\Twig;

use App\Services\AutomaticReloadFlagSetter;
use App\Services\ReloadCommand;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Markup;

class AutomaticReloadFlagExtension
{
    #[AsTwigFunction(name: 'automaticReloadCommand')]
    public function automaticReloadCommand(FlashBagInterface $flashBag): Markup
    {
        $flag = $flashBag->get(AutomaticReloadFlagSetter::FLASH_BAG_KEY)[0] ?? null;

        if (! is_int($flag) && (! is_string($flag) || ! in_array($flag, ['1', '2', '3', '4', '5', '6'], true))) {
            return new Markup('', 'UTF-8');
        }

        return ReloadCommand::render((int) $flag);
    }
}
