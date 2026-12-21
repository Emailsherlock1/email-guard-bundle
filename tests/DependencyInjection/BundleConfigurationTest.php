<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Tests\DependencyInjection;

use Emailsherlock\EmailGuard\Action;
use Emailsherlock\EmailGuard\GuardReporter;
use Emailsherlock\EmailGuard\Result;
use Emailsherlock\EmailGuard\Verdict;
use Emailsherlock\EmailGuardBundle\EmailGuardBundle;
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

    /**
     * Records one decision through the reporter as the bundle wires it.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function reportedEvent(array $config): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new EmailGuardBundle())->getContainerExtension();
        $this->assertNotNull($extension);
        $extension->load([$config], $container);

        $reporter = $container->get('email_guard.reporter');
        $this->assertInstanceOf(GuardReporter::class, $reporter);
        $reporter->record(new Result(Verdict::Disposable, Action::Deny, ['disposable_provider'], false, false), 'mailinator.com');

        return $reporter->pending()[0];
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
