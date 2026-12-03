<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Kernel\Container;

use ArrayObject;
use Countable;
use Fundrik\WordPress\Kernel\Container\ContextualBindingDefinition;
use Fundrik\WordPress\Tests\FundrikTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

#[CoversClass( ContextualBindingDefinition::class )]
final class ContextualBindingDefinitionTest extends FundrikTestCase {

	#[Test]
	public function constructor_assigns_all_fields(): void {

		$implementations = [ ArrayObject::class ];

		$definition = new ContextualBindingDefinition(
			consumer: stdClass::class,
			dependency: Countable::class,
			implementation: $implementations,
		);

		self::assertSame( stdClass::class, $definition->consumer );
		self::assertSame( Countable::class, $definition->dependency );
		self::assertSame( $implementations, $definition->implementation );
	}
}
