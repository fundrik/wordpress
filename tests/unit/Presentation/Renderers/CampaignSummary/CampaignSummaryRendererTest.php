<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Tests\Presentation\Renderers\CampaignSummary;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Fundrik\WordPress\Presentation\Formatters\MoneyFormatter;
use Fundrik\WordPress\Presentation\Renderers\CampaignSummary\CampaignSummaryRenderData;
use Fundrik\WordPress\Presentation\Renderers\CampaignSummary\CampaignSummaryRenderer;
use Fundrik\WordPress\Tests\WordPressTestCase;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass( CampaignSummaryRenderer::class )]
#[UsesClass( CampaignSummaryRenderData::class )]
#[UsesClass( MoneyFormatter::class )]
final class CampaignSummaryRendererTest extends WordPressTestCase {

	private const string PARTS_FILTER = 'fundrik_campaign_summary_markup_parts';
	private const string MARKUP_FILTER = 'fundrik_campaign_summary_markup';
	private const array EMPTY_PARTS = [
		'wrapper_open' => '<section class="fundrik-campaign-summary" data-campaign-id="42" data-status="active">',
		'status' => '',
		'metrics' => '<div class="fundrik-campaign-summary__metrics"></div>',
		'wrapper_close' => '</section>',
	];

	private CampaignSummaryRenderer $renderer;

	#[Override]
	protected function setUp(): void {

		parent::setUp();

		$this->stub_number_format_i18n();

		$this->renderer = new CampaignSummaryRenderer( new MoneyFormatter() );
	}

	#[Test]
	public function render_returns_escaped_content_and_all_enabled_metrics(): void {

		Functions\when( '__' )->alias(
			static fn ( string $text ): string => match ( $text ) {
				'Fundraising in progress' => '<script>Status</script>',
				'Collected' => '<script>Collected</script>',
				default => $text,
			},
		);

		$data = $this->make_data( campaign_status: 'active" data-malicious="true', currency_code: 'rub<script>' );

		$this->expect_passthrough_filters( $data );

		self::assertSame(
			'<section class="fundrik-campaign-summary" data-campaign-id="42"'
			. ' data-status="active&quot; data-malicious=&quot;true">'
			. '<div class="fundrik-campaign-summary__status"'
			. ' data-status="active&quot; data-malicious=&quot;true">'
			. '&lt;script&gt;Status&lt;/script&gt;'
			. '</div>'
			. '<div class="fundrik-campaign-summary__metrics">'
			. '<div class="fundrik-campaign-summary__metric" data-metric="collected">'
			. '<span class="fundrik-campaign-summary__metric-label">'
			. '&lt;script&gt;Collected&lt;/script&gt;'
			. '</span>'
			. '<strong class="fundrik-campaign-summary__metric-value">'
			. '25.00 RUB&lt;SCRIPT&gt;'
			. '</strong>'
			. '</div>'
			. '<div class="fundrik-campaign-summary__metric" data-metric="goal">'
			. '<span class="fundrik-campaign-summary__metric-label">Goal</span>'
			. '<strong class="fundrik-campaign-summary__metric-value">'
			. '1,000.00 RUB&lt;SCRIPT&gt;'
			. '</strong>'
			. '</div>'
			. '<div class="fundrik-campaign-summary__metric" data-metric="donations">'
			. '<span class="fundrik-campaign-summary__metric-label">Donations</span>'
			. '<strong class="fundrik-campaign-summary__metric-value">17</strong>'
			. '</div>'
			. '</div>'
			. '</section>',
			$this->renderer->render( $data ),
		);
	}

	#[Test]
	#[DataProvider( 'explicit_status_label_cases' )]
	public function render_returns_explicit_status_label( string $status, string $label ): void {

		$data = $this->make_data(
			campaign_status: $status,
			show_goal: false,
			show_collected_amount: false,
			show_donations_count: false,
		);

		$this->expect_passthrough_filters( $data );

		self::assertStringContainsString( $label, $this->renderer->render( $data ) );
	}

	public static function explicit_status_label_cases(): iterable {

		yield 'donations disabled' => [ 'donations_disabled', 'Donations disabled' ];
		yield 'target reached' => [ 'target_reached', 'Goal reached' ];
	}

	#[Test]
	#[DataProvider( 'unavailable_goal_cases' )]
	public function render_omits_disabled_content_and_unavailable_goal( bool $show_goal, ?int $target_amount, ): void {

		$data = $this->make_data(
			target_amount: $target_amount,
			show_status: false,
			show_goal: $show_goal,
			show_collected_amount: false,
			show_donations_count: false,
		);

		$this->expect_passthrough_filters( $data );

		self::assertSame(
			implode( '', self::EMPTY_PARTS ),
			$this->renderer->render( $data ),
		);
	}

	public static function unavailable_goal_cases(): iterable {

		yield 'goal disabled' => [ false, 100_000 ];
		yield 'target missing' => [ true, null ];
	}

	#[Test]
	public function render_applies_parts_and_markup_filters(): void {

		$data = $this->make_data_without_visible_parts();
		$filtered_parts = [
			'wrapper_open' => '<article>',
			'status' => '<p>Custom status</p>',
			'metrics' => '<p>Custom metrics</p>',
			'wrapper_close' => '</article>',
		];
		$filtered_markup = implode( '', $filtered_parts );

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( self::EMPTY_PARTS, $data )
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

		$data = $this->make_data_without_visible_parts();
		$original_markup = implode( '', self::EMPTY_PARTS );

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( self::EMPTY_PARTS, $data )
			->andReturn( [ 'status' => 42 ] );

		Functions\expect( '_doing_it_wrong' )
			->once()
			->with( self::PARTS_FILTER, 'Filter must return an array of string markup parts.', '1.0.0' );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( $original_markup, $data, self::EMPTY_PARTS );

		self::assertSame( $original_markup, $this->renderer->render( $data ) );
	}

	#[Test]
	public function render_uses_original_markup_when_markup_filter_returns_invalid_value(): void {

		$data = $this->make_data_without_visible_parts();
		$original_markup = implode( '', self::EMPTY_PARTS );

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( self::EMPTY_PARTS, $data );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( $original_markup, $data, self::EMPTY_PARTS )
			->andReturn( [] );

		Functions\expect( '_doing_it_wrong' )
			->once()
			->with( self::MARKUP_FILTER, 'Filter must return a string.', '1.0.0' );

		self::assertSame( $original_markup, $this->renderer->render( $data ) );
	}

	private function expect_passthrough_filters( CampaignSummaryRenderData $data ): void {

		Filters\expectApplied( self::PARTS_FILTER )
			->once()
			->with( Mockery::type( 'array' ), $data );

		Filters\expectApplied( self::MARKUP_FILTER )
			->once()
			->with( Mockery::type( 'string' ), $data, Mockery::type( 'array' ) );
	}

	private function make_data_without_visible_parts(): CampaignSummaryRenderData {

		return $this->make_data(
			show_status: false,
			show_goal: false,
			show_collected_amount: false,
			show_donations_count: false,
		);
	}

	private function make_data(
		string $campaign_status = 'active',
		string $currency_code = 'RUB',
		?int $target_amount = 100_000,
		bool $show_status = true,
		bool $show_goal = true,
		bool $show_collected_amount = true,
		bool $show_donations_count = true,
	): CampaignSummaryRenderData {

		return new CampaignSummaryRenderData(
			campaign_id: 42,
			campaign_status: $campaign_status,
			currency_code: $currency_code,
			collected_amount: 2_500,
			target_amount: $target_amount,
			donations_count: 17,
			show_status: $show_status,
			show_goal: $show_goal,
			show_collected_amount: $show_collected_amount,
			show_donations_count: $show_donations_count,
		);
	}
}
