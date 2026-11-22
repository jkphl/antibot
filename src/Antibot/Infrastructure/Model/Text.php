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
     * A character that belongs to a word
     *
     * @var string
     */
    const WORD_CHARACTER = '[\p{L}\p{N}\p{M}]';
    /**
     * Wildcard within a term
     *
     * @var string
     */
    const WILDCARD = '*';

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

    /**
     * Return the first of a number of terms that a string contains
     *
     * Terms are matched as described for containsTerm().
     *
     * @param string $string  String
     * @param string[] $terms Terms
     *
     * @return string|null First contained term
     */
    public static function findTerm(string $string, array $terms): ?string
    {
        foreach ($terms as $term) {
            $term = trim(strval($term));
            if (self::containsTerm($string, $term)) {
                return $term;
            }
        }

        return null;
    }

    /**
     * Test whether a string contains a term
     *
     * A term is a word or a phrase. It matches whole words only, so "sex" does not
     * catch "Sussex", and it ignores casing, Unicode included. The words of a phrase
     * may be separated by any whitespace. A `*` stands for any number of further word
     * characters, so "casino*" also catches "casinos". A term without a single literal
     * character matches nothing — it would otherwise match everything.
     *
     * A string that is not valid UTF-8 cannot be matched by word. It is searched for
     * every literal part of the term instead, regardless of word boundaries, which errs
     * on the side of a hit: invalid UTF-8 is not what a browser submits.
     *
     * @param string $string String
     * @param string $term   Term
     *
     * @return bool String contains the term
     */
    public static function containsTerm(string $string, string $term): bool
    {
        $words    = preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY);
        $literals = empty($words) ? [] : self::literals($words);
        if (empty($literals)) {
            return false;
        }

        $match = preg_match(self::termPattern($words), $string);
        if ($match === false) {
            return self::containsAll($string, $literals);
        }

        return $match === 1;
    }

    /**
     * Return the literal parts of the words of a term
     *
     * @param string[] $words Words
     *
     * @return string[] Literal parts
     */
    protected static function literals(array $words): array
    {
        $literals = [];
        foreach ($words as $word) {
            foreach (explode(self::WILDCARD, $word) as $literal) {
                if ($literal !== '') {
                    $literals[] = $literal;
                }
            }
        }

        return $literals;
    }

    /**
     * Return the pattern matching the words of a term
     *
     * @param string[] $words Words
     *
     * @return string Pattern
     */
    protected static function termPattern(array $words): string
    {
        $wildcard = preg_quote(self::WILDCARD, '/');
        $quoted   = array_map(
            function (string $word) use ($wildcard): string {
                return str_replace($wildcard, self::WORD_CHARACTER . '*', preg_quote($word, '/'));
            },
            $words
        );

        return '/(?<!' . self::WORD_CHARACTER . ')' . implode('\s+', $quoted)
            . '(?!' . self::WORD_CHARACTER . ')/iu';
    }

    /**
     * Test whether a string contains all of a number of literals, ignoring ASCII casing
     *
     * @param string $string    String
     * @param string[] $literals Literals
     *
     * @return bool String contains all literals
     */
    protected static function containsAll(string $string, array $literals): bool
    {
        foreach ($literals as $literal) {
            if (stripos($string, $literal) === false) {
                return false;
            }
        }

        return true;
    }
}
