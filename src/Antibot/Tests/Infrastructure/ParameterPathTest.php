<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Infrastructure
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

namespace Jkphl\Antibot\Tests\Infrastructure;

use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Parameter Path Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Infrastructure
 */
class ParameterPathTest extends AbstractTestBase
{
    /**
     * Parameters under test
     *
     * @var array
     */
    const PARAMS = [
        'message' => 'Hello',
        'contact' => ['name' => 'John Doe', 'tags' => ['one', 'two']],
        'empty'   => '',
    ];

    /**
     * Test that a plain name is parsed
     */
    public function testPlainName(): void
    {
        $path = new ParameterPath('message');
        $this->assertSame(['message'], $path->getSegments());
        $this->assertSame('message', strval($path));
        $this->assertSame('Hello', $path->resolve(self::PARAMS));
    }

    /**
     * Test that bracket notation is parsed
     */
    public function testBracketNotation(): void
    {
        $path = new ParameterPath('contact[name]');
        $this->assertSame(['contact', 'name'], $path->getSegments());
        $this->assertSame('contact[name]', strval($path));
        $this->assertSame('John Doe', $path->resolve(self::PARAMS));
    }

    /**
     * Test that a segment list is accepted
     */
    public function testSegmentList(): void
    {
        $path = new ParameterPath(['contact', 'name']);
        $this->assertSame('contact[name]', strval($path));
        $this->assertSame('John Doe', $path->resolve(self::PARAMS));
    }

    /**
     * Test that an absent path resolves to NULL
     */
    public function testAbsentPath(): void
    {
        $path = new ParameterPath('contact[phone]');
        $this->assertNull($path->resolve(self::PARAMS));
        $this->assertFalse($path->exists(self::PARAMS));
    }

    /**
     * Test that descending into a scalar resolves to NULL
     */
    public function testPathThroughScalar(): void
    {
        $path = new ParameterPath('message[deeper]');
        $this->assertNull($path->resolve(self::PARAMS));
        $this->assertFalse($path->exists(self::PARAMS));
    }

    /**
     * Test that a non-scalar value resolves to NULL but is reported as present
     */
    public function testNonScalarValue(): void
    {
        $path = new ParameterPath('contact[tags]');
        $this->assertNull($path->resolve(self::PARAMS));
        $this->assertTrue($path->exists(self::PARAMS));
    }

    /**
     * Test that an empty value resolves to an empty string
     */
    public function testEmptyValue(): void
    {
        $path = new ParameterPath('empty');
        $this->assertSame('', $path->resolve(self::PARAMS));
        $this->assertTrue($path->exists(self::PARAMS));
    }
}
