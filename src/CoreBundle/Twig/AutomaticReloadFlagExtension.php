<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Twig;

use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Twig\Attribute\AsTwigFunction;

class AutomaticReloadFlagExtension
{
    #[AsTwigFunction(name: 'automaticReloadCommand')]
    public function automaticReloadCommand(FlashBagInterface $flashBag): string
    {
        $flag = $flashBag->get(AutomaticReloadFlagSetter::FLASH_BAG_KEY)[0] ?? null;

        if (! is_int($flag) && (! is_string($flag) || ! in_array($flag, ['1', '2', '3', '4', '5', '6'], true))) {
            return '';
        }

        return ReloadCommand::render((int) $flag);
    }
}
