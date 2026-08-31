<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Domain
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

namespace Jkphl\Antibot\Tests\Domain;

use Jkphl\Antibot\Domain\Exceptions\BlacklistValidationException;
use Jkphl\Antibot\Domain\Exceptions\WhitelistValidationException;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\RecordingValidator;

/**
 * Validator Order Test
 *
 * The order is a contract, not an implementation detail: A whitelist that ran after a
 * honeypot would let a trusted address be caught by it.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Domain
 */
class ValidatorOrderTest extends AbstractTestBase
{
    /**
     * Reset the recording before each test
     */
    protected function setUp(): void
    {
        parent::setUp();
        RecordingValidator::reset();
    }

    /**
     * Test that validators run by position, not by registration order
     */
    public function testValidatorsRunByPosition(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new RecordingValidator('last', 100));
        $antibot->addValidator(new RecordingValidator('first', -1));
        $antibot->addValidator(new RecordingValidator('middle', 50));

        $antibot->validate($this->createGetRequest());
        $this->assertSame(['first', 'middle', 'last'], RecordingValidator::getLog());
    }

    /**
     * Test that registration order decides between equal positions
     *
     * PHP's own sort makes no such promise before 8.0, so this is the library's, not
     * the runtime's.
     */
    public function testEqualPositionsKeepRegistrationOrder(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new RecordingValidator('first', 42));
        $antibot->addValidator(new RecordingValidator('second', 42));
        $antibot->addValidator(new RecordingValidator('third', 42));

        $antibot->validate($this->createGetRequest());
        $this->assertSame(['first', 'second', 'third'], RecordingValidator::getLog());
    }

    /**
     * Test that a whitelist hit stops the chain
     */
    public function testWhitelistShortCircuitsTheChain(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new RecordingValidator('whitelist', -1, new WhitelistValidationException('trusted')));
        $antibot->addValidator(new RecordingValidator('honeypot', 50));

        $result = $antibot->validate($this->createGetRequest());
        $this->assertSame(['whitelist'], RecordingValidator::getLog());
        $this->assertTrue($result->isValid());
        $this->assertTrue($result->isWhitelisted());
    }

    /**
     * Test that a blacklist hit does not stop the chain
     */
    public function testBlacklistDoesNotShortCircuitTheChain(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new RecordingValidator('blacklist', 10, new BlacklistValidationException('banned')));
        $antibot->addValidator(new RecordingValidator('honeypot', 50));

        $result = $antibot->validate($this->createGetRequest());
        $this->assertSame(['blacklist', 'honeypot'], RecordingValidator::getLog());
        $this->assertTrue($result->isBlacklisted());
        $this->assertFalse($result->isValid());
    }
}
