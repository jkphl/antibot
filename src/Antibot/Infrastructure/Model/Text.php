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

/**
 * Unicode aware text measurements
 *
 * Implemented on top of PCRE's UTF-8 mode so that the library keeps working without
 * the mbstring extension.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
class Text
{
    /**
     * Patterns considered to introduce a hyperlink
     *
     * @var string
     */
    const LINK_PATTERN = '%(?:[a-z][a-z0-9+.-]*://|www\.|\[url|<a\s[^>]*href)%i';

    /**
     * Return the number of characters in a string
     *
     * @param string $string String
     *
     * @return int Number of characters
     */
    public static function length(string $string): int
    {
        $length = preg_match_all('/./us', $string);

        // Fall back to the byte count if the string is not valid UTF-8
        return ($length === false) ? strlen($string) : $length;
    }

    /**
     * Return the number of words in a string
     *
     * A word is a run of letters, digits or marks. Punctuation, emoji and whitespace
     * do not count, so neither "!!!!!" nor "... ... ..." passes for content.
     *
     * @param string $string String
     *
     * @return int Number of words
     */
    public static function words(string $string): int
    {
        $words = preg_match_all('/[\p{L}\p{N}\p{M}]+/u', $string);

        return ($words === false) ? 0 : $words;
    }

    /**
     * Return the number of hyperlinks in a string
     *
     * @param string $string String
     *
     * @return int Number of hyperlinks
     */
    public static function links(string $string): int
    {
        $links = preg_match_all(self::LINK_PATTERN, $string);

        return ($links === false) ? 0 : $links;
    }

    /**
     * Normalize a string for comparison
     *
     * Collapses whitespace, strips the casing and trims — so that "John  DOE" and
     * "john doe" are recognized as the same value.
     *
     * @param string $string String
     *
     * @return string Normalized string
     */
    public static function normalize(string $string): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', $string);

        return trim(strtolower(($collapsed === null) ? $string : $collapsed));
    }
}
