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

use Jkphl\Antibot\Domain\Antibot;
use Jkphl\Antibot\Domain\Contract\ValidatorInterface;
use Jkphl\Antibot\Domain\Exceptions\BlacklistValidationException;
use Jkphl\Antibot\Domain\Exceptions\ErrorException;
use Jkphl\Antibot\Domain\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Domain\Exceptions\SkippedValidationException;
use Jkphl\Antibot\Domain\Exceptions\WhitelistValidationException;
use Jkphl\Antibot\Ports\ValidationResult;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;
use Psr\Log\NullLogger;

/**
 * Antibot Tests
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Domain
 */
class AntibotTest extends AbstractTestBase
{
    /**
     * Test the basic accessors
     */
    public function testAccessors(): void
    {
        $session = md5(rand());
        $antibot = new Antibot($session, 'customPrefix');
        $this->assertInstanceOf(Antibot::class, $antibot);
        $this->assertSame($session, $antibot->getUnique());
        $this->assertSame('customPrefix', $antibot->getPrefix());
        $this->assertFalse($antibot->isBlocked());

        $logger = new NullLogger();
        $antibot->setLogger($logger);
        $this->assertSame($logger, $antibot->getLogger());
    }

    /**
     * Test that the parameter prefix is unavailable before initialization
     */
    public function testUninitializedParameterPrefix(): void
    {
        $antibot = new Antibot(md5(rand()));
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_INITIALIZE,
            function () use ($antibot) {
                $antibot->getParameterPrefix();
            }
        );
    }

    /**
     * Test that the submitted data is unavailable before initialization
     */
    public function testUninitializedData(): void
    {
        $antibot = new Antibot(md5(rand()));
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_INITIALIZE,
            function () use ($antibot) {
                $antibot->getData();
            }
        );
    }

    /**
     * Test the parameter scope
     */
    public function testParameterScope(): void
    {
        $antibot = new Antibot(md5(rand()));
        $antibot->setParameterScope('one', 'two');
        $antibot->validateRequest($this->createGetRequest(), new ValidationResult());

        $scopedParameters = $antibot->getScopedParameters(['three' => 4]);
        $prefix           = $antibot->getParameterPrefix();
        $this->assertArrayHasKey('one', $scopedParameters);
        $this->assertArrayHasKey('two', $scopedParameters['one']);
        $this->assertSame(4, $scopedParameters['one']['two'][$prefix]['three']);
    }

    /**
     * Test that an invalid scope node is refused
     */
    public function testInvalidParameterScope(): void
    {
        $antibot = new Antibot(md5(rand()));
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_SCOPE_NODE,
            function () use ($antibot) {
                $antibot->setParameterScope(false);
            }
        );
    }

    /**
     * Test that the instance turns immutable once it has been initialized
     */
    public function testImmutability(): void
    {
        $antibot = new Antibot(md5(rand()));
        $antibot->validateRequest($this->createGetRequest(), new ValidationResult());

        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_IMMUTABLE,
            function () use ($antibot) {
                $antibot->setSecret('too late');
            }
        );
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_IMMUTABLE,
            function () use ($antibot) {
                $antibot->setClock(new TestClock());
            }
        );
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_IMMUTABLE,
            function () use ($antibot) {
                $antibot->addValidator($this->createMock(ValidatorInterface::class));
            }
        );
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_IMMUTABLE,
            function () use ($antibot) {
                $antibot->setParameterScope('too', 'late');
            }
        );
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::ANTIBOT_IMMUTABLE,
            function () use ($antibot) {
                $antibot->setDataSources(Antibot::SOURCE_POST);
            }
        );
    }

    /**
     * Test that blocking stays possible after the instance has been initialized
     *
     * A validator recognizing a banned subject blocks in the middle of a run, long
     * after configuration has closed.
     */
    public function testBlockingIsExemptFromImmutability(): void
    {
        $antibot = new Antibot(md5(rand()));
        $antibot->validateRequest($this->createGetRequest(), new ValidationResult());

        $antibot->block();
        $this->assertTrue($antibot->isBlocked());
    }

    /**
     * Test that at least one data source must remain enabled
     */
    public function testDataSourcesMustNotBeEmpty(): void
    {
        $antibot = new Antibot(md5(rand()));
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::NO_DATA_SOURCE,
            function () use ($antibot) {
                $antibot->setDataSources(0);
            }
        );
    }

    /**
     * Test that restricting the data sources keeps query parameters out
     */
    public function testDataSourceRestriction(): void
    {
        $session = md5(rand());
        $antibot = new Antibot($session);
        $antibot->setDataSources(Antibot::SOURCE_POST);
        $antibot->validateRequest($this->createGetRequest(), new ValidationResult());
        $prefix = $antibot->getParameterPrefix();

        // The very same payload, once as a query parameter and once as a body parameter
        $payload = [$prefix => ['hmac' => 'irrelevant']];
        $antibot->validateRequest($this->createRequest(self::SERVER, $payload), new ValidationResult());
        $this->assertNull($antibot->getData());

        $antibot->validateRequest($this->createRequest(self::SERVER, [], $payload), new ValidationResult());
        $this->assertSame(['hmac' => 'irrelevant'], $antibot->getData());
    }

    /**
     * Test the skip validator functionality
     */
    public function testSkipValidator(): void
    {
        $result = $this->runWithThrowingValidator(new SkippedValidationException('skipped'));
        $this->assertFalse($result->isValid());
        $this->assertFalse($result->isFailed());
        $this->assertTrue($result->isSkipped());
        $this->assertTrue($result->hasSkips());
    }

    /**
     * Test the blacklist validator functionality
     */
    public function testBlacklistValidator(): void
    {
        $result = $this->runWithThrowingValidator(new BlacklistValidationException('blacklist'));
        $this->assertFalse($result->isValid());
        $this->assertTrue($result->isFailed());
        $this->assertTrue($result->isBlacklisted());
        $this->assertSame(['blacklist'], $result->getBlacklists());
    }

    /**
     * Test the whitelist validator functionality
     */
    public function testWhitelistValidator(): void
    {
        $result = $this->runWithThrowingValidator(new WhitelistValidationException('whitelist'));
        $this->assertTrue($result->isValid());
        $this->assertFalse($result->isFailed());
        $this->assertTrue($result->isWhitelisted());
        $this->assertSame(['whitelist'], $result->getWhitelists());
    }

    /**
     * Test the erroring validator functionality
     */
    public function testErroringValidator(): void
    {
        $code   = 1544292604;
        $result = $this->runWithThrowingValidator(new ErrorException('error', $code));
        $this->assertFalse($result->isValid());
        $this->assertTrue($result->hasErrors());
        $this->assertSingleError($code, $result);
    }

    /**
     * Test the failing validator functionality
     */
    public function testFailingValidator(): void
    {
        $antibot   = new Antibot(md5(rand()));
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->willReturn(false);
        $antibot->addValidator($validator);

        $result = $antibot->validateRequest($this->createGetRequest(), new ValidationResult());
        $this->assertFalse($result->isValid());
        $this->assertTrue($result->isFailed());
        $this->assertSingleError(ErrorException::REFUSED, $result);
    }

    /**
     * Test the succeeding validator functionality
     */
    public function testSucceedingValidator(): void
    {
        $antibot   = new Antibot(md5(rand()));
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->willReturn(true);
        $antibot->addValidator($validator);

        $result = $antibot->validateRequest($this->createGetRequest(), new ValidationResult());
        $this->assertTrue($result->isValid());
        $this->assertFalse($result->isFailed());
        $this->assertFalse($result->hasErrors());
    }

    /**
     * Run a validation with a single validator that throws
     *
     * @param \Throwable $exception Exception to be thrown by the validator
     *
     * @return ValidationResult Validation result
     */
    protected function runWithThrowingValidator(\Throwable $exception): ValidationResult
    {
        $antibot   = new Antibot(md5(rand()));
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->will($this->throwException($exception));
        $antibot->addValidator($validator);

        return $antibot->validateRequest($this->createGetRequest(), new ValidationResult());
    }
}
