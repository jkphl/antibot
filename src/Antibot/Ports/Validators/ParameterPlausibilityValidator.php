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
use Jkphl\Antibot\Infrastructure\Model\ParameterPath;
use Jkphl\Antibot\Infrastructure\Model\Text;
use Jkphl\Antibot\Infrastructure\Validators\AbstractParameterValidator;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Parameter Plausibility Validator
 *
 * Judges what was actually typed into a form. A message field carrying two words is
 * not a message — and unlike every other check in this library, this one attacks what
 * the spammer is actually after: getting his content through.
 *
 * Absent and empty parameters are passed over. Whether a field must be filled in at
 * all is the surrounding form's business, not Antibot's, and second-guessing it here
 * would reject legitimate submissions for optional fields.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Ports\Validators
 */
class ParameterPlausibilityValidator extends AbstractParameterValidator
{
    /**
     * Rules, indexed by parameter address
     *
     * @var array[]
     */
    protected $rules = [];
    /**
     * Parameter paths, indexed by parameter address
     *
     * @var ParameterPath[]
     */
    protected $paths = [];
    /**
     * Validation order position
     *
     * @var int
     */
    const POSITION = 60;
    /**
     * Minimum number of words
     *
     * @var string
     */
    const MIN_WORDS = 'minWords';
    /**
     * Maximum number of words
     *
     * @var string
     */
    const MAX_WORDS = 'maxWords';
    /**
     * Minimum number of characters
     *
     * @var string
     */
    const MIN_LENGTH = 'minLength';
    /**
     * Maximum number of characters
     *
     * @var string
     */
    const MAX_LENGTH = 'maxLength';
    /**
     * Supported rules
     *
     * @var string[]
     */
    const RULES = [self::MIN_WORDS, self::MAX_WORDS, self::MIN_LENGTH, self::MAX_LENGTH];

    /**
     * Constructor
     *
     * Example:
     *
     *     new ParameterPlausibilityValidator([
     *         'message' => ['minWords' => 5, 'maxLength' => 5000],
     *         'contact[name]' => ['minLength' => 2],
     *     ]);
     *
     * @param array[] $rules Rules, indexed by parameter address
     * @param string $source Parameter source
     *
     * @throws InvalidArgumentException If a rule is unknown or its limit invalid
     */
    public function __construct(array $rules, string $source = self::BOTH)
    {
        $this->source = $source;
        foreach ($rules as $parameter => $parameterRules) {
            $this->rules[$parameter] = $this->sanitizeRules(strval($parameter), (array)$parameterRules);
            $this->paths[$parameter] = new ParameterPath($parameter);
        }
    }

    /**
     * Sanitize a set of rules
     *
     * A limit is a whole number of words or characters, 0 or more, given as an integer or a string of digits. A
     * minimum must not exceed the maximum of the same kind.
     *
     * @param string $parameter Parameter
     * @param array $rules      Rules
     *
     * @return int[] Sanitized rules
     * @throws InvalidArgumentException If a rule is unknown or its limit invalid
     */
    protected function sanitizeRules(string $parameter, array $rules): array
    {
        $sanitized = [];
        foreach ($rules as $rule => $value) {
            if (!in_array($rule, self::RULES, true)) {
                throw new InvalidArgumentException(
                    sprintf(InvalidArgumentException::INVALID_RULE_STR, $rule),
                    InvalidArgumentException::INVALID_RULE
                );
            }

            if ((!is_int($value) && !is_string($value)) || !ctype_digit(strval($value))) {
                $this->throwInvalidLimit($value, $parameter, 'no whole number of 0 or more');
            }

            $sanitized[$rule] = intval($value);
        }

        foreach ([[self::MIN_WORDS, self::MAX_WORDS], [self::MIN_LENGTH, self::MAX_LENGTH]] as list($min, $max)) {
            if (isset($sanitized[$min], $sanitized[$max]) && ($sanitized[$min] > $sanitized[$max])) {
                $this->throwInvalidLimit($sanitized[$min], $parameter, $min . ' exceeds ' . $max);
            }
        }

        return $sanitized;
    }

    /**
     * Throw for an invalid limit
     *
     * @param mixed $value      Limit
     * @param string $parameter Parameter
     * @param string $problem   Problem
     *
     * @throws InvalidArgumentException Always
     */
    protected function throwInvalidLimit($value, string $parameter, string $problem): void
    {
        throw new InvalidArgumentException(
            sprintf(
                InvalidArgumentException::INVALID_LIMIT_STR,
                is_scalar($value) ? '"' . $value . '"' : gettype($value),
                $parameter,
                $problem
            ),
            InvalidArgumentException::INVALID_LIMIT
        );
    }

    /**
     * Validate a request
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return bool Success
     * @throws ContentValidationException If a parameter is implausible
     * @throws InvalidArgumentException If the parameter source is invalid
     */
    public function validate(ServerRequestInterface $request, Antibot $antibot): bool
    {
        $params = $this->getParams($request);
        foreach ($this->rules as $parameter => $rules) {
            $value = $this->paths[$parameter]->resolve($params);

            // Absent and empty parameters are none of this validator's business
            if (($value === null) || !strlen(trim($value))) {
                continue;
            }

            $this->validateValue(strval($parameter), $value, $rules, $antibot);
        }

        return true;
    }

    /**
     * Validate a single parameter value
     *
     * @param string $parameter Parameter address
     * @param string $value     Submitted value
     * @param int[] $rules      Rules
     * @param Antibot $antibot  Antibot instance
     *
     * @throws ContentValidationException If the value is implausible
     */
    protected function validateValue(string $parameter, string $value, array $rules, Antibot $antibot): void
    {
        $measured = [
            self::MIN_WORDS  => Text::words($value),
            self::MAX_WORDS  => Text::words($value),
            self::MIN_LENGTH => Text::length($value),
            self::MAX_LENGTH => Text::length($value),
        ];

        foreach ($rules as $rule => $limit) {
            $this->assertLimit($parameter, $rule, $measured[$rule], $limit, $antibot);
        }
    }

    /**
     * Assert a single limit
     *
     * @param string $parameter Parameter address
     * @param string $rule      Rule
     * @param int $measured     Measured value
     * @param int $limit        Limit
     * @param Antibot $antibot  Antibot instance
     *
     * @throws ContentValidationException If the limit is exceeded
     */
    protected function assertLimit(
        string $parameter,
        string $rule,
        int $measured,
        int $limit,
        Antibot $antibot
    ): void {
        $violations = [
            self::MIN_WORDS  => [$measured < $limit, ContentValidationException::TOO_FEW_WORDS],
            self::MAX_WORDS  => [$measured > $limit, ContentValidationException::TOO_MANY_WORDS],
            self::MIN_LENGTH => [$measured < $limit, ContentValidationException::TOO_SHORT],
            self::MAX_LENGTH => [$measured > $limit, ContentValidationException::TOO_LONG],
        ];
        list($violated, $code) = $violations[$rule];

        if (!$violated) {
            return;
        }

        $messages = [
            ContentValidationException::TOO_FEW_WORDS  => ContentValidationException::TOO_FEW_WORDS_STR,
            ContentValidationException::TOO_MANY_WORDS => ContentValidationException::TOO_MANY_WORDS_STR,
            ContentValidationException::TOO_SHORT      => ContentValidationException::TOO_SHORT_STR,
            ContentValidationException::TOO_LONG       => ContentValidationException::TOO_LONG_STR,
        ];
        $message = sprintf($messages[$code], $parameter, $measured, $limit);
        $antibot->getLogger()->debug('[PLAU] ' . $message);

        throw new ContentValidationException($message, $code);
    }
}
