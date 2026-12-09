<?php

declare(strict_types=1);

/**
 * This file contains class::ActivityCreationMode
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity creation mode
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ActivityCreationMode extends \Runalyze\Parameter\Select
{
    /**
     * Upload form
     */
    public const string UPLOAD = 'upload';

    /**
     * Standard form
     */
    public const string FORM = 'form';

    private readonly TranslatorInterface $translator;

    /**
     * Construct
     */
    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::UPLOAD, [
            'options' => [
                self::UPLOAD => $this->translator->trans('Upload form'),
                self::FORM => $this->translator->trans('Standard form'),
            ],
        ]);
    }

    /**
     * Uses upload form
     */
    public function usesUpload(): bool
    {
        return $this->value() == self::UPLOAD;
    }

    /**
     * Uses standard form
     */
    public function usesForm(): bool
    {
        return $this->value() == self::FORM;
    }
}
