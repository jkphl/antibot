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

use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;

/**
 * Submission times of an armor
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
class SubmissionTimes
{
    /**
     * Validate submission times against their bounds
     *
     * The times are whole seconds. The minimum is at least its bound, the minimum for follow-ups at least its own, and
     * the maximum at most its bound and no less than either minimum. A missing minimum is the lowest one, a missing
     * minimum for follow-ups the minimum.
     *
     * @param array $times  Minimum, minimum for follow-ups and maximum, each a float or NULL except the maximum
     * @param int[] $bounds   Lowest minimum, lowest minimum for follow-ups and highest maximum
     *
     * @return int[] Minimum, minimum for follow-ups and maximum
     * @throws InvalidArgumentException If a time is no whole number of seconds or out of bounds
     */
    public static function validate(array $times, array $bounds): array
    {
        $times[0] = $times[0] ?? $bounds[0];
        $times[1] = $times[1] ?? $times[0];
        $problem  = self::getProblem($times, $bounds);
        if ($problem !== null) {
            throw new InvalidArgumentException(
                sprintf(InvalidArgumentException::INVALID_SUBMISSION_TIMES_STR, $problem),
                InvalidArgumentException::INVALID_SUBMISSION_TIMES
            );
        }

        return array_map('intval', $times);
    }

    /**
     * Return what is wrong with a set of submission times
     *
     * @param float[] $times  Minimum, minimum for follow-ups and maximum
     * @param int[] $bounds   Lowest minimum, lowest minimum for follow-ups and highest maximum
     *
     * @return string|null Problem (NULL if the times are valid)
     */
    protected static function getProblem(array $times, array $bounds): ?string
    {
        foreach ($times as $time) {
            if (floor($time) !== floatval($time)) {
                return 'times are whole seconds, ' . $time . ' is none';
            }
        }

        list($min, $minFollowUp, $max)           = $times;
        list($lowest, $lowestFollowUp, $highest) = $bounds;
        $checks                                  = [
            [$min >= $lowest, 'the minimum is at least ' . $lowest . 's'],
            [$minFollowUp >= $lowestFollowUp, 'the minimum for follow-ups is at least ' . $lowestFollowUp . 's'],
            [$max <= $highest, 'the maximum is at most ' . $highest . 's'],
            [($max >= $min) && ($max >= $minFollowUp), 'the maximum is no less than the minimums'],
        ];
        foreach ($checks as list($valid, $problem)) {
            if (!$valid) {
                return $problem;
            }
        }

        return null;
    }
}
