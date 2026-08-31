<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Contract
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

namespace Jkphl\Antibot\Ports\Contract;

/**
 * Expiring Store Interface
 *
 * A key / value store whose entries fall out after a given lifetime. Antibot uses it
 * for everything that must be remembered beyond a single request: bans and content
 * fingerprints. The library ships an in-memory implementation only — durable storage
 * is the integrator's responsibility.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Contract
 */
interface ExpiringStoreInterface
{
    /**
     * Test whether a key is currently present
     *
     * @param string $key Key
     *
     * @return bool Key is present and has not expired
     */
    public function has(string $key): bool;

    /**
     * Remember a key for a given lifetime
     *
     * @param string $key   Key
     * @param int $lifetime Lifetime in seconds
     */
    public function remember(string $key, int $lifetime): void;

    /**
     * Return the expiration timestamp of a key
     *
     * @param string $key Key
     *
     * @return int|null Expiration timestamp (NULL if the key is not present)
     */
    public function expiresAt(string $key): ?int;

    /**
     * Drop a key ahead of its expiration
     *
     * @param string $key Key
     */
    public function forget(string $key): void;
}
