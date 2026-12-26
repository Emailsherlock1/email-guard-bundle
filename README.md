# email-guard-bundle

Symfony integration for [Email-Guard](https://github.com/Emailsherlock1/email-guard-spec):
blocks junk email addresses at form submit, before they reach your database.

`deleted+user274@deleted.invalid` passes Symfony's `Email` constraint. So does
every disposable address. This bundle adds the missing layer on top of
[email-guard-core](https://github.com/Emailsherlock1/email-guard-core-php):
syntax profile, reserved TLDs, 73k+ disposable domains, all checked locally
with zero latency. An [EmailSherlock API key](https://www.hostsherlock.com/api/docs)
adds live MX, SMTP probe, and a fresh disposable list.

## Install

```bash
composer require emailsherlock/email-guard-bundle
```

Symfony Flex registers the bundle; otherwise add `EmailGuardBundle` to
`config/bundles.php`.

## Configure

Everything is optional. Without config the guard runs local checks with the
spec defaults:

```yaml
# config/packages/email_guard.yaml
email_guard:
    api_key: '%env(default::EMAILGUARD_API_KEY)%'   # optional, null = local only
    property_key: '%env(default::EMAILGUARD_PROPERTY_KEY)%'   # optional, splits the dashboard per site
    fail_open: true
    timeout_ms: 800
    base_url: 'https://api.hostsherlock.com'
    block_on: ['invalid', 'disposable', 'blocked_domain']
    review_on: []
```

Since 0.4.0 the default `base_url` is `https://api.hostsherlock.com`. Earlier
versions call `https://api.emailsherlock.com`, the API's previous host name. It
keeps working until a date we announce separately, so upgrade before then.

**Fail-open is the default on purpose.** If the API is unreachable, local
checks keep working and the rest passes. Your signup form never breaks
because of our API.

### Signals

`block_on` and `review_on` also take signals. A signal is something the API
reports next to the verdict rather than instead of it, so an address can be
`valid` and still carry one. `blocked_domain` is in the default `block_on`; the
others stay inert until you name them:

```yaml
email_guard:
    block_on: ['invalid', 'disposable', 'blocked_domain', 'relay']   # reject masked senders
    review_on: ['spam_trap']                       # hold trap hosts for a look
```

Your own `block_on` replaces the default list, in `email_guard.yaml` and on a
constraint alike. Keep `blocked_domain` in it unless you want blocklisted
domains to pass.

- `relay`: a masked forwarder (Apple Hide My Email, SimpleLogin, Cloudflare
  Email Routing). Deliverable, and it reaches a real person, just not under
  this address.
- `spam_trap`: the mail host is a known or suspected spam trap. It may well
  accept the mail, which is the point: sending to a trap is what costs you
  sender reputation. `$result->spamTrapType` says whether it came from a
  curated registry (`known_trap_domain`) or a heuristic
  (`reputation_heuristic`), which is why `review_on` is the safer list for it.
- `blocked_domain`: the domain is on our curated blocklist of malicious or
  impersonation domains. `$result->blockedDomainLabel` carries a short public
  reason when one was recorded.
- `free_email`: the domain is a freemail provider (gmail.com, web.de, …). Most
  private people use one, so set it on the one form that expects business
  addresses, not in `email_guard.yaml`:
  `#[VerifiedEmail(blockOn: ['invalid', 'disposable', 'blocked_domain', 'free_email'])]`.
  Without a `message:` of your own the visitor then reads *"Use your business
  email address for this form."*
- `parked`: the domain is parked or for sale, which rarely runs a real mailbox.

A name this bundle's core library does not know is inert, never an error, so a
config can name a signal before the install catches up. The flip side is that a
typo behaves exactly the same way: `Signal::names()` lists what your installed
version actually implements.

## Use

As a form option, one line per field:

```php
$builder->add('email', EmailType::class, [
    'verify_email' => true,
]);
```

As a constraint, wherever Symfony validation runs (forms, API DTOs, manual
`validate()`):

```php
use Emailsherlock\EmailGuardBundle\Validator\VerifiedEmail;

#[VerifiedEmail]
private string $email;

#[VerifiedEmail(blockOn: ['invalid', 'disposable', 'blocked_domain', 'role'])]
private string $contactEmail;
```

A denied address produces one violation. Its message depends on what denied the
address:

| `block_on` name | Default message |
|---|---|
| `disposable` | This is a disposable email address. Use a permanent one. |
| `blocked_domain` | Email addresses at this domain aren't accepted here. |
| `free_email` | Use your business email address for this form. |
| any other | This email address can't receive mail. Check it for typos. |

`message:` replaces all four at once. `messages:` replaces them one by one,
keyed by the `block_on` name, and wins over `message:`:

```php
#[VerifiedEmail(messages: [
    'blocked_domain' => 'We can\'t sign you up with this domain. Write to support.',
])]
private string $email;
```

Block on a name from the "any other" row whose addresses do receive mail
(`relay`, `role`, `catch_all`, `spam_trap`)? Give it its own entry in
`messages:`. Every message is a translation key in the `validators` domain.

## Review flows

`review_on` adds no violation, for verdicts and signals alike; validation is
allow-or-deny by design. For a second gate (hold the signup, require confirmation), inject
the guard and read the result yourself:

```php
use Emailsherlock\EmailGuard\EmailGuard;

public function __construct(private EmailGuard $guard) {}

$result = $this->guard->check($email);
if ($result->needsReview()) { ... }
```

## Reacting to decisions

The bundle dispatches a `GuardDecisionEvent` for every decision (allow,
deny, review), so you can react however you like: log to your own channel,
write to your own store, push a metric, fire a webhook. Register a listener:

```php
use Emailsherlock\EmailGuardBundle\Event\GuardDecisionEvent;

#[AsEventListener]
final class MyGuardListener
{
    public function __invoke(GuardDecisionEvent $event): void
    {
        if ($event->result->isDenied()) {
            // $event->domain  -> the domain part (not personal data)
            // $event->input   -> the raw address (PII: your responsibility)
            // $event->result  -> verdict, action, reasons, degraded, ...
        }
    }
}
```

The bundle ships one default listener that logs denies as
`email_guard.denied` (domain only, never the address) via PSR-3, so blocks
are visible even without an API key. It is just one subscriber: to silence
it, override the `email_guard.event.decision_log_listener` service.

For aggregate analytics across your sites, set an API key instead: the guard
then reports decisions to your EmailSherlock account (domain only), no
listener needed. To tell several sites or forms apart, create a property for
each in the dashboard and set its key as `property_key`. Without one, or with
a key your account does not own, decisions count for the account as a whole.
The key only labels events: it needs `api_key` next to it to do anything.

## Custom transport

Bind your own `TransportInterface` (e.g. `Psr18Transport` around your HTTP
client) by decorating the `email_guard.factory` service arguments. The
default uses ext-curl.

## License

MIT, see [LICENSE](LICENSE).
