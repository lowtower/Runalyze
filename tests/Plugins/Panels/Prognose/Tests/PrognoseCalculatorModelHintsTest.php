<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\Bock;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\VO2max;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorModelHints;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('plugin')]
final class PrognoseCalculatorModelHintsTest extends TestCase
{
    private PrognoseCalculatorModelHints $hints;

    protected function setUp(): void
    {
        $this->hints = new PrognoseCalculatorModelHints(new FakeTranslator());
    }

    public function testRobertBockHintShowsFittedConstantsForValidReferenceResults(): void
    {
        $prognosis = new Bock(5.0, 1200.0, 10.0, 2600.0);
        $this->assertTrue($prognosis->areValuesValid());

        $this->assertSame([[
            'type' => 'info',
            'text' => 'The results give the constants K = 199.294875 and e = 1.115477.',
        ]], $this->hints->forModel('robert-bock', $prognosis));
    }

    public function testRobertBockHintExplainsInvalidReferenceResults(): void
    {
        $prognosis = new Bock();
        $this->assertFalse($prognosis->areValuesValid());

        $hints = $this->hints->forModel('robert-bock', $prognosis);

        $this->assertSame(['info', 'warning'], array_column($hints, 'type'));
        $this->assertSame('K must be between 132 and 1800, e between 1.000000 and 2.000000.', $hints[1]['text']);
    }

    public function testInvalidVO2maxShowsAllowedRange(): void
    {
        $prognosis = new VO2max(0.0);
        $this->assertFalse($prognosis->areValuesValid());

        $this->assertSame([[
            'type' => 'warning',
            'text' => 'Effective VO2max must be between 15 and 90.',
        ]], $this->hints->forModel('vo2max', $prognosis));
    }

    public function testValidVO2maxDoesNotShowWarning(): void
    {
        $prognosis = new VO2max(50.0);
        $this->assertTrue($prognosis->areValuesValid());

        $this->assertSame([], $this->hints->forModel('vo2max', $prognosis));
    }

    public function testUnrelatedModelHasNoHints(): void
    {
        $this->assertSame([], $this->hints->forModel('david-cameron', new Bock()));
    }
}
