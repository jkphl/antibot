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

use Jkphl\Antibot\Infrastructure\Exceptions\ContentValidationException;
use Jkphl\Antibot\Ports\Validators\ParameterEqualityValidator;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Parameter Equality Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ParameterEqualityValidatorTest extends AbstractTestBase
{
    /**
     * Parameters compared throughout this test
     *
     * @var string[]
     */
    const PARAMETERS = ['name', 'subject', 'message'];

    /**
     * Test that distinct values pass
     */
    public function testDistinctValues(): void
    {
        $result = $this->validate([
            'name'    => 'John Doe',
            'subject' => 'Quote request',
            'message' => 'Please call me back tomorrow',
        ]);
        $this->assertTrue($result->isValid());
    }

    /**
     * Test that the same value in two fields is refused
     */
    public function testRepeatedValue(): void
    {
        $result = $this->validate([
            'name'    => 'cheap-pills',
            'subject' => 'Quote request',
            'message' => 'cheap-pills',
        ]);
        $this->assertSingleError(ContentValidationException::REPEATED_VALUE, $result);
    }

    /**
     * Test that the comparison ignores casing and whitespace
     */
    public function testNormalizedComparison(): void
    {
        $result = $this->validate([
            'name'    => 'John Doe',
            'subject' => "  john   doe ",
            'message' => 'Please call me back tomorrow',
        ]);
        $this->assertSingleError(ContentValidationException::REPEATED_VALUE, $result);
    }

    /**
     * Test that empty fields carry no signal
     */
    public function testEmptyValuesAreIgnored(): void
    {
        $result = $this->validate(['name' => '', 'subject' => '   ', 'message' => '']);
        $this->assertTrue($result->isValid());
    }

    /**
     * Test that a raised tolerance is honoured
     */
    public function testTolerance(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterEqualityValidator(self::PARAMETERS, 2));

        $request = $this->createPostRequest([
            'name'    => 'John Doe',
            'subject' => 'John Doe',
            'message' => 'Please call me back tomorrow',
        ]);
        $this->assertTrue($antibot->validate($request)->isValid());
    }

    /**
     * Validate a set of parameters
     *
     * @param array $params Parameters
     *
     * @return \Jkphl\Antibot\Domain\Contract\ValidationResultInterface Validation result
     */
    protected function validate(array $params)
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterEqualityValidator(self::PARAMETERS));

        return $antibot->validate($this->createPostRequest($params));
    }

    /**
     * Test that a tolerance below 1 is refused instead of read as 1
     */
    public function testToleranceBelowOne(): void
    {
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_LIMIT,
            function () {
                new ParameterEqualityValidator(self::PARAMETERS, 0);
            }
        );
    }
}
