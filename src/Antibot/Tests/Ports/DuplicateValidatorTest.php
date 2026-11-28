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

use Jkphl\Antibot\Domain\Contract\ValidatorInterface;
use Jkphl\Antibot\Domain\Exceptions\ErrorException;
use Jkphl\Antibot\Infrastructure\Exceptions\ContentValidationException;
use Jkphl\Antibot\Ports\Store\ArrayExpiringStore;
use Jkphl\Antibot\Ports\Validators\DuplicateValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;

/**
 * Duplicate Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class DuplicateValidatorTest extends AbstractTestBase
{
    /**
     * Parameters forming the fingerprint
     *
     * @var string[]
     */
    const PARAMETERS = ['subject', 'message'];

    /**
     * Test that unseen content passes
     */
    public function testUnseenContent(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new DuplicateValidator(new ArrayExpiringStore(new TestClock()), self::PARAMETERS));

        $request = $this->createPostRequest(['subject' => 'Quote', 'message' => 'Please call me back']);
        $this->assertTrue($antibot->validate($request)->isValid());
    }

    /**
     * Test that validation alone does not record the content
     *
     * A multi-page form validates once per step; recording on validation would turn
     * the second step into a duplicate of the first.
     */
    public function testValidationDoesNotRecord(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new DuplicateValidator(new ArrayExpiringStore(new TestClock()), self::PARAMETERS));

        $request = $this->createPostRequest(['subject' => 'Quote', 'message' => 'Please call me back']);
        $this->assertTrue($antibot->validate($request)->isValid());
        $this->assertTrue($antibot->validate($request)->isValid());
    }

    /**
     * Test that recorded content is recognized on its way back
     */
    public function testRecordedContent(): void
    {
        $store     = new ArrayExpiringStore(new TestClock());
        $validator = new DuplicateValidator($store, self::PARAMETERS);
        $antibot   = $this->createAntibot();
        $antibot->addValidator($validator);

        $request = $this->createPostRequest(['subject' => 'Quote', 'message' => 'Please call me back']);
        $store->remember($validator->getFingerprint($request), 86400);

        $result = $antibot->validate($request);
        $this->assertFalse($result->isValid());
        $this->assertFalse($result->isBlacklisted(), 'A repetition is no ban');
        $this->assertSingleError(ContentValidationException::REPEATED_CONTENT, $result);
    }

    /**
     * Test that a repetition leaves the reasons of other refusals in place
     */
    public function testRepetitionLeavesOtherReasons(): void
    {
        $store     = new ArrayExpiringStore(new TestClock());
        $validator = new DuplicateValidator($store, self::PARAMETERS);
        $refusing  = $this->createMock(ValidatorInterface::class);
        $refusing->method('validate')->willReturn(false);
        $antibot = $this->createAntibot();
        $antibot->addValidator($validator);
        $antibot->addValidator($refusing);

        $request = $this->createPostRequest(['subject' => 'Quote', 'message' => 'Please call me back']);
        $store->remember($validator->getFingerprint($request), 86400);

        $codes = array_map(function (\Throwable $error): int {
            return $error->getCode();
        }, $antibot->validate($request)->getErrors());
        sort($codes);
        $this->assertSame([ErrorException::REFUSED, ContentValidationException::REPEATED_CONTENT], $codes);
    }

    /**
     * Test that the fingerprint survives casing and whitespace
     */
    public function testFingerprintIsNormalized(): void
    {
        $validator = new DuplicateValidator(new ArrayExpiringStore(new TestClock()), self::PARAMETERS);

        $first  = $validator->getFingerprint(
            $this->createPostRequest(['subject' => 'Quote', 'message' => 'Please call me back'])
        );
        $second = $validator->getFingerprint(
            $this->createPostRequest(['subject' => '  QUOTE ', 'message' => "Please   call\nme back"])
        );

        $this->assertSame($first, $second);
    }

    /**
     * Test that different content yields a different fingerprint
     */
    public function testDistinctContent(): void
    {
        $validator = new DuplicateValidator(new ArrayExpiringStore(new TestClock()), self::PARAMETERS);

        $this->assertNotSame(
            $validator->getFingerprint($this->createPostRequest(['message' => 'Please call me back'])),
            $validator->getFingerprint($this->createPostRequest(['message' => 'Please write to me']))
        );
    }

    /**
     * Test that a submission without any of the parameters has no fingerprint
     */
    public function testNoContent(): void
    {
        $validator = new DuplicateValidator(new ArrayExpiringStore(new TestClock()), self::PARAMETERS);
        $this->assertNull($validator->getFingerprint($this->createPostRequest(['name' => 'John'])));
    }
}
