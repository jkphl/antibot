<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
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

namespace Jkphl\Antibot\Ports\Validators;

use Jkphl\Antibot\Domain\Antibot;
use Jkphl\Antibot\Domain\Exceptions\SkippedValidationException;
use Jkphl\Antibot\Infrastructure\Exceptions\HmacValidationException;
use Jkphl\Antibot\Infrastructure\Factory\HmacFactory;
use Jkphl\Antibot\Infrastructure\Model\AbstractValidator;
use Jkphl\Antibot\Infrastructure\Model\ArmorTimestamp;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Jkphl\Antibot\Infrastructure\Model\SubmissionTimes;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HMAC Validator
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class HmacValidator extends AbstractValidator
{
    /**
     * Request method vector
     *
     * @var null|array
     */
    protected $methodVector = null;
    /**
     * Request submission times
     *
     * @var null|array
     */
    protected $submissionTimes = null;
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 100;
    /**
     * GET request
     *
     * @var string
     */
    const METHOD_GET = 'GET';
    /**
     * POST request
     *
     * @var string
     */
    const METHOD_POST = 'POST';
    /**
     * Minimum submission time
     *
     * @var float
     */
    const MINIMUM_SUBMISSION = 3;
    /**
     * Minimum submission time for follow-up submissions
     *
     * @var float
     */
    const MINIMUM_FOLLOWUP_SUBMISSION = 1;
    /**
     * Maximum submission time
     *
     * @var float
     */
    const MAXIMUM_SUBMISSION = 3600;
    /**
     * Block access
     *
     * @var string
     */
    const BLOCK = 'BLOCK';
    /**
     * Maximum number of timestamps probed when no timestamp was submitted
     *
     * The armor always carries a timestamp as long as submission times are enabled, so
     * a submission without one has had it stripped. Probing the full window on its
     * behalf would let anyone buy thousands of HMAC computations for the price of one
     * request; the cap bounds that.
     *
     * @var int
     */
    const MAXIMUM_TIMING_PROBES = 600;

    /**
     * Set the request method vector
     *
     * @param string $previous Previous request
     * @param string $current  Current request
     */
    public function setMethodVector(?string $previous = null, ?string $current = null): void
    {
        // If the request method vector should be unset
        if ($previous === null) {
            $this->methodVector = null;

            return;
        }

        $this->methodVector = [$this->validateRequestMethod($previous), $this->validateRequestMethod($current)];
    }

    /**
     * Sanitize and validate a request method
     *
     * @param string $method Request method
     *
     * @return string Validated request method
     * @throws InvalidArgumentException If the request method is invalid
     */
    protected function validateRequestMethod(string $method): string
    {
        $method = strtoupper($method);
        if ($method !== static::METHOD_GET && $method !== static::METHOD_POST) {
            throw new InvalidArgumentException(
                sprintf(InvalidArgumentException::INVALID_REQUEST_METHOD_STR, $method),
                InvalidArgumentException::INVALID_REQUEST_METHOD
            );
        }

        return $method;
    }

    /**
     * Validate and set the submission times
     *
     * The times are whole seconds. The minimum is at least MINIMUM_SUBMISSION, the minimum for follow-ups at least
     * MINIMUM_FOLLOWUP_SUBMISSION, and the maximum at most MAXIMUM_SUBMISSION and no less than either minimum.
     *
     * @param float|null $max         Maximum submission time (NULL to disable the timing checks)
     * @param float|null $min         Minimum submission time (NULL for MINIMUM_SUBMISSION)
     * @param float|null $minFollowUp Minimum submission time for follow-up submissions (NULL for the minimum)
     *
     * @throws InvalidArgumentException If a time is no whole number of seconds or out of bounds
     */
    public function setSubmissionTimes(?float $max = null, ?float $min = null, ?float $minFollowUp = null): void
    {
        // If the submission times should be unset
        if ($max === null) {
            $this->submissionTimes = null;

            return;
        }

        $this->submissionTimes = SubmissionTimes::validate(
            [$min, $minFollowUp, $max],
            [static::MINIMUM_SUBMISSION, static::MINIMUM_FOLLOWUP_SUBMISSION, static::MAXIMUM_SUBMISSION]
        );
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool
     * @throws HmacValidationException If the armor is invalid, expired, stale or submitted too early
     * @throws SkippedValidationException If no Antibot data has been submitted
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $data = $antibot->getData();

        // If no Antibot data has been submitted: Either none at all, or only under the signature of another session or
        // configuration of the form
        if ($data === null) {
            if ($antibot->hasStaleData()) {
                throw new HmacValidationException(
                    HmacValidationException::STALE_STR,
                    HmacValidationException::STALE
                );
            }

            throw new SkippedValidationException(static::class);
        }

        // If no HMAC has been submitted, or something other than a string: Fail
        $hmac = $data['hmac'] ?? null;
        if (!is_string($hmac) || ($hmac === '')) {
            throw new HmacValidationException(
                HmacValidationException::MISSING_HMAC_STR,
                HmacValidationException::MISSING_HMAC
            );
        }

        // Validate the submitted HMAC
        return $this->validateHmac($hmac, $request, $antibot);
    }

    /**
     * Create protective form HTML
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return InputElement[] HMTL input elements
     */
    public function armor(ServerRequestInterface $request, Antibot $antibot): array
    {
        // Ensure validation has run before
        try {
            $this->validate($request, $antibot);
        } catch (\Exception $e) {
            // Continue
        }

        $now   = null;
        $hmac  = $this->calculateHmac($antibot, $now);
        $armor = [
            new InputElement([
                'type'  => 'hidden',
                'name'  => $antibot->getParameterPrefix() . '[hmac]',
                'value' => $hmac
            ])
        ];
        // Add the timestamp field
        if ($now !== null) {
            $armor[] = new InputElement([
                'type'  => 'hidden',
                'name'  => $antibot->getParameterPrefix() . '[ts]',
                'value' => intval($now)
            ]);
        }

        return $armor;
    }

    /**
     * Decrypt and validate an HMAC
     *
     * @param string $hmac                    HMAC
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool HMAC is valid
     * @throws HmacValidationException If the HMAC or the request timing is invalid
     */
    protected function validateHmac(string $hmac, ServerRequestInterface $request, Antibot $antibot): bool
    {
        $hmacParams = [$antibot->getUnique()];

        // Short-circuit blocked HMAC
        $hmacBlock   = $hmacParams;
        $hmacBlock[] = self::BLOCK;
        if (hash_equals(HmacFactory::createFromString(serialize($hmacBlock), $antibot->getSigningKey()), $hmac)) {
            throw new HmacValidationException(
                HmacValidationException::BLOCKED_STR,
                HmacValidationException::BLOCKED
            );
        }

        // Validate the request method vector
        $this->validateRequestMethodVector($request, $hmacParams);

        // If the request timings validate
        if ($this->validateRequestTiming($hmac, $antibot, $hmacParams)) {
            return true;
        }

        // Else: Do a simple validation without request timings
        $currentHMAC = HmacFactory::createFromString(serialize($hmacParams), $antibot->getSigningKey());
        if (!hash_equals($currentHMAC, $hmac)) {
            throw new HmacValidationException(
                HmacValidationException::INVALID_HMAC_STR,
                HmacValidationException::INVALID_HMAC
            );
        }

        return true;
    }

    /**
     * Validate the request method vector
     *
     * @param ServerRequestInterface $request Request
     * @param array $hmacParams               HMAC parameters
     *
     * @throws HmacValidationException If the request method order is invalid
     */
    protected function validateRequestMethodVector(ServerRequestInterface $request, array &$hmacParams): void
    {
        // If the request method vector should be used
        if (!empty($this->methodVector)) {
            $serverParams  = $request->getServerParams();
            $requestMethod = empty($serverParams['REQUEST_METHOD']) ? 'EMPTY' : $serverParams['REQUEST_METHOD'];
            if ($requestMethod !== $this->methodVector[1]) {
                throw new HmacValidationException(
                    HmacValidationException::INVALID_REQUEST_METHOD_ORDER_STR,
                    HmacValidationException::INVALID_REQUEST_METHOD_ORDER
                );
            }

            $hmacParams[] = $this->methodVector[0];
        }
    }

    /**
     * Validate the request timing
     *
     * A submitted timestamp is checked against the HMAC first, then against the window. Only a genuine armor can be
     * too early or expired: a forged one with an old timestamp is just invalid, so that a caller may treat an expired
     * armor more leniently than a forgery.
     *
     * @param string $hmac      HMAC
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC parameters
     *
     * @return bool Request timings were enabled and validated successfully
     *
     * @throws HmacValidationException If the HMAC or the request timing is invalid
     */
    protected function validateRequestTiming(string $hmac, Antibot $antibot, array $hmacParams): bool
    {
        // If submission time checks are disabled
        if (empty($this->submissionTimes)) {
            return false;
        }

        list($first, $min, $max) = $this->submissionTimes;
        $now       = $antibot->getClock()->now();
        $timestamp = ArmorTimestamp::fromData($antibot->getData());

        // If a timestamp has been submitted, it is the only candidate worth probing:
        // Anyone able to produce a matching HMAC for a different second could have
        // submitted that second instead. Searching the window on its behalf would only
        // spend the server's time.
        if ($timestamp !== null) {
            $this->validateSubmittedTimestamp($hmac, $antibot, $hmacParams, $timestamp, [$first, $min, $max]);

            return true;
        }

        // No timestamp was submitted: Probe the window, bounded
        $initial  = $now - $first;
        $earliest = max($now - $max, $now - $min - self::MAXIMUM_TIMING_PROBES + 1);
        for ($time = $now - $min; $time >= $earliest; --$time) {
            // If the HMAC validates as initial or follow-up request
            if ($this->probeTimedHmacAsInitialAndFollowup($hmac, $antibot, $hmacParams, $time, $initial)) {
                $antibot->getLogger()->debug("[HMAC] Validated by probing, timestamp $time");

                return true;
            }
        }

        $antibot->getLogger()->debug(
            '[HMAC] Probed ' . ($now - $min - $earliest + 1) . ' timestamp(s) without a match'
        );

        throw new HmacValidationException(
            HmacValidationException::INVALID_REQUEST_TIMING_STR,
            HmacValidationException::INVALID_REQUEST_TIMING
        );
    }

    /**
     * Validate a submitted timestamp: first the HMAC, then the window
     *
     * @param string $hmac      HMAC
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC parameters
     * @param int $timestamp    Submitted timestamp
     * @param int[] $times      Initial minimum, follow-up minimum and maximum submission time
     *
     * @throws HmacValidationException If the HMAC does not match or the armor is too early or expired
     */
    protected function validateSubmittedTimestamp(
        string $hmac,
        Antibot $antibot,
        array $hmacParams,
        int $timestamp,
        array $times
    ): void {
        list($first, $min, $max) = $times;
        $now = $antibot->getClock()->now();

        // An initial armor waits the initial minimum, a follow-up the follow-up minimum
        $minimum = $this->probeInitialHmac($hmac, $antibot, $hmacParams, $timestamp) ? $first : null;
        if (($minimum === null) && $this->probeFollowUpHmac($hmac, $antibot, $hmacParams, $timestamp)) {
            $minimum = $min;
        }

        if ($minimum === null) {
            throw new HmacValidationException(
                HmacValidationException::INVALID_HMAC_STR,
                HmacValidationException::INVALID_HMAC
            );
        }

        if (($timestamp + $minimum) > $now) {
            $antibot->getLogger()->debug("[HMAC] Refused timestamp $timestamp (sooner than " . intval($minimum) . 's)');

            throw new HmacValidationException(
                HmacValidationException::TOO_EARLY_STR,
                HmacValidationException::TOO_EARLY
            );
        }

        if (($timestamp + $max) < $now) {
            $antibot->getLogger()->debug("[HMAC] Refused timestamp $timestamp (older than " . intval($max) . 's)');

            throw new HmacValidationException(
                HmacValidationException::EXPIRED_STR,
                HmacValidationException::EXPIRED
            );
        }

        $antibot->getLogger()->debug("[HMAC] Validated using submitted timestamp $timestamp");
    }

    /**
     * Probe a timed HMAC both as initial and follow-up request
     *
     * @param string $hmac      HMAC
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC params
     * @param int $timestamp    Timestamp
     * @param int $initial      Initial request threshold
     *
     * @return bool HMAC is valid
     */
    protected function probeTimedHmacAsInitialAndFollowup(
        string $hmac,
        Antibot $antibot,
        array $hmacParams,
        int $timestamp,
        int $initial
    ): bool {
        // An armor younger than the initial minimum can only belong to a follow-up
        if ($timestamp > $initial) {
            return $this->probeFollowUpHmac($hmac, $antibot, $hmacParams, $timestamp);
        }

        // An older one may be either — a form left open across several steps stays valid
        return $this->probeInitialHmac($hmac, $antibot, $hmacParams, $timestamp)
            || $this->probeFollowUpHmac($hmac, $antibot, $hmacParams, $timestamp);
    }

    /**
     * Probe an HMAC as an initial submission
     *
     * @param string $hmac      HMAC
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC params
     * @param int $timestamp    Timestamp
     *
     * @return bool HMAC is valid
     */
    protected function probeInitialHmac(
        string $hmac,
        Antibot $antibot,
        array $hmacParams,
        int $timestamp
    ): bool {
        $hmacParams[] = $timestamp;

        return $this->matches($hmac, $antibot, $hmacParams);
    }

    /**
     * Probe an HMAC as a follow-up submission
     *
     * @param string $hmac      HMAC
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC params
     * @param int $timestamp    Timestamp
     *
     * @return bool HMAC is valid
     */
    protected function probeFollowUpHmac(
        string $hmac,
        Antibot $antibot,
        array $hmacParams,
        int $timestamp
    ): bool {
        $hmacParams[] = true;
        $hmacParams[] = $timestamp;

        return $this->matches($hmac, $antibot, $hmacParams);
    }

    /**
     * Test whether a set of HMAC parameters yields the submitted HMAC
     *
     * @param string $hmac      HMAC
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC params
     *
     * @return bool HMAC is valid
     */
    protected function matches(string $hmac, Antibot $antibot, array $hmacParams): bool
    {
        $currentHMAC = HmacFactory::createFromString(serialize($hmacParams), $antibot->getSigningKey());

        return hash_equals($currentHMAC, $hmac);
    }

    /**
     * Calculate the HMAC
     *
     * @param Antibot $antibot Antibot instance
     * @param int|null $now    Current timestamp
     *
     * @return string HMAC
     */
    protected function calculateHmac(Antibot $antibot, ?int &$now = null): string
    {
        $hmacParams = [$antibot->getUnique()];
        $now        = null;

        // Hand out an armor that cannot validate if the instance is blocked
        if ($antibot->isBlocked()) {
            $hmacParams[] = self::BLOCK;

            return HmacFactory::createFromString(serialize($hmacParams), $antibot->getSigningKey());
        }

        $this->calculateRequestMethodVectorHmac($hmacParams);
        $this->calculateRequestTimingHmac($antibot, $hmacParams, $now);

        $hmac = HmacFactory::createFromString(serialize($hmacParams), $antibot->getSigningKey());

        $antibot->getLogger()->debug("[HMAC] Created HMAC $hmac", $hmacParams);

        return $hmac;
    }

    /**
     * Add request method vector data to the HMAC configuration
     *
     * @param array $hmacParams HMAC parameters
     */
    protected function calculateRequestMethodVectorHmac(array &$hmacParams): void
    {
        // If the request method vector should be used
        if (!empty($this->methodVector)) {
            // The vector states which method the form was served under, and validation
            // checks for exactly that. Deriving it from the current request instead would
            // break the second step of a multi-page form, where the form is served in
            // response to a POST.
            $hmacParams[] = $this->methodVector[0];
        }
    }

    /**
     * Add request timing data to the HMAC configuration
     *
     * @param Antibot $antibot  Antibot instance
     * @param array $hmacParams HMAC parameters
     * @param int|null $now     Current timestamp
     */
    protected function calculateRequestTimingHmac(Antibot $antibot, array &$hmacParams, ?int &$now = null): void
    {
        // If submission time checks are enabled
        if (!empty($this->submissionTimes)) {
            // A form sent before, if only under the signature of another session or configuration, is a follow-up
            if (!empty($antibot->getData()) || $antibot->hasStaleData()) {
                $hmacParams[] = true;
            }
            $hmacParams[] = $now = $antibot->getClock()->now();
        }
    }
}
