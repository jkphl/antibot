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
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Ports\Validators\ParameterPlausibilityValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Parameter Plausibility Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ParameterPlausibilityValidatorTest extends AbstractTestBase
{
    /**
     * Test that a plausible submission passes
     */
    public function testPlausibleSubmission(): void
    {
        $result = $this->validateMessage(
            'Please call me back about the quote you sent last week',
            [ParameterPlausibilityValidator::MIN_WORDS => 5]
        );
        $this->assertTrue($result->isValid());
    }

    /**
     * Test that too few words are refused
     */
    public function testTooFewWords(): void
    {
        $result = $this->validateMessage('call me', [ParameterPlausibilityValidator::MIN_WORDS => 5]);
        $this->assertSingleError(ContentValidationException::TOO_FEW_WORDS, $result);
    }

    /**
     * Test that punctuation does not pass for words
     */
    public function testPunctuationIsNoContent(): void
    {
        $result = $this->validateMessage('!!! ??? ... !!!', [ParameterPlausibilityValidator::MIN_WORDS => 3]);
        $this->assertSingleError(ContentValidationException::TOO_FEW_WORDS, $result);
    }

    /**
     * Test that too many words are refused
     */
    public function testTooManyWords(): void
    {
        $result = $this->validateMessage(
            'one two three four five',
            [ParameterPlausibilityValidator::MAX_WORDS => 4]
        );
        $this->assertSingleError(ContentValidationException::TOO_MANY_WORDS, $result);
    }

    /**
     * Test that a too short value is refused
     */
    public function testTooShort(): void
    {
        $result = $this->validateMessage('Hi', [ParameterPlausibilityValidator::MIN_LENGTH => 10]);
        $this->assertSingleError(ContentValidationException::TOO_SHORT, $result);
    }

    /**
     * Test that a too long value is refused
     */
    public function testTooLong(): void
    {
        $result = $this->validateMessage(str_repeat('a', 101), [ParameterPlausibilityValidator::MAX_LENGTH => 100]);
        $this->assertSingleError(ContentValidationException::TOO_LONG, $result);
    }

    /**
     * Test that the character count is measured in characters, not bytes
     */
    public function testLengthIsMeasuredInCharacters(): void
    {
        // Five characters, but nine bytes
        $result = $this->validateMessage('Grüße', [ParameterPlausibilityValidator::MIN_LENGTH => 5]);
        $this->assertTrue($result->isValid());
    }

    /**
     * Test that an absent parameter is passed over
     */
    public function testAbsentParameter(): void
    {
        $antibot   = $this->createAntibot();
        $validator = new ParameterPlausibilityValidator(
            ['message' => [ParameterPlausibilityValidator::MIN_WORDS => 5]]
        );
        $antibot->addValidator($validator);

        $this->assertTrue($antibot->validate($this->createPostRequest(['name' => 'John Doe']))->isValid());
    }

    /**
     * Test that an empty parameter is passed over
     */
    public function testEmptyParameter(): void
    {
        $result = $this->validateMessage('   ', [ParameterPlausibilityValidator::MIN_WORDS => 5]);
        $this->assertTrue($result->isValid());
    }

    /**
     * Test that a nested parameter is reached
     */
    public function testNestedParameter(): void
    {
        $antibot   = $this->createAntibot();
        $antibot->addValidator(new ParameterPlausibilityValidator(
            ['contact[message]' => [ParameterPlausibilityValidator::MIN_WORDS => 5]]
        ));

        $request = $this->createPostRequest(['contact' => ['message' => 'call me']]);
        $this->assertSingleError(ContentValidationException::TOO_FEW_WORDS, $antibot->validate($request));
    }

    /**
     * Test that an unknown rule is refused
     */
    public function testUnknownRule(): void
    {
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_RULE,
            function () {
                new ParameterPlausibilityValidator(['message' => ['minSentences' => 2]]);
            }
        );
    }

    /**
     * Validate a message against a set of rules
     *
     * @param string $message Message
     * @param array $rules    Rules
     *
     * @return \Jkphl\Antibot\Domain\Contract\ValidationResultInterface Validation result
     */
    protected function validateMessage(string $message, array $rules)
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterPlausibilityValidator(['message' => $rules]));

        return $antibot->validate($this->createPostRequest(['message' => $message]));
    }

    /**
     * Test that a limit that is no whole number, or a minimum above its maximum, is refused instead of read as 0
     */
    public function testInvalidLimits(): void
    {
        foreach ([null, '', 'unlimited', '5k', '5.000', -1, 2.5, ['5']] as $limit) {
            $this->assertThrows(
                InvalidArgumentException::class,
                InvalidArgumentException::INVALID_LIMIT,
                function () use ($limit) {
                    new ParameterPlausibilityValidator(['message' => ['maxLength' => $limit]]);
                }
            );
        }

        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_LIMIT,
            function () {
                new ParameterPlausibilityValidator(['message' => ['minWords' => 5, 'maxWords' => 2]]);
            }
        );

        new ParameterPlausibilityValidator(['message' => ['minLength' => '0', 'maxLength' => 0]]);
        $this->addToAssertionCount(1);
    }
}
