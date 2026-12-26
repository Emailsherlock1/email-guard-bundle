<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Tests\Support;

use Emailsherlock\EmailGuard\EmailGuard;
use Emailsherlock\EmailGuard\Http\TransportInterface;
use Emailsherlock\EmailGuard\Http\TransportResponse;
use Emailsherlock\EmailGuard\Local\DisposableSnapshot;
use Emailsherlock\EmailGuardBundle\GuardFactory;

/**
 * Builds a GuardFactory wired like the bundle defaults but with the tiny
 * test snapshot and zero network access: without an API key the guard checks
 * locally, and withApiAnswer() hands it a canned answer.
 */
final class GuardFactoryBuilder
{
    /** @param array<string, mixed> $overrides */
    public static function build(array $overrides = [], ?TransportInterface $transport = null): GuardFactory
    {
        $config = array_merge([
            'api_key' => null,
            'block_on' => EmailGuard::DEFAULT_BLOCK_ON,
            'review_on' => [],
            'fail_open' => true,
            'timeout_ms' => 800,
            'base_url' => EmailGuard::DEFAULT_BASE_URL,
        ], $overrides);

        return new GuardFactory(
            $config,
            $transport,
            new DisposableSnapshot(__DIR__ . '/../fixtures/disposable-snapshot.json'),
        );
    }

    /**
     * @param array<string, mixed> $answer decoded body of the API response
     * @param array<string, mixed> $overrides
     */
    public static function withApiAnswer(array $answer, array $overrides = []): GuardFactory
    {
        $transport = new class($answer) implements TransportInterface {
            /** @param array<string, mixed> $answer */
            public function __construct(private readonly array $answer)
            {
            }

            public function post(string $url, array $headers, string $body, int $timeoutMs): TransportResponse
            {
                return new TransportResponse(200, json_encode($this->answer, \JSON_THROW_ON_ERROR));
            }
        };

        return self::build(['api_key' => 'test-key'] + $overrides, $transport);
    }
}
