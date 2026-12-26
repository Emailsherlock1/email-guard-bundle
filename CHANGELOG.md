# Changelog

## [0.9.0] - 2026-12-26

### Changed

- The violation says what denied the address. Disposable addresses, domains on
  the blocklist and (where you block them) freemail addresses no longer read
  "This email address can't receive mail. Check it for typos.": they can
  receive mail, and there is no typo to find. A `message:` of your own still
  covers every denial. **If you translate the default message in your
  `validators` catalog, add the three new ones**
  (`VerifiedEmail::DEFAULT_MESSAGES`). (EM-5940)

### Added

- `messages` on `VerifiedEmail`: one message per verdict or signal, keyed by
  its `block_on` name. It wins over `message`.
- `GuardFactory::blockOn()`: the `block_on` list in effect for a constraint.

## [0.8.0] - 2026-12-25

### Changed

- The default `block_on` is `['invalid', 'disposable', 'blocked_domain']`, taken
  from `EmailGuard::DEFAULT_BLOCK_ON` of email-guard-core 0.9.0, which this
  release requires (`^0.9`). A domain on the API's curated blocklist comes back
  as `unknown` with no reason, so the old default let a confirmed phishing
  domain through. **If you set `block_on` in `email_guard.yaml` or `blockOn` on
  a constraint, add `blocked_domain`**: your list replaces the default.
  (EM-5815)

### Added

- `block_on` / `review_on` accept the signals `blocked_domain`, `free_email` and
  `parked` (spec 1.8.0). `free_email` belongs on the one form that expects
  business addresses, as a per-constraint `blockOn` / `reviewOn`.

## [0.7.0] - 2026-12-22

### Changed

- Require `emailsherlock/email-guard-core: ^0.8`, which honors the
  server-signalled degrade (spec 1.7.0). When your account's monthly guard
  quota is used up, the API answers `degraded: true`; the guard now treats that
  like an outage (verdict `unknown`, `fail_open` decides, `block_on` /
  `review_on` do not apply) and reports the reason `quota_exhausted`. Before,
  a config with `unknown` in `block_on` denied every signup until the quota
  reset. No bundle code changed. (EM-1248)

## [0.6.1] - 2026-12-21

### Fixed

- 0.6.0 passed `property_key` on to the core guard, which rejects unknown
  config keys, so every check threw `InvalidArgumentException`, with or without
  the option set. Do not use 0.6.0. (EM-1263)

## [0.6.0] - 2026-12-21

### Added

- `property_key` config option: the key of a guard property from your
  dashboard. Reported decisions carry it, so the dashboard splits them per site
  or form. Optional; without it decisions count for the account as a whole, as
  before. (EM-1263)

### Changed

- Require `emailsherlock/email-guard-core: ^0.7`, whose reporter sends the key.

## [0.5.0] - 2026-12-21

### Changed

- Require `emailsherlock/email-guard-core: ^0.6`, which adds the `spam_trap`
  signal (spec 1.5.0). `block_on` / `review_on` now accept `spam_trap` next to
  `relay` and the verdicts, to deny or flag addresses whose mail host is a
  known or suspected spam trap. `review_on` is the better list for it: one of
  its two sources is a heuristic and can be wrong about a real mailbox.
  (EM-2292)
- No bundle API change. `block_on` / `review_on` have always passed through to
  the core library, which is exactly why a `review_on: ['spam_trap']` written
  before this release did nothing at all and said nothing about it. The version
  requirement is the fix.
- The step is from core `^0.5.0` (bundle 0.4.0) to `^0.6`. Core 0.5's
  default host `api.hostsherlock.com` already arrived with bundle 0.4.0. New
  from core 0.6 besides `spam_trap`: `Signal::names()`, and a
  signal's detail field (`relayProvider`, `spamTrapType`) is now null unless
  its own signal is true.

## [0.4.0] - 2026-12-21

### Changed

- The default `base_url` is `https://api.hostsherlock.com`, taken from
  `EmailGuard::DEFAULT_BASE_URL` of email-guard-core 0.5.0, which this release
  requires (`^0.5.0`). Until 0.3.3 the bundle defaulted to
  `https://api.emailsherlock.com`, the API's previous host name, which keeps
  working until a date announced separately. An explicit `base_url` in
  `email_guard.yaml` is unaffected.

## [0.3.3] - 2026-11-27

### Fixed

- Require `emailsherlock/email-guard-core: ^0.4.2`. The `^0.3` constraint
  reads as `>=0.3.0 <0.4.0` under Composer's 0.x rule, so no core release
  after 0.3.x ever reached a bundle install. With 0.4.2, the syntax check
  rejects a line feed at the end of the local part or of a domain label
  (`jane\n@example.com`, `jane@example\n.com`), which passed as valid before.
  Core 0.4.0 also arrives: a failed API escalation now names its cause next to
  `api_unavailable` (`api_timeout`, `api_unreachable`, `api_http_5xx`,
  `api_http_4xx`, `api_bad_response`). No bundle API change. (EM-4975)

## [0.3.2] - 2026-11-13

### Changed

- README links point at hostsherlock.com (the product site moved; the API host
  `api.emailsherlock.com` is unchanged).

## [0.3.1] - 2026-06-19

### Changed

- Require `emailsherlock/email-guard-core: ^0.3`, which adds the `relay` signal
  (spec 1.2.0). `block_on` / `review_on` now accept `relay` alongside the
  verdicts to deny or flag relay / forwarding / alias-masking senders (Apple
  Hide My Email, SimpleLogin, addy.io, Cloudflare Email Routing). No bundle API
  change: `block_on` / `review_on` already pass through to the core library.
  (EM-1048)

## [0.3.0] - 2026-06-14

### Added

- `GuardDecisionEvent` (EM-1014): dispatched for every decision (allow, deny,
  review). Register a listener to handle blocks however you want (own log
  channel, own store, metrics, webhook). Carries the result, the raw input,
  and the extracted domain. The raw input is PII and the listener author owns
  it; the domain is not personal data.

### Changed

- The deny-log (0.2.1) moved from inline in the validator into a default
  listener, `GuardDecisionLogListener` (same behaviour: logs denies as
  `email_guard.denied`, domain only, key-independent). It is now one
  subscriber on the event, replaceable or removable.
- The validator constructor takes an event dispatcher instead of a logger.


## [0.2.2] - 2026-06-14

### Fixed

- `psr/log` moved from require-dev to require: `VerifiedEmailValidator`
  references `Psr\Log\LoggerInterface` in src, so it is a runtime dependency
  (in practice always present transitively via symfony/http-kernel, but now
  declared correctly).


## [0.2.1] - 2026-06-14

### Added

- Key-independent deny logging (EM-1013): `VerifiedEmailValidator` logs every
  blocked decision via an optional PSR-3 logger (autowired in Symfony) as
  `email_guard.denied` with domain, verdict, reasons, source. Domain only,
  never the address. Gives operators visibility into what the local-only
  guard filters without any API key, credits, or DB.


## [0.2.0] - 2026-06-13

### Added

- Decision-telemetry wiring (EM-1005): registers the core `GuardReporter`
  as a service (integration `symfony-bundle`), injects it into the guard
  factory so every guard records decisions, and flushes the batch on
  `kernel.terminate` via `GuardTelemetryFlushListener`. Key-gated and
  fail-silent, so a form submit never waits on or breaks from the report.

### Changed

- Requires `emailsherlock/email-guard-core` `^0.2` (the reporter lives there).


## [0.1.1] - 2026-06-13

### Fixed

- VerifiedEmail no longer passes an options array to the base Constraint
  constructor (deprecated since symfony/validator 7.3, fatal in 8.0);
  the constructor now carries #[HasNamedArguments].


## [0.1.0] - 2026-06-13

First release, built on email-guard-core 0.1 (email-guard-spec 1.0.0).

### Added

- `VerifiedEmail` constraint + validator with per-constraint
  `blockOn` / `reviewOn` overrides.
- `'verify_email' => true` form option via form type extension.
- Bundle configuration mirroring the spec config keys
  (`api_key`, `block_on`, `review_on`, `fail_open`, `timeout_ms`).
- `EmailGuard` and `GuardFactory` available as services for review flows.
