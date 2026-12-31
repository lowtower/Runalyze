<?php

declare(strict_types=1);

namespace App\Component\Activity;

use Symfony\Component\HttpFoundation\Request;

final readonly class LapWindowOptions
{
    public function __construct(
        public ?string $distance = null,
        public string $time = '',
        public string $demandedTime = '',
        public string $demandedPace = '',
        public string $manualDistances = '',
        public string $manualTimes = '',
        public bool $calculateForSplits = false,
        public string $sort = 'default',
        public bool $ascending = true,
        public bool $showInactive = true
    ) {}

    public static function fromRequest(Request $request): self
    {
        $read = static fn (string $key): string => (string) ($request->query->get($key) ?? $request->request->get($key) ?? '');
        $distance = $request->query->get('distance') ?? $request->request->get('distance');

        $sortInput = $request->query->has('lap-sort') ? $request->query : $request->request;
        $orderInput = $request->query->has('lap-ascending') ? $request->query : $request->request;
        $inactiveInput = $request->query->has('show-inactive-splits') ? $request->query : $request->request;

        return new self(
            distance: $distance === null ? null : str_replace(',', '.', (string) $distance),
            time: $read('time'),
            demandedTime: $read('demanded-time'),
            demandedPace: $read('demanded-pace'),
            manualDistances: $read('manual-distances'),
            manualTimes: $read('manual-times'),
            calculateForSplits: (bool) $read('calculate-for-splits'),
            sort: $sortInput->getString('lap-sort', 'default'),
            ascending: $orderInput->getBoolean('lap-ascending', true),
            showInactive: $inactiveInput->getBoolean('show-inactive-splits', true)
        );
    }
}
