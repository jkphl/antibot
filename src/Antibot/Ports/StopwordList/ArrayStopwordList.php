<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\StopwordList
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

namespace Jkphl\Antibot\Ports\StopwordList;

use Jkphl\Antibot\Ports\Contract\StopwordListInterface;

/**
 * Array Stopword List
 *
 * Covers small, static lists. Anything that has to be maintained while the application
 * is running belongs behind a list of your own.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\StopwordList
 */
class ArrayStopwordList implements StopwordListInterface
{
    /**
     * Stopwords
     *
     * @var string[]
     */
    protected $stopwords;

    /**
     * Constructor
     *
     * @param string[] $stopwords Stopwords
     */
    public function __construct(array $stopwords)
    {
        $this->stopwords = array_values(array_map('strval', $stopwords));
    }

    /**
     * Return the stopwords
     *
     * @return string[] Stopwords
     */
    public function getStopwords(): array
    {
        return $this->stopwords;
    }
}
