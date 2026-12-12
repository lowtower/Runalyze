<?php

namespace Runalyze\Dataset;

use PDO;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy PDO consumers.
 */
class Configuration extends DatasetConfiguration
{
    public function __construct(
        PDO $pdo,
        int $accountID,
        bool $fallbackToDefault = true,
        bool $isShared = false,
        ?TranslatorInterface $translator = null
    ) {
        $translator ??= TranslatorRegistry::translator();
        $statement = $pdo->prepare('SELECT `keyid`, `active`, `style`, `privacy` FROM `' . PREFIX . 'dataset` WHERE `accountid` = ? ORDER BY `position` ASC');
        $statement->execute([$accountID]);

        parent::__construct(self::dataFromRows($statement->fetchAll(PDO::FETCH_ASSOC), $translator, $fallbackToDefault), $isShared);
    }
}
