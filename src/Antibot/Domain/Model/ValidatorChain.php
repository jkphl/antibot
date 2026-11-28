<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Domain\Model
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

namespace Jkphl\Antibot\Domain\Model;

use Jkphl\Antibot\Domain\Antibot;
use Jkphl\Antibot\Domain\Contract\ValidationResultInterface;
use Jkphl\Antibot\Domain\Contract\ValidatorInterface;
use Jkphl\Antibot\Domain\Exceptions\BlacklistValidationException;
use Jkphl\Antibot\Domain\Exceptions\ErrorException;
use Jkphl\Antibot\Domain\Exceptions\SkippedValidationException;
use Jkphl\Antibot\Domain\Exceptions\WhitelistValidationException;
use Jkphl\Antibot\Infrastructure\Model\InputElement;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Validator Chain
 *
 * Holds the validators of one Antibot instance, keeps them in the order their positions
 * demand and turns what they raise into a validation result. The order is part of the
 * contract: A whitelist that ran after a honeypot would let a trusted address be caught
 * by it.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Domain\Model
 */
class ValidatorChain
{
    /**
     * Validators
     *
     * @var ValidatorInterface[]
     */
    protected $validators = [];

    /**
     * Add a validator
     *
     * @param ValidatorInterface $validator Validator
     */
    public function add(ValidatorInterface $validator): void
    {
        $this->validators[] = $validator;
    }

    /**
     * Return the validators
     *
     * @return ValidatorInterface[] Validators
     */
    public function getValidators(): array
    {
        return $this->validators;
    }

    /**
     * Sort the validators by their position
     *
     * Registration order decides between equal positions. PHP's own sort does not
     * guarantee that before 8.0, and a chain whose order depends on the runtime is a
     * chain nobody can reason about — so the index is part of the comparison.
     */
    public function sort(): void
    {
        $indexed = [];
        foreach ($this->validators as $index => $validator) {
            $indexed[] = [$validator->getPosition(), $index, $validator];
        }

        usort(
            $indexed,
            function (array $one, array $other) {
                return ($one[0] <=> $other[0]) ?: ($one[1] <=> $other[1]);
            }
        );

        $this->validators = array_column($indexed, 2);
    }

    /**
     * Run all validators against a request
     *
     * @param ServerRequestInterface $request   Request
     * @param Antibot $antibot                  Antibot instance
     * @param ValidationResultInterface $result Validation result
     *
     * @return ValidationResultInterface Validation result
     */
    public function run(
        ServerRequestInterface $request,
        Antibot $antibot,
        ValidationResultInterface $result
    ): ValidationResultInterface {
        foreach ($this->validators as $validator) {
            try {
                // Every refusal carries a reason, so that a caller can tell what failed besides
                if (!$validator->validate($request, $antibot)) {
                    $result->addError(new ErrorException(
                        sprintf(ErrorException::REFUSED_STR, get_class($validator)),
                        ErrorException::REFUSED
                    ));
                    $result->setValid(false);
                }

                // If the validator skipped validation
            } catch (SkippedValidationException $e) {
                $result->addSkip($e->getMessage());

                // If the request failed a blacklist test
            } catch (BlacklistValidationException $e) {
                $result->addBlacklist($e->getMessage());
                $result->setValid(false);

                // If the request passed a whitelist test: Nothing beyond may overrule it
            } catch (WhitelistValidationException $e) {
                $result->addWhitelist($e->getMessage());
                break;

                // If an error occured
            } catch (ErrorException $e) {
                $result->addError($e);
                $result->setValid(false);
            }
        }

        return $result;
    }

    /**
     * Collect the armor input elements of all validators
     *
     * @param ServerRequestInterface $request Request
     * @param Antibot $antibot                Antibot instance
     *
     * @return InputElement[] Armor input elements
     */
    public function armor(ServerRequestInterface $request, Antibot $antibot): array
    {
        $armor = [];
        foreach ($this->validators as $validator) {
            $validatorArmor = $validator->armor($request, $antibot);
            if (!empty($validatorArmor)) {
                $armor = array_merge($armor, $validatorArmor);
            }
        }

        return $armor;
    }
}
