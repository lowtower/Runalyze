<?php

namespace Runalyze\Calculation\JD;

use PDO;
use Runalyze\Configuration\Category;
use Runalyze\Sports\Running\VO2max\EffectiveVO2maxCorrector;

final class ShapeFake extends Shape
{
    public function calculate(): void
    {
        $this->Value = 50;
    }
}

final class CategoryFake extends Category\VO2max
{
    public function __construct(int $vo2maxDays = 30, bool $elevationCorrector = false)
    {
        parent::__construct();

        $this->object('VO2MAX_DAYS')
            ->set($vo2maxDays);
        $this->object('VO2MAX_USE_CORRECTION_FOR_ELEVATION')
            ->set($elevationCorrector);
    }
}

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class ShapeTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var \PDO
     */
    protected $PDO;

    protected function setUp(): void
    {
        $this->PDO = new PDO('sqlite::memory:');
        $this->PDO->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->PDO->exec('CREATE TABLE IF NOT EXISTS `' . PREFIX . 'training` (
            `accountid` int(10),
            `sportid` int(10),
            `time` int(10),
            `s` int(10),
            `use_vo2max` tinyint(1),
            `vo2max` decimal(5,2),
            `vo2max_with_elevation` decimal(5,2)
            );
        ');

        EffectiveVO2maxCorrector::setGlobalFactor(1.0);
    }

    protected function tearDown(): void
    {
        $this->PDO->exec('DROP TABLE `' . PREFIX . 'training`');
    }

    public function testWithoutData(): void
    {
        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake());
        $Shape->calculate();

        $this->assertEquals(0, $Shape->value());
    }

    public function testSimpleCalculation(): void
    {
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 50, 60)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 2, 1, 60, 70)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 80, 80)');

        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake());
        $Shape->calculate();

        $this->assertEqualsWithDelta(62.5, $Shape->value(), PHP_FLOAT_EPSILON);
    }

    public function testSimpleCalculationWithElevation(): void
    {
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 50, 60)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 2, 1, 60, 70)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 80, 80)');

        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake(5, true));
        $Shape->calculate();

        $this->assertEquals(70, $Shape->value());
    }

    public function testIDs(): void
    {
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 50, 0)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 2, ' . time() . ', 1, 1, 80, 0)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(2, 1, ' . time() . ', 1, 1, 80, 0)');

        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake());
        $Shape->calculate();

        $this->assertEquals(50, $Shape->value());
    }

    public function testVO2maxDays(): void
    {
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 50, 0)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . (time() - 10 * DAY_IN_S) . ', 1, 1, 80, 0)');

        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake(5));
        $Shape->calculate();

        $this->assertEquals(50, $Shape->value());
    }

    public function testUseFlag(): void
    {
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 1, 50, 0)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'training` VALUES(1, 1, ' . time() . ', 1, 0, 80, 0)');

        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake());
        $Shape->calculate();

        $this->assertEquals(50, $Shape->value());
    }

    public function testCallWithoutCalculation(): void
    {
        $this->expectException(\RuntimeException::class);
        $Shape = new Shape($this->PDO, 1, 1, new CategoryFake());
        $Shape->value();
    }

    public function testCorrector(): void
    {
        $Shape = new ShapeFake($this->PDO, 1, 1, new CategoryFake());
        $Shape->setCorrector(new EffectiveVO2maxCorrector(0.9));
        $Shape->calculate();

        $this->assertEquals(50, $Shape->uncorrectedValue());
        $this->assertEquals(45, $Shape->value());
    }
}
