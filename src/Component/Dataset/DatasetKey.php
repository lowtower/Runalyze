<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The values are stored in the column `keyid` of the table `dataset`.
 */
enum DatasetKey: int
{
    case Sport = 1;

    case Type = 2;

    case Daytime = 3;

    case SharedLink = 4;

    case Distance = 5;

    case Duration = 6;

    case Pace = 7;

    case ElapsedTime = 8;

    case Elevation = 9;

    case Energy = 10;

    case HeartrateAverage = 11;

    case HeartrateMaximum = 12;

    case VO2maxIcon = 13;

    case VO2maxValue = 14;

    case FitVO2maxEstimate = 15;

    case FitRecoveryTime = 16;

    case FitHrvAnalysis = 17;

    case Trimp = 19;

    case Cadence = 20;

    case Power = 21;

    case Swolf = 22;

    case StrideLength = 23;

    case Groundcontact = 24;

    case VerticalOscillation = 25;

    case Temperature = 26;

    case Weather = 27;

    case Route = 28;

    case Splits = 29;

    case Title = 30;

    case TrainingPartner = 31;

    case TotalStrokes = 32;

    case VerticalRatio = 33;

    case GroundcontactBalance = 34;

    case Tags = 35;

    case CompleteEquipment = 36;

    case MainEquipment = 37;

    case Wind = 38;

    case Humidity = 39;

    case AirPressure = 40;

    case WindChill = 41;

    case Setting = 42;

    case FitTrainingEffect = 43;

    case RPE = 44;

    case Gradient = 45;

    case FitPerformanceCondition = 46;

    case RaceResult = 47;

    case HeatIndex = 48;

    case FitPerformanceConditionStart = 49;

    case FitPerformanceConditionEnd = 50;

    case ClimbScore = 51;

    case PercentageHilly = 52;

    case Tools = 53;

    case FlightTime = 54;

    case FlightRatio = 55;

    case AverageImpactGs = 56;

    case AverageBrakingGs = 57;

    case AverageFootstrikeType = 58;

    case AveragePronationExcursion = 59;

    case FitAnaerobicTrainingEffect = 60;

    case AverageRespirationRate = 61;

    case HeartrateAverageActive = 62;

    case TotalCycles = 63;

    case FitLoadPeak = 64;

    case OpenTab = 65;

    case FitTrainingEffectBenefit = 66;

    case WithGoal = 67;

    case HeartrateIntensity = 68;

    case PaceIntensity = 69;

    public function isWeatherColumn(): bool
    {
        return match ($this) {
            self::Weather, self::Temperature, self::Wind, self::Humidity, self::AirPressure, self::WindChill, self::HeatIndex => true,
            default => false,
        };
    }

    public function column(TranslatorInterface $translator): AbstractDatasetColumn
    {
        $class = match ($this) {
            self::Sport => Column\Sport::class,
            self::Type => Column\Type::class,
            self::Daytime => Column\Daytime::class,
            self::SharedLink => Column\SharedLink::class,
            self::Distance => Column\Distance::class,
            self::Duration => Column\Duration::class,
            self::Pace => Column\Pace::class,
            self::ElapsedTime => Column\ElapsedTime::class,
            self::Elevation => Column\Elevation::class,
            self::Energy => Column\Energy::class,
            self::HeartrateAverage => Column\HeartrateAverage::class,
            self::HeartrateMaximum => Column\HeartrateMaximum::class,
            self::VO2maxIcon => Column\VO2maxIcon::class,
            self::VO2maxValue => Column\VO2maxValue::class,
            self::FitVO2maxEstimate => Column\FitVO2maxEstimate::class,
            self::FitRecoveryTime => Column\FitRecoveryTime::class,
            self::FitHrvAnalysis => Column\FitHrvAnalysis::class,
            self::Trimp => Column\Trimp::class,
            self::Cadence => Column\Cadence::class,
            self::Power => Column\Power::class,
            self::Swolf => Column\Swolf::class,
            self::StrideLength => Column\StrideLength::class,
            self::Groundcontact => Column\Groundcontact::class,
            self::VerticalOscillation => Column\VerticalOscillation::class,
            self::Temperature => Column\Temperature::class,
            self::Weather => Column\Weather::class,
            self::Route => Column\Route::class,
            self::Splits => Column\Splits::class,
            self::Title => Column\Title::class,
            self::TrainingPartner => Column\TrainingPartner::class,
            self::TotalStrokes => Column\TotalStrokes::class,
            self::VerticalRatio => Column\VerticalRatio::class,
            self::GroundcontactBalance => Column\GroundcontactBalance::class,
            self::Tags => Column\Tags::class,
            self::CompleteEquipment => Column\CompleteEquipment::class,
            self::MainEquipment => Column\MainEquipment::class,
            self::Wind => Column\Wind::class,
            self::Humidity => Column\Humidity::class,
            self::AirPressure => Column\AirPressure::class,
            self::WindChill => Column\WindChill::class,
            self::Setting => Column\Setting::class,
            self::FitTrainingEffect => Column\FitTrainingEffect::class,
            self::RPE => Column\RPE::class,
            self::Gradient => Column\Gradient::class,
            self::FitPerformanceCondition => Column\FitPerformanceCondition::class,
            self::RaceResult => Column\RaceResult::class,
            self::HeatIndex => Column\HeatIndex::class,
            self::FitPerformanceConditionStart => Column\FitPerformanceConditionStart::class,
            self::FitPerformanceConditionEnd => Column\FitPerformanceConditionEnd::class,
            self::ClimbScore => Column\ClimbScore::class,
            self::PercentageHilly => Column\PercentageHilly::class,
            self::Tools => Column\Tools::class,
            self::FlightTime => Column\FlightTime::class,
            self::FlightRatio => Column\FlightRatio::class,
            self::AverageImpactGs => Column\AverageImpactGs::class,
            self::AverageBrakingGs => Column\AverageBrakingGs::class,
            self::AverageFootstrikeType => Column\AverageFootstrikeType::class,
            self::AveragePronationExcursion => Column\AveragePronationExcursion::class,
            self::FitAnaerobicTrainingEffect => Column\FitAnaerobicTrainingEffect::class,
            self::AverageRespirationRate => Column\AverageRespirationRate::class,
            self::HeartrateAverageActive => Column\HeartrateAverageActive::class,
            self::TotalCycles => Column\TotalCycles::class,
            self::FitLoadPeak => Column\FitLoadPeak::class,
            self::OpenTab => Column\OpenTab::class,
            self::FitTrainingEffectBenefit => Column\FitTrainingEffectBenefit::class,
            self::WithGoal => Column\WithGoal::class,
            self::HeartrateIntensity => Column\HeartrateIntensity::class,
            self::PaceIntensity => Column\PaceIntensity::class,
        };

        return new $class($translator);
    }
}
