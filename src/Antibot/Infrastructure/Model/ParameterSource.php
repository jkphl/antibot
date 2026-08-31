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

use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Parameter Source
 *
 * Reads the parameters of the surrounding form — as opposed to Antibot's own, scoped
 * ones, which the Antibot instance hands out itself.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
class ParameterSource
{
    /**
     * Query parameters
     *
     * @var string
     */
    const GET = 'GET';
    /**
     * Parsed request body
     *
     * @var string
     */
    const POST = 'POST';
    /**
     * Query parameters and parsed request body, the latter taking precedence
     *
     * @var string
     */
    const BOTH = 'BOTH';

    /**
     * Extract the parameters of a request
     *
     * @param ServerRequestInterface $request Request
     * @param string $type                    Parameter source
     *
     * @return array Parameters
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public static function extract(ServerRequestInterface $request, string $type): array
    {
        switch ($type) {
            case self::GET:
                return (array)$request->getQueryParams();
            case self::POST:
                return (array)$request->getParsedBody();
            case self::BOTH:
                return array_replace_recursive(
                    (array)$request->getQueryParams(),
                    (array)$request->getParsedBody()
                );
        }

        throw new InvalidArgumentException(
            sprintf(InvalidArgumentException::INVALID_PARAMETER_TYPE_STR, $type),
            InvalidArgumentException::INVALID_PARAMETER_TYPE
        );
    }
}
