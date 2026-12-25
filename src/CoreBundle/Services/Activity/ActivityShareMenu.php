<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Types;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;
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
     * @return list<string>
     */
    public function links(ActivityPresentationContext $context, Request $request): array
    {
        $links = ['<li class="with-submenu"><span class="link"><i class="fa fa-fw fa-share-alt"></i> ' . $this->translator->trans('Share') . '</span><ul class="submenu">'];
        $activity = $context->activity();
        $publicUrl = $activity->isPublic() ? $this->activityUrls->generate($activity->id() ?? 0) : null;

        if ($publicUrl !== null) {
            $links[] = '<li><a href="' . htmlspecialchars($publicUrl) . '" target="_blank">' . ActionIcon::LINK . ' ' . $this->translator->trans('Public link') . '</a></li>';
        }

        $socialUrl = $request->getHost() === 'localhost' ? null : $publicUrl;
        $imageUrl = $this->urlHelper->getAbsoluteUrl($this->assets->getUrl('assets/images/runalyze.png'));
        foreach (Types::getEnum() as $typeId) {
            $exporter = Types::get($typeId, $context, $this->translator, $socialUrl, $imageUrl);
            if (! $exporter->isPossible()) {
                continue;
            }

            $isExternal = $exporter->isExternalLink();
            $links[] = '<li><a' . ($isExternal ? '' : ' class="window"') . ' href="' . htmlspecialchars($exporter->url()) . '"'
                . ($isExternal ? ' target="_blank"' : '') . '><i class="fa fa-fw ' . $exporter->iconClass() . '"></i> ' . $exporter->name() . '</a></li>';
        }

        $links[] = '</ul></li>';

        return $links;
    }
}
