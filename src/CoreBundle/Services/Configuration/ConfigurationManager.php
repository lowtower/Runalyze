<?php

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Configuration\StoredSettings;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Services\TokenStorageAwareServiceTrait;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ConfigurationManager implements ResetInterface
{
    use TokenStorageAwareServiceTrait;

    protected ?RunalyzeConfigurationList $CurrentConfigurationList = null;

    protected ?RunalyzeConfigurationList $DefaultList = null;

    private ?Account $currentConfigurationAccount = null;

    public function __construct(
        protected ConfRepository $Repository,
        TokenStorageInterface $tokenStorage,
        private readonly TranslatorInterface $translator
    ) {
        $this->TokenStorageInterface = $tokenStorage;
    }

    /**
     * @param ?Account $account defaults to current user or default config, if there is no user logged in
     */
    public function getList(?Account $account = null): RunalyzeConfigurationList
    {
        $currentAccount = $this->getUser();

        if ($account instanceof Account && $account !== $currentAccount
            && ($account->getId() === null || $account->getId() !== $currentAccount?->getId())) {
            return $this->getListFor($account);
        }

        if (! $this->CurrentConfigurationList instanceof RunalyzeConfigurationList || $this->currentConfigurationAccount !== $currentAccount) {
            $this->CurrentConfigurationList = $currentAccount instanceof Account
                ? $this->getListFor($currentAccount)
                : new RunalyzeConfigurationList(translator: $this->translator);
            $this->currentConfigurationAccount = $currentAccount;
        }

        return $this->CurrentConfigurationList;
    }

    protected function getListFor(Account $account): RunalyzeConfigurationList
    {
        $listData = [];

        foreach ($this->Repository->findForAccount($account) as $conf) {
            $listData[$conf->getCategory() . '.' . $conf->getKey()] = $conf->getValue();
        }

        $list = new RunalyzeConfigurationList(translator: $this->translator);
        $list->mergeWith(StoredSettings::withValidNumbers($listData));

        return $list;
    }

    public function reset(): void
    {
        $this->reloadCurrentList();
    }

    public function reloadCurrentList(): void
    {
        $this->CurrentConfigurationList = null;
        $this->currentConfigurationAccount = null;
    }
}
