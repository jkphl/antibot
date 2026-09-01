# Changelog

All Notable changes to *jkphl/antibot* will be documented in this file.

Updates should follow the [Keep a CHANGELOG](http://keepachangelog.com/) principles.

## 2.0.0 - 2026-09-01

### Added
- Content heuristics: `ParameterPlausibilityValidator` (word and character counts per
  field), `ParameterLinkValidator` (hyperlink threshold), `ParameterEqualityValidator`
  (the same value repeated across unrelated fields)
- `ParameterSetValidator`, comparing the submitted field names against the announced ones
- `BanValidator` and `DuplicateValidator`, backed by the new `ExpiringStoreInterface`
  and its in-memory implementation `ArrayExpiringStore`
- `Antibot::block()`, which hands out an armor that cannot validate — the previously
  unreachable half of the block mechanism
- `Antibot::setSecret()`, mixing an installation wide secret into signature and HMAC
- `Antibot::setDataSources()`, to keep the armor out of the query string
- `ClockInterface`, so time dependent validation can be exercised without waiting
- GitLab CI pipeline running PHPUnit, PHP_CodeSniffer and PHPMD on PHP 7.4

### Fixed
- A submission arriving too early no longer discards the answer it already has and
  searches the whole window before refusing it — measured at 24 ms before, 0.27 ms after
- Probing for a stripped timestamp is capped, so it can no longer be used to buy
  thousands of hash computations for the price of one request
- HMAC comparison uses `hash_equals()` instead of loose and strict string comparison
- A honeypot submitted as an array is caught; the plain length check waved it through
- The request method vector no longer depends on state left behind by an earlier
  validation run
- `BanValidator` no longer shares its position with `IpBlacklistValidator`, and the
  chain sorts stably, so equal positions keep registration order — `usort()` makes no
  such promise before PHP 8.0
- `setPrefix()` and `setParameterScope()` honour the immutability they were documented
  to have; `setLogger()` and `block()` stay open on purpose

### Changed
- Requires PHP 7.4 (`__serialize()` / `__unserialize()`); dependencies updated to the
  newest versions that run on it
- `Domain\Antibot` no longer runs the validator chain or resolves the parameter scope
  itself — both moved to `Domain\Model\ValidatorChain` and
  `Infrastructure\Model\ParameterScope`
- Test suite: 21 tests in 17 seconds became 158 tests in well under a second, covering
  HMAC forgery, cross-session and cross-form replay, validator order and serialization

### Removed
- `Ports\Contract\ActorInterface`, which nothing ever referenced
- Travis CI, Scrutinizer and Yeoman configuration; all three are out of use
- `clue/graph-composer` and the generated dependency SVG. The dependency graph is now
  rendered from `composer.json` into the README as Mermaid, showing the direct runtime
  dependencies only, and the pipeline fails if it goes stale
