<?php

/**
 * This file contains class::IFrame
 * @package Runalyze\Export\Share
 */

namespace Runalyze\Export\Share;

use Formular;
use FormularFieldset;
use FormularInputNumber;
use FormularSubmit;
use FormularTextarea;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exporter for: IFrame
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Export\Share
 */
class IFrame extends AbstractSnippetSharer
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $context,
        ?string $publicActivityUrl = null,
        ?string $shareImageUrl = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($context, $publicActivityUrl, $shareImageUrl, $translator);
    }

    public const int DEFAULT_WIDTH = 500;

    public const int DEFAULT_HEIGHT = 500;

    public function enum(): int
    {
        return Types::IFRAME;
    }

    public function isPossible(): bool
    {
        return $this->Context->activity()
            ->isPublic();
    }

    public function name(): string
    {
        return $this->translator->trans('Widget');
    }

    /**
     * Current width
     */
    protected function width(): int
    {
        return isset($_POST['width']) && is_numeric($_POST['width']) ? (int) $_POST['width'] : self::DEFAULT_WIDTH;
    }

    /**
     * Current height
     */
    protected function height(): int
    {
        return isset($_POST['height']) && is_numeric($_POST['height']) ? (int) $_POST['height'] : self::DEFAULT_HEIGHT;
    }

    public function display(string $activityUrl, bool $isLocalhost): void
    {
        $Code = str_replace(["\r", "\n", "\t"], ['', '', ''], $this->codeSnippet($activityUrl, $this->width(), $this->height()));

        $CodeField = new FormularTextarea('code', $this->translator->trans('Code'), $Code);
        $CodeField->addCSSclass('fullwidth');
        $CodeField->addAttribute('rows', '3');

        $FieldsetCode = new FormularFieldset($this->translator->trans('HTML-Code'));

        if ($isLocalhost) {
            $FieldsetCode->addError($this->translator->trans('Runalyze runs on a local server. Only people in your local network will be able to see the training.'));
        }

        $FieldsetCode->addField($CodeField);
        $FieldsetCode->addInfo($this->translator->trans('Add this code to your blog/website.'));

        $WidthField = new FormularInputNumber('width', $this->translator->trans('Width'), (string) $this->width());
        $WidthField->setLayout(FormularFieldset::$LAYOUT_FIELD_W50);
        $WidthField->setMin(200);
        $WidthField->setMax(600);

        $HeightField = new FormularInputNumber('height', $this->translator->trans('Height'), (string) $this->height());
        $HeightField->setLayout(FormularFieldset::$LAYOUT_FIELD_W50);
        $HeightField->setMin(200);
        $HeightField->setMax(600);

        $SubmitField = new FormularSubmit($this->translator->trans('Change size'), '');

        $FieldsetCode->addField($WidthField);
        $FieldsetCode->addField($HeightField);
        $FieldsetCode->addField($SubmitField);

        $FieldsetPreview = new FormularFieldset($this->translator->trans('Preview'));
        $FieldsetPreview->addBlock($Code);

        $Formular = new Formular($this->url());
        $Formular->addCSSclass('ajax');
        $Formular->addCSSclass('no-automatic-reload');
        $Formular->addFieldset($FieldsetCode);
        $Formular->addFieldset($FieldsetPreview);
        $Formular->setLayoutForFields(FormularFieldset::$LAYOUT_FIELD_W100);
        $Formular->display();
    }

    /**
     * Get HTML code for snippet
     */
    public function codeSnippet(string $activityUrl, int $width, int $height): string
    {
        return '<iframe style="padding:0;margin:0 auto;display:block;max-width:100%;" src="' . htmlspecialchars($activityUrl) . '?mode=iframe&amp;utm_medium=referral&amp;utm_source=iframe" width="' . $width . '" height="' . $height . '"></iframe>';
    }
}
