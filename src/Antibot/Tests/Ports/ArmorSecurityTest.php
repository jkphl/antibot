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
use Jkphl\Antibot\Ports\Validators\HoneypotValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;

/**
 * Armor Security Test
 *
 * These are the promises the library actually makes: that an armor is worthless in
 * another session, in another form and after the installation secret has changed, and
 * that it cannot be forged. Everything else Antibot does is a convenience by
 * comparison.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ArmorSecurityTest extends AbstractTestBase
{
    /**
     * Minimum submission time
     *
     * @var int
     */
    const MINIMUM = 10;

    /**
     * Test that a tampered HMAC is refused
     */
    public function testTamperedHmac(): void
    {
        $clock   = new TestClock();
        list($antibot, $post) = $this->createArmedAntibot($clock);
        $prefix  = $antibot->getParameterPrefix();

        // Turn a single character of the HMAC into a different one
        $hmac                      = $post[$prefix]['hmac'];
        $post[$prefix]['hmac']     = (($hmac[0] === 'a') ? 'b' : 'a') . substr($hmac, 1);
        $clock->advance(self::MINIMUM);

        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertSingleError(HmacValidationException::INVALID_HMAC, $result);
    }

    /**
     * Test that a truncated HMAC is refused
     */
    public function testTruncatedHmac(): void
    {
        $clock   = new TestClock();
        list($antibot, $post) = $this->createArmedAntibot($clock);
        $prefix  = $antibot->getParameterPrefix();

        $post[$prefix]['hmac'] = substr($post[$prefix]['hmac'], 0, 20);
        $clock->advance(self::MINIMUM);

        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertSingleError(HmacValidationException::INVALID_HMAC, $result);
    }

    /**
     * Test that an empty HMAC is refused
     */
    public function testEmptyHmac(): void
    {
        $clock   = new TestClock();
        list($antibot, $post) = $this->createArmedAntibot($clock);
        $prefix  = $antibot->getParameterPrefix();

        $post[$prefix]['hmac'] = '';
        $clock->advance(self::MINIMUM);

        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertTrue($result->isFailed());
        $this->assertSingleError(HmacValidationException::MISSING_HMAC, $result);
    }

    /**
     * Test that a forged timestamp is refused
     */
    public function testForgedTimestamp(): void
    {
        $clock   = new TestClock();
        list($antibot, $post) = $this->createArmedAntibot($clock);
        $prefix  = $antibot->getParameterPrefix();

        // Move the claimed submission time; the HMAC still covers the original second
        $clock->advance(self::MINIMUM);
        $post[$prefix]['ts'] = intval($post[$prefix]['ts']) - 1;

        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertSingleError(HmacValidationException::INVALID_HMAC, $result);
    }

    /**
     * Test that an armor is worthless in a different session
     */
    public function testArmorIsBoundToTheSession(): void
    {
        $armor  = $this->armorOf('session-one', 'contact', '');
        $result = $this->validateWith('session-two', 'contact', '', $armor);

        $this->assertFalse($result->isValid());
        $this->assertFalse($result->isSkipped(), 'The armor of another session is stale, not missing');
        $this->assertSingleError(HmacValidationException::STALE, $result);
    }

    /**
     * Test that the armor handed out with a stale submission is a follow-up
     *
     * A visitor whose session changed sends the form again from the page that refused it, often at once; an initial
     * armor would refuse that as too early.
     */
    public function testStaleSubmissionGetsAFollowUpArmor(): void
    {
        $clock   = new TestClock();
        $stale   = $this->armorOf('session-one', 'contact', '');
        $request = $this->createGetRequest($stale);
        $antibot = $this->createTimedAntibot('session-two', $clock);
        $this->assertSingleError(HmacValidationException::STALE, $antibot->validate($request));
        $armor = $this->armorParams($antibot, $request);

        $clock->advance(2);
        $result = $this->createTimedAntibot('session-two', $clock)->validate($this->createGetRequest($armor));
        $this->assertTrue($result->isValid(), 'The follow-up minimum applies, not the initial one');
    }

    /**
     * Test that an armor is worthless in a different form
     */
    public function testArmorIsBoundToTheForm(): void
    {
        $armor  = $this->armorOf('session-one', 'contact', '');
        $result = $this->validateWith('session-one', 'newsletter', '', $armor);

        $this->assertFalse($result->isValid());
        $this->assertTrue($result->isSkipped());
    }

    /**
     * Test that an armor is worthless once the installation secret has changed
     */
    public function testArmorIsBoundToTheSecret(): void
    {
        $armor  = $this->armorOf('session-one', 'contact', 'old-secret');
        $result = $this->validateWith('session-one', 'contact', 'new-secret', $armor);

        $this->assertFalse($result->isValid());
        $this->assertSingleError(HmacValidationException::STALE, $result);
    }

    /**
     * Test that a submission carrying no armor at all is never valid
     */
    public function testBareSubmission(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HmacValidator());

        $result = $antibot->validate($this->createPostRequest(['name' => 'John Doe', 'message' => 'Hello']));
        $this->assertFalse($result->isValid());
        $this->assertTrue($result->isSkipped());
    }

    /**
     * Test that the honeypot field names differ between sessions
     */
    public function testHoneypotNamesAreBoundToTheSession(): void
    {
        $names = [];
        foreach (['session-one', 'session-two'] as $session) {
            $antibot = $this->createAntibot($session, null, 'contact');
            $antibot->addValidator(new HoneypotValidator(['email' => 'email']));
            $armor   = $antibot->armorInputs($this->createGetRequest());
            $names[] = $armor[0]->getAttributes()['name'];
        }

        $this->assertNotSame($names[0], $names[1]);
    }

    /**
     * Create an armed Antibot instance and hand out its armor parameters
     *
     * @param TestClock $clock Clock
     *
     * @return array Antibot instance and its armor parameters
     */
    protected function createArmedAntibot(TestClock $clock): array
    {
        $antibot       = $this->createAntibot('security-session', $clock);
        $hmacValidator = new HmacValidator();
        $hmacValidator->setSubmissionTimes(100, self::MINIMUM, self::MINIMUM);
        $antibot->addValidator($hmacValidator);

        return [$antibot, $this->armorParams($antibot)];
    }

    /**
     * Return the armor parameters of a given session, form and secret
     *
     * @param string $session Session
     * @param string $prefix  Form prefix
     * @param string $secret  Installation secret
     *
     * @return array Armor parameters
     */
    protected function armorOf(string $session, string $prefix, string $secret): array
    {
        return $this->armorParams($this->createConfiguredAntibot($session, $prefix, $secret));
    }

    /**
     * Validate a set of armor parameters against a given session, form and secret
     *
     * @param string $session Session
     * @param string $prefix  Form prefix
     * @param string $secret  Installation secret
     * @param array $armor    Armor parameters
     *
     * @return \Jkphl\Antibot\Domain\Contract\ValidationResultInterface Validation result
     */
    protected function validateWith(string $session, string $prefix, string $secret, array $armor)
    {
        $antibot = $this->createConfiguredAntibot($session, $prefix, $secret);

        return $antibot->validate($this->createGetRequest($armor));
    }

    /**
     * Create an Antibot instance with an HMAC validator that checks the submission times
     *
     * @param string $session Session
     * @param TestClock $clock Clock
     *
     * @return Antibot Antibot instance
     */
    protected function createTimedAntibot(string $session, TestClock $clock): Antibot
    {
        $antibot       = $this->createAntibot($session, $clock, 'contact');
        $hmacValidator = new HmacValidator();
        $hmacValidator->setSubmissionTimes(100, self::MINIMUM, 2);
        $antibot->addValidator($hmacValidator);

        return $antibot;
    }

    /**
     * Create an Antibot instance with an HMAC validator
     *
     * @param string $session Session
     * @param string $prefix  Form prefix
     * @param string $secret  Installation secret
     *
     * @return Antibot Antibot instance
     */
    protected function createConfiguredAntibot(string $session, string $prefix, string $secret): Antibot
    {
        $antibot = $this->createAntibot($session, null, $prefix);
        $antibot->setSecret($secret);
        $antibot->addValidator(new HmacValidator());

        return $antibot;
    }
}
