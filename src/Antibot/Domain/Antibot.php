<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Domain
 * @author     Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @copyright  Copyright © 2020 Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @license    http://opensource.org/licenses/MIT The MIT License (MIT)
 */

/***********************************************************************************
 *  The MIT License (MIT)
 *
 *  Copyright © 2020 Joschi Kuphal <joschi@kuphal.net>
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

namespace Jkphl\Antibot\Domain;

use Jkphl\Antibot\Domain\Contract\ValidationResultInterface;
use Jkphl\Antibot\Domain\Contract\ValidatorInterface;
use Jkphl\Antibot\Domain\Model\ValidatorChain;
use Jkphl\Antibot\Domain\Exceptions\InvalidArgumentException;
use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Jkphl\Antibot\Infrastructure\Model\ParameterScope;
use Jkphl\Antibot\Infrastructure\Model\SystemClock;
use Jkphl\Antibot\Ports\Contract\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Antibot core
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Domain
 */
class Antibot implements LoggerAwareInterface
{
    /**
     * Session persistent, unique token
     *
     * @var string
     */
    protected $unique;
    /**
     * Antibot prefix
     *
     * @var string
     */
    protected $prefix;
    /**
     * Parameter scope
     *
     * @var ParameterScope
     */
    protected $scope;
    /**
     * Unique signature
     *
     * @var string
     */
    protected $signature;
    /**
     * Parameter prefix
     *
     * @var string
     */
    protected $parameterPrefix;
    /**
     * GET & POST data
     *
     * @var null|array
     */
    protected $data = null;
    /**
     * Whether the request carries data of this form under another signature
     *
     * @var bool
     */
    protected $stale = false;
    /**
     * Validator chain
     *
     * @var ValidatorChain
     */
    protected $validators;
    /**
     * Immutable instance
     *
     * @var bool
     */
    protected $immutable = false;
    /**
     * Logger
     *
     * @var LoggerInterface
     */
    protected $logger = null;
    /**
     * Installation wide secret
     *
     * @var string
     */
    protected $secret = '';
    /**
     * Client address, as the application resolved it
     *
     * @var string|null
     */
    protected $clientAddress = null;
    /**
     * Clock
     *
     * @var ClockInterface
     */
    protected $clock;
    /**
     * Parameter sources to read the Antibot data from
     *
     * @var int
     */
    protected $sources = self::SOURCE_GET | self::SOURCE_POST;
    /**
     * Blocked instance
     *
     * @var bool
     */
    protected $blocked = false;
    /**
     * Default antibot prefix
     *
     * @var string
     */
    const DEFAULT_PREFIX = 'antibot';
    /**
     * Read the Antibot data from the query parameters
     *
     * @var int
     */
    const SOURCE_GET = 1;
    /**
     * Read the Antibot data from the parsed request body
     *
     * @var int
     */
    const SOURCE_POST = 2;

    /**
     * Antibot constructor
     *
     * @param string $unique Session-persistent, unique key
     * @param string $prefix Prefix
     */
    public function __construct(string $unique, string $prefix = self::DEFAULT_PREFIX)
    {
        $this->unique = $unique;
        $this->prefix = $prefix;
        $this->logger = new NullLogger();
        $this->clock  = new SystemClock();
        $this->scope  = new ParameterScope();
        $this->validators = new ValidatorChain();
    }

    /**
     * Return the session persistent, unique token
     *
     * @return string Session persistent, unique token
     */
    public function getUnique(): string
    {
        return $this->unique;
    }

    /**
     * Return the prefix
     *
     * @return string Prefix
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    /**
     * Return the signing key
     *
     * The session-persistent token on its own would tie the whole protection to the
     * quality of the session ID generator. An installation wide secret, mixed in here,
     * decouples the two.
     *
     * @return string Signing key
     */
    public function getSigningKey(): string
    {
        return $this->secret . $this->unique;
    }

    /**
     * Set an installation wide secret
     *
     * @param string $secret Secret
     *
     * @throws RuntimeException If the Antibot instance is immutable
     */
    public function setSecret(string $secret): void
    {
        $this->checkImmutable();
        $this->secret = $secret;
    }

    /**
     * Set the client address
     *
     * Behind a reverse proxy, `REMOTE_ADDR` is the proxy — the same value for every
     * visitor. A ban imposed on it bans everybody, and a whitelist entry lets everybody
     * through. Which header carries the real address, and which hops may be trusted, is
     * knowledge the surrounding application has and this library does not: it is told the
     * answer rather than guessing at one.
     *
     * @param string|null $clientAddress Client address (NULL to fall back to REMOTE_ADDR)
     *
     * @throws RuntimeException If the Antibot instance is immutable
     */
    public function setClientAddress(?string $clientAddress): void
    {
        $this->checkImmutable();
        $clientAddress       = ($clientAddress === null) ? null : trim($clientAddress);
        $this->clientAddress = strlen(strval($clientAddress)) ? $clientAddress : null;
    }

    /**
     * Return the client address behind a request
     *
     * @param ServerRequestInterface $request Request
     *
     * @return string|null Client address (NULL if it cannot be determined)
     */
    public function getClientAddress(ServerRequestInterface $request): ?string
    {
        if ($this->clientAddress !== null) {
            return $this->clientAddress;
        }

        $serverParams = $request->getServerParams();

        return empty($serverParams['REMOTE_ADDR']) ? null : strval($serverParams['REMOTE_ADDR']);
    }

    /**
     * Return the clock
     *
     * @return ClockInterface Clock
     */
    public function getClock(): ClockInterface
    {
        return $this->clock;
    }

    /**
     * Set the clock
     *
     * @param ClockInterface $clock Clock
     *
     * @throws RuntimeException If the Antibot instance is immutable
     */
    public function setClock(ClockInterface $clock): void
    {
        $this->checkImmutable();
        $this->clock = $clock;
    }

    /**
     * Set the parameter sources to read the Antibot data from
     *
     * Defaults to both. Restricting this to SOURCE_POST keeps an attacker from
     * supplying the armor through the query string.
     *
     * @param int $sources Parameter sources (bit mask)
     *
     * @throws InvalidArgumentException If no parameter source is left
     * @throws RuntimeException If the Antibot instance is immutable
     */
    public function setDataSources(int $sources): void
    {
        $this->checkImmutable();

        // If neither source would be read
        if (!($sources & (self::SOURCE_GET | self::SOURCE_POST))) {
            throw new InvalidArgumentException(
                InvalidArgumentException::NO_DATA_SOURCE_STR,
                InvalidArgumentException::NO_DATA_SOURCE
            );
        }

        $this->sources = $sources;
    }

    /**
     * Block this instance
     *
     * A blocked instance hands out an armor that cannot validate, so the next
     * submission of this form is refused no matter what it carries. This is the hook
     * for ban management: the integrator decides who is blocked, Antibot enforces it.
     *
     * Deliberately exempt from the immutability check: A validator that recognizes a
     * banned subject blocks the instance in the middle of a validation run, which is
     * long after configuration has closed.
     */
    public function block(): void
    {
        $this->blocked = true;
    }

    /**
     * Test whether this instance is blocked
     *
     * @return bool Instance is blocked
     */
    public function isBlocked(): bool
    {
        return $this->blocked;
    }

    /**
     * Return the submitted Antibot data
     *
     * @return string[] Antibot data
     */
    public function getData(): ?array
    {
        $this->checkInitialized();

        return $this->data;
    }

    /**
     * Return whether the request carries data of this form under another signature only
     *
     * Such data belongs to an armor issued in another session or under another configuration of the form; it cannot
     * be validated, but tells a visitor whose form went stale from a request without any armor.
     *
     * @return bool Stale data
     * @throws RuntimeException If Antibot needs to be initialized
     */
    public function hasStaleData(): bool
    {
        $this->checkInitialized();

        return $this->stale;
    }

    /**
     * Return the parameter prefix
     *
     * @return string Parameter prefix
     * @throws RuntimeException If Antibot needs to be initialized
     */
    public function getParameterPrefix(): string
    {
        $this->checkInitialized();

        return $this->parameterPrefix;
    }

    /**
     * Add a validator
     *
     * @param ValidatorInterface $validator Validator
     */
    public function addValidator(ValidatorInterface $validator): void
    {
        $this->checkImmutable();
        $this->validators->add($validator);
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request   Request
     * @param ValidationResultInterface $result Validation result
     *
     * @return   ValidationResultInterface Validation result
     * @internal
     */
    public function validateRequest(
        ServerRequestInterface $request,
        ValidationResultInterface $result
    ): ValidationResultInterface {
        $this->logger->info('Start validation');
        $this->initialize($request);

        $result = $this->validators->run($request, $this, $result);

        $this->logger->info('Finished validation');

        return $result;
    }

    /**
     * Create and return the raw armor input elements
     *
     * @param ServerRequestInterface $request Request
     *
     * @return InputElement[] Armor input elements
     */
    public function armorInputs(ServerRequestInterface $request): array
    {
        $this->initialize($request);

        return $this->validators->armor($request, $this);
    }

    /**
     * Pre-validation initialization
     *
     * @param ServerRequestInterface $request Request
     */
    protected function initialize(ServerRequestInterface $request): void
    {
        if (!$this->immutable) {
            $this->immutable = true;
            $this->validators->sort();
            $this->signature       = $this->calculateSignature();
            $this->parameterPrefix = $this->prefix . '_' . $this->signature;
        }
        $this->extractData($request);
    }

    /**
     * Calculate the unique signature
     *
     * @return string Signature
     */
    protected function calculateSignature(): string
    {
        $params = [$this->prefix, $this->validators->getValidators()];

        return sha1($this->getSigningKey() . serialize($params));
    }

    /**
     * Extract the antibot data from GET and POST parameters
     *
     * @param ServerRequestInterface $request Request
     */
    protected function extractData(ServerRequestInterface $request): void
    {
        $prefix = $this->getParameterPrefix();
        $get    = ($this->sources & self::SOURCE_GET)
            ? $this->scope->extract($request->getQueryParams() ?? [], $prefix) : null;
        $post   = ($this->sources & self::SOURCE_POST)
            ? $this->scope->extract((array)$request->getParsedBody(), $prefix) : null;

        $this->data  = (($get !== null) || ($post !== null)) ? array_merge((array)$get, (array)$post) : null;
        $this->stale = ($this->data === null) && (
            (($this->sources & self::SOURCE_GET) && $this->hasForeignSignature($request->getQueryParams() ?? []))
            || (($this->sources & self::SOURCE_POST) && $this->hasForeignSignature((array)$request->getParsedBody()))
        );
    }

    /**
     * Whether parameters carry data of this form under a signature other than the current one
     *
     * The signature depends on the session, the secret and the validators. A visitor whose session started or changed
     * while the form was open, or who loaded it before its configuration changed, sends it under the old signature.
     *
     * @param array $params Parameters
     *
     * @return bool
     */
    protected function hasForeignSignature(array $params): bool
    {
        $scoped = $this->scope->extractScope($params);
        if ($scoped === null) {
            return false;
        }

        $pattern = '/^' . preg_quote($this->prefix, '/') . '_[0-9a-f]{40}$/D';
        foreach ($scoped as $name => $data) {
            if (is_array($data) && ($name !== $this->parameterPrefix) && preg_match($pattern, strval($name))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether this Antibot instance is immutable
     *
     * @throws RuntimeException If the Antibot instance is immutable
     */
    protected function checkImmutable(): void
    {
        if ($this->immutable) {
            throw new RuntimeException(
                RuntimeException::ANTIBOT_IMMUTABLE_STR,
                RuntimeException::ANTIBOT_IMMUTABLE
            );
        }
    }

    /**
     * Check whether this Antibot instance is already initialized
     *
     * @throws RuntimeException If the Antibot instance still needs to be initialized
     */
    protected function checkInitialized(): void
    {
        // If the Antibot instance still needs to be initialized
        if (!$this->immutable) {
            throw new RuntimeException(
                RuntimeException::ANTIBOT_INITIALIZE_STR,
                RuntimeException::ANTIBOT_INITIALIZE
            );
        }
    }

    /**
     * Return the logger
     *
     * @return LoggerInterface Logger
     */
    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    /**
     * Sets a logger instance on the object
     *
     * @param LoggerInterface $logger Logger
     *
     * @return void
     */
    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /**
     * Set the parameter scope
     *
     * @param string[] ...$scope Parameter scope
     *
     * @throws RuntimeException If the Antibot instance is immutable
     */
    public function setParameterScope(...$scope): void
    {
        $this->checkImmutable();
        $this->scope->add(...$scope);
    }

    /**
     * Scope a set of parameters
     *
     * @param array $params Parameters
     *
     * @return array Scoped parameters
     */
    public function getScopedParameters(array $params): array
    {
        return $this->scope->wrap($params, $this->getParameterPrefix());
    }
}
