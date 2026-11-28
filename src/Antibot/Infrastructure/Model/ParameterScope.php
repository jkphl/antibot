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

use Jkphl\Antibot\Domain\Exceptions\InvalidArgumentException;

/**
 * Parameter Scope
 *
 * The nesting an integrating framework wraps around its form parameters. Antibot's own
 * parameters live inside that nesting, so both reading them out of a submission and
 * writing them back into one have to travel the same path.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
class ParameterScope
{
    /**
     * Scope nodes
     *
     * @var string[]
     */
    protected $nodes = [];

    /**
     * Add scope nodes
     *
     * @param mixed ...$nodes Scope nodes
     *
     * @throws InvalidArgumentException If a scope node is invalid
     */
    public function add(...$nodes): void
    {
        foreach ($nodes as $node) {
            if (!is_string($node) || empty($node)) {
                throw new InvalidArgumentException(
                    sprintf(InvalidArgumentException::INVALID_SCOPE_NODE_STR, $node),
                    InvalidArgumentException::INVALID_SCOPE_NODE
                );
            }

            $this->nodes[] = $node;
        }
    }

    /**
     * Return the scope nodes
     *
     * @return string[] Scope nodes
     */
    public function getNodes(): array
    {
        return $this->nodes;
    }

    /**
     * Extract the scoped parameters out of a submission
     *
     * @param array $data           Source data
     * @param string $parameterPrefix Antibot parameter prefix
     *
     * @return array|null Scoped data (NULL if the scope is absent or no list of parameters)
     */
    public function extract(array $data, string $parameterPrefix): ?array
    {
        $scoped = $this->extractScope($data);
        $data   = ($scoped === null) ? null : ($scoped[$parameterPrefix] ?? null);

        return is_array($data) ? $data : null;
    }

    /**
     * Extract the parameters within the scope, around the Antibot parameters
     *
     * @param array $data Source data
     *
     * @return array|null Parameters within the scope (NULL if the scope is absent or no list of parameters)
     */
    public function extractScope(array $data): ?array
    {
        foreach ($this->nodes as $node) {
            $data = $data[$node] ?? null;
            if (!is_array($data)) {
                return null;
            }
        }

        return $data;
    }

    /**
     * Wrap a set of parameters into this scope
     *
     * @param array $params           Parameters
     * @param string $parameterPrefix Antibot parameter prefix
     *
     * @return array Scoped parameters
     */
    public function wrap(array $params, string $parameterPrefix): array
    {
        $params = [$parameterPrefix => $params];
        $nodes  = $this->nodes;
        while ($node = array_pop($nodes)) {
            $params = [$node => $params];
        }

        return $params;
    }
}
