<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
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

namespace Jkphl\Antibot\Tests\Ports;

use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Ports\LookupStrategy\ArrayLookupStrategy;
use Jkphl\Antibot\Ports\Validators\HmacValidator;
use Jkphl\Antibot\Ports\Validators\HoneypotValidator;
use Jkphl\Antibot\Ports\Validators\IpWhitelistValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Antibot Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class AntibotTest extends AbstractTestBase
{
    /**
     * Test the prefix
     */
    public function testPrefix(): void
    {
        $antibot = $this->createAntibot();
        $this->assertInstanceOf(Antibot::class, $antibot);
        $this->assertSame(Antibot::DEFAULT_PREFIX, $antibot->getPrefix());

        $randomPrefix = md5(microtime(true));
        $antibot->setPrefix($randomPrefix);
        $this->assertSame($randomPrefix, $antibot->getPrefix());
    }

    /**
     * Test that an empty prefix is refused
     */
    public function testEmptyPrefix(): void
    {
        $antibot = $this->createAntibot();
        $this->assertThrows(
            InvalidArgumentException::class,
            InvalidArgumentException::INVALID_PREFIX,
            function () use ($antibot) {
                $antibot->setPrefix('   ');
            }
        );
    }

    /**
     * Test that the prefix cannot be changed once the instance has been initialized
     */
    public function testPrefixIsImmutableAfterInitialization(): void
    {
        $antibot = $this->createAntibot();
        $antibot->validate($this->createGetRequest());

        $this->assertThrows(
            \Jkphl\Antibot\Domain\Exceptions\RuntimeException::class,
            \Jkphl\Antibot\Domain\Exceptions\RuntimeException::ANTIBOT_IMMUTABLE,
            function () use ($antibot) {
                $antibot->setPrefix('too-late');
            }
        );
    }

    /**
     * Test the validation with some basic validators
     */
    public function testValidation(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new IpWhitelistValidator(new ArrayLookupStrategy(['1.2.3.4'])));

        $result = $antibot->validate($this->createGetRequest());
        $this->assertTrue($result->isValid());
        $this->assertTrue($result->isWhitelisted());
    }

    /**
     * Test that the armor renders as HTML input elements
     */
    public function testArmorHtml(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HoneypotValidator(['email' => 'email']));

        $html = $antibot->armor($this->createGetRequest());
        $this->assertStringStartsWith('<input', $html);
        $this->assertStringContainsString('type="email"', $html);
        $this->assertStringContainsString($antibot->getParameterPrefix() . '[email]', $html);
    }

    /**
     * Test that the parameter prefix depends on the session
     */
    public function testParameterPrefixDependsOnSession(): void
    {
        $this->assertNotSame(
            $this->armoredPrefix('session-one', 'contact', ''),
            $this->armoredPrefix('session-two', 'contact', '')
        );
    }

    /**
     * Test that the parameter prefix depends on the form
     */
    public function testParameterPrefixDependsOnForm(): void
    {
        $this->assertNotSame(
            $this->armoredPrefix('session-one', 'contact', ''),
            $this->armoredPrefix('session-one', 'newsletter', '')
        );
    }

    /**
     * Test that the parameter prefix depends on the installation secret
     */
    public function testParameterPrefixDependsOnSecret(): void
    {
        $this->assertNotSame(
            $this->armoredPrefix('session-one', 'contact', ''),
            $this->armoredPrefix('session-one', 'contact', 'installation-secret')
        );
    }

    /**
     * Test that the parameter prefix depends on the validator configuration
     */
    public function testParameterPrefixDependsOnConfiguration(): void
    {
        $first = $this->createAntibot('shared-session', null, 'contact');
        $first->addValidator(new HoneypotValidator(['email' => 'email']));
        $first->armorInputs($this->createGetRequest());

        $second = $this->createAntibot('shared-session', null, 'contact');
        $second->addValidator(new HoneypotValidator(['phone' => 'tel']));
        $second->armorInputs($this->createGetRequest());

        $this->assertNotSame($first->getParameterPrefix(), $second->getParameterPrefix());
    }

    /**
     * Test that a blocked instance hands out an armor that cannot validate
     */
    public function testBlockedInstance(): void
    {
        $antibot = $this->createAntibot('blocked-session');
        $antibot->addValidator(new HmacValidator());
        $antibot->block();
        $this->assertTrue($antibot->isBlocked());

        $post   = $this->armorParams($antibot);
        $result = $antibot->validate($this->createGetRequest($post));
        $this->assertSingleError(
            \Jkphl\Antibot\Infrastructure\Exceptions\HmacValidationException::BLOCKED,
            $result
        );
    }

    /**
     * Arm an instance and return the resulting parameter prefix
     *
     * @param string $session Session
     * @param string $prefix  Form prefix
     * @param string $secret  Installation secret
     *
     * @return string Parameter prefix
     */
    protected function armoredPrefix(string $session, string $prefix, string $secret): string
    {
        $antibot = $this->createAntibot($session, null, $prefix);
        $antibot->setSecret($secret);
        $antibot->addValidator(new HmacValidator());
        $antibot->armorInputs($this->createGetRequest());

        return $antibot->getParameterPrefix();
    }
}
