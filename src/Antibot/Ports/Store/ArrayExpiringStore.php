<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Store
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

namespace Jkphl\Antibot\Ports\Store;

use Jkphl\Antibot\Infrastructure\Model\SystemClock;
use Jkphl\Antibot\Ports\Contract\ClockInterface;
use Jkphl\Antibot\Ports\Contract\ExpiringStoreInterface;

/**
 * In-Memory Expiring Store
 *
 * Lives for the duration of a single request. Useful for tests and for integrators
 * who hold their own persistence and only need the contract satisfied.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Store
 */
class ArrayExpiringStore implements ExpiringStoreInterface
{
    /**
     * Expiration timestamps, indexed by key
     *
     * @var int[]
     */
    protected $expirations = [];
    /**
     * Clock
     *
     * @var ClockInterface
     */
    protected $clock;

    /**
     * Constructor
     *
     * @param ClockInterface|null $clock Clock
     */
    public function __construct(?ClockInterface $clock = null)
    {
        $this->clock = $clock ?: new SystemClock();
    }

    /**
     * Test whether a key is currently present
     *
     * @param string $key Key
     *
     * @return bool Key is present and has not expired
     */
    public function has(string $key): bool
    {
        return $this->expiresAt($key) !== null;
    }

    /**
     * Remember a key for a given lifetime
     *
     * @param string $key   Key
     * @param int $lifetime Lifetime in seconds
     */
    public function remember(string $key, int $lifetime): void
    {
        $this->expirations[$key] = $this->clock->now() + max(0, $lifetime);
    }

    /**
     * Return the expiration timestamp of a key
     *
     * @param string $key Key
     *
     * @return int|null Expiration timestamp (NULL if the key is not present)
     */
    public function expiresAt(string $key): ?int
    {
        if (!array_key_exists($key, $this->expirations)) {
            return null;
        }

        // Drop the entry as soon as it has expired
        if ($this->expirations[$key] <= $this->clock->now()) {
            unset($this->expirations[$key]);

            return null;
        }

        return $this->expirations[$key];
    }

    /**
     * Drop a key ahead of its expiration
     *
     * @param string $key Key
     */
    public function forget(string $key): void
    {
        unset($this->expirations[$key]);
    }
}
