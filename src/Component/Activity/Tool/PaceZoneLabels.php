<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

use App\Component\Activity\PaceFormatter;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PaceZoneLabels
{
    public function __construct(
        private PaceZones $paceZones,
        private PaceFormatter $paceFormatter,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param int $index index in the zones, or their number for everything slower than all zones
     */
    public function label(int $index): string
    {
        $zone = $this->paceZones->zones[$index] ?? null;
        $fasterZone = $this->paceZones->zones[$index - 1] ?? null;

        $range = match (true) {
            $zone !== null && $fasterZone !== null => $this->paceFormatter->value($zone['pace']) . ' - ' . $this->paceFormatter->format($fasterZone['pace']),
            $zone !== null => $this->translator->trans('faster than') . ' ' . $this->paceFormatter->format($zone['pace']),
            default => $this->translator->trans('slower than') . ' ' . $this->paceFormatter->format($fasterZone['pace'] ?? 0),
        };

        return ltrim(($zone['name'] ?? '') . ' ' . $range);
    }
}
