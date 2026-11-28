# Antibot documentation

* [How it works](#how-it-works)
* [Setting up an instance](#setting-up-an-instance)
* [Validators](#validators)
* [Reading the result](#reading-the-result)
* [Blocking and bans](#blocking-and-bans)
* [Hardening](#hardening)
* [Integrating with a framework](#integrating-with-a-framework)
* [Testing](#testing)

## How it works

Antibot is stateless. It stores nothing between requests — no tokens in a database, no
session variables of its own. The protection rests on two mechanisms.

### Unguessable field names

Every instance is built from a session-persistent key and a form identifier. On first
use it freezes and derives a signature:

```
signature       = sha1(secret + session + serialize([prefix, validators]))
parameterPrefix = prefix + "_" + signature
```

All hidden fields live below `parameterPrefix`. Three consequences follow, and together
they defeat the bulk of generic form spam:

* **Session bound.** An armor scraped in one session is not found in another. The
  submission is reported as *skipped*, never as valid.
* **Form bound.** The same holds across forms of one site.
* **Configuration bound.** The validators themselves are serialized into the signature.
  Change a honeypot name or a time window and every form already handed out becomes
  worthless.

Because the signature is derived by serializing the validators, collaborators that carry
mutable state — lookup strategies, stores — are represented by their class name only.
Otherwise the contents of a blacklist would rename the fields of every open form.

### A signed token that carries its own timestamp

```
hmac = hash_hmac('sha1', serialize(params), secret + session)
```

`params` always starts with the session key and gains, depending on configuration, the
request method the form was served under, a marker for follow-up submissions, and the
second the form was rendered.

Validation recomputes the HMAC for the submitted timestamp. If the timestamp lies
outside the configured window the submission is refused immediately; if it lies inside
but the HMAC does not match it, the token was tampered with. Only a submission that
arrives without a timestamp at all makes Antibot probe backwards through the window, and
that probing is capped (`HmacValidator::MAXIMUM_TIMING_PROBES`) so that a stripped field
cannot be used to buy thousands of hash computations for the price of one request.

## Setting up an instance

```php
use Jkphl\Antibot\Ports\Antibot;

$antibot = new Antibot($sessionId, 'contact-form');
```

| Method | Purpose |
|---|---|
| `setPrefix(string $prefix)` | Change the form identifier |
| `setSecret(string $secret)` | Mix an installation wide secret into signature and HMAC |
| `setClock(ClockInterface $clock)` | Replace the source of the current time |
| `setParameterScope(...$nodes)` | Nest Antibot's parameters inside a framework's own |
| `setDataSources(int $sources)` | Read the armor from `SOURCE_GET`, `SOURCE_POST` or both |
| `addValidator(ValidatorInterface $v)` | Add a validator |
| `block()` | Hand out an armor that cannot validate |

All of these must be called **before** the first `armor()` or `validate()`; afterwards
the instance is immutable and refuses further configuration with a `RuntimeException`.

Two exceptions, both on purpose. `setLogger()` stays open because attaching a logger
changes no decision. And `block()` stays open because it is used *during* a run: a
validator that recognizes a banned subject blocks the instance long after configuration
has closed.

**`setSecret()` is worth the two minutes.** Without it the whole protection rests on the
session identifier alone. Any per-installation constant will do — in TYPO3, for example,
`$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']`.

**`setDataSources(Antibot::SOURCE_POST)`** keeps an attacker from supplying the armor
through the query string. Leave it at the default only if the form legitimately submits
by GET.

Rendering and validating:

```php
echo $antibot->armor($request);          // HTML string
$inputs = $antibot->armorInputs($request); // InputElement[], for your own rendering
$result = $antibot->validate($request);
```

## Validators

Validators run in the order of their `POSITION`, lowest first. A whitelist hit ends the
chain; nothing after it can overrule a trusted address.

### HmacValidator (100)

The core. Without it there is no timing, no method vector and no signed token.

```php
$hmac = new HmacValidator();
$hmac->setMethodVector(HmacValidator::METHOD_GET, HmacValidator::METHOD_POST);
$hmac->setSubmissionTimes(3600, 3, 1); // maximum, minimum, minimum for follow-ups
```

`setSubmissionTimes()` takes whole seconds and refuses what it cannot honour with an
`InvalidArgumentException::INVALID_SUBMISSION_TIMES`: a minimum below three seconds, a
follow-up minimum below one, a maximum above an hour or below either minimum. It used to
clamp them, so that a maximum of 7200 silently meant 3600.

### HoneypotValidator (50)

```php
new HoneypotValidator(['email' => 'email', 'personal' => ['name' => 'text']], $renderer);
```

Fields that no browser fills in. The optional renderer wraps each element so it can be
hidden accessibly — the fields must be invisible *and* unreachable for assistive
technology, which is why hiding is left to the integrator rather than guessed at here.

A honeypot passes only when it comes back exactly as it was handed out: empty. A single
space counts as touched, as does an array — a shape no form control produces.

### ParameterPlausibilityValidator (60)

```php
new ParameterPlausibilityValidator([
    'message'       => ['minWords' => 5, 'maxLength' => 5000],
    'contact[name]' => ['minLength' => 2],
]);
```

Rules: `minWords`, `maxWords`, `minLength`, `maxLength`. Words are runs of letters,
digits and marks, so `!!! ??? ...` counts as none. Lengths are characters, not bytes.
A limit is a whole number of 0 or more, as an integer or a string of digits; anything
else, and a minimum above its maximum, throws an `InvalidArgumentException::INVALID_LIMIT`.
A maximum of 0 means what it says: nothing may be entered.

Absent and empty fields are passed over — whether a field must be filled in at all is
the surrounding form's business.

### ParameterLinkValidator (61)

```php
new ParameterLinkValidator(['message'], 1);
```

Caps hyperlinks per field. Counts URL schemes, `www.`, BBCode `[url]` and HTML anchors;
plain e-mail addresses and sentence-ending dots are not links. Set the threshold high
enough that the people you want to hear from stay through.

### ParameterEqualityValidator (62)

```php
new ParameterEqualityValidator(['name', 'subject', 'message']);
```

Refuses submissions in which several unrelated fields carry one and the same value.
Comparison ignores casing and collapses whitespace. Empty fields are ignored.

### ParameterStopwordValidator (63)

```php
new ParameterStopwordValidator(new ArrayStopwordList(['casino*', 'free bitcoin']), ['subject', 'message']);
```

Refuses a submission as soon as one of the given fields carries a stopword. A stopword
is a word or a phrase; it matches whole words only and ignores casing, Unicode included,
so `sex` leaves "Sussex" alone. The words of a phrase may be separated by any whitespace.
A `*` stands for any number of further letters: `casino*` also catches "casinos" and
"Casinobonus". A term made of wildcards alone matches nothing.

There is no threshold — a single hit refuses. Keep the list sharp: a term an honest
person might type refuses that person, and a refusal that ends in a ban keeps them out.

The terms come from a `StopwordListInterface`, which is only asked once a field to check
is actually present. `ArrayStopwordList` covers static lists; terms that have to be
maintained at runtime belong behind a list of your own. Like the lookup strategies, the
list takes no part in the signature, so editing it does not rename the fields of forms
already handed out.

### ParameterSetValidator (40)

```php
(new ParameterSetValidator(['name', 'email', 'message']))->requireComplete();
```

Compares the submitted field names against the announced ones. Antibot's own parameter
is recognized and never counts as unexpected; everything else a framework adds — state,
page counters, tokens — has to be announced or tolerated via `tolerateUnexpected()`.

An optional third argument scopes the comparison, e.g. `'tx_form_formframework'`.

Nested names compare as paths. An announced `address` covers everything below it, such
as `address[city]` and `address[street]`; an announced `address[city]` covers only itself,
so that `address[street]` is unexpected and, with `requireComplete()`, a missing city
fails.

### BanValidator (15) and DuplicateValidator (30)

Both need to remember something beyond the request and therefore take an
`ExpiringStoreInterface`. The library ships an in-memory implementation for tests;
durable storage is the integrator's job. See [Blocking and bans](#blocking-and-bans).

### Lookup validators (0, 10, 20)

`IpWhitelistValidator` (0), `IpBlacklistValidator` (10) and
`ParameterBlacklistValidator` (20) take a `LookupStrategyInterface`.
`ArrayLookupStrategy` covers small, static pools; anything larger belongs behind a
strategy of your own.

A validator that does not declare a position of its own inherits −1 and therefore runs
ahead of all of these. Where two validators share a position, registration order decides
— the library sorts stably, which PHP's own `usort()` does not promise before 8.0.

## Reading the result

```php
$result = $antibot->validate($request);
```

| Method | Meaning |
|---|---|
| `isValid()` | The submission passed. **False** for a skipped one as well. |
| `isFailed()` | A validator actively refused the submission |
| `isSkipped()` | No Antibot data was submitted at all, under any signature of the form |
| `isWhitelisted()` / `getWhitelists()` | A whitelist ended the chain |
| `isBlacklisted()` / `getBlacklists()` | A blacklist or ban matched |
| `hasErrors()` / `getErrors()` | The exceptions raised, in order; every refusal carries one |

The distinction between *failed* and *skipped* matters. A request that carries no armor
is skipped, and treating that as a pass would let every unarmored submission through.
Accept a submission only on `isValid()`.

Error codes identify the reason: `HmacValidationException::EXPIRED`,
`ContentValidationException::TOO_FEW_WORDS` and so on. They are what a user-facing
message, or a ban decision, should be built on. A validator that refuses without an
exception of its own leaves an `ErrorException::REFUSED` naming its class, so a caller can
always tell what failed besides the reason it is looking at.

The `HmacValidator` tells apart what a person may run into from what only a forgery
produces:

| Code | Meaning |
|---|---|
| `EXPIRED` | A genuine armor, submitted after the maximum time; someone took long |
| `TOO_EARLY` | A genuine armor, submitted before the minimum time |
| `STALE` | Armor of this form under another signature: the session started or changed while the form was open, or its configuration or the secret did |
| `MISSING_HMAC` | The armor carries no HMAC, or no string |
| `INVALID_HMAC` | The HMAC does not match its timestamp, or the timestamp is no number |
| `INVALID_REQUEST_TIMING` | No timestamp was submitted, and probing the window found none |

The signature is checked before the window, so only a genuine armor can be expired or too
early. An application can therefore let a person send an expired form again, with what
they entered and a fresh armor, without letting a forgery escape a ban. A stale armor
cannot be verified, as it was signed with another key; it deserves the same treatment as
a submission without any armor. The armor handed out along with an expired or stale
submission is a follow-up, so the form may come back after the follow-up minimum.

## Blocking and bans

Antibot enforces bans; it never imposes them. Who has earned one, and for how long, is a
policy question, and storing that decision needs persistence the library deliberately
does not have.

```php
use Jkphl\Antibot\Ports\Store\ArrayExpiringStore;
use Jkphl\Antibot\Ports\Validators\BanValidator;

$ban = new BanValidator($store);                 // by client address
$ban = new BanValidator($store, 'email');        // by the value of a form field
$antibot->addValidator($ban);

$result = $antibot->validate($request);
if ($result->isFailed()) {
    $store->remember($ban->getSubjectKey($request), 3600);
}
```

A banned subject is refused *and* the instance blocks itself, so the armor it hands out
afterwards cannot validate either — a ban that expires does not resurrect the forms
issued while it was in force.

`DuplicateValidator` works the same way but never writes on its own:

```php
$duplicate = new DuplicateValidator($store, ['subject', 'message']);
$antibot->addValidator($duplicate);

if ($result->isValid()) {
    $store->remember($duplicate->getFingerprint($request), 86400);
}
```

Recording on every validation would be a trap: a multi-page form validates once per
step, and the second step would arrive as a duplicate of the first.

Repeated content fails with `ContentValidationException::REPEATED_CONTENT`, not as a
blacklist hit: it may come from a person who sent the form twice, and deserves an answer
such as "this has reached us already" rather than a ban. Whether it was the only reason is
up to the other errors of the result.

Implement `ExpiringStoreInterface` against whatever storage the application already has:

```php
interface ExpiringStoreInterface
{
    public function has(string $key): bool;
    public function remember(string $key, int $lifetime): void;
    public function expiresAt(string $key): ?int;
    public function forget(string $key): void;
}
```

## Hardening

What the library does to resist an attacker who understands it, beyond the two
mechanisms above. Each of these is pinned down by a test; the numbers were measured on
PHP 7.4.

**Timing checks cost the server nothing.** A submitted timestamp is the only candidate
worth probing — anyone able to forge a matching HMAC for a different second could have
submitted that second instead. Outside the window the submission is refused at once,
rather than searching the window on its behalf. That turns the cheapest attack, an
instant submission, from 24 ms of hashing into 0.27 ms.

**Probing is capped.** Only a submission that carries no timestamp at all makes Antibot
search backwards, and never further than `HmacValidator::MAXIMUM_TIMING_PROBES` seconds.
Without the cap, leaving one field out bought roughly 7200 HMAC computations per
request.

**HMACs are compared with `hash_equals()`.** Loose comparison of two hexadecimal digests
is the classic magic-hash trap under PHP 7, and a strict one still leaks timing.

**A honeypot passes only when it comes back exactly as handed out.** An empty string is
the one value a browser returns untouched. A lone space is not, and neither is an array
— `strlen()` on an array yields `null`, and the plain length check used to wave that
straight through.

**A blocked instance poisons its own armor.** The HMAC it hands out cannot validate, so
a ban that expires does not resurrect the forms issued while it was in force.

**Collaborators never reach the signature.** Lookup strategies and stores are serialized
as their class name, so the contents of a blacklist cannot rename the fields of forms
that are already out there — and restoring such a validator is refused outright, because
one missing its collaborator would answer yes to everything.

**The validator order is the library's promise, not the runtime's.** Equal positions
keep registration order.

**An installation secret decouples the protection from the session generator.** Without
`setSecret()` everything rests on the session identifier alone.

**`setDataSources(Antibot::SOURCE_POST)`** keeps an attacker from supplying the armor
through the query string.

## Integrating with a framework

Frameworks nest form parameters. Tell Antibot about that nesting so it can find its own
parameters inside it and write them back in the right place:

```php
$antibot->setParameterScope('tx_form_formframework', $formIdentifier);
$scoped = $antibot->getScopedParameters(['hmac' => '…']);
```

The session key should be the framework's own session identifier — anything that is
stable for one visitor and unpredictable for everyone else.

## Testing

```bash
composer test          # PHPUnit
composer check-style   # PHP_CodeSniffer, PSR-12
composer mess          # PHPMD
composer mess-tests    # PHPMD, test ruleset
composer depgraph      # Re-render the dependency graph in the README
```

Time dependent behaviour is exercised through `ClockInterface`, never by waiting:

```php
use Jkphl\Antibot\Tests\Model\TestClock;

$clock = new TestClock();
$antibot->setClock($clock);
$post = $antibot->armorInputs($request);
$clock->advance(10);
```

That keeps the suite fast, and it makes the boundaries testable at all — the second
before a limit and the second after it are a coin toss for a test built on `sleep()`.
