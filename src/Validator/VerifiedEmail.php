<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Validator;

use Emailsherlock\EmailGuard\Signal;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Denies addresses the guard can prove are junk: broken syntax, reserved
 * TLDs, disposable providers, and (with an API key) undeliverable mailboxes
 * and domains on the API's curated blocklist.
 *
 *     #[VerifiedEmail]
 *     #[VerifiedEmail(blockOn: ['invalid', 'disposable', 'blocked_domain', 'role'])]
 *     #[VerifiedEmail(messages: ['disposable' => 'Use a permanent address.'])]
 *
 * Runs wherever Symfony validation runs: forms, API DTOs, manual validate().
 * A guard action of `review` adds no violation; review flows read the guard
 * result directly instead of going through validation.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class VerifiedEmail extends Constraint
{
    public const DENIED_ERROR = '3f1d2c7a-9b4e-4d6f-8a2c-5e7b0d9f1a3c';

    protected const ERROR_NAMES = [
        self::DENIED_ERROR => 'DENIED_ERROR',
    ];

    public const DEFAULT_MESSAGE = "This email address can't receive mail. Check it for typos.";

    /**
     * Defaults for block_on names where DEFAULT_MESSAGE is wrong: the address
     * can receive mail, and there is no typo to find.
     *
     * @var array<string, string>
     */
    public const DEFAULT_MESSAGES = [
        // Verdict::Disposable, spelled out: enum values in constants need PHP 8.2.
        'disposable' => 'This is a disposable email address. Use a permanent one.',
        Signal::BLOCKED_DOMAIN => "Email addresses at this domain aren't accepted here.",
        Signal::FREE_EMAIL => 'Use your business email address for this form.',
    ];

    public string $message = self::DEFAULT_MESSAGE;

    /** @var array<string, string> block_on name => message, see {@see self::messageFor()} */
    public array $messages = [];

    /** @var list<string>|null null = bundle defaults */
    public ?array $blockOn = null;

    /** @var list<string>|null null = bundle defaults */
    public ?array $reviewOn = null;

    /**
     * @param list<string>|null $blockOn verdicts and signals that deny, replacing the bundle's list; null keeps the bundle defaults
     * @param list<string>|null $reviewOn verdicts and signals that flag for review; null keeps the bundle defaults
     * @param string|null $message shown for every denial without an entry in $messages; setting it also replaces DEFAULT_MESSAGES
     * @param string[]|null $groups
     * @param array<string, string>|null $messages message per verdict or signal, keyed by its block_on name
     */
    #[HasNamedArguments]
    public function __construct(
        ?array $blockOn = null,
        ?array $reviewOn = null,
        ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
        ?array $messages = null,
    ) {
        // Null, not []: passing an options array to the base constructor is
        // deprecated since symfony/validator 7.3 and fatal in 8.0.
        parent::__construct(null, $groups, $payload);

        $this->blockOn = $blockOn;
        $this->reviewOn = $reviewOn;
        $this->message = $message ?? $this->message;
        $this->messages = $messages ?? $this->messages;
    }

    /**
     * The message for a denial caused by this verdict or signal: its entry in
     * $messages, else a $message of your own, else the bundle's default.
     */
    public function messageFor(string $cause): string
    {
        if (isset($this->messages[$cause])) {
            return $this->messages[$cause];
        }
        if ($this->message !== self::DEFAULT_MESSAGE) {
            return $this->message;
        }

        return self::DEFAULT_MESSAGES[$cause] ?? $this->message;
    }
}
