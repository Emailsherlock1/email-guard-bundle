<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Tests\Support;

use Emailsherlock\EmailGuard\EmailGuard;
use Emailsherlock\EmailGuard\Local\DisposableSnapshot;
use Emailsherlock\EmailGuardBundle\GuardFactory;

/**
 * Builds a GuardFactory wired like the bundle defaults but with the tiny
 * test snapshot, no API key, and therefore zero network access.
 */
final class GuardFactoryBuilder
{
    /** @param array<string, mixed> $overrides */
    public static function build(array $overrides = []): GuardFactory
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
            null,
            new DisposableSnapshot(__DIR__ . '/../fixtures/disposable-snapshot.json'),
        );
    }
}
