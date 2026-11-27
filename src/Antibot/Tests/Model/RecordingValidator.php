<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Model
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

namespace Jkphl\Antibot\Tests\Model;

use Jkphl\Antibot\Domain\Antibot;
use Jkphl\Antibot\Infrastructure\Model\AbstractValidator;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Recording Validator
 *
 * Notes down that it ran, so that a test can assert in which order — and whether at
 * all — the validators of a chain were consulted.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Model
 */
class RecordingValidator extends AbstractValidator
{
    /**
     * Name
     *
     * @var string
     */
    protected $name;
    /**
     * Validation order position
     *
     * @var int
     */
    protected $position;
    /**
     * Exception to be thrown, if any
     *
     * @var \Throwable|null
     */
    protected $exception;
    /**
     * Names of the validators that ran, in order
     *
     * @var string[]
     */
    protected static $log = [];

    /**
     * Constructor
     *
     * @param string $name              Name
     * @param int $position             Validation order position
     * @param \Throwable|null $exception Exception to be thrown
     */
    public function __construct(string $name, int $position, ?\Throwable $exception = null)
    {
        $this->name      = $name;
        $this->position  = $position;
        $this->exception = $exception;
    }

    /**
     * Get the validation order position
     *
     * @return int Validation order position
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws \Throwable The configured exception
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        self::$log[] = $this->name;
        $antibot->getLogger()->debug('[' . $this->name . '] Validating a ' . $request->getMethod() . ' request');

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return true;
    }

    /**
     * Reset the log
     */
    public static function reset(): void
    {
        self::$log = [];
    }

    /**
     * Return the names of the validators that ran, in order
     *
     * @return string[] Validator names
     */
    public static function getLog(): array
    {
        return self::$log;
    }

    /**
     * Return all serializable properties
     *
     * The exception carries a stack trace and would make the signature depend on where
     * the test happens to live.
     *
     * @return string[] Serializable properties
     */
    public function __sleep()
    {
        return ['name', 'position'];
    }
}
