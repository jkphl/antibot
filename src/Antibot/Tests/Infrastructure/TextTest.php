<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Infrastructure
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

namespace Jkphl\Antibot\Tests\Infrastructure;

use Jkphl\Antibot\Infrastructure\Model\Text;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Text Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Infrastructure
 */
class TextTest extends AbstractTestBase
{
    /**
     * Test the character count
     *
     * @param string $string   String
     * @param int $expected    Expected number of characters
     *
     * @dataProvider lengthProvider
     */
    public function testLength(string $string, int $expected): void
    {
        $this->assertSame($expected, Text::length($string));
    }

    /**
     * Strings and their character counts
     *
     * @return array[] Test data
     */
    public function lengthProvider(): array
    {
        return [
            'empty'          => ['', 0],
            'ascii'          => ['Hello', 5],
            'umlauts'        => ['Grüße', 5],
            'emoji'          => ['Hi 👋', 4],
            'invalid UTF-8'  => ["Hello\xC3\x28", 7],
        ];
    }

    /**
     * Test the word count
     *
     * @param string $string String
     * @param int $expected  Expected number of words
     *
     * @dataProvider wordsProvider
     */
    public function testWords(string $string, int $expected): void
    {
        $this->assertSame($expected, Text::words($string));
    }

    /**
     * Strings and their word counts
     *
     * @return array[] Test data
     */
    public function wordsProvider(): array
    {
        return [
            'empty'                => ['', 0],
            'a sentence'           => ['Please call me back tomorrow', 5],
            'collapsed whitespace' => ["Please   call\n\tme", 3],
            'punctuation only'     => ['!!! ??? ...', 0],
            'hyphenated'           => ['E-Mail', 2],
            'umlauts and digits'   => ['Größe 42', 2],
            'CJK'                  => ['日本語 テスト', 2],
        ];
    }

    /**
     * Test the hyperlink count
     *
     * @param string $string String
     * @param int $expected  Expected number of hyperlinks
     *
     * @dataProvider linksProvider
     */
    public function testLinks(string $string, int $expected): void
    {
        $this->assertSame($expected, Text::links($string));
    }

    /**
     * Strings and their hyperlink counts
     *
     * @return array[] Test data
     */
    public function linksProvider(): array
    {
        return [
            'none'                => ['Please call me back tomorrow', 0],
            'a sentence with dot' => ['Thanks. Regards, John', 0],
            'one https link'      => ['See https://example.com for details', 1],
            'one www link'        => ['See www.example.com', 1],
            'mixed'               => ['https://a.example http://b.example www.c.example', 3],
            'BBCode'              => ['[url=https://example.com]here[/url]', 2],
            'HTML anchor'         => ['<a href="https://example.com">here</a>', 2],
            'an e-mail address'   => ['Write to john@example.com', 0],
        ];
    }

    /**
     * Test the normalization
     *
     * @param string $string   String
     * @param string $expected Expected normalization
     *
     * @dataProvider normalizeProvider
     */
    public function testNormalize(string $string, string $expected): void
    {
        $this->assertSame($expected, Text::normalize($string));
    }

    /**
     * Strings and their normalizations
     *
     * @return array[] Test data
     */
    public function normalizeProvider(): array
    {
        return [
            'casing'     => ['John DOE', 'john doe'],
            'whitespace' => ["  John\t\nDoe  ", 'john doe'],
            'empty'      => ['   ', ''],
        ];
    }
}
