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
use Jkphl\Antibot\Ports\Contract\ExpiringStoreInterface;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Duplicate Validator
 *
 * Recognizes the same message arriving again — across sessions, forms and addresses,
 * which is how bulk spam travels.
 *
 * This validator only ever *asks* the store; it never writes to it. Recording happens
 * where it is safe to record, namely once a submission has actually been accepted and
 * processed:
 *
 *     if ($result->isValid()) {
 *         $store->remember($duplicateValidator->getFingerprint($request), 86400);
 *     }
 *
 * Writing on every validation instead would turn a multi-page form — which validates
 * once per step — into a duplicate of itself, and the back button into a trap.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class DuplicateValidator extends AbstractParameterValidator
{
    use OpaqueDependencySerialization;

    /**
     * Store
     *
     * @var ExpiringStoreInterface
     */
    protected $store;
    /**
     * Parameter paths forming the fingerprint
     *
     * @var \Jkphl\Antibot\Infrastructure\Model\ParameterPath[]
     */
    protected $paths;
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 30;

    /**
     * Constructor
     *
     * @param ExpiringStoreInterface $store Store
     * @param array $parameters             Parameter addresses forming the fingerprint
     * @param string $source                Parameter source
     */
    public function __construct(ExpiringStoreInterface $store, array $parameters, string $source = self::BOTH)
    {
        $this->store  = $store;
        $this->paths  = self::toPaths($parameters);
        $this->source = $source;
    }

    /**
     * Return the content fingerprint of a request
     *
     * @param ServerRequestInterface $request Request
     *
     * @return string|null Fingerprint (NULL if the request carries no content to judge)
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function getFingerprint(ServerRequestInterface $request): ?string
    {
        $params  = $this->getParams($request);
        $content = [];

        foreach ($this->paths as $path) {
            $value = $path->resolve($params);
            if (($value === null) || !strlen(trim($value))) {
                continue;
            }

            $content[strval($path)] = Text::normalize($value);
        }

        return count($content) ? 'content:' . sha1(serialize($content)) : null;
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws ContentValidationException If the content has been accepted before
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $fingerprint = $this->getFingerprint($request);

        // Nothing was submitted that could repeat itself
        if ($fingerprint === null) {
            return true;
        }

        if ($this->store->has($fingerprint)) {
            $antibot->getLogger()->debug('[DUPL] Refused repeated content ' . $fingerprint);

            throw new ContentValidationException(
                ContentValidationException::REPEATED_CONTENT_STR,
                ContentValidationException::REPEATED_CONTENT
            );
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
        return ['store'];
    }
}
