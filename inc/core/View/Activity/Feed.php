<?php

namespace Runalyze\View\Activity;

use PicoFeed\Syndication\Rss20FeedBuilder;
use PicoFeed\Syndication\Rss20ItemBuilder;
use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Twig\ValueExtension;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

class Feed
{
    protected array $Activities;

    protected Rss20FeedBuilder $FeedBuilder;

    protected UnitSystem $UnitSystem;

    public function __construct(
        protected TranslatorInterface $Translator,
        protected ActivityContextFactory $ActivityContextFactory,
        protected SharedActivityUrlGenerator $sharedActivityUrls,
        protected ConfigurationManager $ConfigurationManager
    ) {
        $this->FeedBuilder = new Rss20FeedBuilder();
        $this->FeedBuilder->withDate(new \DateTime());

        $this->UnitSystem = $this->ConfigurationManager->getList()
            ->getUnitSystem();
    }

    public function setTranslator(\Symfony\Contracts\Translation\TranslatorInterface $translator): void
    {
        $this->Translator = $translator;
    }

    public function buildFeed(): string
    {
        $this->createItems();
        return $this->FeedBuilder->build();
    }

    public function setActivities(array $activities): self
    {
        $this->Activities = $activities;
        return $this;
    }

    public function setFeedAuthor(string $author): self
    {
        $this->FeedBuilder->withAuthor($author);
        return $this;
    }

    public function setFeedTitle(string $title): self
    {
        $this->FeedBuilder->withTitle($title);
        return $this;
    }

    public function setFeedUrl(string $feed): self
    {
        $this->FeedBuilder->withFeedUrl($feed);
        return $this;
    }

    public function setSiteUrl(string $site): self
    {
        $this->FeedBuilder->withSiteUrl($site);
        return $this;
    }

    public function setFeedDate(\DateTime $date): self
    {
        $this->FeedBuilder->withDate($date);
        return $this;
    }

    private function createItemContent(Training $activity, ValueExtension $valueDecorator, ?string $activityUrl): string
    {
        $content = '<b>' . $this->Translator->trans('Sport') . '</b>: ' . $activity->getSport()->getName();

        if ($activity->getType() instanceof Type) {
            $content .= '<br><b>' . $this->Translator->trans('Activity type') . '</b>: ' . $activity->getType()->getName();
        }

        $content .= '<br><b>' . $this->Translator->trans('Date') . '</b>: ' . new LocalTime($activity->getTime(), $this->Translator)->format('d.m.Y');
        $content .= '<br><b>' . $this->Translator->trans('Duration') . '</b>: ' . new \DateTime()->setTimezone(new \DateTimeZone('UTC'))->setTimestamp((int) $activity->getS())->format('H:i:s');

        if ($activity->getDistance()) {
            $content .= '<br><b>' . $this->Translator->trans('Distance') . '</b>: ' . $valueDecorator->distance($activity->getDistance());
            $content .= '<br><b>' . $this->Translator->trans('Pace') . '</b>: ' . $valueDecorator->pace($activity->getS() / $activity->getDistance(), $activity->getSport()->getSpeedUnit());
        }

        if ($activity->getNotes()) {
            $content .= '<br><b>' . $this->Translator->trans('Notes') . '</b>:<br>' . $activity->getNotes();
        }

        if ($activityUrl !== null) {
            $content .= '<br><a href="' . $activityUrl . '">' . $this->Translator->trans('View full activity') . '</a>';
        }

        return $content;
    }

    private function createItem(Training $activity): void
    {
        $item = new Rss20ItemBuilder($this->FeedBuilder);
        $valueDecorator = new ValueExtension($this->ConfigurationManager);
        $activityUrl = $activity->isPublic()
            ? $this->sharedActivityUrls->generate($activity->getId()) . '?utm_medium=feed&utm_campaign=feed'
            : null;

        $item->withTitle($this->getFeedTitle($activity, $valueDecorator));
        $item->withPublishedDate(new LocalTime($activity->getTime(), $this->Translator));
        $item->withContent($this->createItemContent($activity, $valueDecorator, $activityUrl));
        $item->withAuthor($activity->getAccount()->getUsername());

        if ($activityUrl !== null) {
            $item->withUrl($activityUrl);
        }

        $this->FeedBuilder->withItem($item);
    }

    private function getFeedTitle(Training $activity, ValueExtension $valueDecorator): string
    {
        $title = $activity->getSport()
            ->getName();

        if ($activity->getType() instanceof Type) {
            $title .= ' (' . $activity->getType()->getName() . ')';
        }

        $title .= ': ' . new \DateTime()->setTimezone(new \DateTimeZone('UTC'))->setTimestamp((int) $activity->getS())->format('H:i:s') . 'h';

        if ($activity->getDistance() > 0) {
            $title .= ' - ' . str_replace('&nbsp;', ' ', $valueDecorator->distance($activity->getDistance()));
        }

        if ($activity->getTitle() != '') {
            $title .= ' - ' . $activity->getTitle();
        }

        return $title;
    }

    private function createItems(): void
    {
        foreach ($this->Activities as $activity) {
            $this->createItem($activity);
        }
    }
}
