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

use Jkphl\Antibot\Infrastructure\Exceptions\ParameterSetValidationException;
use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Validators\HoneypotValidator;
use Jkphl\Antibot\Ports\Validators\ParameterSetValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Parameter Set Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ParameterSetValidatorTest extends AbstractTestBase
{
    /**
     * Announced parameter names
     *
     * @var string[]
     */
    const EXPECTED = ['name', 'email', 'message'];

    /**
     * Test that the announced set passes
     */
    public function testAnnouncedSet(): void
    {
        $result = $this->validate(['name' => 'John', 'email' => 'j@example.com', 'message' => 'Hello']);
        $this->assertTrue($result->isValid());
    }

    /**
     * Test that a partial set passes by default
     */
    public function testPartialSet(): void
    {
        $this->assertTrue($this->validate(['name' => 'John'])->isValid());
    }

    /**
     * Test that an unannounced parameter is refused
     */
    public function testUnexpectedParameter(): void
    {
        $result = $this->validate(['name' => 'John', 'website' => 'https://example.com']);
        $this->assertSingleError(ParameterSetValidationException::UNEXPECTED_PARAMETER, $result);
    }

    /**
     * Test that unannounced parameters can be tolerated
     */
    public function testToleratedUnexpectedParameter(): void
    {
        $antibot   = $this->createAntibot();
        $validator = new ParameterSetValidator(self::EXPECTED);
        $antibot->addValidator($validator->tolerateUnexpected());

        $request = $this->createPostRequest(['name' => 'John', 'website' => 'https://example.com']);
        $this->assertTrue($antibot->validate($request)->isValid());
    }

    /**
     * Test that a missing parameter is refused when a complete set is demanded
     */
    public function testMissingParameter(): void
    {
        $antibot   = $this->createAntibot();
        $validator = new ParameterSetValidator(self::EXPECTED);
        $antibot->addValidator($validator->requireComplete());

        $request = $this->createPostRequest(['name' => 'John']);
        $this->assertSingleError(
            ParameterSetValidationException::MISSING_PARAMETER,
            $antibot->validate($request)
        );
    }

    /**
     * Test that Antibot's own parameter never counts as unexpected
     */
    public function testOwnParameterIsNotUnexpected(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new HoneypotValidator(['website' => 'url']));
        $antibot->addValidator(new ParameterSetValidator(self::EXPECTED));

        $post         = $this->armorParams($antibot);
        $post['name'] = 'John';

        $this->assertTrue($antibot->validate($this->createPostRequest($post))->isValid());
    }

    /**
     * Test that a scope is descended into
     */
    public function testScopedSet(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterSetValidator(self::EXPECTED, ParameterSetValidator::POST, 'contact'));

        $request = $this->createPostRequest(['contact' => ['name' => 'John', 'website' => 'https://example.com']]);
        $this->assertSingleError(
            ParameterSetValidationException::UNEXPECTED_PARAMETER,
            $antibot->validate($request)
        );
    }

    /**
     * Test that nested names compare as paths: an enclosing name covers its values, a nested one must be sent itself
     */
    public function testNestedNames(): void
    {
        $nested   = ['name', 'address[city]', 'tags'];
        $complete = function () use ($nested): ParameterSetValidator {
            return (new ParameterSetValidator($nested, ParameterSetValidator::POST, 'signup'))->requireComplete();
        };

        $antibot = $this->createAntibot();
        $antibot->addValidator($complete());
        $request = $this->createPostRequest(['signup' => [
            'name'    => 'Ada',
            'address' => ['city' => 'Nuremberg'],
            'tags'    => ['a11y', 'css'],
        ]]);
        $this->assertTrue($antibot->validate($request)->isValid());

        $antibot = $this->createAntibot();
        $antibot->addValidator($complete());
        $request = $this->createPostRequest(['signup' => [
            'name'    => 'Ada',
            'address' => ['city' => 'Nuremberg', 'street' => 'Main'],
            'tags'    => ['a11y'],
        ]]);
        $this->assertSingleError(
            ParameterSetValidationException::UNEXPECTED_PARAMETER,
            $antibot->validate($request)
        );

        // A value in place of "address[city]" is unexpected, and the city missing
        $request = $this->createPostRequest(['signup' => ['name' => 'Ada', 'address' => 'Nuremberg', 'tags' => ['x']]]);
        $antibot = $this->createAntibot();
        $antibot->addValidator($complete());
        $this->assertSingleError(ParameterSetValidationException::UNEXPECTED_PARAMETER, $antibot->validate($request));

        $antibot = $this->createAntibot();
        $antibot->addValidator($complete()->tolerateUnexpected());
        $this->assertSingleError(ParameterSetValidationException::MISSING_PARAMETER, $antibot->validate($request));
    }

    /**
     * Test that an absent scope is not judged
     */
    public function testAbsentScope(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterSetValidator(self::EXPECTED, ParameterSetValidator::POST, 'contact'));

        $this->assertTrue($antibot->validate($this->createPostRequest(['name' => 'John']))->isValid());
    }

    /**
     * Test that an empty submission is not judged
     */
    public function testEmptySubmission(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterSetValidator(self::EXPECTED));

        $this->assertTrue($antibot->validate($this->createPostRequest())->isValid());
    }

    /**
     * Validate a set of parameters
     *
     * @param array $params Parameters
     *
     * @return \Jkphl\Antibot\Domain\Contract\ValidationResultInterface Validation result
     */
    protected function validate(array $params)
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterSetValidator(self::EXPECTED));

        return $antibot->validate($this->createPostRequest($params));
    }
}
