<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 * @author     Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @copyright  Copyright © 2026 Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @license    http://opensource.org/licenses/MIT The MIT License (MIT)
 */

/***********************************************************************************
 *  The MIT License (MIT)
 *
 *  Copyright © 2026 Joschi Kuphal <joschi@kuphal.net>
 *
 *  Permission is hereby granted, free of charge, to any person obtaining a copy of
 *  this software and associated documentation files (the "Software"), to deal in
 *  the Software without restriction, including without limitation the rights to
 *  use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of
 *  the Software, and to permit persons to whom the Software is furnished to do so,
 *  subject to the following conditions:
 *
 *  The above copyright notice and this permission notice shall be included in all
 *  copies or substantial portions of the Software.
 *
 *  THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 *  IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS
 *  FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR
 *  COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER
 *  IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN
 *  CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
 ***********************************************************************************/

namespace Jkphl\Antibot\Tests\Ports;

use Jkphl\Antibot\Infrastructure\Exceptions\HoneypotValidationException;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Validators\HoneypotValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Honeypot Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class HoneypotValidatorTest extends AbstractTestBase
{
    /**
     * Honeypot configuration under test
     *
     * @var array
     */
    const HONEYPOTS = ['email' => 'email', 'personal' => ['name' => 'text']];

    /**
     * Test the armor input elements
     */
    public function testArmor(): void
    {
        $antibot = $this->createArmedAntibot();
        $armor   = $antibot->armorInputs($this->createGetRequest());
        $prefix  = $antibot->getParameterPrefix();

        $this->assertCount(2, $armor);
        $this->assertSame($prefix . '[email]', $armor[0]->getAttributes()['name']);
        $this->assertSame('email', $armor[0]->getAttributes()['type']);
        $this->assertSame('', $armor[0]->getAttributes()['value']);
        $this->assertSame($prefix . '[personal][name]', $armor[1]->getAttributes()['name']);
        $this->assertSame('text', $armor[1]->getAttributes()['type']);
    }

    /**
     * Test that the renderer wraps the input element
     */
    public function testRenderer(): void
    {
        $renderer = function (InputElement $input, string $html) {
            return '<label style="display:none" for="'
                . $input->getAttributes()['name'] . '">' . $html . '</label>';
        };
        $antibot  = $this->createAntibot();
        $antibot->addValidator(new HoneypotValidator(self::HONEYPOTS, $renderer));

        $html = $antibot->armor($this->createGetRequest());
        $this->assertStringStartsWith('<label style="display:none"', $html);
        $this->assertStringContainsString('><input', $html);
    }

    /**
     * Test that untouched honeypots pass
     */
    public function testUntouchedHoneypots(): void
    {
        $antibot = $this->createArmedAntibot();
        $post    = $this->armorParams($antibot);

        $this->assertTrue($antibot->validate($this->createGetRequest($post))->isValid());
    }

    /**
     * Test that an absent honeypot passes
     */
    public function testAbsentHoneypot(): void
    {
        $antibot = $this->createArmedAntibot();
        $post    = $this->armorParams($antibot);
        unset($post[$antibot->getParameterPrefix()]['email']);

        $this->assertTrue($antibot->validate($this->createGetRequest($post))->isValid());
    }

    /**
     * Test that a filled honeypot is caught
     *
     * @param mixed $value Submitted honeypot value
     *
     * @dataProvider filledHoneypotProvider
     */
    public function testFilledHoneypot($value): void
    {
        $antibot = $this->createArmedAntibot();
        $post    = $this->armorParams($antibot);

        $post[$antibot->getParameterPrefix()]['personal']['name'] = $value;
        $result = $antibot->validate($this->createGetRequest($post));

        $this->assertSingleError(HoneypotValidationException::TRIGGERED_HONEYPOT, $result);
    }

    /**
     * Values a honeypot must react to
     *
     * @return array[] Honeypot values
     */
    public function filledHoneypotProvider(): array
    {
        return [
            'a name'           => ['John Doe'],
            'a single space'   => [' '],
            'a tab'            => ["\t"],
            'a zero'           => ['0'],
            'an array'         => [['John Doe']],
        ];
    }

    /**
     * Create an Antibot instance with a honeypot validator
     *
     * @return Antibot Antibot instance
     */
    protected function createArmedAntibot(): Antibot
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HoneypotValidator(self::HONEYPOTS));

        return $antibot;
    }
}
