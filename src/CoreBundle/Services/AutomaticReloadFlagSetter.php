<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use LogicException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;

class AutomaticReloadFlagSetter
{
    public const string FLASH_BAG_KEY = 'ajax.reload.command';

    public const int FLAG_DATA_BROWSER = ReloadFlag::DATA_BROWSER;

    public const int FLAG_TRAINING = ReloadFlag::TRAINING;

    public const int FLAG_TRAINING_AND_DATA_BROWSER = ReloadFlag::TRAINING_AND_DATA_BROWSER;

    public const int FLAG_PLUGINS = ReloadFlag::PLUGINS;

    public const int FLAG_ALL = ReloadFlag::ALL;

    public const int FLAG_PAGE = ReloadFlag::PAGE;

    public function __construct(
        protected RequestStack $RequestStack
    ) {}

    /**
     * @throws SessionNotFoundException if there is no active request with a session
     * @throws LogicException if the active session does not register a flash bag
     */
    public function set(int $flag): int
    {
        $flashBag = $this->getFlashBag();
        $currentFlag = $flashBag->get(self::FLASH_BAG_KEY);

        if ($currentFlag !== []) {
            $flag = ReloadFlag::combine((int) $currentFlag[0], $flag);
        }

        $flashBag->set(self::FLASH_BAG_KEY, (string) $flag);

        return $flag;
    }

    /**
     * @throws SessionNotFoundException if there is no active request with a session
     * @throws LogicException if the active session does not register a flash bag
     */
    private function getFlashBag(): FlashBagInterface
    {
        $flashBag = $this->RequestStack->getSession()
            ->getBag('flashes');

        if (! $flashBag instanceof FlashBagInterface) {
            throw new LogicException(sprintf(
                'Expected instance of %s, got %s.',
                FlashBagInterface::class,
                get_debug_type($flashBag)
            ));
        }

        return $flashBag;
    }
}
