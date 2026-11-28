<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Exceptions
 * @author     Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @copyright  Copyright © 2020 Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @license    http://opensource.org/licenses/MIT The MIT License (MIT)
 */

/***********************************************************************************
 *  The MIT License (MIT)
 *
 *  Copyright © 2020 Joschi Kuphal <joschi@kuphal.net>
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

namespace Jkphl\Antibot\Infrastructure\Exceptions;

use Jkphl\Antibot\Domain\Exceptions\ErrorException;

/**
 * HMAC Validation Exception
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Exceptions
 */
class HmacValidationException extends ErrorException
{
    /**
     * Invalid request method order
     *
     * @var string
     */
    const INVALID_REQUEST_METHOD_ORDER_STR = 'Invalid request method order';
    /**
     * Invalid request method order
     *
     * @var int
     */
    const INVALID_REQUEST_METHOD_ORDER = 1544292604;
    /**
     * Invalid request timing
     *
     * @var string
     */
    const INVALID_REQUEST_TIMING_STR = 'Invalid request timing';
    /**
     * Invalid request timing
     *
     * @var int
     */
    const INVALID_REQUEST_TIMING = 1544292684;
    /**
     * Blocked armor
     *
     * @var string
     */
    const BLOCKED_STR = 'The armor of this form was issued in a blocked state';
    /**
     * Blocked armor
     *
     * @var int
     */
    const BLOCKED = 1788177030;
    /**
     * HMAC does not match the submitted timestamp
     *
     * @var string
     */
    const INVALID_HMAC_STR = 'The HMAC does not match the submitted timestamp';
    /**
     * HMAC does not match the submitted timestamp
     *
     * @var int
     */
    const INVALID_HMAC = 1788177031;
    /**
     * Genuine armor submitted before its minimum time
     *
     * @var string
     */
    const TOO_EARLY_STR = 'The form was submitted before its minimum time';
    /**
     * Genuine armor submitted before its minimum time
     *
     * @var int
     */
    const TOO_EARLY = 1795880340;
    /**
     * Genuine armor submitted after its maximum time
     *
     * @var string
     */
    const EXPIRED_STR = 'The armor of this form has expired';
    /**
     * Genuine armor submitted after its maximum time
     *
     * @var int
     */
    const EXPIRED = 1795880341;
    /**
     * Armor of the same form under another signature
     *
     * @var string
     */
    const STALE_STR = 'The armor belongs to another session or configuration of this form';
    /**
     * Armor of the same form under another signature
     *
     * @var int
     */
    const STALE = 1795880342;
    /**
     * Armor without an HMAC
     *
     * @var string
     */
    const MISSING_HMAC_STR = 'The armor carries no HMAC';
    /**
     * Armor without an HMAC
     *
     * @var int
     */
    const MISSING_HMAC = 1795880343;
}
