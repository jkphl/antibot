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
 * Parameter Link Validator
 *
 * Caps the number of hyperlinks a free text field may carry. Delivering links is what
 * most spam is for, while an honest first contact rarely carries more than one — which
 * makes this the single most telling content signal available.
 *
 * It is a threshold, not a ban: set it high enough that the people you actually want
 * to hear from stay through.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class ParameterLinkValidator extends AbstractParameterValidator
{
    /**
     * Parameter paths
     *
     * @var \Jkphl\Antibot\Infrastructure\Model\ParameterPath[]
     */
    protected $paths;
    /**
     * Maximum number of hyperlinks per parameter
     *
     * @var int
     */
    protected $maximum;
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 61;

    /**
     * Constructor
     *
     * @param array $parameters Parameter addresses
     * @param int $maximum      Maximum number of hyperlinks per parameter, 0 for none
     * @param string $source    Parameter source
     *
     * @throws InvalidArgumentException If the maximum is negative
     */
    public function __construct(array $parameters, int $maximum = 1, string $source = self::BOTH)
    {
        $this->paths   = self::toPaths($parameters);
        if ($maximum < 0) {
            throw new InvalidArgumentException(
                sprintf(InvalidArgumentException::INVALID_LIMIT_STR, $maximum, 'maximum', 'no negative number'),
                InvalidArgumentException::INVALID_LIMIT
            );
        }

        $this->maximum = $maximum;
        $this->source  = $source;
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws ContentValidationException If a parameter carries too many hyperlinks
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $params = $this->getParams($request);
        foreach ($this->paths as $path) {
            $value = $path->resolve($params);
            if ($value === null) {
                continue;
            }

            $links = Text::links($value);
            if ($links <= $this->maximum) {
                continue;
            }

            $message = sprintf(
                ContentValidationException::TOO_MANY_LINKS_STR,
                strval($path),
                $links,
                $this->maximum
            );
            $antibot->getLogger()->debug('[LINK] ' . $message);

            throw new ContentValidationException($message, ContentValidationException::TOO_MANY_LINKS);
        }

        return true;
    }
}
