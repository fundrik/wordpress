<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Kernel\Container;

use Closure;
use Fundrik\WordPress\Infrastructure\Migrations\MigrationDefinitions;
use Fundrik\WordPress\Integration\AdminPages\AdminPageDefinitions;
use Fundrik\WordPress\Integration\AdminSettings\AdminSettingsGroupDefinitions;
use Fundrik\WordPress\Integration\Boot\BootUnitDefinitions;
use Fundrik\WordPress\Integration\Gateways\GatewayDefinitions;
use Fundrik\WordPress\Integration\HookDispatchers\HookDispatcherDefinitions;
use Fundrik\WordPress\Integration\PostTypes\PostTypeConfigDefinitions;
use Fundrik\WordPress\Integration\RestApi\RestRouteDefinitions;
use Fundrik\WordPress\Kernel\Container\ContainerBindingsRegistrar;
use Fundrik\WordPress\Kernel\Container\ContainerBindingsRegistry;
use Fundrik\WordPress\Kernel\Container\ContextualBindingDefinition;
use Fundrik\WordPress\Tests\MockeryTestCase;
use Illuminate\Contracts\Container\Container as LaravelContainerInterface;
use Illuminate\Contracts\Container\ContextualBindingBuilder;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( ContainerBindingsRegistrar::class )]
#[UsesClass( ContainerBindingsRegistry::class )]
#[UsesClass( ContextualBindingDefinition::class )]
#[UsesClass( AdminPageDefinitions::class )]
#[UsesClass( AdminSettingsGroupDefinitions::class )]
#[UsesClass( BootUnitDefinitions::class )]
#[UsesClass( GatewayDefinitions::class )]
#[UsesClass( HookDispatcherDefinitions::class )]
#[UsesClass( MigrationDefinitions::class )]
#[UsesClass( PostTypeConfigDefinitions::class )]
#[UsesClass( RestRouteDefinitions::class )]
final class ContainerBindingsRegistrarTest extends MockeryTestCase {

	#[Test]
	public function register_bindings_into_container_registers_all_declared_bindings(): void {

		$registry = new ContainerBindingsRegistry();
		$container = Mockery::mock( LaravelContainerInterface::class );

		$this->expect_singletons( $container, $registry->get_singletons() );
		$this->expect_bindings( $container, $registry->get_bindings() );
		$this->expect_contextual_bindings( $container, $registry->get_contextual_bindings() );

		( new ContainerBindingsRegistrar( $registry ) )->register_bindings_into_container( $container );
	}

	private function expect_singletons( LaravelContainerInterface&MockInterface $container, array $singletons, ): void {

		foreach ( $singletons as $abstract => $concrete ) {
			$container
				->shouldReceive( 'singleton' )
				->once()
				->with( is_int( $abstract ) ? $concrete : $abstract, $concrete );
		}
	}

	private function expect_bindings( LaravelContainerInterface&MockInterface $container, array $bindings, ): void {

		foreach ( $bindings as $abstract => $concrete ) {
			$container
				->shouldReceive( 'bind' )
				->once()
				->with(
					$abstract,
					$concrete instanceof Closure ? Mockery::type( Closure::class ) : $concrete,
				);
		}
	}

	private function expect_contextual_bindings(
		LaravelContainerInterface&MockInterface $container,
		array $bindings,
	): void {

		foreach ( $bindings as $binding ) {
			$builder = Mockery::mock( ContextualBindingBuilder::class );

			$container
				->shouldReceive( 'when' )
				->once()
				->with( $binding->consumer )
				->andReturn( $builder );

			$builder
				->shouldReceive( 'needs' )
				->once()
				->with( $binding->dependency )
				->andReturnSelf();

			$builder
				->shouldReceive( 'give' )
				->once()
				->with( $binding->implementation )
				->andReturnSelf();
		}
	}
}
