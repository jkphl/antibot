<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Validators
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

namespace Jkphl\Antibot\Infrastructure\Validators;

use Jkphl\Antibot\Infrastructure\Model\AbstractValidator;
use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Infrastructure\Model\ParameterSource;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Abstract Parameter Validator
 *
 * Base for all validators that judge the parameters of the surrounding form.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Validators
 */
abstract class AbstractParameterValidator extends AbstractValidator
{
    /**
     * Parameter source
     *
     * @var string
     */
    protected $source;
    /**
     * Query parameters
     *
     * @var string
     */
    const GET = ParameterSource::GET;
    /**
     * Parsed request body
     *
     * @var string
     */
    const POST = ParameterSource::POST;
    /**
     * Query parameters and parsed request body
     *
     * @var string
     */
    const BOTH = ParameterSource::BOTH;

    /**
     * Return the parameters of a request
     *
     * @param ServerRequestInterface $request Request
     *
     * @return array Parameters
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    protected function getParams(ServerRequestInterface $request): array
    {
        return ParameterSource::extract($request, $this->source);
    }

    /**
     * Turn a list of parameter addresses into parameter paths
     *
     * @param array $paths Parameter addresses
     *
     * @return ParameterPath[] Parameter paths
     */
    protected static function toPaths(array $paths): array
    {
        return array_map(
            function ($path) {
                return ($path instanceof ParameterPath) ? $path : new ParameterPath($path);
            },
            array_values($paths)
        );
    }
}
