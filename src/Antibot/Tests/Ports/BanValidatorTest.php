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

use Jkphl\Antibot\Ports\Store\ArrayExpiringStore;
use Jkphl\Antibot\Ports\Validators\BanValidator;
use Jkphl\Antibot\Ports\Validators\HmacValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;
use Jkphl\Antibot\Tests\Model\TestClock;

/**
 * Ban Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class BanValidatorTest extends AbstractTestBase
{
    /**
     * Test the subject key of a client address
     */
    public function testIpSubjectKey(): void
    {
        $validator = new BanValidator(new ArrayExpiringStore(new TestClock()));
        $this->assertSame('ip:1.2.3.4', $validator->getSubjectKey($this->createGetRequest()));
    }

    /**
     * Test the subject key of a form parameter
     */
    public function testParameterSubjectKey(): void
    {
        $validator = new BanValidator(new ArrayExpiringStore(new TestClock()), 'email');
        $request   = $this->createPostRequest(['email' => '  John@Example.COM ']);

        $this->assertSame('param:email:john@example.com', $validator->getSubjectKey($request));
    }

    /**
     * Test that an unknown subject yields no key
     */
    public function testUnknownSubject(): void
    {
        $validator = new BanValidator(new ArrayExpiringStore(new TestClock()), 'email');
        $this->assertNull($validator->getSubjectKey($this->createPostRequest()));
    }

    /**
     * Test that an unbanned subject passes
     */
    public function testUnbannedSubject(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new BanValidator(new ArrayExpiringStore(new TestClock())));

        $this->assertTrue($antibot->validate($this->createGetRequest())->isValid());
    }

    /**
     * Test that a banned address is refused
     */
    public function testBannedAddress(): void
    {
        $store = new ArrayExpiringStore(new TestClock());
        $store->remember('ip:1.2.3.4', 3600);

        $antibot = $this->createAntibot();
        $antibot->addValidator(new BanValidator($store));

        $result = $antibot->validate($this->createGetRequest());
        $this->assertFalse($result->isValid());
        $this->assertTrue($result->isBlacklisted());
        $this->assertSame(['ip:1.2.3.4'], $result->getBlacklists());
    }

    /**
     * Test that a ban expires
     */
    public function testExpiringBan(): void
    {
        $clock = new TestClock();
        $store = new ArrayExpiringStore($clock);
        $store->remember('ip:1.2.3.4', 3600);

        $antibot = $this->createAntibot(null, $clock);
        $antibot->addValidator(new BanValidator($store));
        $this->assertFalse($antibot->validate($this->createGetRequest())->isValid());

        $clock->advance(3600);
        $this->assertTrue($antibot->validate($this->createGetRequest())->isValid());
    }

    /**
     * Test that a banned subject is not handed a usable armor either
     */
    public function testBannedSubjectGetsBlockedArmor(): void
    {
        $clock = new TestClock();
        $store = new ArrayExpiringStore($clock);
        $store->remember('ip:1.2.3.4', 3600);

        $antibot = $this->createAntibot(null, $clock);
        $antibot->addValidator(new BanValidator($store));
        $antibot->addValidator(new HmacValidator());

        // The armor is created after validation has run and found the ban
        $request = $this->createGetRequest();
        $antibot->validate($request);
        $this->assertTrue($antibot->isBlocked());

        // Even once the ban has expired, that armor stays worthless
        $post = $this->armorParams($antibot, $request);
        $clock->advance(3600);
        $lifted = $this->createAntibot(null, $clock);
        $lifted->addValidator(new BanValidator($store));
        $lifted->addValidator(new HmacValidator());

        $result = $lifted->validate($this->createGetRequest($post));
        $this->assertFalse($result->isValid());
    }
}
