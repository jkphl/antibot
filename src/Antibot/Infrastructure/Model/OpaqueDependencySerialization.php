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

use Jkphl\Antibot\Infrastructure\Exceptions\RuntimeException;

/**
 * Opaque Dependency Serialization
 *
 * Validators are serialized to derive the signature that names Antibot's form fields.
 * Collaborators such as lookup strategies and stores must not take part in that: their
 * internals may change between requests, or may not be serializable at all, and either
 * would rename the fields of forms that are already out there. They are represented by
 * their class name instead.
 *
 * Restoring such a validator is refused outright — a half-restored collaborator would
 * validate against nothing and say yes to everything.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
trait OpaqueDependencySerialization
{
    /**
     * Return the names of the properties to be represented by their class name
     *
     * @return string[] Property names
     */
    abstract protected function getOpaqueProperties(): array;

    /**
     * Return the serializable state of this validator
     *
     * @return array Serializable state
     */
    public function __serialize(): array
    {
        $data = get_object_vars($this);
        foreach ($this->getOpaqueProperties() as $property) {
            if (isset($data[$property]) && is_object($data[$property])) {
                $data[$property] = get_class($data[$property]);
            }
        }

        return $data;
    }

    /**
     * Restore this validator
     *
     * Anything that was replaced by a class name on the way out cannot be brought back,
     * and a validator missing its collaborator would answer yes to everything. Whatever
     * is restorable is restored; the rest is refused.
     *
     * @param array $data Serialized state
     *
     * @throws RuntimeException If an opaque collaborator would have to be restored
     */
    public function __unserialize(array $data): void
    {
        foreach ($this->getOpaqueProperties() as $property) {
            if (array_key_exists($property, $data)) {
                throw new RuntimeException(
                    RuntimeException::UNSUPPORTED_DESERIALIZATION_STR,
                    RuntimeException::UNSUPPORTED_DESERIALIZATION
                );
            }
        }

        foreach ($data as $property => $value) {
            $this->$property = $value;
        }
    }
}
