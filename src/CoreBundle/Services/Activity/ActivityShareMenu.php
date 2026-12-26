<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\AbstractSharer;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Types;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ActivityShareMenu
{
    public function __construct(
        private SharedActivityUrlGenerator $activityUrls,
        private Packages $assets,
        private UrlHelper $urlHelper,
        private TranslatorInterface $translator
    ) {}

    /**
     * @return array{publicUrl: string|null, exporters: list<AbstractSharer>}
     */
    public function templateData(ActivityPresentationContext $context, Request $request): array
    {
        $activity = $context->activity();
        $publicUrl = $activity->isPublic() ? $this->activityUrls->generate($activity->id() ?? 0) : null;
        $socialUrl = $request->getHost() === 'localhost' ? null : $publicUrl;
        $imageUrl = $this->urlHelper->getAbsoluteUrl($this->assets->getUrl('assets/images/runalyze.png'));
        $exporters = array_map(
            fn (int $typeId): AbstractSharer => Types::get($typeId, $context, $this->translator, $socialUrl, $imageUrl),
            array_values(Types::getEnum())
        );

        return [
            'publicUrl' => $publicUrl,
            'exporters' => array_values(array_filter($exporters, static fn (AbstractSharer $exporter): bool => $exporter->isPossible())),
        ];
    }
}
