<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity creation mode
 * @author Hannes Christiansen
 */
class ActivityCreationMode extends Select
{
    /**
     * Upload form
     */
    public const string UPLOAD = 'upload';

    /**
     * Standard form
     */
    public const string FORM = 'form';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::UPLOAD, [
            'options' => [
                self::UPLOAD => $translator->trans('Upload form'),
                self::FORM => $translator->trans('Standard form'),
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
