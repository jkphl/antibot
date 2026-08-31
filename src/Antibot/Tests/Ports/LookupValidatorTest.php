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

use Jkphl\Antibot\Domain\Exceptions\BlacklistValidationException;
use Jkphl\Antibot\Domain\Exceptions\WhitelistValidationException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Ports\LookupStrategy\ArrayLookupStrategy;
use Jkphl\Antibot\Ports\Validators\IpBlacklistValidator;
use Jkphl\Antibot\Ports\Validators\IpWhitelistValidator;
use Jkphl\Antibot\Ports\Validators\ParameterBlacklistValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Lookup Validator Tests
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class LookupValidatorTest extends AbstractTestBase
{
    /**
     * Test that an address outside the whitelist passes through
     */
    public function testIpNotWhitelisted(): void
    {
        $validator = new IpWhitelistValidator(new ArrayLookupStrategy(['4.3.2.1']));
        $this->assertTrue($validator->validate($this->createGetRequest(), $this->createAntibot()));
    }

    /**
     * Test that a whitelisted address is recognized
     */
    public function testIpWhitelisted(): void
    {
        $validator = new IpWhitelistValidator(new ArrayLookupStrategy(['1.2.3.4']));
        $this->assertThrows(
            WhitelistValidationException::class,
            null,
            function () use ($validator) {
                $validator->validate($this->createGetRequest(), $this->createAntibot());
            }
        );
    }

    /**
     * Test that an address outside the blacklist passes through
     */
    public function testIpNotBlacklisted(): void
    {
        $validator = new IpBlacklistValidator(new ArrayLookupStrategy(['4.3.2.1']));
        $this->assertTrue($validator->validate($this->createGetRequest(), $this->createAntibot()));
    }

    /**
     * Test that a blacklisted address is recognized
     */
    public function testIpBlacklisted(): void
    {
        $validator = new IpBlacklistValidator(new ArrayLookupStrategy(['1.2.3.4']));
        $this->assertThrows(
            BlacklistValidationException::class,
            null,
            function () use ($validator) {
                $validator->validate($this->createGetRequest(), $this->createAntibot());
            }
        );
    }

    /**
     * Test that an IPv6 address is matched
     */
    public function testIpv6Blacklisted(): void
    {
        $request   = $this->createRequest(['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '2001:db8::1']);
        $validator = new IpBlacklistValidator(new ArrayLookupStrategy(['2001:db8::1']));
        $this->assertThrows(
            BlacklistValidationException::class,
            null,
            function () use ($validator, $request) {
                $validator->validate($request, $this->createAntibot());
            }
        );
    }

    /**
     * Test that an unknown client address is refused rather than ignored
     */
    public function testUnknownIp(): void
    {
        $request   = $this->createRequest(['REQUEST_METHOD' => 'GET']);
        $validator = new IpBlacklistValidator(new ArrayLookupStrategy(['1.2.3.4']));
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::IP_ADDRESS_UNKNOWN,
            function () use ($validator, $request) {
                $validator->validate($request, $this->createAntibot());
            }
        );
    }

    /**
     * Test the parameter blacklist against a query parameter
     */
    public function testGetParamBlacklisted(): void
    {
        $request   = $this->createRequest(self::SERVER, ['email' => 'test@example.com']);
        $validator = new ParameterBlacklistValidator(
            new ArrayLookupStrategy(['test@example.com']),
            'email'
        );
        $this->assertThrows(
            BlacklistValidationException::class,
            null,
            function () use ($validator, $request) {
                $validator->validate($request, $this->createAntibot());
            }
        );
    }

    /**
     * Test the parameter blacklist against a body parameter
     */
    public function testPostParamBlacklisted(): void
    {
        $request   = $this->createPostRequest(['email' => 'test@example.com']);
        $validator = new ParameterBlacklistValidator(
            new ArrayLookupStrategy(['test@example.com']),
            'email',
            ParameterBlacklistValidator::POST
        );
        $this->assertThrows(
            BlacklistValidationException::class,
            null,
            function () use ($validator, $request) {
                $validator->validate($request, $this->createAntibot());
            }
        );
    }

    /**
     * Test that an unlisted parameter value passes through
     */
    public function testParamNotBlacklisted(): void
    {
        $request   = $this->createRequest(self::SERVER, ['email' => 'test@example.com']);
        $validator = new ParameterBlacklistValidator(new ArrayLookupStrategy(['john@doe.com']), 'email');
        $this->assertTrue($validator->validate($request, $this->createAntibot()));
    }

    /**
     * Test that an empty parameter name is refused
     */
    public function testEmptyParameterName(): void
    {
        $validator = new ParameterBlacklistValidator(new ArrayLookupStrategy([]), '');
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_PARAMETER_NAME,
            function () use ($validator) {
                $validator->validate($this->createGetRequest(), $this->createAntibot());
            }
        );
    }

    /**
     * Test that an invalid parameter source is refused
     */
    public function testInvalidParameterSource(): void
    {
        $validator = new ParameterBlacklistValidator(new ArrayLookupStrategy([]), 'email', 'COOKIE');
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_PARAMETER_TYPE,
            function () use ($validator) {
                $validator->validate($this->createGetRequest(), $this->createAntibot());
            }
        );
    }
}
