# Changelog

All Notable changes to *jkphl/antibot* will be documented in this file.

Updates should follow the [Keep a CHANGELOG](http://keepachangelog.com/) principles.

## 3.0.0 - 2026-11-28

### Changed
- **Breaking:** A validator that refuses a request by returning `false` leaves an
  `ErrorException::REFUSED` naming its class. Every refusal carries a reason, so that a
  caller can tell whether anything failed besides the reason it is looking at
- **Breaking:** The `HmacValidator` checks a submitted timestamp against the HMAC before
  the window. A genuine armor submitted too late fails with the new code `EXPIRED`, one
  submitted too early with `TOO_EARLY`; `INVALID_REQUEST_TIMING` remains for a submission
  without a timestamp. A forgery with a timestamp outside the window fails with
  `INVALID_HMAC`, so that only a genuine armor can count as expired
- **Breaking:** A submission that carries armor of the same form under another signature
  only, issued in another session or before the configuration or the secret changed, fails
  with `HmacValidationException::STALE` instead of being skipped. `Antibot::hasStaleData()`
  tells it. The armor handed out with such a submission is a follow-up, so
  that the visitor may send the form again after the follow-up minimum
- **Breaking:** An armor without an HMAC fails with `MISSING_HMAC` instead of without a reason
- **Breaking:** Repeated content fails with `ContentValidationException::REPEATED_CONTENT`
  instead of a `BlacklistValidationException`. It no longer counts as a blacklist hit, so
  `isBlacklisted()` means a ban or blacklist again, and a caller can tell a person who
  sent a form twice from content that failed besides

- **Breaking:** Settings out of bounds throw an `InvalidArgumentException` instead of being
  clamped or cast. `HmacValidator::setSubmissionTimes()` refuses times that are no whole
  seconds, a minimum below `MINIMUM_SUBMISSION`, a follow-up minimum below
  `MINIMUM_FOLLOWUP_SUBMISSION`, and a maximum above `MAXIMUM_SUBMISSION` or below either
  minimum (`INVALID_SUBMISSION_TIMES`). The plausibility validator refuses limits that are
  no whole number of 0 or more, such as `''`, `null` or `'5k'`, which it read as 0 and
  thereby refused everything, and a minimum above its maximum; the link validator a
  negative maximum, the equality validator a tolerance below 1 (`INVALID_LIMIT`)

### Fixed
- The parameter set validator compared only the outermost names, so that an announced
  `address[city]` refused every submission as carrying an unexpected `address`. Nested
  names compare as paths now; an announced name covers the ones below it
- An HMAC that is no string ended the validation with a `TypeError`, and a value in place
  of the Antibot parameters made `ParameterScope::extract()` return a string from a method
  declared to return an array. An HMAC of the wrong type fails with `MISSING_HMAC`, a
  timestamp that is no number of seconds with `INVALID_HMAC`, and a value in place of the
  parameters counts as no armor

## 2.2.1 - 2026-11-27

### Fixed
- PHP 8.4 and later deprecate parameters that are nullable only through their default
  `null`. They are declared nullable now, which PHP 7.4 understands as well. The tests run
  on PHP 7.4 and 8.5 and fail on any deprecation
- `Antibot::armorInputs()` named a class `InputElement` in its docblock that does not exist
  in its namespace. It names `Jkphl\Antibot\Infrastructure\Model\InputElement` now, which
  static analysis of an application can follow

## 2.2.0 - 2026-11-22

### Added
- `ParameterStopwordValidator`, refusing a submission whose fields carry a stopword.
  Stopwords match whole words or phrases, ignore casing and may end or start in a `*`
  wildcard. They come from the new `StopwordListInterface`, which takes no part in the
  signature and is only asked when there is something to check; `ArrayStopwordList`
  covers static lists
- `Text::containsTerm()` and `Text::findTerm()`

## 2.1.0 - 2026-09-01

### Added
- `Antibot::setClientAddress()`, so the application can state the address it resolved
  itself. Which header carries the real address behind a proxy, and which hops may be
  trusted, is knowledge the surrounding application has and this library does not

### Fixed
- `BanValidator` and the IP lookup validators asked the request for `REMOTE_ADDR`, which
  behind a reverse proxy is the proxy — the same value for every visitor. A ban imposed on
  it locked out everybody, and a whitelist entry would have let everybody through.
  Measured on a production site: two bans, both on container addresses of the proxy
  network, and the form refused every visitor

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
