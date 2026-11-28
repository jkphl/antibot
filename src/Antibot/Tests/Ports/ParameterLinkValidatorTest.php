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
use Jkphl\Antibot\Ports\Validators\ParameterLinkValidator;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Parameter Link Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ParameterLinkValidatorTest extends AbstractTestBase
{
    /**
     * Test that a message without links passes
     */
    public function testNoLinks(): void
    {
        $this->assertTrue($this->validateMessage('Please call me back tomorrow', 1)->isValid());
    }

    /**
     * Test that a message at the threshold passes
     */
    public function testLinkAtThreshold(): void
    {
        $this->assertTrue($this->validateMessage('See https://example.com for details', 1)->isValid());
    }

    /**
     * Test that a message beyond the threshold is refused
     */
    public function testTooManyLinks(): void
    {
        $result = $this->validateMessage('https://a.example and https://b.example', 1);
        $this->assertSingleError(ContentValidationException::TOO_MANY_LINKS, $result);
    }

    /**
     * Test that an e-mail address is not counted as a link
     */
    public function testEmailIsNoLink(): void
    {
        $this->assertTrue($this->validateMessage('Write to john@example.com', 0)->isValid());
    }

    /**
     * Test that an absent parameter is passed over
     */
    public function testAbsentParameter(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterLinkValidator(['message'], 0));

        $this->assertTrue($antibot->validate($this->createPostRequest(['name' => 'John']))->isValid());
    }

    /**
     * Validate a message against a link threshold
     *
     * @param string $message Message
     * @param int $maximum    Maximum number of links
     *
     * @return \Jkphl\Antibot\Domain\Contract\ValidationResultInterface Validation result
     */
    protected function validateMessage(string $message, int $maximum)
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterLinkValidator(['message'], $maximum));

        return $antibot->validate($this->createPostRequest(['message' => $message]));
    }

    /**
     * Test that a negative maximum is refused instead of read as 0
     */
    public function testNegativeMaximum(): void
    {
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_LIMIT,
            function () {
                new ParameterLinkValidator(['message'], -1);
            }
        );
    }
}
