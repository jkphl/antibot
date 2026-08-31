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

/**
 * Parameter Path
 *
 * Resolves a parameter address into a submitted value. Addresses may be given as a
 * plain name ("message"), in bracket notation ("personal[message]") or as a list of
 * path segments (["personal", "message"]) — whichever reads best at the call site.
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Infrastructure\Model
 */
class ParameterPath
{
    /**
     * Path segments
     *
     * @var string[]
     */
    protected $segments;

    /**
     * Constructor
     *
     * @param string|string[] $path Parameter path
     */
    public function __construct($path)
    {
        $this->segments = is_array($path) ? array_values(array_map('strval', $path)) : self::parse(strval($path));
    }

    /**
     * Parse a bracket notation address into path segments
     *
     * @param string $path Parameter path
     *
     * @return string[] Path segments
     */
    protected static function parse(string $path): array
    {
        if (!preg_match_all('/\[([^\]]*)\]/', $path, $matches, PREG_SET_ORDER)) {
            return [$path];
        }

        $segments = [substr($path, 0, strpos($path, '['))];
        foreach ($matches as $match) {
            $segments[] = $match[1];
        }

        return $segments;
    }

    /**
     * Return the path segments
     *
     * @return string[] Path segments
     */
    public function getSegments(): array
    {
        return $this->segments;
    }

    /**
     * Return the string representation of this path
     *
     * @return string Parameter path
     */
    public function __toString(): string
    {
        $segments = $this->segments;
        $path     = array_shift($segments);
        foreach ($segments as $segment) {
            $path .= '[' . $segment . ']';
        }

        return strval($path);
    }

    /**
     * Resolve this path against a set of parameters
     *
     * @param array $params Parameters
     *
     * @return string|null Scalar value (NULL if the path is absent or not a scalar)
     */
    public function resolve(array $params)
    {
        $value = $params;
        foreach ($this->segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return is_scalar($value) ? strval($value) : null;
    }

    /**
     * Test whether this path is present in a set of parameters
     *
     * Unlike resolve(), this also reports paths that carry a non-scalar value.
     *
     * @param array $params Parameters
     *
     * @return bool Path is present
     */
    public function exists(array $params): bool
    {
        $value = $params;
        foreach ($this->segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return false;
            }

            $value = $value[$segment];
        }

        return true;
    }
}
