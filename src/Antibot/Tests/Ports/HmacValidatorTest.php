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

use Jkphl\Antibot\Infrastructure\Exceptions\HmacValidationException;
use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Validators\HmacValidator;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;

/**
 * HMAC Validator Test
 *
 * Every time dependent case here is driven by a test clock. Waiting for the seconds to
 * pass would make the suite slow and — worse — flaky: on a loaded machine a submission
 * meant to arrive too early arrives right on time, and the assertion flips.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class HmacValidatorTest extends AbstractTestBase
{
    /**
     * Initial minimum submission time used throughout the timing tests
     *
     * @var int
     */
    const MINIMUM = 10;
    /**
     * Maximum submission time used throughout the timing tests
     *
     * @var int
     */
    const MAXIMUM = 100;

    /**
     * Test that a request without any Antibot data is skipped
     */
    public function testSkippedWithoutSubmission(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HmacValidator());

        $result = $antibot->validate($this->createGetRequest());
        $this->assertFalse($result->isValid());
        $this->assertFalse($result->isFailed());
        $this->assertTrue($result->isSkipped());
    }

    /**
     * Test that an armored submission validates
     */
    public function testValidatesArmoredSubmission(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HmacValidator());

        $post = $this->armorParams($antibot);
        $this->assertTrue($antibot->validate($this->createGetRequest($post))->isValid());
    }

    /**
     * Test that a submission without an HMAC fails without erroring
     */
    public function testMissingHmacFails(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HmacValidator());
        $antibot->armorInputs($this->createGetRequest());

        $post   = [$antibot->getParameterPrefix() => ['ts' => 1700000000]];
        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertTrue($result->isFailed());
        $this->assertSingleError(HmacValidationException::MISSING_HMAC, $result);
    }

    /**
     * Test that values other than strings fail without erroring
     */
    public function testValuesOfTheWrongTypeFail(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator($this->createTimedValidator());
        $post   = $this->armorParams($antibot);
        $prefix = $antibot->getParameterPrefix();

        $hmac                  = $post;
        $hmac[$prefix]['hmac'] = ['x'];
        $result                = $antibot->validate($this->createGetRequest($hmac));
        $this->assertSingleError(HmacValidationException::MISSING_HMAC, $result);

        $timestamp                = $post;
        $timestamp[$prefix]['ts'] = ['1'];
        $result                   = $antibot->validate($this->createGetRequest($timestamp));
        $this->assertSingleError(HmacValidationException::INVALID_HMAC, $result);

        $timestamp[$prefix]['ts'] = '-5';
        $result                   = $antibot->validate($this->createGetRequest($timestamp));
        $this->assertSingleError(HmacValidationException::INVALID_HMAC, $result);

        $scalar = [$prefix => 'x'];
        $result = $antibot->validate($this->createGetRequest($scalar));
        $this->assertTrue($result->isSkipped(), 'A value in place of the armor is no armor');
    }

    /**
     * Test the request method order
     */
    public function testRequestMethodOrder(): void
    {
        $antibot       = $this->createAntibot();
        $hmacValidator = new HmacValidator();
        $hmacValidator->setMethodVector(HmacValidator::METHOD_GET, HmacValidator::METHOD_POST);
        $antibot->addValidator($hmacValidator);

        $post = $this->armorParams($antibot);
        $this->assertTrue($antibot->validate($this->createPostRequest($post))->isValid());
    }

    /**
     * Test that the wrong request method is refused
     */
    public function testWrongRequestMethod(): void
    {
        $antibot       = $this->createAntibot();
        $hmacValidator = new HmacValidator();
        $hmacValidator->setMethodVector(HmacValidator::METHOD_GET, HmacValidator::METHOD_POST);
        $antibot->addValidator($hmacValidator);

        $post   = $this->armorParams($antibot);
        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertSingleError(HmacValidationException::INVALID_REQUEST_METHOD_ORDER, $result);
    }

    /**
     * Test that an invalid request method is refused outright
     */
    public function testInvalidRequestMethod(): void
    {
        $hmacValidator = new HmacValidator();
        $this->assertThrows(
            \Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException::class,
            \Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException::INVALID_REQUEST_METHOD,
            function () use ($hmacValidator) {
                $hmacValidator->setMethodVector('PUT', HmacValidator::METHOD_POST);
            }
        );
    }

    /**
     * Test the armor input elements
     */
    public function testArmor(): void
    {
        $clock   = new TestClock();
        $antibot = $this->createAntibot(null, $clock);
        $antibot->addValidator($this->createTimedValidator());

        $armor = $antibot->armorInputs($this->createGetRequest());
        $this->assertCount(2, $armor);

        $hmac = $armor[0]->getAttributes();
        $this->assertSame('hidden', $hmac['type']);
        $this->assertSame($antibot->getParameterPrefix() . '[hmac]', $hmac['name']);
        $this->assertSame(40, strlen($hmac['value']));

        $timestamp = $armor[1]->getAttributes();
        $this->assertSame($antibot->getParameterPrefix() . '[ts]', $timestamp['name']);
        $this->assertSame($clock->now(), $timestamp['value']);
    }

    /**
     * Test that a submission arriving exactly at the minimum time is accepted
     */
    public function testSubmissionAtMinimumTime(): void
    {
        $this->assertTrue($this->submitAfter(self::MINIMUM)->isValid());
    }

    /**
     * Test that a submission arriving one second early is refused
     */
    public function testSubmissionBeforeMinimumTime(): void
    {
        $result = $this->submitAfter(self::MINIMUM - 1);
        $this->assertSingleError(HmacValidationException::TOO_EARLY, $result);
    }

    /**
     * Test that a submission arriving exactly at the maximum time is accepted
     */
    public function testSubmissionAtMaximumTime(): void
    {
        $this->assertTrue($this->submitAfter(self::MAXIMUM)->isValid());
    }

    /**
     * Test that a submission arriving one second late is refused
     */
    public function testSubmissionAfterMaximumTime(): void
    {
        $result = $this->submitAfter(self::MAXIMUM + 1);
        $this->assertSingleError(HmacValidationException::EXPIRED, $result);
    }

    /**
     * Test that only a genuine armor counts as expired or too early: a forgery with an old or young timestamp is invalid
     */
    public function testForgedTimestampOutsideTheWindowIsInvalid(): void
    {
        foreach ([self::MAXIMUM + 5, 0] as $seconds) {
            $clock   = new TestClock();
            $antibot = $this->createAntibot(null, $clock);
            $antibot->addValidator($this->createTimedValidator());

            $post   = $this->armorParams($antibot);
            $prefix = $antibot->getParameterPrefix();
            $clock->advance(self::MAXIMUM + 1);
            $post[$prefix]['ts'] = strval($clock->now() - $seconds);

            $result = $antibot->validate($this->createGetRequest($post));
            $this->assertSingleError(HmacValidationException::INVALID_HMAC, $result);
        }
    }

    /**
     * Test that a follow-up armor expires as well
     */
    public function testFollowUpArmorExpires(): void
    {
        $clock         = new TestClock();
        $antibot       = $this->createAntibot(null, $clock);
        $hmacValidator = new HmacValidator();
        $hmacValidator->setSubmissionTimes(self::MAXIMUM, self::MINIMUM, 2);
        $antibot->addValidator($hmacValidator);

        $post = $this->armorParams($antibot);
        $clock->advance(self::MINIMUM);
        $request  = $this->createGetRequest($post);
        $followUp = $this->armorParams($antibot, $request);

        $clock->advance(1);
        $this->assertSingleError(
            HmacValidationException::TOO_EARLY,
            $antibot->validate($this->createGetRequest($followUp))
        );

        $clock->advance(self::MAXIMUM);
        $this->assertSingleError(
            HmacValidationException::EXPIRED,
            $antibot->validate($this->createGetRequest($followUp))
        );
    }

    /**
     * Test that a follow-up submission may arrive faster than an initial one
     */
    public function testFollowUpSubmission(): void
    {
        $clock         = new TestClock();
        $antibot       = $this->createAntibot(null, $clock);
        $hmacValidator = new HmacValidator();
        $hmacValidator->setSubmissionTimes(self::MAXIMUM, self::MINIMUM, 2);
        $antibot->addValidator($hmacValidator);

        // First step: submitted after the initial minimum
        $post = $this->armorParams($antibot);
        $clock->advance(self::MINIMUM);
        $request = $this->createGetRequest($post);
        $this->assertTrue($antibot->validate($request)->isValid());

        // Second step: armed in response to that submission, submitted two seconds later
        $followUp = $this->armorParams($antibot, $request);
        $clock->advance(2);
        $this->assertTrue($antibot->validate($this->createGetRequest($followUp))->isValid());
    }

    /**
     * Test that a submission whose timestamp was stripped is still probed for
     */
    public function testStrippedTimestampIsProbed(): void
    {
        $clock   = new TestClock();
        $antibot = $this->createAntibot(null, $clock);
        $antibot->addValidator($this->createTimedValidator());

        $post = $this->armorParams($antibot);
        unset($post[$antibot->getParameterPrefix()]['ts']);
        $clock->advance(self::MINIMUM);

        $this->assertTrue($antibot->validate($this->createGetRequest($post))->isValid());
    }

    /**
     * Test that probing for a stripped timestamp stops at the cap
     */
    public function testStrippedTimestampBeyondProbeCap(): void
    {
        $clock         = new TestClock();
        $antibot       = $this->createAntibot(null, $clock);
        $hmacValidator = new HmacValidator();
        $hmacValidator->setSubmissionTimes(HmacValidator::MAXIMUM_SUBMISSION, self::MINIMUM, self::MINIMUM);
        $antibot->addValidator($hmacValidator);

        $post = $this->armorParams($antibot);
        unset($post[$antibot->getParameterPrefix()]['ts']);

        // Still inside the configured window, but beyond the number of probes allowed
        $clock->advance(self::MINIMUM + HmacValidator::MAXIMUM_TIMING_PROBES + 1);
        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertSingleError(HmacValidationException::INVALID_REQUEST_TIMING, $result);
    }

    /**
     * Create an HMAC validator with the standard test submission times
     *
     * @return HmacValidator HMAC validator
     */
    protected function createTimedValidator(): HmacValidator
    {
        $hmacValidator = new HmacValidator();
        $hmacValidator->setSubmissionTimes(self::MAXIMUM, self::MINIMUM, self::MINIMUM);

        return $hmacValidator;
    }

    /**
     * Arm a form, let the given number of seconds pass and submit it
     *
     * @param int $seconds Seconds between arming and submission
     *
     * @return \Jkphl\Antibot\Domain\Contract\ValidationResultInterface Validation result
     */
    protected function submitAfter(int $seconds)
    {
        $clock   = new TestClock();
        $antibot = $this->createAntibot(null, $clock);
        $antibot->addValidator($this->createTimedValidator());

        $post = $this->armorParams($antibot);
        $clock->advance($seconds);

        return $antibot->validate($this->createGetRequest($post));
    }

    /**
     * Test that invalid submission times are refused instead of clamped
     */
    public function testInvalidSubmissionTimes(): void
    {
        $invalid = [
            'a maximum of 0'           => [0, null, null],
            'a maximum beyond an hour' => [HmacValidator::MAXIMUM_SUBMISSION + 1, null, null],
            'a minimum below 3s'       => [self::MAXIMUM, HmacValidator::MINIMUM_SUBMISSION - 1, null],
            'a follow-up below 1s'     => [self::MAXIMUM, self::MINIMUM, 0],
            'fractions'                => [self::MAXIMUM, 3.5, null],
            'a maximum below the minimum' => [self::MINIMUM - 1, self::MINIMUM, null],
        ];
        foreach ($invalid as list($max, $min, $followUp)) {
            $this->assertThrows(
                InvalidArgumentException::class,
                InvalidArgumentException::INVALID_SUBMISSION_TIMES,
                function () use ($max, $min, $followUp) {
                    (new HmacValidator())->setSubmissionTimes($max, $min, $followUp);
                }
            );
        }

        (new HmacValidator())->setSubmissionTimes(
            HmacValidator::MAXIMUM_SUBMISSION,
            HmacValidator::MINIMUM_SUBMISSION,
            HmacValidator::MINIMUM_FOLLOWUP_SUBMISSION
        );
        $this->addToAssertionCount(1);
    }
}
