<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Kernel\Container;

use Closure;
use Fundrik\Core\Components\Campaigns\Application\Ports\CampaignRead\CampaignReadPort;
use Fundrik\Core\Components\Campaigns\Application\Ports\CampaignRepository\CampaignRepositoryPort;
use Fundrik\Core\Components\Donations\Application\Ports\DonationRead\DonationReadPort;
use Fundrik\Core\Components\Donations\Application\Ports\DonationRepository\DonationRepositoryPort;
use Fundrik\Core\Components\Donations\Application\Ports\Gateway\DonationGatewayPort;
use Fundrik\Core\Components\Shared\Application\Ports\EventBus\ApplicationEventBusPort;
use Fundrik\WordPress\Infrastructure\CampaignSummary\CampaignSummaryApplicationEventUpdater;
use Fundrik\WordPress\Infrastructure\Clock\ClockInterface;
use Fundrik\WordPress\Infrastructure\Clock\SystemClock;
use Fundrik\WordPress\Infrastructure\EventBus\ApplicationEventBus;
use Fundrik\WordPress\Infrastructure\EventBus\ApplicationEventConsumerInterface;
use Fundrik\WordPress\Infrastructure\Migrations\AbstractMigration;
use Fundrik\WordPress\Infrastructure\Migrations\MigrationDefinitions;
use Fundrik\WordPress\Infrastructure\Migrations\MigrationRunner;
use Fundrik\WordPress\Infrastructure\Ports\Database\DatabasePort;
use Fundrik\WordPress\Infrastructure\Ports\Storage\StoragePort;
use Fundrik\WordPress\Infrastructure\Repositories\CampaignReadRepository\CampaignReadRepository;
use Fundrik\WordPress\Infrastructure\Repositories\CampaignRepository\CampaignRepository;
use Fundrik\WordPress\Infrastructure\Repositories\DonationReadRepository\DonationReadRepository;
use Fundrik\WordPress\Infrastructure\Repositories\DonationRepository\DonationRepository;
use Fundrik\WordPress\Integration\AdminPages\AdminPageDefinitions;
use Fundrik\WordPress\Integration\AdminPages\AdminPageInterface;
use Fundrik\WordPress\Integration\AdminPages\AdminPageRegistrar;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsGroupDefinitions;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsGroupInterface;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsGroupRegistrar;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsReader;
use Fundrik\WordPress\Integration\AdminSettings\Settings\General\SelectedGatewaySetting;
use Fundrik\WordPress\Integration\ApplicationEventToWordPressActionBridge;
use Fundrik\WordPress\Integration\Boot\BootUnitDefinitions;
use Fundrik\WordPress\Integration\Boot\BootUnitInterface;
use Fundrik\WordPress\Integration\Boot\BootUnitRunner;
use Fundrik\WordPress\Integration\Boot\Units\FilterAllowedBlocksByPostTypeBootUnit;
use Fundrik\WordPress\Integration\Boot\Units\RegisterPostTypesBootUnit;
use Fundrik\WordPress\Integration\Boot\Units\RegisterRestApiRoutesBootUnit;
use Fundrik\WordPress\Integration\Database\WpdbDatabase;
use Fundrik\WordPress\Integration\Gateways\GatewayDefinitions;
use Fundrik\WordPress\Integration\Gateways\GatewayInterface;
use Fundrik\WordPress\Integration\Gateways\GatewayResolver;
use Fundrik\WordPress\Integration\Gateways\GatewaySettingsRegistrar;
use Fundrik\WordPress\Integration\HookDispatchers\HookDispatcherDefinitions;
use Fundrik\WordPress\Integration\HookDispatchers\HookDispatcherInterface;
use Fundrik\WordPress\Integration\HookDispatchers\HookDispatcherRegistrar;
use Fundrik\WordPress\Integration\PostTypes\PostTypeConfigDefinitions;
use Fundrik\WordPress\Integration\PostTypes\PostTypeConfigInterface;
use Fundrik\WordPress\Integration\RestApi\RestRouteDefinitions;
use Fundrik\WordPress\Integration\RestApi\RestRouteInterface;
use Fundrik\WordPress\Integration\Storage\WordPressOptionsStorage;
use Fundrik\WordPress\Integration\WordPressRuntime\WordPressRuntime;
use Fundrik\WordPress\Integration\WordPressRuntime\WordPressRuntimeInterface;
use Fundrik\WordPress\Kernel\Container\ContainerBindingsRegistry;
use Fundrik\WordPress\Kernel\Container\ContextualBindingDefinition;
use Fundrik\WordPress\Kernel\Ports\BootUnitRunnerPort;
use Fundrik\WordPress\Kernel\Ports\HookDispatcherRegistrarPort;
use Fundrik\WordPress\Kernel\Ports\MigrationRunnerPort;
use Fundrik\WordPress\Tests\MockeryTestCase;
use Illuminate\Contracts\Container\Container as LaravelContainerInterface;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass( ContainerBindingsRegistry::class )]
#[UsesClass( ContextualBindingDefinition::class )]
#[UsesClass( AdminPageDefinitions::class )]
#[UsesClass( AdminSettingsGroupDefinitions::class )]
#[UsesClass( BootUnitDefinitions::class )]
#[UsesClass( GatewayDefinitions::class )]
#[UsesClass( HookDispatcherDefinitions::class )]
#[UsesClass( MigrationDefinitions::class )]
#[UsesClass( PostTypeConfigDefinitions::class )]
#[UsesClass( RestRouteDefinitions::class )]
final class ContainerBindingsRegistryTest extends MockeryTestCase {

	private ContainerBindingsRegistry $registry;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->registry = new ContainerBindingsRegistry();
	}

	#[Test]
	public function get_singletons_returns_expected_bindings(): void {

		self::assertSame(
			self::expected_singletons(),
			$this->registry->get_singletons(),
		);
	}

	#[Test]
	public function get_bindings_resolves_the_active_donation_gateway(): void {

		$active_gateway = Mockery::mock( DonationGatewayPort::class );
		$gateway_resolver = Mockery::mock();
		$gateway_resolver
			->shouldReceive( 'resolve_active_gateway' )
			->once()
			->andReturn( $active_gateway );

		$container = Mockery::mock( LaravelContainerInterface::class );
		$container
			->shouldReceive( 'make' )
			->once()
			->with( GatewayResolver::class )
			->andReturn( $gateway_resolver );

		$bindings = $this->registry->get_bindings();

		self::assertSame( [ DonationGatewayPort::class ], array_keys( $bindings ) );

		$binding = $bindings[ DonationGatewayPort::class ];

		self::assertInstanceOf( Closure::class, $binding );
		self::assertSame( $active_gateway, $binding( $container ) );
	}

	#[Test]
	public function get_contextual_bindings_returns_expected_definitions(): void {

		self::assertSame(
			self::expected_contextual_bindings(),
			array_map(
				static fn ( ContextualBindingDefinition $definition ): array => [
					'consumer' => $definition->consumer,
					'dependency' => $definition->dependency,
					'implementation' => $definition->implementation,
				],
				$this->registry->get_contextual_bindings(),
			),
		);
	}

	/**
	 * Returns the expected singleton bindings.
	 *
	 * @return array<class-string|int, class-string> Singleton bindings.
	 */
	private static function expected_singletons(): array {

		return [
			LoggerInterface::class => NullLogger::class,

			MigrationRunnerPort::class => MigrationRunner::class,

			ClockInterface::class => SystemClock::class,
			DatabasePort::class => WpdbDatabase::class,
			StoragePort::class => WordPressOptionsStorage::class,

			CampaignReadPort::class => CampaignReadRepository::class,
			DonationReadPort::class => DonationReadRepository::class,
			CampaignRepositoryPort::class => CampaignRepository::class,
			DonationRepositoryPort::class => DonationRepository::class,

			ApplicationEventBusPort::class => ApplicationEventBus::class,

			HookDispatcherRegistrarPort::class => HookDispatcherRegistrar::class,
			BootUnitRunnerPort::class => BootUnitRunner::class,
			WordPressRuntimeInterface::class => WordPressRuntime::class,

			...HookDispatcherDefinitions::classes(),
		];
	}

	/**
	 * Returns the expected contextual bindings.
	 *
	 * @return list<array{
	 *     consumer: class-string,
	 *     dependency: class-string,
	 *     implementation: list<class-string>
	 * }> Contextual bindings.
	 */
	private static function expected_contextual_bindings(): array {

		return [
			[
				'consumer' => ApplicationEventBus::class,
				'dependency' => ApplicationEventConsumerInterface::class,
				'implementation' => [
					ApplicationEventToWordPressActionBridge::class,
					CampaignSummaryApplicationEventUpdater::class,
				],
			],
			[
				'consumer' => BootUnitRunner::class,
				'dependency' => BootUnitInterface::class,
				'implementation' => BootUnitDefinitions::classes(),
			],
			[
				'consumer' => SelectedGatewaySetting::class,
				'dependency' => GatewayInterface::class,
				'implementation' => GatewayDefinitions::classes(),
			],
			[
				'consumer' => HookDispatcherRegistrar::class,
				'dependency' => HookDispatcherInterface::class,
				'implementation' => HookDispatcherDefinitions::classes(),
			],
			[
				'consumer' => AdminPageRegistrar::class,
				'dependency' => AdminPageInterface::class,
				'implementation' => AdminPageDefinitions::classes(),
			],
			[
				'consumer' => AdminSettingsReader::class,
				'dependency' => AdminSettingsGroupInterface::class,
				'implementation' => AdminSettingsGroupDefinitions::classes(),
			],
			[
				'consumer' => AdminSettingsGroupRegistrar::class,
				'dependency' => AdminSettingsGroupInterface::class,
				'implementation' => AdminSettingsGroupDefinitions::classes(),
			],
			[
				'consumer' => RegisterRestApiRoutesBootUnit::class,
				'dependency' => RestRouteInterface::class,
				'implementation' => RestRouteDefinitions::classes(),
			],
			[
				'consumer' => GatewayResolver::class,
				'dependency' => GatewayInterface::class,
				'implementation' => GatewayDefinitions::classes(),
			],
			[
				'consumer' => GatewaySettingsRegistrar::class,
				'dependency' => GatewayInterface::class,
				'implementation' => GatewayDefinitions::classes(),
			],
			[
				'consumer' => RegisterPostTypesBootUnit::class,
				'dependency' => PostTypeConfigInterface::class,
				'implementation' => PostTypeConfigDefinitions::classes(),
			],
			[
				'consumer' => FilterAllowedBlocksByPostTypeBootUnit::class,
				'dependency' => PostTypeConfigInterface::class,
				'implementation' => PostTypeConfigDefinitions::classes(),
			],
			[
				'consumer' => MigrationRunner::class,
				'dependency' => AbstractMigration::class,
				'implementation' => MigrationDefinitions::classes(),
			],
		];
	}
}
