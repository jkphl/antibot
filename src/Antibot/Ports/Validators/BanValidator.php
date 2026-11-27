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
use Jkphl\Antibot\Domain\Exceptions\BlacklistValidationException;
use Jkphl\Antibot\Infrastructure\Model\OpaqueDependencySerialization;
use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Infrastructure\Validators\AbstractParameterValidator;
use Jkphl\Antibot\Ports\Contract\ExpiringStoreInterface;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Ban Validator
 *
 * Refuses submissions from a subject that is currently banned — a client address, or
 * the value of a form field such as an e-mail address.
 *
 * Antibot enforces bans but never imposes them: deciding who has earned one, and for
 * how long, is a policy question, and storing that decision beyond the request needs
 * persistence the library deliberately does not have. Hand the subject key of a failed
 * submission to the store and the next one is refused:
 *
 *     if ($result->isFailed()) {
 *         $store->remember($banValidator->getSubjectKey($request), 3600);
 *     }
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class BanValidator extends AbstractParameterValidator
{
    use OpaqueDependencySerialization;

    /**
     * Store
     *
     * @var ExpiringStoreInterface
     */
    protected $store;
    /**
     * Parameter path of the subject (NULL for the client address)
     *
     * @var ParameterPath|null
     */
    protected $path;
    /**
     * Validation order position
     *
     * Behind the address blacklist (10), ahead of the parameter blacklist (20): A ban is
     * a blacklist entry with an expiry date and belongs among its kind.
     *
     * @var int
     */
    const POSITION = 15;
    /**
     * Ban by client address
     *
     * @var null
     */
    const IP = null;

    /**
     * Constructor
     *
     * @param ExpiringStoreInterface $store  Store
     * @param string|string[]|null $subject  Parameter address of the subject, or IP
     * @param string $source                 Parameter source
     */
    public function __construct(ExpiringStoreInterface $store, $subject = self::IP, string $source = self::BOTH)
    {
        $this->store  = $store;
        $this->path   = ($subject === self::IP) ? null : new ParameterPath($subject);
        $this->source = $source;
    }

    /**
     * Return the store key of the subject behind a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot|null $antibot           Antibot instance
     *
     * @return string|null Store key (NULL if the subject cannot be determined)
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function getSubjectKey(ServerRequestInterface $request, ?Antibot $antibot = null): ?string
    {
        // Ban by client address
        if ($this->path === null) {
            // Behind a reverse proxy the request names the proxy, which is the same for
            // everybody: a ban on it locks out every visitor at once. The instance knows
            // better if the application told it — see Antibot::setClientAddress()
            $serverParams  = $request->getServerParams();
            $clientAddress = ($antibot === null)
                ? ($serverParams['REMOTE_ADDR'] ?? null)
                : $antibot->getClientAddress($request);

            return empty($clientAddress) ? null : 'ip:' . $clientAddress;
        }

        $value = $this->path->resolve($this->getParams($request));

        return (($value === null) || !strlen(trim($value)))
            ? null
            : 'param:' . strval($this->path) . ':' . strtolower(trim($value));
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws BlacklistValidationException If the subject is banned
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $key = $this->getSubjectKey($request, $antibot);

        // An unknown subject cannot be banned
        if ($key === null) {
            return true;
        }

        if ($this->store->has($key)) {
            $antibot->getLogger()->debug('[BAN ] Refused banned subject "' . $key . '"');

            // A banned subject must not be handed a usable armor either
            $antibot->block();

            throw new BlacklistValidationException($key);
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
