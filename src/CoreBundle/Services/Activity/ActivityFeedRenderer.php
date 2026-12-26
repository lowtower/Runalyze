<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Twig\ValueExtension;
use Twig\Environment;

final readonly class ActivityFeedRenderer
{
    public function __construct(
        private Environment $twig,
        private SharedActivityUrlGenerator $sharedActivityUrls,
        private ValueExtension $values
    ) {}

    /**
     * @param iterable<Training> $activities
     */
    public function render(string $username, string $feedUrl, string $siteUrl, iterable $activities, UnitSystem $units): string
    {
        $items = [];

        foreach ($activities as $activity) {
            $items[] = $this->item($activity, $units);
        }

        return $this->twig->render('shared/athlete/feed.xml.twig', [
            'title' => 'RUNALYZE athlete ' . $username,
            'author' => $username,
            'feed_url' => $feedUrl,
            'site_url' => $siteUrl,
            'published_at' => gmdate(DATE_RSS),
            'items' => $items,
        ]);
    }

    /**
     * @return array{title: string, url: ?string, published_at: string, author: string, content: string}
     */
    private function item(Training $activity, UnitSystem $units): array
    {
        $sport = $activity->getSport();
        $type = $activity->getType()?->getName();
        $duration = gmdate('H:i:s', (int) $activity->getS());
        $distance = $activity->getDistance() ?? 0.0;
        $distanceLabel = $distance > 0.0 ? (string) $this->values->distance($distance, $units->getDistanceUnit()) : null;
        $paceLabel = $distance > 0.0 ? (string) $this->values->pace((float) $activity->getS() / $distance, $units->getPaceUnit($sport)) : null;
        $url = $activity->isPublic() && $activity->getId() !== null
            ? $this->sharedActivityUrls->generate($activity->getId()) . '?utm_medium=feed&utm_campaign=feed'
            : null;

        $publishedAt = $activity->isPublic() ? $activity->getDateTime() : new LocalTime($activity->getTime())->setTime(0, 0);

        $title = $sport->getName();
        if ($type !== null) {
            $title .= ' (' . $type . ')';
        }
        $title .= ': ' . $duration . 'h';
        if ($distanceLabel !== null) {
            $title .= ' - ' . str_replace("\u{A0}", ' ', $distanceLabel);
        }
        if ($activity->getTitle() !== null && $activity->getTitle() !== '') {
            $title .= ' - ' . $activity->getTitle();
        }

        return [
            'title' => $title,
            'url' => $url,
            'published_at' => gmdate(DATE_RSS, $publishedAt->getTimestamp()),
            'author' => $activity->getAccount()->getUsername(),
            'content' => $this->twig->render('shared/athlete/feed_item.html.twig', [
                'sport' => $sport->getName(),
                'type' => $type,
                'date' => gmdate('d.m.Y', $activity->getTime()),
                'duration' => $duration,
                'distance' => $distanceLabel,
                'pace' => $paceLabel,
                'notes' => $activity->isPublic() ? $activity->getNotes() : null,
                'url' => $url,
            ]),
        ];
    }
}
