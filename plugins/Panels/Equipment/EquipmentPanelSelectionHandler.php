<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Equipment;

use App\Entity\Account;
use App\Entity\Plugin;
use App\Repository\EquipmentTypeRepository;
use App\Services\PluginConfigurationStorageInterface;
use InvalidArgumentException;

final readonly class EquipmentPanelSelectionHandler
{
    public function __construct(
        private EquipmentTypeRepository $equipmentTypeRepository,
        private PluginConfigurationStorageInterface $configurationStorage
    ) {}

    /**
     * @param array<string, mixed> $queryParameters
     *
     * @throws InvalidArgumentException if the installation does not belong to the account,
     *                                  has a different stable key, is not a panel, or is inactive
     */
    public function handle(Account $account, Plugin $installation, array $queryParameters, bool $allowInactive = false): void
    {
        EquipmentPanelPresenter::validateInstallation($account, $installation, $allowInactive);

        $pluginId = $installation->getId();
        assert($pluginId !== null);

        $requestedType = $queryParameters['type'] ?? null;

        if (! is_string($requestedType) || ! ctype_digit($requestedType)) {
            return;
        }

        $requestedTypeId = (int) $requestedType;

        foreach ($this->equipmentTypeRepository->findAllForPanel($account) as $equipmentType) {
            if ($equipmentType->getId() !== $requestedTypeId) {
                continue;
            }

            $configuration = $this->configurationStorage->loadForPlugins([$pluginId])[$pluginId] ?? [];

            if (array_key_exists('type', $configuration)) {
                $this->configurationStorage->update($pluginId, 'type', (string) $requestedTypeId);
            } else {
                $this->configurationStorage->insert($pluginId, 'type', (string) $requestedTypeId);
            }

            return;
        }
    }
}
