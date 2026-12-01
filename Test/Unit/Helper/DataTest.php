<?php

declare(strict_types=1);

namespace JustBetter\Sentry\Test\Unit\Helper;

use JustBetter\Sentry\Helper\Data;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\State;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Sentry\Integration\ModulesIntegration;
use Sentry\Integration\RequestIntegration;

class DataTest extends TestCase
{
    /**
     * Build the helper with the given env.php (deployment config) and store config values.
     *
     * @param array<string, mixed> $deploymentValues keyed by path, e.g. 'sentry/environment'
     * @param array<string, mixed> $storeValues      keyed by path, e.g. 'sentry/environment/environment'
     */
    private function createHelper(array $deploymentValues, array $storeValues = []): Data
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $storeValues[$path] ?? null
        );

        $context = $this->createStub(Context::class);
        $context->method('getScopeConfig')->willReturn($scopeConfig);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnCallback(
            static fn (string $path): mixed => $deploymentValues[$path] ?? null
        );

        return new Data(
            $context,
            $storeManager,
            $this->createStub(State::class),
            new Json(),
            $this->createStub(ProductMetadataInterface::class),
            $deploymentConfig
        );
    }

    public function testDisabledDefaultIntegrationsAreReadFromEnvPhp(): void
    {
        $helper = $this->createHelper([
            'sentry'                              => ['dsn' => 'https://key@sentry.example/1'],
            'sentry/disable_default_integrations' => [ModulesIntegration::class, RequestIntegration::class],
        ]);

        // Same order as GlobalExceptionCatcher::prepareConfig(): config is collected first.
        $helper->collectModuleConfig();

        $this->assertSame(
            [ModulesIntegration::class, RequestIntegration::class],
            $helper->getDisabledDefaultIntegrations()
        );
    }

    public function testDisabledDefaultIntegrationsDoNotNeedConfigToBeCollectedFirst(): void
    {
        $helper = $this->createHelper([
            'sentry/disable_default_integrations' => [ModulesIntegration::class],
        ]);

        $this->assertSame([ModulesIntegration::class], $helper->getDisabledDefaultIntegrations());
    }

    public function testDisabledDefaultIntegrationsAreReadFromStoreConfigJson(): void
    {
        $helper = $this->createHelper([], [
            'sentry/environment/disable_default_integrations' => json_encode([ModulesIntegration::class]),
        ]);

        $this->assertSame([ModulesIntegration::class], $helper->getDisabledDefaultIntegrations());
    }

    /**
     * Values that disable nothing today must keep disabling nothing.
     *
     * @return array<string, array{mixed}>
     */
    public static function emptyValueProvider(): array
    {
        return [
            'not set'      => [null],
            'empty string' => [''],
            'empty array'  => [[]],
        ];
    }

    /**
     * @dataProvider emptyValueProvider
     */
    public function testDisabledDefaultIntegrationsDefaultToEmpty(mixed $value): void
    {
        $helper = $this->createHelper(['sentry/disable_default_integrations' => $value]);

        $this->assertSame([], $helper->getDisabledDefaultIntegrations());
    }
}
