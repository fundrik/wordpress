<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Kernel;

use Fundrik\WordPress\Kernel\Plugin;
use Fundrik\WordPress\Kernel\Ports\BootUnitRunnerPort;
use Fundrik\WordPress\Kernel\Ports\HookDispatcherRegistrarPort;
use Fundrik\WordPress\Kernel\Ports\MigrationRunnerPort;
use Fundrik\WordPress\Tests\MockeryTestCase;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass( Plugin::class )]
final class PluginTest extends MockeryTestCase {

	private MigrationRunnerPort&MockInterface $migration_runner;
	private HookDispatcherRegistrarPort&MockInterface $hook_dispatcher_registrar;
	private BootUnitRunnerPort&MockInterface $boot_unit_runner;

	private Plugin $plugin;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->migration_runner = Mockery::mock( MigrationRunnerPort::class );
		$this->hook_dispatcher_registrar = Mockery::mock( HookDispatcherRegistrarPort::class );
		$this->boot_unit_runner = Mockery::mock( BootUnitRunnerPort::class );

		$this->plugin = new Plugin(
			$this->migration_runner,
			$this->hook_dispatcher_registrar,
			$this->boot_unit_runner,
		);
	}

	#[Test]
	public function run_runs_migrations_before_registering_dispatchers_and_booting_units(): void {

		$this->migration_runner
			->shouldReceive( 'migrate' )
			->once()
			->globally()
			->ordered();

		$this->hook_dispatcher_registrar
			->shouldReceive( 'register_all' )
			->once()
			->globally()
			->ordered();

		$this->boot_unit_runner
			->shouldReceive( 'boot_all' )
			->once()
			->globally()
			->ordered();

		$this->plugin->run();
	}

	#[Test]
	public function run_does_not_boot_wordpress_integration_when_migration_fails(): void {

		$exception = new RuntimeException( 'Migration failed.' );

		$this->migration_runner
			->shouldReceive( 'migrate' )
			->once()
			->andThrow( $exception );

		$this->hook_dispatcher_registrar->shouldNotReceive( 'register_all' );
		$this->boot_unit_runner->shouldNotReceive( 'boot_all' );

		$this->expectExceptionObject( $exception );

		$this->plugin->run();
	}
}
