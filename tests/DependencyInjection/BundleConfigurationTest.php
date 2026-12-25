<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Tests\DependencyInjection;

use Emailsherlock\EmailGuard\Action;
use Emailsherlock\EmailGuard\GuardReporter;
use Emailsherlock\EmailGuard\Http\TransportInterface;
use Emailsherlock\EmailGuard\Http\TransportResponse;
use Emailsherlock\EmailGuard\Result;
use Emailsherlock\EmailGuard\Verdict;
use Emailsherlock\EmailGuardBundle\EmailGuardBundle;
use Emailsherlock\EmailGuardBundle\GuardFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BundleConfigurationTest extends TestCase
{
    public function testDefaultBaseUrlIsTheHostSherlockApiHost(): void
    {
        $config = $this->process([]);

        $this->assertSame('https://api.hostsherlock.com', $config['base_url']);
    }

    public function testExplicitBaseUrlWins(): void
    {
        $config = $this->process([['base_url' => 'https://staging.example.test']]);

        $this->assertSame('https://staging.example.test', $config['base_url']);
    }

    public function testDefaultPolicyDeniesABlocklistedDomain(): void
    {
        $result = $this->checkBlocklisted([]);

        $this->assertTrue($result->isDenied());
        $this->assertSame(['blocked_domain'], $result->reasons);
    }

    public function testConfiguredBlockOnReplacesTheDefaultPolicy(): void
    {
        $this->assertTrue($this->checkBlocklisted(['block_on' => ['invalid', 'disposable']])->isAllowed());
    }

    public function testPropertyKeyReachesTheReportedEvents(): void
    {
        $this->assertSame('egp_site_a', $this->reportedEvent(['api_key' => 'k', 'property_key' => 'egp_site_a'])['property_key']);
    }

    public function testWithoutPropertyKeyEventsStayOnTheAccount(): void
    {
        $event = $this->reportedEvent(['api_key' => 'k']);

        $this->assertSame('symfony-bundle', $event['integration']);
        $this->assertArrayNotHasKey('property_key', $event);
    }

    public function testGuardChecksWithoutPropertyKey(): void
    {
        $this->assertTrue($this->check($this->container([]))->isDenied());
    }

    public function testGuardChecksWithPropertyKey(): void
    {
        $this->assertTrue($this->check($this->container(['property_key' => 'egp_site_a']))->isDenied());
    }

    public function testDecisionOfTheWiredGuardCarriesThePropertyKey(): void
    {
        $container = $this->container(['api_key' => 'k', 'property_key' => 'egp_site_a']);

        $this->assertTrue($this->check($container)->isDenied());

        $pending = $this->reporter($container)->pending();
        $this->assertCount(1, $pending);
        $this->assertSame('egp_site_a', $pending[0]['property_key']);
    }

    /**
     * Checks an address on a reserved TLD, which is decided locally: no
     * network call, with or without an API key.
     */
    private function check(ContainerBuilder $container): Result
    {
        $factory = $container->get('email_guard.factory');
        $this->assertInstanceOf(GuardFactory::class, $factory);

        return $factory->create()->check('deleted@deleted.invalid');
    }

    /**
     * Checks an address the API reports as blocklisted, with the policy the
     * bundle's config tree resolves to.
     *
     * @param array<string, mixed> $config
     */
    private function checkBlocklisted(array $config): Result
    {
        $transport = new class implements TransportInterface {
            public function post(string $url, array $headers, string $body, int $timeoutMs): TransportResponse
            {
                return new TransportResponse(200, '{"result":"unknown","reason":null,"domain":{"name":"phishy-corp.com","blocked":true}}');
            }
        };
        $resolved = array_diff_key($this->process([['api_key' => 'k'] + $config]), ['property_key' => true]);

        return (new GuardFactory($resolved, $transport))->create()->check('jane@phishy-corp.com');
    }

    /**
     * Records one decision through the reporter as the bundle wires it.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function reportedEvent(array $config): array
    {
        $reporter = $this->reporter($this->container($config));
        $reporter->record(new Result(Verdict::Disposable, Action::Deny, ['disposable_provider'], false, false), 'mailinator.com');

        return $reporter->pending()[0];
    }

    private function reporter(ContainerBuilder $container): GuardReporter
    {
        $reporter = $container->get('email_guard.reporter');
        $this->assertInstanceOf(GuardReporter::class, $reporter);

        return $reporter;
    }

    /**
     * The container with the bundle's services loaded from the given config.
     *
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new EmailGuardBundle())->getContainerExtension();
        $this->assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }

    /**
     * @param list<array<string, mixed>> $configs
     *
     * @return array<string, mixed>
     */
    private function process(array $configs): array
    {
        $extension = (new EmailGuardBundle())->getContainerExtension();
        $this->assertNotNull($extension);

        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        $this->assertInstanceOf(ConfigurationInterface::class, $configuration);

        return (new Processor())->processConfiguration($configuration, $configs);
    }
}
