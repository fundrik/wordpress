<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Presentation\Renderers\DonationForm;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Fundrik\WordPress\Presentation\Renderers\DonationForm\DonationFormRenderData;
use Fundrik\WordPress\Presentation\Renderers\DonationForm\DonationFormRenderer;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( DonationFormRenderer::class )]
#[UsesClass( DonationFormRenderData::class )]
final class DonationFormRendererTest extends WordPressTestCase {

	private const string PARTS_FILTER = 'fundrik_donation_form_markup_parts';
	private const string MARKUP_FILTER = 'fundrik_donation_form_markup';
	private const array ORIGINAL_PARTS = [
		'form_open' => '<form class="fundrik-donation-form"'
			. ' data-checkout-url="https://example.test/checkout" data-campaign-id="42">',
		'amount_field' => '<div class="fundrik-donation-form__amount-field">'
			. '<label class="fundrik-donation-form__amount-label"'
			. ' for="fundrik-donation-amount-42-1">Amount</label>'
			. '<input id="fundrik-donation-amount-42-1" class="fundrik-donation-form__amount-input"'
			. ' type="number" name="amount" min="0.01" step="0.01" inputmode="decimal"'
			. ' value="1500" required />'
			. '</div>',
		'submit_button' => '<button class="fundrik-donation-form__submit" type="submit">Donate</button>',
		'message' => '<div class="fundrik-donation-form__message" aria-live="polite"></div>',
		'form_close' => '</form>',
	];

	private DonationFormRenderer $renderer;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		Functions\when( 'wp_unique_id' )->alias(
			static function ( string $prefix ): string {
				static $counter = 0;

				return $prefix . ++$counter;
			},
		);

		$this->renderer = new DonationFormRenderer();
	}

	#[Test]
	public function render_returns_escaped_form_markup(): void {

		$data = $this->make_data( checkout_url: 'example.test/checkout', amount_label: '<script>Amount</script>' );

		$this->expect_passthrough_filters( $data );

		self::assertSame(
			'<form class="fundrik-donation-form"'
			. ' data-checkout-url="http://example.test/checkout" data-campaign-id="42">'
			. '<div class="fundrik-donation-form__amount-field">'
			. '<label class="fundrik-donation-form__amount-label"'
			. ' for="fundrik-donation-amount-42-1">&lt;script&gt;Amount&lt;/script&gt;</label>'
			. '<input id="fundrik-donation-amount-42-1" class="fundrik-donation-form__amount-input"'
			. ' type="number" name="amount" min="0.01" step="0.01" inputmode="decimal"'
			. ' value="1500" required />'
			. '</div>'
			. '<button class="fundrik-donation-form__submit" type="submit">Donate</button>'
			. '<div class="fundrik-donation-form__message" aria-live="polite"></div>'
			. '</form>',
			$this->renderer->render( $data ),
		);
	}

	#[Test]
	public function render_uses_distinct_input_ids_for_repeated_forms(): void {

		$data = $this->make_data();

		Filters\expectApplied( self::PARTS_FILTER )
			->twice()
			->with( Mockery::type( 'array' ), $data );

		Filters\expectApplied( self::MARKUP_FILTER )
			->twice()
			->with( Mockery::type( 'string' ), $data, Mockery::type( 'array' ) );

		$first_form = $this->renderer->render( $data );
		$second_form = $this->renderer->render( $data );

		self::assertStringContainsString( 'for="fundrik-donation-amount-42-1"', $first_form );
		self::assertStringContainsString( 'id="fundrik-donation-amount-42-1"', $first_form );
		self::assertStringContainsString( 'for="fundrik-donation-amount-42-2"', $second_form );
		self::assertStringContainsString( 'id="fundrik-donation-amount-42-2"', $second_form );
	}

	#[Test]
	public function render_applies_parts_and_markup_filters(): void {

		$data = $this->make_data();
		$filtered_parts = [
			'form_open' => '<form>',
			'amount_field' => '<p>Custom amount field</p>',
			'notice' => '<p>Custom notice</p>',
			'submit_button' => '<button>Custom button</button>',
			'message' => '<p>Custom message</p>',
			'form_close' => '</form>',
		];
		$filtered_markup = implode( '', $filtered_parts );

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( self::ORIGINAL_PARTS, $data )
			->andReturn( $filtered_parts );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( $filtered_markup, $data, $filtered_parts )
			->andReturn( '<div class="custom">' . $filtered_markup . '</div>' );

		self::assertSame(
			'<div class="custom">' . $filtered_markup . '</div>',
			$this->renderer->render( $data ),
		);
	}

	#[Test]
	public function render_uses_original_parts_when_parts_filter_returns_invalid_value(): void {

		$data = $this->make_data();
		$original_markup = implode( '', self::ORIGINAL_PARTS );

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( self::ORIGINAL_PARTS, $data )
			->andReturn( [ 'amount_field' => 42 ] );

		Functions\expect( '_doing_it_wrong' )
			->once()
			->with( self::PARTS_FILTER, 'Filter must return an array of string markup parts.', '1.0.0' );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( $original_markup, $data, self::ORIGINAL_PARTS );

		self::assertSame( $original_markup, $this->renderer->render( $data ) );
	}

	#[Test]
	public function render_uses_original_markup_when_markup_filter_returns_invalid_value(): void {

		$data = $this->make_data();
		$original_markup = implode( '', self::ORIGINAL_PARTS );

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( self::ORIGINAL_PARTS, $data );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( $original_markup, $data, self::ORIGINAL_PARTS )
			->andReturn( [] );

		Functions\expect( '_doing_it_wrong' )
			->once()
			->with( self::MARKUP_FILTER, 'Filter must return a string.', '1.0.0' );

		self::assertSame( $original_markup, $this->renderer->render( $data ) );
	}

	private function expect_passthrough_filters( DonationFormRenderData $data ): void {

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( Mockery::type( 'array' ), $data );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( Mockery::type( 'string' ), $data, Mockery::type( 'array' ) );
	}

	private function make_data(
		string $checkout_url = 'https://example.test/checkout',
		string $amount_label = 'Amount',
	): DonationFormRenderData {

		return new DonationFormRenderData(
			campaign_id: 42,
			checkout_url: $checkout_url,
			default_amount: 1_500,
			amount_label: $amount_label,
		);
	}
}
