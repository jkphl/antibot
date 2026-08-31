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

use Jkphl\Antibot\Domain\Exceptions\ErrorException;
use Jkphl\Antibot\Ports\ValidationResult;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Validation Result Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ValidationResultTest extends AbstractTestBase
{
    /**
     * Test the initial state
     */
    public function testInitialState(): void
    {
        $result = new ValidationResult();
        $this->assertTrue($result->isValid());
        $this->assertFalse($result->isFailed());
        $this->assertFalse($result->isSkipped());
        $this->assertFalse($result->isWhitelisted());
        $this->assertFalse($result->isBlacklisted());
        $this->assertFalse($result->hasErrors());
        $this->assertFalse($result->hasSkips());
    }

    /**
     * Test that a skipped validation is neither valid nor failed
     *
     * The distinction matters: A skip means Antibot was never asked, and treating that
     * as a pass would let an unarmored submission through.
     */
    public function testSkippedIsNeitherValidNorFailed(): void
    {
        $result = new ValidationResult();
        $result->addSkip('skip');

        $this->assertTrue($result->isSkipped());
        $this->assertTrue($result->hasSkips());
        $this->assertFalse($result->isValid());
        $this->assertFalse($result->isFailed());
    }

    /**
     * Test the whitelist state
     */
    public function testWhitelist(): void
    {
        $result = new ValidationResult();
        $result->addWhitelist('trusted');

        $this->assertTrue($result->isWhitelisted());
        $this->assertSame(['trusted'], $result->getWhitelists());
        $this->assertTrue($result->isValid());
    }

    /**
     * Test the blacklist state
     */
    public function testBlacklist(): void
    {
        $result = new ValidationResult();
        $result->addBlacklist('banned');
        $result->setValid(false);

        $this->assertTrue($result->isBlacklisted());
        $this->assertSame(['banned'], $result->getBlacklists());
        $this->assertFalse($result->isValid());
        $this->assertTrue($result->isFailed());
    }

    /**
     * Test that errors are collected in order
     */
    public function testErrors(): void
    {
        $result = new ValidationResult();
        $result->addError(new ErrorException('first', 1544292604));
        $result->addError(new ErrorException('second', 1544292684));
        $result->setValid(false);

        $this->assertTrue($result->hasErrors());
        $errors = $result->getErrors();
        $this->assertCount(2, $errors);
        $this->assertSame(1544292604, $errors[0]->getCode());
        $this->assertSame(1544292684, $errors[1]->getCode());
    }
}
