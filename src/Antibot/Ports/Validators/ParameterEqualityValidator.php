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
use Jkphl\Antibot\Infrastructure\Exceptions\ContentValidationException;
use Jkphl\Antibot\Infrastructure\Model\Text;
use Jkphl\Antibot\Infrastructure\Validators\AbstractParameterValidator;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Parameter Equality Validator
 *
 * Refuses submissions in which several distinct fields carry one and the same value.
 * Bots that fill every input they find with the same string — name, subject and
 * message all reading "cheap-pills" — give themselves away here, while a human filling
 * a form has no reason to repeat himself across unrelated fields.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class ParameterEqualityValidator extends AbstractParameterValidator
{
    /**
     * Parameter paths
     *
     * @var \Jkphl\Antibot\Infrastructure\Model\ParameterPath[]
     */
    protected $paths;
    /**
     * Number of identical values tolerated
     *
     * @var int
     */
    protected $tolerance;
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 62;

    /**
     * Constructor
     *
     * @param array $parameters Parameter addresses to compare
     * @param int $tolerance    Number of parameters that may share a value, at least 1
     * @param string $source    Parameter source
     *
     * @throws InvalidArgumentException If the tolerance is less than 1
     */
    public function __construct(array $parameters, int $tolerance = 1, string $source = self::BOTH)
    {
        $this->paths     = self::toPaths($parameters);
        if ($tolerance < 1) {
            throw new InvalidArgumentException(
                sprintf(InvalidArgumentException::INVALID_LIMIT_STR, $tolerance, 'tolerance', 'at least 1'),
                InvalidArgumentException::INVALID_LIMIT
            );
        }

        $this->tolerance = $tolerance;
        $this->source    = $source;
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws ContentValidationException If too many parameters share a value
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $occurrences = $this->collectOccurrences($this->getParams($request));

        foreach ($occurrences as $parameters) {
            if (count($parameters) <= $this->tolerance) {
                continue;
            }

            $message = sprintf(ContentValidationException::REPEATED_VALUE_STR, implode('", "', $parameters));
            $antibot->getLogger()->debug('[EQAL] ' . $message);

            throw new ContentValidationException($message, ContentValidationException::REPEATED_VALUE);
        }

        return true;
    }

    /**
     * Group the configured parameters by their normalized value
     *
     * @param array $params Parameters
     *
     * @return array[] Parameter addresses, indexed by normalized value
     */
    protected function collectOccurrences(array $params): array
    {
        $occurrences = [];
        foreach ($this->paths as $path) {
            $value = $path->resolve($params);

            // Empty fields carry no signal — several of them are the norm, not a sign
            if (($value === null) || !strlen(trim($value))) {
                continue;
            }

            $occurrences[Text::normalize($value)][] = strval($path);
        }

        return $occurrences;
    }
}
