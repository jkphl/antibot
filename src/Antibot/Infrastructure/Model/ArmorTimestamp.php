<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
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

namespace Jkphl\Antibot\Infrastructure\Model;

use Jkphl\Antibot\Infrastructure\Exceptions\HmacValidationException;

/**
 * Timestamp an armor carries
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
class ArmorTimestamp
{
    /**
     * Return the timestamp of submitted Antibot data
     *
     * @param array|null $data Antibot data
     *
     * @return int|null Timestamp (NULL if none was submitted)
     * @throws HmacValidationException If the timestamp is no number of seconds
     */
    public static function fromData(?array $data): ?int
    {
        $timestamp = $data['ts'] ?? null;
        if (($timestamp === null) || ($timestamp === '')) {
            return null;
        }

        // A timestamp that is no number of seconds cannot belong to an armor
        if ((!is_string($timestamp) && !is_int($timestamp)) || !ctype_digit(strval($timestamp))) {
            throw new HmacValidationException(
                HmacValidationException::INVALID_HMAC_STR,
                HmacValidationException::INVALID_HMAC
            );
        }

        return intval($timestamp);
    }
}
