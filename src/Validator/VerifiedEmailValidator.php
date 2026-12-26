<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Validator;

use Emailsherlock\EmailGuard\Result;
use Emailsherlock\EmailGuard\Signal;
use Emailsherlock\EmailGuardBundle\Event\GuardDecisionEvent;
use Emailsherlock\EmailGuardBundle\GuardFactory;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class VerifiedEmailValidator extends ConstraintValidator
{
    public function __construct(
        private readonly GuardFactory $guards,
        private readonly ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof VerifiedEmail) {
            throw new UnexpectedTypeException($constraint, VerifiedEmail::class);
        }
        // Empty values are NotBlank's job, mirroring the stock Email constraint.
        if ($value === null || $value === '') {
            return;
        }
        if (!\is_string($value) && !$value instanceof \Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        $address = (string) $value;
        $result = $this->guards
            ->create($constraint->blockOn, $constraint->reviewOn)
            ->check($address);

        // Hand every decision to whoever is listening (default: the deny-log
        // listener). Listeners filter what they care about; the bundle never
        // hard-wires what happens to a decision beyond the violation below.
        $this->dispatcher?->dispatch(new GuardDecisionEvent($result, $address, $this->domainOf($address)));

        if ($result->isDenied()) {
            $this->context->buildViolation($this->messageFor($result, $constraint))
                ->setParameter('{{ reasons }}', implode(', ', $result->reasons))
                ->setCode(VerifiedEmail::DENIED_ERROR)
                ->addViolation();
        }
    }

    /**
     * One address can be denied on several grounds. A blocklisted domain is
     * named first, because no other mailbox there would pass either. The
     * verdict comes next, then the other signals in the core's order.
     */
    private function messageFor(Result $result, VerifiedEmail $constraint): string
    {
        // A degraded check was denied by fail_open: false, not by block_on.
        if ($result->degraded) {
            return $constraint->message;
        }

        $verdict = $result->verdict->value;
        $found = [$verdict, ...$result->reasons];
        $blockOn = $this->guards->blockOn($constraint->blockOn);
        foreach ([Signal::BLOCKED_DOMAIN, $verdict, ...Signal::names()] as $cause) {
            if (\in_array($cause, $found, true) && \in_array($cause, $blockOn, true)) {
                return $constraint->messageFor($cause);
            }
        }

        return $constraint->message;
    }

    /**
     * Domain part for the event: lowercased, null when there is no @ (syntax
     * failure). Not personal data, unlike the local part.
     */
    private function domainOf(string $address): ?string
    {
        $at = strrpos($address, '@');
        if ($at === false) {
            return null;
        }
        $domain = strtolower(substr(trim($address), $at + 1));

        return $domain === '' ? null : $domain;
    }
}
