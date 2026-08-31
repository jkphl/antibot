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
        $this->assertFalse($result->hasErrors());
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
        $this->assertSingleError(HmacValidationException::INVALID_REQUEST_TIMING, $result);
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
        $this->assertSingleError(HmacValidationException::INVALID_REQUEST_TIMING, $result);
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
}
