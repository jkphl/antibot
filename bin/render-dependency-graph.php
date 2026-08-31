#!/usr/bin/env php
<?php

/**
 * Antibot
 *
 * Renders the direct Composer dependencies as a Mermaid graph and writes it into the
 * marked block of the README. Mermaid is rendered natively by both GitLab and GitHub,
 * so the picture needs no build step, no committed image and no external service.
 *
 * Only *direct* dependencies are shown. A graph of the transitive closure would mostly
 * depict the ecosystems of the development tools, which say nothing about this library.
 *
 * The pipeline runs this and refuses a commit in which the result differs from what is
 * checked in — that is what keeps the picture honest.
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Bin
 * @author     Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @copyright  Copyright © 2026 Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @license    http://opensource.org/licenses/MIT The MIT License (MIT)
 */

$root     = dirname(__DIR__);
$manifest = json_decode(file_get_contents($root . '/composer.json'), true);
if (!is_array($manifest)) {
    fwrite(STDERR, 'Unable to read composer.json' . PHP_EOL);
    exit(1);
}

/**
 * Split a set of requirements into platform and package requirements
 *
 * @param array $requirements Requirements
 *
 * @return array[] Platform requirements and package requirements
 */
function partition(array $requirements): array
{
    $platform = [];
    $packages = [];
    foreach ($requirements as $name => $constraint) {
        $isPlatform = ($name === 'php') || (strpos($name, 'ext-') === 0) || (strpos($name, 'lib-') === 0);
        if ($isPlatform) {
            $platform[$name] = $constraint;
            continue;
        }

        $packages[$name] = $constraint;
    }

    return [$platform, $packages];
}

/**
 * Render a single Mermaid node
 *
 * @param string $id         Node ID
 * @param string $name       Package name
 * @param string $constraint Version constraint
 *
 * @return string Mermaid node
 */
function node(string $id, string $name, string $constraint): string
{
    return sprintf('    %s["%s<br/>%s"]', $id, $name, str_replace('|', '&#124;', $constraint));
}

list($platform, $packages)       = partition($manifest['require'] ?? []);
list($devPlatform, $devPackages) = partition($manifest['require-dev'] ?? []);

$lines = ['graph LR', sprintf('    root(["%s"])', $manifest['name'])];
$edges = [];
$index = 0;

foreach ($platform as $name => $constraint) {
    $id      = 'p' . $index++;
    $lines[] = node($id, $name, $constraint);
    $edges[] = sprintf('    root --> %s', $id);
}

foreach ($packages as $name => $constraint) {
    $id      = 'r' . $index++;
    $lines[] = node($id, $name, $constraint);
    $edges[] = sprintf('    root --> %s', $id);
}

foreach (array_merge($devPlatform, $devPackages) as $name => $constraint) {
    $id      = 'd' . $index++;
    $lines[] = node($id, $name, $constraint);
    $edges[] = sprintf('    root -. dev .-> %s', $id);
}

$graph = implode(PHP_EOL, array_merge($lines, $edges));

$readme = $root . '/README.md';
$start  = '<!-- dependencies:start -->';
$end    = '<!-- dependencies:end -->';
$markup = $start . PHP_EOL . PHP_EOL . '```mermaid' . PHP_EOL . $graph . PHP_EOL . '```' . PHP_EOL . PHP_EOL . $end;

$contents = file_get_contents($readme);
$pattern  = '/' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';
if (!preg_match($pattern, $contents)) {
    fwrite(STDERR, 'Missing dependency block markers in README.md' . PHP_EOL);
    exit(1);
}

$updated = preg_replace($pattern, str_replace('$', '\\$', $markup), $contents);
if ($updated === $contents) {
    echo 'Dependency graph is up to date.' . PHP_EOL;
    exit(0);
}

file_put_contents($readme, $updated);
echo 'Dependency graph written to README.md.' . PHP_EOL;
