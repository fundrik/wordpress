<?php

declare(strict_types=1);

namespace Fundrik\WordPress\Integration\Gateways\YooKassa;

use Fundrik\Core\Components\Shared\Application\Exceptions\InvalidUrlException;
use Fundrik\Core\Components\Shared\Application\Url;
use Fundrik\WordPress\Integration\Helpers\OptionReader;
use Fundrik\WordPress\Integration\Helpers\SettingOptionName;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * Provides access to YooKassa settings values.
 *
 * @since 1.0.0
 *
 * @internal
 */
final readonly class YooKassaSettingsReader {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OptionReader $option_reader Provides typed reading helpers for WordPress options.
	 * @param LoggerInterface $logger Writes invalid setting diagnostics.
	 */
	public function __construct(
		private OptionReader $option_reader,
		private LoggerInterface $logger,
	) {}

	/**
	 * Returns the configured shop ID.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Shop ID, null when absent, empty, or invalid.
	 */
	public function get_shop_id(): ?string {

		return $this->get_string( 'shop_id' );
	}

	/**
	 * Returns the configured secret key.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Secret key, null when absent, empty, or invalid.
	 */
	public function get_secret_key(): ?string {

		return $this->get_string( 'secret_key' );
	}

	/**
	 * Returns the configured payment return URL.
	 *
	 * @since 1.0.0
	 *
	 * @return Url|null Return URL, null when absent, empty, or invalid.
	 */
	public function get_return_url(): ?Url {

		$option_name = SettingOptionName::create( 'yookassa', 'return_url' );

		try {
			$value = $this->option_reader->find_string_option( $option_name );

			if ( $value === null || $value === '' ) {
				return null;
			}

			return Url::create( $value );
		} catch ( UnexpectedValueException ) {
			$this->log_invalid_setting( $option_name, 'invalid_type' );
			return null;
		} catch ( InvalidUrlException ) {
			$this->log_invalid_setting( $option_name, 'invalid_url' );
			return null;
		}
	}

	/**
	 * Returns a string setting value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $setting_id Setting ID.
	 *
	 * @return string|null Trimmed setting value, null when absent, empty, or invalid.
	 */
	private function get_string( string $setting_id ): ?string {

		$option_name = SettingOptionName::create( 'yookassa', $setting_id );

		try {
			$value = $this->option_reader->find_string_option( $option_name );
		} catch ( UnexpectedValueException ) {
			$this->log_invalid_setting( $option_name, 'invalid_type' );
			return null;
		}

		if ( $value === null ) {
			return null;
		}

		$value = trim( $value );

		return $value === '' ? null : $value;
	}

	/**
	 * Logs an invalid saved YooKassa setting without its value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option_name WordPress option name.
	 * @param string $reason Invalid setting reason.
	 */
	private function log_invalid_setting( string $option_name, string $reason ): void {

		$this->logger->warning(
			'YooKassa setting is invalid.',
			[
				'service_class' => self::class,
				'component' => 'gateways',
				'layer' => 'integration',
				'system' => 'wordpress',
				'operation' => 'read_setting',
				'outcome' => 'invalid',
				'option_name' => $option_name,
				'reason' => $reason,
			],
		);
	}
}
