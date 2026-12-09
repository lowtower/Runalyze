<?php

/**
 * This file contains class::TrainingSelectWeather
 * @package Runalyze\DataObjects\Training\Formular
 */

use Runalyze\Data\Weather\Condition;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Class for input fields: weather
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\Formular
 */
class TrainingSelectWeather extends FormularSelectBox
{
    private readonly TranslatorInterface $translator;

    /**
     * Construct new input field for: weather
     * @param string $value optional, default: loading from $_POST
     */
    public function __construct(
        string $name,
        string $label,
        $value = '',
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($name, $label, $value);

        $Condition = new Condition(0, $this->translator);

        foreach (Condition::completeList() as $id) {
            $Condition->set($id);

            $this->addOption($id, $Condition->string());
        }
    }
}
