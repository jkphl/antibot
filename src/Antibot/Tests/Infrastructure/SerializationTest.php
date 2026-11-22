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

use Jkphl\Antibot\Infrastructure\Exceptions\RuntimeException;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Jkphl\Antibot\Ports\LookupStrategy\ArrayLookupStrategy;
use Jkphl\Antibot\Ports\Store\ArrayExpiringStore;
use Jkphl\Antibot\Ports\StopwordList\ArrayStopwordList;
use Jkphl\Antibot\Ports\Validators\BanValidator;
use Jkphl\Antibot\Ports\Validators\HoneypotValidator;
use Jkphl\Antibot\Ports\Validators\IpBlacklistValidator;
use Jkphl\Antibot\Ports\Validators\ParameterStopwordValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;

/**
 * Serialization Test
 *
 * Antibot derives the names of its form fields from the serialized validator chain.
 * Anything that cannot be serialized takes the whole armor down with it, and anything
 * whose serialization wobbles between requests renames the fields of forms that are
 * already out there.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Infrastructure
 */
class SerializationTest extends AbstractTestBase
{
    /**
     * Test that a honeypot validator carrying a renderer stays serializable
     */
    public function testHoneypotValidatorWithRenderer(): void
    {
        $validator = new HoneypotValidator(
            ['email' => 'email'],
            function (InputElement $input, string $html) {
                return '<label hidden for="'
                    . $input->getAttributes()['name'] . '">' . $html . '</label>';
            }
        );

        $serialized = serialize($validator);
        $this->assertStringNotContainsString('label hidden', $serialized);
        $this->assertStringContainsString('honeypots', $serialized);
    }

    /**
     * Test that an input element carrying a renderer stays serializable
     */
    public function testInputElementWithRenderer(): void
    {
        $element = new InputElement(
            ['type' => 'hidden', 'name' => 'test', 'value' => ''],
            function (InputElement $input, string $html) {
                return count($input->getAttributes()) ? $html : '';
            }
        );

        $this->assertStringContainsString('attributes', serialize($element));
    }

    /**
     * Test that a lookup strategy is represented by its class name
     */
    public function testLookupStrategyIsOpaque(): void
    {
        $validator  = new IpBlacklistValidator(new ArrayLookupStrategy(['1.2.3.4']));
        $serialized = serialize($validator);

        $this->assertStringContainsString(ArrayLookupStrategy::class, $serialized);
        $this->assertStringNotContainsString('1.2.3.4', $serialized);
    }

    /**
     * Test that a store is represented by its class name
     */
    public function testStoreIsOpaque(): void
    {
        $store = new ArrayExpiringStore(new TestClock());
        $store->remember('ip:1.2.3.4', 3600);

        $serialized = serialize(new BanValidator($store));
        $this->assertStringContainsString(ArrayExpiringStore::class, $serialized);
        $this->assertStringNotContainsString('1.2.3.4', $serialized);
    }

    /**
     * Test that the contents of a lookup pool do not rename the form fields
     */
    public function testLookupContentsDoNotChangeTheSignature(): void
    {
        $this->assertSame(
            serialize(new IpBlacklistValidator(new ArrayLookupStrategy(['1.2.3.4']))),
            serialize(new IpBlacklistValidator(new ArrayLookupStrategy(['4.3.2.1', '5.6.7.8'])))
        );
    }

    /**
     * Test that restoring a lookup validator is refused
     */
    public function testLookupValidatorDeserializationIsRefused(): void
    {
        $serialized = serialize(new IpBlacklistValidator(new ArrayLookupStrategy(['1.2.3.4'])));
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::UNSUPPORTED_DESERIALIZATION,
            function () use ($serialized) {
                unserialize($serialized);
            }
        );
    }

    /**
     * Test that restoring a store backed validator is refused
     */
    public function testStoreValidatorDeserializationIsRefused(): void
    {
        $serialized = serialize(new BanValidator(new ArrayExpiringStore(new TestClock())));
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::UNSUPPORTED_DESERIALIZATION,
            function () use ($serialized) {
                unserialize($serialized);
            }
        );
    }

    /**
     * Test that a stopword list is represented by its class name
     */
    public function testStopwordListIsOpaque(): void
    {
        $serialized = serialize(new ParameterStopwordValidator(new ArrayStopwordList(['casino']), ['message']));

        $this->assertStringContainsString(ArrayStopwordList::class, $serialized);
        $this->assertStringNotContainsString('casino', $serialized);
    }

    /**
     * Test that editing the stopword list does not rename the form fields
     */
    public function testStopwordsDoNotChangeTheSignature(): void
    {
        $this->assertSame(
            serialize(new ParameterStopwordValidator(new ArrayStopwordList(['casino']), ['message'])),
            serialize(new ParameterStopwordValidator(new ArrayStopwordList(['poker', 'bitcoin']), ['message']))
        );
    }

    /**
     * Test that restoring a stopword validator is refused
     */
    public function testStopwordValidatorDeserializationIsRefused(): void
    {
        $serialized = serialize(new ParameterStopwordValidator(new ArrayStopwordList(['casino']), ['message']));
        $this->assertThrows(
            RuntimeException::class,
            RuntimeException::UNSUPPORTED_DESERIALIZATION,
            function () use ($serialized) {
                unserialize($serialized);
            }
        );
    }
}
