<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Denies addresses the guard can prove are junk: broken syntax, reserved
 * TLDs, disposable providers, and (with an API key) undeliverable mailboxes
 * and domains on the API's curated blocklist.
 *
 *     #[VerifiedEmail]
 *     #[VerifiedEmail(blockOn: ['invalid', 'disposable', 'blocked_domain', 'role'])]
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

    public string $message = "This email address can't receive mail. Check it for typos.";

    /** @var list<string>|null null = bundle defaults */
    public ?array $blockOn = null;

    /** @var list<string>|null null = bundle defaults */
    public ?array $reviewOn = null;

    /**
     * @param list<string>|null $blockOn verdicts and signals that deny, replacing the bundle's list; null keeps the bundle defaults
     * @param list<string>|null $reviewOn verdicts and signals that flag for review; null keeps the bundle defaults
     * @param string[]|null $groups
     */
    #[HasNamedArguments]
    public function __construct(
        ?array $blockOn = null,
        ?array $reviewOn = null,
        ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        // Null, not []: passing an options array to the base constructor is
        // deprecated since symfony/validator 7.3 and fatal in 8.0.
        parent::__construct(null, $groups, $payload);

        $this->blockOn = $blockOn;
        $this->reviewOn = $reviewOn;
        $this->message = $message ?? $this->message;
    }
}
