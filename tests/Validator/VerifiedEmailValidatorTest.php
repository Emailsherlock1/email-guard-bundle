<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Tests\Validator;

use Emailsherlock\EmailGuardBundle\Event\GuardDecisionEvent;
use Emailsherlock\EmailGuardBundle\Tests\Support\GuardFactoryBuilder;
use Emailsherlock\EmailGuardBundle\Validator\VerifiedEmail;
use Emailsherlock\EmailGuardBundle\Validator\VerifiedEmailValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class VerifiedEmailValidatorTest extends ConstraintValidatorTestCase
{
    /** @var list<GuardDecisionEvent> */
    private array $events = [];

    protected function createValidator(): VerifiedEmailValidator
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(GuardDecisionEvent::class, function (GuardDecisionEvent $e): void {
            $this->events[] = $e;
        });

        return new VerifiedEmailValidator(GuardFactoryBuilder::build(), $dispatcher);
    }

    public function testDispatchesAnEventForEveryDecision(): void
    {
        $this->validator->validate('jane@acme-corp.com', new VerifiedEmail());      // allow
        $this->validator->validate('x@mailinator.com', new VerifiedEmail());        // deny

        self::assertCount(2, $this->events);
        self::assertSame('allow', $this->events[0]->result->action->value);
        self::assertSame('deny', $this->events[1]->result->action->value);
    }

    public function testEventCarriesResultRawInputAndExtractedDomain(): void
    {
        $this->validator->validate('deleted+user274@deleted.invalid', new VerifiedEmail());

        self::assertCount(1, $this->events);
        $event = $this->events[0];
        self::assertSame('invalid', $event->result->verdict->value);
        self::assertContains('reserved_tld', $event->result->reasons);
        // input carries the raw address (PII, the listener's responsibility);
        // domain is the extracted, non-PII part.
        self::assertSame('deleted+user274@deleted.invalid', $event->input);
        self::assertSame('deleted.invalid', $event->domain);
    }

    public function testEventDomainIsNullOnSyntaxFailureWithoutAt(): void
    {
        $this->validator->validate('not-an-address', new VerifiedEmail());

        self::assertNull($this->events[0]->domain);
        self::assertSame('not-an-address', $this->events[0]->input);
    }

    public function testNullIsSkipped(): void
    {
        $this->validator->validate(null, new VerifiedEmail());
        $this->assertNoViolation();
        self::assertSame([], $this->events);
    }

    public function testEmptyStringIsSkipped(): void
    {
        $this->validator->validate('', new VerifiedEmail());
        $this->assertNoViolation();
    }

    public function testCleanAddressPassesWithoutApiKey(): void
    {
        $this->validator->validate('jane@acme-corp.com', new VerifiedEmail());
        $this->assertNoViolation();
    }

    public function testReservedTldIsDenied(): void
    {
        $constraint = new VerifiedEmail();
        $this->validator->validate('deleted+user274@deleted.invalid', $constraint);

        $this->buildViolation($constraint->message)
            ->setParameter('{{ reasons }}', 'reserved_tld')
            ->setCode(VerifiedEmail::DENIED_ERROR)
            ->assertRaised();
    }

    public function testBadSyntaxIsDenied(): void
    {
        $constraint = new VerifiedEmail();
        $this->validator->validate('not-an-address', $constraint);

        $this->buildViolation($constraint->message)
            ->setParameter('{{ reasons }}', 'bad_syntax')
            ->setCode(VerifiedEmail::DENIED_ERROR)
            ->assertRaised();
    }

    /**
     * A line feed at the end of the local part or of a domain label passed
     * the syntax check before email-guard-core 0.4.2 (EM-4971). The bundle
     * requires ^0.4.2 for that fix, and this case fails on any older core.
     */
    #[DataProvider('lineFeedAtEndOfPartProvider')]
    public function testLineFeedAtEndOfPartIsDenied(string $address): void
    {
        $constraint = new VerifiedEmail();
        $this->validator->validate($address, $constraint);

        $this->buildViolation($constraint->message)
            ->setParameter('{{ reasons }}', 'bad_syntax')
            ->setCode(VerifiedEmail::DENIED_ERROR)
            ->assertRaised();
    }

    /** @return iterable<string, array{string}> */
    public static function lineFeedAtEndOfPartProvider(): iterable
    {
        yield 'local part' => ["jane\n@acme-corp.com"];
        yield 'domain label' => ["jane@acme-corp\n.com"];
    }

    public function testDisposableIsDenied(): void
    {
        $this->validator->validate('x@mailinator.com', new VerifiedEmail());

        $this->buildViolation('This is a disposable email address. Use a permanent one.')
            ->setParameter('{{ reasons }}', 'disposable_provider')
            ->setCode(VerifiedEmail::DENIED_ERROR)
            ->assertRaised();
    }

    public function testPerConstraintBlockOnOverride(): void
    {
        $this->validator->validate('x@mailinator.com', new VerifiedEmail(blockOn: ['invalid']));
        $this->assertNoViolation();
    }

    public function testCustomMessage(): void
    {
        $constraint = new VerifiedEmail(message: 'Use a permanent address.');
        $this->validator->validate('x@yopmail.com', $constraint);

        $this->buildViolation('Use a permanent address.')
            ->setParameter('{{ reasons }}', 'disposable_provider')
            ->setCode(VerifiedEmail::DENIED_ERROR)
            ->assertRaised();
    }

    /**
     * @param array<string, mixed> $answer
     * @param list<string> $blockOn
     */
    #[DataProvider('apiDenialProvider')]
    public function testMessageNamesWhatDeniedTheAddress(array $answer, array $blockOn, string $expected): void
    {
        self::assertSame($expected, $this->messageShownFor($answer, new VerifiedEmail(blockOn: $blockOn)));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>, string}> */
    public static function apiDenialProvider(): iterable
    {
        $typo = "This email address can't receive mail. Check it for typos.";
        $blocked = "Email addresses at this domain aren't accepted here.";
        $disposable = 'This is a disposable email address. Use a permanent one.';
        $business = 'Use your business email address for this form.';
        $default = ['invalid', 'disposable', 'blocked_domain'];
        $onBlocklist = ['domain' => ['blocked' => true]];

        yield 'invalid' => [['result' => 'invalid'], $default, $typo];
        yield 'disposable' => [['result' => 'disposable'], $default, $disposable];
        yield 'blocked domain' => [['result' => 'unknown'] + $onBlocklist, $default, $blocked];
        yield 'blocked domain beats the verdict' => [['result' => 'invalid'] + $onBlocklist, $default, $blocked];
        yield 'blocked domain outside block_on is not the cause' => [['result' => 'disposable'] + $onBlocklist, ['disposable'], $disposable];
        yield 'free email' => [['result' => 'valid', 'free_email' => true], [...$default, 'free_email'], $business];
        yield 'broken mailbox at a free provider' => [['result' => 'invalid', 'free_email' => true], [...$default, 'free_email'], $typo];
        yield 'name without a default of its own' => [['result' => 'role'], ['role'], $typo];
    }

    public function testMessagesEntryReplacesOnlyItsOwnDefault(): void
    {
        $constraint = new VerifiedEmail(messages: ['blocked_domain' => 'Contact us.']);

        self::assertSame('Contact us.', $this->messageShownFor(['result' => 'unknown', 'domain' => ['blocked' => true]], $constraint));
        self::assertSame(VerifiedEmail::DEFAULT_MESSAGES['disposable'], $this->messageShownFor(['result' => 'disposable'], $constraint));
    }

    public function testMessagesEntryWinsOverACustomMessage(): void
    {
        $constraint = new VerifiedEmail(message: 'Not this one.', messages: ['disposable' => 'Use a permanent address.']);

        self::assertSame('Use a permanent address.', $this->messageShownFor(['result' => 'disposable'], $constraint));
        self::assertSame('Not this one.', $this->messageShownFor(['result' => 'unknown', 'domain' => ['blocked' => true]], $constraint));
    }

    public function testASignalThatOnlyFlagsIsNotTheCause(): void
    {
        $shown = $this->messageShownFor(
            ['result' => 'disposable', 'domain' => ['blocked' => true]],
            new VerifiedEmail(),
            ['block_on' => ['disposable'], 'review_on' => ['blocked_domain']],
        );

        self::assertSame(VerifiedEmail::DEFAULT_MESSAGES['disposable'], $shown);
    }

    public function testDegradedDenialKeepsTheGeneralMessage(): void
    {
        $shown = $this->messageShownFor(
            ['degraded' => true],
            new VerifiedEmail(messages: ['unknown' => 'Not this one.']),
            ['fail_open' => false, 'block_on' => ['unknown']],
        );

        self::assertSame(VerifiedEmail::DEFAULT_MESSAGE, $shown);
    }

    /**
     * @param array<string, mixed> $answer
     * @param array<string, mixed> $config
     */
    private function messageShownFor(array $answer, VerifiedEmail $constraint, array $config = []): string
    {
        $context = $this->createContext();
        $validator = new VerifiedEmailValidator(GuardFactoryBuilder::withApiAnswer($answer, $config));
        $validator->initialize($context);
        $validator->validate('jane@acme-corp.com', $constraint);

        self::assertCount(1, $context->getViolations());

        return (string) $context->getViolations()->get(0)->getMessageTemplate();
    }
}
