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

use Jkphl\Antibot\Ports\Store\ArrayExpiringStore;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;

/**
 * Array Expiring Store Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Infrastructure
 */
class ArrayExpiringStoreTest extends AbstractTestBase
{
    /**
     * Test that an unknown key is absent
     */
    public function testUnknownKey(): void
    {
        $store = new ArrayExpiringStore(new TestClock());
        $this->assertFalse($store->has('nobody'));
        $this->assertNull($store->expiresAt('nobody'));
    }

    /**
     * Test that a remembered key is present until it expires
     */
    public function testExpiration(): void
    {
        $clock = new TestClock();
        $store = new ArrayExpiringStore($clock);
        $store->remember('ip:1.2.3.4', 60);

        $this->assertTrue($store->has('ip:1.2.3.4'));
        $this->assertSame($clock->now() + 60, $store->expiresAt('ip:1.2.3.4'));

        // One second before the lifetime is up
        $clock->advance(59);
        $this->assertTrue($store->has('ip:1.2.3.4'));

        // Exactly at the end of the lifetime
        $clock->advance(1);
        $this->assertFalse($store->has('ip:1.2.3.4'));
        $this->assertNull($store->expiresAt('ip:1.2.3.4'));
    }

    /**
     * Test that a key can be dropped ahead of time
     */
    public function testForget(): void
    {
        $store = new ArrayExpiringStore(new TestClock());
        $store->remember('ip:1.2.3.4', 60);
        $store->forget('ip:1.2.3.4');

        $this->assertFalse($store->has('ip:1.2.3.4'));
    }

    /**
     * Test that a negative lifetime does not resurrect the past
     */
    public function testNegativeLifetime(): void
    {
        $store = new ArrayExpiringStore(new TestClock());
        $store->remember('ip:1.2.3.4', -60);

        $this->assertFalse($store->has('ip:1.2.3.4'));
    }
}
