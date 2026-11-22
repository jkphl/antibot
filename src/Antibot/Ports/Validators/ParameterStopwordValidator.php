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
use Jkphl\Antibot\Infrastructure\Model\OpaqueDependencySerialization;
use Jkphl\Antibot\Infrastructure\Model\Text;
use Jkphl\Antibot\Infrastructure\Validators\AbstractParameterValidator;
use Jkphl\Antibot\Ports\Contract\StopwordListInterface;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Parameter Stopword Validator
 *
 * Refuses a submission as soon as one of the given fields carries a stopword — a term
 * that the people you want to hear from have no reason to use, while the same spam
 * campaign repeats it over and over.
 *
 * Unlike the other content heuristics this one does not weigh anything: a single hit
 * is enough. Keep the list sharp, because a term that an honest person might type
 * refuses that person.
 *
 * The list is represented by its class name only when the validator is serialized, so
 * editing it does not rename the fields of forms that are already out there. It is
 * asked for its terms only once a field to check is actually present.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class ParameterStopwordValidator extends AbstractParameterValidator
{
    use OpaqueDependencySerialization;

    /**
     * Stopword list
     *
     * @var StopwordListInterface
     */
    protected $stopwords;
    /**
     * Parameter paths
     *
     * @var \Jkphl\Antibot\Infrastructure\Model\ParameterPath[]
     */
    protected $paths;
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 63;

    /**
     * Constructor
     *
     * @param StopwordListInterface $stopwords Stopword list
     * @param array $parameters                Parameter addresses
     * @param string $source                   Parameter source
     */
    public function __construct(StopwordListInterface $stopwords, array $parameters, string $source = self::BOTH)
    {
        $this->stopwords = $stopwords;
        $this->paths     = self::toPaths($parameters);
        $this->source    = $source;
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws ContentValidationException If a parameter carries a stopword
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $params    = $this->getParams($request);
        $stopwords = null;
        foreach ($this->paths as $path) {
            $value = $path->resolve($params);
            if (($value === null) || ($value === '')) {
                continue;
            }

            $stopwords = $stopwords ?? $this->stopwords->getStopwords();
            $stopword  = Text::findTerm($value, $stopwords);
            if ($stopword === null) {
                continue;
            }

            $message = sprintf(ContentValidationException::STOPWORD_STR, strval($path), $stopword);
            $antibot->getLogger()->debug('[STOPWORD] ' . $message);

            throw new ContentValidationException($message, ContentValidationException::STOPWORD);
        }

        return true;
    }

    /**
     * Return the names of the properties to be represented by their class name
     *
     * @return string[] Property names
     */
    protected function getOpaqueProperties(): array
    {
        return ['stopwords'];
    }
}
