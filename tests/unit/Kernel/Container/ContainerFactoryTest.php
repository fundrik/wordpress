<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Kernel\Container;

use Fundrik\WordPress\Kernel\Container\ContainerFactory;
use Fundrik\WordPress\Tests\FundrikTestCase;
use Illuminate\Container\Container as LaravelContainer;
use Illuminate\Contracts\Container\Container as LaravelContainerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass( ContainerFactory::class )]
final class ContainerFactoryTest extends FundrikTestCase {

	#[Test]
	public function create_returns_laravel_container_bound_to_its_interface(): void {

		$container = ( new ContainerFactory() )->create();

		self::assertInstanceOf( LaravelContainer::class, $container );
		self::assertSame( $container, $container->make( LaravelContainerInterface::class ) );
	}
}
