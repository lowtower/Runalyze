<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Component\Unit\PaceUnit;
use App\Form\Type\PaceType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;

#[Group('default')]
final class PaceTypeTest extends TestCase
{
    #[DataProvider('validPaces')]
    public function testPaceIsStoredInSecondsPerKilometer(PaceUnit $unit, string $input, float $secondsPerKilometer, string $displayed): void
    {
        $form = $this->form($unit);
        $form->submit($input);

        $this->assertTrue($form->isSynchronized());
        $this->assertSame($secondsPerKilometer, $form->getData());
        $this->assertSame($displayed, $this->form($unit, $secondsPerKilometer)->getViewData());
    }

    /**
     * @return iterable<string, array{PaceUnit, string, float, string}>
     */
    public static function validPaces(): iterable
    {
        yield 'min/km' => [PaceUnit::SecondsPerKilometer, '4:30', 270.0, '4:30'];
        yield 'whole minutes' => [PaceUnit::SecondsPerKilometer, '6', 360.0, '6:00'];
        yield 'min/mi' => [PaceUnit::SecondsPerMile, '7:00', 260.976, '7:00'];
        yield 'min/100m' => [PaceUnit::SecondsPer100m, '1:45', 1050.0, '1:45'];
        yield 'km/h with a point' => [PaceUnit::KilometerPerHour, '28.5', 126.316, '28.5'];
        yield 'km/h with a comma' => [PaceUnit::KilometerPerHour, '28,55', 126.095, '28.55'];
        yield 'm/s' => [PaceUnit::MeterPerSecond, '4', 250.0, '4'];
    }

    #[DataProvider('invalidPaces')]
    public function testPaceInAnotherFormatIsRejected(PaceUnit $unit, string $input): void
    {
        $form = $this->form($unit);
        $form->submit($input);

        $this->assertFalse($form->isSynchronized());
    }

    /**
     * @return iterable<string, array{PaceUnit, string}>
     */
    public static function invalidPaces(): iterable
    {
        yield 'speed instead of a pace' => [PaceUnit::SecondsPerKilometer, '12.5'];
        yield 'pace instead of a speed' => [PaceUnit::KilometerPerHour, '4:30'];
        yield 'too many seconds' => [PaceUnit::SecondsPerKilometer, '4:60'];
        yield 'zero pace' => [PaceUnit::SecondsPerKilometer, '0:00'];
        yield 'zero minutes' => [PaceUnit::SecondsPerKilometer, '0'];
        yield 'zero speed' => [PaceUnit::KilometerPerHour, '0'];
        yield 'negative speed' => [PaceUnit::KilometerPerHour, '-5'];
        yield 'text' => [PaceUnit::KilometerPerHour, 'fast'];
    }

    public function testEmptyPaceStaysEmpty(): void
    {
        $form = $this->form(PaceUnit::SecondsPerKilometer);
        $form->submit('');

        $this->assertNull($form->getData());
        $this->assertSame('', $form->getViewData());
    }

    public function testUnitIsShown(): void
    {
        $this->assertSame('km/h', $this->form(PaceUnit::KilometerPerHour)->createView()->vars['input_unit']);
        $this->assertSame('min/km', $this->form(PaceUnit::SecondsPerKilometer)->createView()->vars['input_unit']);
    }

    /**
     * @return FormInterface<float|int|null>
     */
    private function form(PaceUnit $unit, ?float $secondsPerKilometer = null): FormInterface
    {
        return Forms::createFormFactory()->create(PaceType::class, $secondsPerKilometer, [
            'unit' => $unit,
        ]);
    }
}
