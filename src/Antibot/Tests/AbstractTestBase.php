<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests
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

namespace Jkphl\Antibot\Tests;

use Jkphl\Antibot\Domain\Contract\ValidationResultInterface;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Jkphl\Antibot\Ports\Antibot;
use Jkphl\Antibot\Ports\Contract\ClockInterface;
use Jkphl\Antibot\Tests\Model\TestClock;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Abstract PHPUnit Test Base
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests
 */
abstract class AbstractTestBase extends TestCase
{
    /**
     * Default server parameters
     *
     * @var string[]
     */
    const SERVER = ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '1.2.3.4'];
    /**
     * Default session
     *
     * A fixed value on purpose: The HMAC depends on it, and a failure that cannot be
     * reproduced is only half a finding.
     *
     * @var string
     */
    const SESSION = 'test-session';

    /**
     * Create and return a server request
     *
     * @param array $server $_SERVER data
     * @param array $get    $_GET data
     * @param array $post   $_POST data
     *
     * @return ServerRequestInterface Server request
     */
    protected function createRequest(array $server, array $get = [], array $post = []): ServerRequestInterface
    {
        $psr17Factory = new Psr17Factory();
        $creator      = new ServerRequestCreator(
            $psr17Factory, // ServerRequestFactory
            $psr17Factory, // UriFactory
            $psr17Factory, // UploadedFileFactory
            $psr17Factory  // StreamFactory
        );

        return $creator->fromArrays(
            $server, // $_SERVER
            [], // Headers
            [], // Cookies
            $get, // GET
            $post, // POST
            [], // FILES
            null // Body
        );
    }

    /**
     * Create a GET request with the default server parameters
     *
     * @param array $post Post data
     *
     * @return ServerRequestInterface Server request
     */
    protected function createGetRequest(array $post = []): ServerRequestInterface
    {
        return $this->createRequest(self::SERVER, [], $post);
    }

    /**
     * Create a POST request with the default server parameters
     *
     * @param array $post Post data
     *
     * @return ServerRequestInterface Server request
     */
    protected function createPostRequest(array $post = []): ServerRequestInterface
    {
        return $this->createRequest(['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '1.2.3.4'], [], $post);
    }

    /**
     * Create an Antibot instance
     *
     * The logger is silent by default: A test that wants to know why something failed
     * asserts on the validation result, not on the console.
     *
     * @param string|null $session       Session-persistent unique ID
     * @param ClockInterface|null $clock Clock
     * @param string|null $prefix        Prefix
     *
     * @return Antibot Antibot instance
     */
    protected function createAntibot(
        ?string $session = null,
        ?ClockInterface $clock = null,
        ?string $prefix = null
    ): Antibot {
        $antibot = new Antibot(
            ($session === null) ? self::SESSION : $session,
            ($prefix === null) ? Antibot::DEFAULT_PREFIX : $prefix
        );
        $antibot->setClock(($clock === null) ? new TestClock() : $clock);

        return $antibot;
    }

    /**
     * Attach a capturing logger to an Antibot instance
     *
     * @param Antibot $antibot Antibot instance
     *
     * @return TestHandler Log handler
     */
    protected function captureLog(Antibot $antibot): TestHandler
    {
        $handler = new TestHandler();
        $logger  = new Logger('ANTIBOT');
        $logger->pushHandler($handler);
        $antibot->setLogger($logger);

        return $handler;
    }

    /**
     * Translate armor input elements to GET / POST parameters
     *
     * @param InputElement[] $armor Armor input elements
     *
     * @return array GET / POST Parameters
     */
    protected function getArmorParams(array $armor): array
    {
        // Prepare the second call
        $params = [];
        foreach ($armor as $input) {
            $inputAttrs                  = $input->getAttributes();
            $params[$inputAttrs['name']] = $inputAttrs['value'];
        }
        parse_str(http_build_query($params), $params);

        return $params;
    }

    /**
     * Arm an Antibot instance and return the resulting parameters
     *
     * @param Antibot $antibot                     Antibot instance
     * @param ServerRequestInterface|null $request Request to arm for
     *
     * @return array Armor parameters
     */
    protected function armorParams(Antibot $antibot, ?ServerRequestInterface $request = null): array
    {
        $request = ($request === null) ? $this->createGetRequest() : $request;

        return $this->getArmorParams($antibot->armorInputs($request));
    }

    /**
     * Assert that a validation result carries exactly one error of a given code
     *
     * @param int $code                          Expected error code
     * @param ValidationResultInterface $result  Validation result
     */
    protected function assertSingleError(int $code, ValidationResultInterface $result): void
    {
        $this->assertTrue($result->isFailed(), 'The validation result was expected to have failed');
        $errors = $result->getErrors();
        $this->assertCount(1, $errors);
        $this->assertSame($code, $errors[0]->getCode());
    }

    /**
     * Assert that a callable throws a particular exception
     *
     * Unlike expectException(), this pins the expectation to a single call, so a test
     * cannot pass because an earlier, unrelated step threw the very same exception.
     *
     * @param string $class      Expected exception class
     * @param int|null $code     Expected exception code
     * @param callable $callable Callable
     */
    protected function assertThrows(string $class, ?int $code, callable $callable): void
    {
        try {
            $callable();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);
            if ($code !== null) {
                $this->assertSame($code, $e->getCode());
            }

            return;
        }

        $this->fail('Expected ' . $class . ', but nothing was thrown');
    }
}
