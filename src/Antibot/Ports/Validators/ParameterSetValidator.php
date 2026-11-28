<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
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

namespace Jkphl\Antibot\Ports\Validators;

use Jkphl\Antibot\Domain\Antibot;
use Jkphl\Antibot\Infrastructure\Exceptions\ParameterSetValidationException;
use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Infrastructure\Validators\AbstractParameterValidator;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Parameter Set Validator
 *
 * Compares the field names a submission actually carries against the ones the form
 * hands out. A browser submits exactly what it was given; bots routinely add fields of
 * their own or drop the ones they have no answer for.
 *
 * Antibot's own scoped parameter is recognized and never counts as unexpected. Whatever
 * else the surrounding framework adds — state, page counters, tokens — has to be named
 * here, or unexpected parameters must be tolerated.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class ParameterSetValidator extends AbstractParameterValidator
{
    /**
     * Expected parameter names
     *
     * @var string[]
     */
    protected $expected;
    /**
     * Scope the expected names live in
     *
     * @var ParameterPath|null
     */
    protected $scope = null;
    /**
     * Unexpected parameters are tolerated
     *
     * @var bool
     */
    protected $tolerateUnexpected = false;
    /**
     * Every expected parameter must be present
     *
     * @var bool
     */
    protected $requireComplete = false;
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 40;

    /**
     * Constructor
     *
     * @param string[] $expected Expected parameter names
     * @param string $source     Parameter source
     * @param string|string[]|null $scope Scope the expected names live in
     */
    public function __construct(array $expected, string $source = self::POST, $scope = null)
    {
        $this->expected = array_values(array_unique(array_map(function ($name): string {
            return strval(new ParameterPath($name));
        }, $expected)));
        $this->source   = $source;
        $this->scope    = ($scope === null) ? null : new ParameterPath($scope);
    }

    /**
     * Tolerate parameters that were not announced
     *
     * @return self Self reference
     */
    public function tolerateUnexpected(): self
    {
        $this->tolerateUnexpected = true;

        return $this;
    }

    /**
     * Demand that every expected parameter is present
     *
     * @return self Self reference
     */
    public function requireComplete(): self
    {
        $this->requireComplete = true;

        return $this;
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws ParameterSetValidationException If the parameter set does not match
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $submitted = $this->getSubmittedNames($request, $antibot);

        // Nothing was submitted within the scope: This is not a submission to judge
        if ($submitted === null) {
            return true;
        }

        if (!$this->tolerateUnexpected) {
            $this->assertNoUnexpected($submitted, $antibot);
        }

        if ($this->requireComplete) {
            $this->assertComplete($submitted, $antibot);
        }

        return true;
    }

    /**
     * Return the submitted parameter names within the configured scope
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return string[]|null Submitted parameter names (NULL if the scope is absent)
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    protected function getSubmittedNames(ServerRequestInterface $request, Antibot $antibot): ?array
    {
        $params = $this->getParams($request);

        // Descend into the configured scope
        if ($this->scope !== null) {
            foreach ($this->scope->getSegments() as $segment) {
                if (!is_array($params) || !array_key_exists($segment, $params)) {
                    return null;
                }

                $params = $params[$segment];
            }
        }

        if (!is_array($params) || !count($params)) {
            return null;
        }

        // Antibot's own parameter is part of the armor, never of the announced set
        unset($params[$antibot->getParameterPrefix()]);

        return self::flatten($params, []);
    }

    /**
     * Return the names of the values in a list of parameters, nested ones in brackets such as "address[city]"
     *
     * @param array $params  Parameters
     * @param string[] $path Names of the enclosing parameters
     *
     * @return string[] Names
     */
    protected static function flatten(array $params, array $path): array
    {
        $names = [];
        foreach ($params as $name => $value) {
            $segments = array_merge($path, [strval($name)]);
            $names    = (is_array($value) && count($value))
                ? array_merge($names, self::flatten($value, $segments))
                : array_merge($names, [strval(new ParameterPath($segments))]);
        }

        return $names;
    }

    /**
     * Return whether an announced name covers a submitted one: the same, or one of its enclosing parameters
     *
     * @param string $expected  Announced name
     * @param string $submitted Submitted name
     *
     * @return bool
     */
    protected static function covers(string $expected, string $submitted): bool
    {
        return ($expected === $submitted) || (strpos($submitted, $expected . '[') === 0);
    }

    /**
     * Assert that no unannounced parameter was submitted
     *
     * @param string[] $submitted Submitted parameter names
     * @param Antibot $antibot    Antibot instance
     *
     * @throws ParameterSetValidationException If an unexpected parameter was submitted
     */
    protected function assertNoUnexpected(array $submitted, Antibot $antibot): void
    {
        $unexpected = array_filter($submitted, function (string $name): bool {
            foreach ($this->expected as $expected) {
                if (self::covers($expected, $name)) {
                    return false;
                }
            }

            return true;
        });
        if (!count($unexpected)) {
            return;
        }

        $message = sprintf(ParameterSetValidationException::UNEXPECTED_PARAMETER_STR, implode('", "', $unexpected));
        $antibot->getLogger()->debug('[PSET] ' . $message);

        throw new ParameterSetValidationException(
            $message,
            ParameterSetValidationException::UNEXPECTED_PARAMETER
        );
    }

    /**
     * Assert that every announced parameter was submitted
     *
     * @param string[] $submitted Submitted parameter names
     * @param Antibot $antibot    Antibot instance
     *
     * @throws ParameterSetValidationException If an expected parameter is missing
     */
    protected function assertComplete(array $submitted, Antibot $antibot): void
    {
        $missing = array_filter($this->expected, function (string $expected) use ($submitted): bool {
            foreach ($submitted as $name) {
                if (self::covers($expected, $name)) {
                    return false;
                }
            }

            return true;
        });
        if (!count($missing)) {
            return;
        }

        $message = sprintf(ParameterSetValidationException::MISSING_PARAMETER_STR, implode('", "', $missing));
        $antibot->getLogger()->debug('[PSET] ' . $message);

        throw new ParameterSetValidationException(
            $message,
            ParameterSetValidationException::MISSING_PARAMETER
        );
    }
}
