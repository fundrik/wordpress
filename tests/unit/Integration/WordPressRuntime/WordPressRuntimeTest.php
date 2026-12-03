<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Integration\WordPressRuntime;

use Brain\Monkey\Functions;
use Fundrik\WordPress\Integration\WordPressRuntime\WordPressRuntime;
use Fundrik\WordPress\Tests\Fixtures\WordPress\WpBlockType;
use Fundrik\WordPress\Tests\Fixtures\WordPress\WpBlockTypeRegistry;
use Fundrik\WordPress\Tests\Fixtures\WordPress\WpPostType;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass( WordPressRuntime::class )]
final class WordPressRuntimeTest extends WordPressTestCase {

	private WordPressRuntime $runtime;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->runtime = new WordPressRuntime();
	}

	#[Override]
	protected function tearDown(): void {

		WpBlockTypeRegistry::reset_instance();

		parent::tearDown();
	}

	#[Test]
	public function get_registered_post_types_returns_and_caches_wordpress_result(): void {

		$post_types = [ 'fundrik_campaign' => new WpPostType() ];

		Functions\expect( 'get_post_types' )
			->once()
			->with( [], 'objects' )
			->andReturn( $post_types );

		$first = $this->runtime->get_registered_post_types();
		$second = $this->runtime->get_registered_post_types();

		self::assertSame( $post_types, $first );
		self::assertSame( $post_types, $second );
	}

	#[Test]
	public function get_registered_block_types_returns_and_caches_registry_result(): void {

		$block_types = [ 'fundrik/campaign-settings' => new WpBlockType() ];
		WpBlockTypeRegistry::set_instance( new WpBlockTypeRegistry( $block_types ) );

		$first = $this->runtime->get_registered_block_types();

		WpBlockTypeRegistry::set_instance(
			new WpBlockTypeRegistry( [ 'core/paragraph' => new WpBlockType() ] ),
		);

		$second = $this->runtime->get_registered_block_types();

		self::assertSame( $block_types, $first );
		self::assertSame( $block_types, $second );
	}

	#[Test]
	public function get_current_post_returns_wordpress_post(): void {

		$post = $this->make_post( id: 42 );

		Functions\expect( 'get_post' )
			->once()
			->withNoArgs()
			->andReturn( $post );

		self::assertSame( $post, $this->runtime->get_current_post() );
	}

	#[Test]
	public function get_current_post_returns_null_when_wordpress_has_no_current_post(): void {

		Functions\expect( 'get_post' )
			->once()
			->withNoArgs()
			->andReturn( null );

		self::assertNull( $this->runtime->get_current_post() );
	}
}
