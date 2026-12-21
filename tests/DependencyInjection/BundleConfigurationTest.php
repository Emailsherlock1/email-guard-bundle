<?php

declare(strict_types=1);

namespace Emailsherlock\EmailGuardBundle\Tests\DependencyInjection;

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
