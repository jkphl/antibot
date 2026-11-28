<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Exceptions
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

namespace Jkphl\Antibot\Infrastructure\Exceptions;

use Jkphl\Antibot\Domain\Exceptions\ErrorException;

/**
 * Content Validation Exception
 *
 * Raised by the heuristics that look at what was actually typed into a form.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Exceptions
 */
class ContentValidationException extends ErrorException
{
    /**
     * Too few words
     *
     * @var string
     */
    const TOO_FEW_WORDS_STR = 'Parameter "%s" carries %s word(s), at least %s expected';
    /**
     * Too few words
     *
     * @var int
     */
    const TOO_FEW_WORDS = 1788177010;
    /**
     * Too many words
     *
     * @var string
     */
    const TOO_MANY_WORDS_STR = 'Parameter "%s" carries %s word(s), at most %s expected';
    /**
     * Too many words
     *
     * @var int
     */
    const TOO_MANY_WORDS = 1788177011;
    /**
     * Too short
     *
     * @var string
     */
    const TOO_SHORT_STR = 'Parameter "%s" carries %s character(s), at least %s expected';
    /**
     * Too short
     *
     * @var int
     */
    const TOO_SHORT = 1788177012;
    /**
     * Too long
     *
     * @var string
     */
    const TOO_LONG_STR = 'Parameter "%s" carries %s character(s), at most %s expected';
    /**
     * Too long
     *
     * @var int
     */
    const TOO_LONG = 1788177013;
    /**
     * Too many hyperlinks
     *
     * @var string
     */
    const TOO_MANY_LINKS_STR = 'Parameter "%s" carries %s hyperlink(s), at most %s expected';
    /**
     * Too many hyperlinks
     *
     * @var int
     */
    const TOO_MANY_LINKS = 1788177014;
    /**
     * Repeated value across several parameters
     *
     * @var string
     */
    const REPEATED_VALUE_STR = 'Parameters "%s" all carry the same value';
    /**
     * Repeated value across several parameters
     *
     * @var int
     */
    const REPEATED_VALUE = 1788177015;
    /**
     * Stopword
     *
     * @var string
     */
    const STOPWORD_STR = 'Parameter "%s" carries the stopword "%s"';
    /**
     * Stopword
     *
     * @var int
     */
    const STOPWORD = 1788177016;
    /**
     * Content accepted before
     *
     * @var string
     */
    const REPEATED_CONTENT_STR = 'The content was accepted before';
    /**
     * Content accepted before
     *
     * @var int
     */
    const REPEATED_CONTENT = 1795880345;
}
