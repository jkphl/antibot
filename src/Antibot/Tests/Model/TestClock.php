<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Model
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

namespace Jkphl\Antibot\Tests\Model;

use Jkphl\Antibot\Ports\Contract\ClockInterface;

/**
 * Test Clock
 *
 * Lets a test move through the submission window instead of waiting it out, which also
 * makes the boundaries themselves testable — the second before a limit and the second
 * after it are a coin toss for a test built on sleep().
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Model
 */
class TestClock implements ClockInterface
{
    /**
     * Current timestamp
     *
     * @var int
     */
    protected $now;

    /**
     * Constructor
     *
     * @param int|null $now Initial timestamp
     */
    public function __construct(?int $now = null)
    {
        $this->now = ($now === null) ? 1700000000 : $now;
    }

    /**
     * Return the current time as a Unix timestamp
     *
     * @return int Current Unix timestamp
     */
    public function now(): int
    {
        return $this->now;
    }

    /**
     * Move the clock forward
     *
     * @param int $seconds Seconds
     *
     * @return self Self reference
     */
    public function advance(int $seconds): self
    {
        $this->now += $seconds;

        return $this;
    }

    /**
     * Set the clock to a given timestamp
     *
     * @param int $now Timestamp
     *
     * @return self Self reference
     */
    public function setNow(int $now): self
    {
        $this->now = $now;

        return $this;
    }
}
