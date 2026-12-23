<?php
/**
 * Sealed storage for the Paddle and GitHub integration secrets.
 *
 * The five stored values (Paddle API key, webhook secret and client-side
 * token; GitHub token and webhook secret) are kept in their options as
 * `sfls:v1:` + base64url( nonce . crypto_secretbox( context NUL value ) ).
 * The key is the SFLS_SECRETS_KEY constant in wp-config.php: 32 random bytes,
 * base64 encoded. The context (option.field) is sealed with the value, so a
 * sealed value only opens in the field it was written for.
 *
 * Without the constant the values stay as they are and keep working, and an
 * admin notice asks for the constant. As soon as a valid key is present, any
 * value still stored in the clear is sealed in place, whenever that happens
 * (not only during the version upgrade).
 *
 * A value that cannot be opened (key missing, different key, damaged value)
 * is never overwritten and never handed on as an empty secret: the stored
 * value stays as it is, the field is reported as locked, the callers refuse
 * to call Paddle or GitHub with it, and an admin error names it.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Seal, open and sweep the stored integration secrets.
 */
final class SFLS_Secrets {

	/**
	 * Marks a sealed value. The version lets a later format sit beside this one.
	 */
	const PREFIX = 'sfls:v1:';

	/**
	 * Key length in bytes (crypto_secretbox).
	 */
	const KEY_BYTES = 32;

	/**
	 * Nonce length in bytes (crypto_secretbox).
	 */
	const NONCE_BYTES = 24;

	/**
	 * Authentication tag length in bytes (crypto_secretbox).
	 */
	const MAC_BYTES = 16;

	/**
	 * Autoloaded: fingerprint of the key that last found every stored value
	 * sealed. While it matches the current key the sweep reads nothing.
	 */
	const STATE_OPTION = 'sfls_secrets_state';

	/**
	 * The stored secrets: option => fields.
	 */
	const FIELDS = array(
		'sfls_paddle' => array( 'api_key', 'webhook_secret', 'client_token' ),
		'sfls_github' => array( 'token', 'secret' ),
	);

	/**
	 * Fields that could not be opened on this request: "option.field" => reason.
	 *
	 * @var array<string,string>
	 */
	private static array $locked = array();

	/**
	 * Key set by the test suite (base64), when $test_key_set.
	 *
	 * @var string|null
	 */
	private static ?string $test_key = null;

	/**
	 * Whether the test suite replaced the constant.
	 *
	 * @var bool
	 */
	private static bool $test_key_set = false;

	/**
	 * Hook the sweep and the admin notice.
	 */
	public function register(): void {
		add_action( 'init', array( self::class, 'sweep' ), 5 );
		add_action( 'admin_notices', array( self::class, 'admin_notice' ) );
	}

	// ── Key ─────────────────────────────────────────────────────────────

	/**
	 * The configured key text, or null when none is configured.
	 */
	private static function key_text(): ?string {
		if ( self::$test_key_set ) {
			return self::$test_key;
		}
		return defined( 'SFLS_SECRETS_KEY' ) ? (string) constant( 'SFLS_SECRETS_KEY' ) : null;
	}

	/**
	 * State of the key: missing, invalid or ok.
	 */
	public static function key_status(): string {
		$text = self::key_text();
		if ( null === $text || '' === trim( $text ) ) {
			return 'missing';
		}
		return null === self::key() ? 'invalid' : 'ok';
	}

	/**
	 * The 32-byte key, or null when it is missing or not valid.
	 */
	private static function key(): ?string {
		$text = self::key_text();
		if ( null === $text ) {
			return null;
		}
		$bin = base64_decode( trim( $text ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The key is base64 by definition.
		return false !== $bin && self::KEY_BYTES === strlen( $bin ) ? $bin : null;
	}

	/**
	 * Short fingerprint of the key, for the sweep state. Not reversible.
	 */
	private static function fingerprint(): string {
		$key = self::key();
		return null === $key ? '' : substr( hash_hmac( 'sha256', 'sfls-secrets-state', $key ), 0, 16 );
	}

	/**
	 * Replace the key for the test suite. A no-op outside it.
	 *
	 * @internal
	 * @param string|null $key   Base64 key, or null for "not defined".
	 * @param bool        $reset True to go back to the real constant.
	 */
	public static function use_key_for_tests( ?string $key, bool $reset = false ): void {
		if ( ! defined( 'SFLS_TESTING' ) ) {
			return;
		}
		self::$test_key     = $key;
		self::$test_key_set = ! $reset;
		self::$locked       = array();
	}

	// ── Seal and open ───────────────────────────────────────────────────

	/**
	 * Whether a stored value is sealed.
	 *
	 * @param string $value Stored value.
	 */
	public static function is_sealed( string $value ): bool {
		return str_starts_with( $value, self::PREFIX );
	}

	/**
	 * Seal a value for one field.
	 *
	 * @param string $value   Value in the clear.
	 * @param string $context option.field.
	 * @throws SFLS_Secret_Exception Without a valid key.
	 */
	public static function seal( string $value, string $context ): string {
		$key = self::key();
		if ( null === $key ) {
			throw new SFLS_Secret_Exception( self::key_status() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Reason code, never printed as HTML.
		}
		$nonce = random_bytes( self::NONCE_BYTES );
		$box   = sodium_crypto_secretbox( $context . "\0" . $value, $nonce, $key );
		return self::PREFIX . rtrim( strtr( base64_encode( $nonce . $box ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Sealed values are base64url.
	}

	/**
	 * Open a stored value. A value that is not sealed comes back unchanged.
	 *
	 * @param string $stored  Stored value.
	 * @param string $context option.field.
	 * @throws SFLS_Secret_Exception When it cannot be opened: missing, invalid, damaged, wrong_key or wrong_field.
	 */
	public static function unseal( string $stored, string $context ): string {
		if ( ! self::is_sealed( $stored ) ) {
			return $stored;
		}
		$key = self::key();
		if ( null === $key ) {
			throw new SFLS_Secret_Exception( self::key_status() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Reason code, never printed as HTML.
		}
		$body = strtr( substr( $stored, strlen( self::PREFIX ) ), '-_', '+/' );
		$bin  = base64_decode( str_pad( $body, (int) ( ceil( strlen( $body ) / 4 ) * 4 ), '=' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Sealed values are base64url.
		if ( false === $bin || strlen( $bin ) < self::NONCE_BYTES + self::MAC_BYTES ) {
			throw new SFLS_Secret_Exception( 'damaged' );
		}
		$plain = sodium_crypto_secretbox_open( substr( $bin, self::NONCE_BYTES ), substr( $bin, 0, self::NONCE_BYTES ), $key );
		if ( false === $plain ) {
			throw new SFLS_Secret_Exception( 'wrong_key' );
		}
		$label = $context . "\0";
		if ( ! str_starts_with( $plain, $label ) ) {
			throw new SFLS_Secret_Exception( 'wrong_field' );
		}
		return substr( $plain, strlen( $label ) );
	}

	/**
	 * The form to store a new value in: sealed with a valid key, else as it is
	 * (the sweep seals it once the key is added). '' stays ''.
	 *
	 * @param string $value   Value in the clear.
	 * @param string $context option.field.
	 * @throws SFLS_Secret_Exception When the sealed value does not open again.
	 */
	public static function store( string $value, string $context ): string {
		if ( '' === $value ) {
			return '';
		}
		if ( 'ok' !== self::key_status() ) {
			delete_option( self::STATE_OPTION );
			return $value;
		}
		$sealed = self::seal( $value, $context );
		if ( self::unseal( $sealed, $context ) !== $value ) {
			throw new SFLS_Secret_Exception( 'seal_check' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Reason code, never printed as HTML.
		}
		return $sealed;
	}

	/**
	 * Open the secret fields of an option's array. A field that cannot be
	 * opened comes back as '' and is recorded as locked; callers check
	 * locked() before using it, so the '' never reaches Paddle or GitHub.
	 *
	 * @param string $option Option name (a key of FIELDS).
	 * @param array  $config Stored values.
	 */
	public static function open_fields( string $option, array $config ): array {
		foreach ( self::FIELDS[ $option ] ?? array() as $field ) {
			$context = $option . '.' . $field;
			$value   = is_scalar( $config[ $field ] ?? null ) ? (string) $config[ $field ] : '';
			try {
				$config[ $field ] = self::unseal( $value, $context );
				unset( self::$locked[ $context ] );
			} catch ( SFLS_Secret_Exception $e ) {
				$config[ $field ]         = '';
				self::$locked[ $context ] = $e->getMessage();
			}
		}
		return $config;
	}

	/**
	 * Merge new values into an option's stored array for saving. Secret
	 * fields that are given are stored with store(); secret fields that are
	 * not given keep their stored form exactly, sealed or locked included.
	 *
	 * @param string $option Option name (a key of FIELDS).
	 * @param array  $merged Values to save, secrets in the clear.
	 * @param array  $given  The values the caller asked to change.
	 */
	public static function prepare_save( string $option, array $merged, array $given ): array {
		$stored = get_option( $option, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( self::FIELDS[ $option ] ?? array() as $field ) {
			if ( array_key_exists( $field, $given ) ) {
				$merged[ $field ] = self::store( (string) $merged[ $field ], $option . '.' . $field );
				unset( self::$locked[ $option . '.' . $field ] );
			} else {
				$merged[ $field ] = is_scalar( $stored[ $field ] ?? null ) ? (string) $stored[ $field ] : '';
			}
		}
		return $merged;
	}

	/**
	 * Whether a field could not be opened. Reads the option once if the field
	 * has not been opened on this request.
	 *
	 * @param string $option Option name.
	 * @param string $field  Field.
	 */
	public static function locked( string $option, string $field ): bool {
		$stored = get_option( $option, array() );
		self::open_fields( $option, is_array( $stored ) ? $stored : array() );
		return isset( self::$locked[ $option . '.' . $field ] );
	}

	// ── Sweep ───────────────────────────────────────────────────────────

	/**
	 * Seal every value still stored in the clear, when a valid key is present.
	 * Safe to run any number of times: sealed and empty values are left
	 * alone, and values that cannot be opened are never touched. Returns how
	 * many values were sealed.
	 *
	 * @param bool $force Run even when the state says everything was sealed.
	 */
	public static function maybe_seal( bool $force = false ): int {
		if ( 'ok' !== self::key_status() ) {
			return 0;
		}
		$fingerprint = self::fingerprint();
		if ( ! $force && get_option( self::STATE_OPTION ) === $fingerprint ) {
			return 0;
		}
		$count = 0;
		foreach ( self::FIELDS as $option => $fields ) {
			$stored = get_option( $option );
			if ( ! is_array( $stored ) ) {
				continue;
			}
			$changed = false;
			foreach ( $fields as $field ) {
				$value = is_scalar( $stored[ $field ] ?? null ) ? (string) $stored[ $field ] : '';
				if ( '' === $value || self::is_sealed( $value ) ) {
					continue;
				}
				try {
					$stored[ $field ] = self::store( $value, $option . '.' . $field );
				} catch ( SFLS_Secret_Exception $e ) {
					return $count; // Leave everything as it is; the notice stays.
				}
				$changed = true;
				++$count;
			}
			if ( $changed && ! update_option( $option, $stored, false ) ) {
				return $count; // Not written: leave the state unset so the next sweep tries again.
			}
		}
		update_option( self::STATE_OPTION, $fingerprint, true );
		return $count;
	}

	/**
	 * The init sweep: maybe_seal() without a return value.
	 */
	public static function sweep(): void {
		self::maybe_seal();
	}

	/**
	 * Version upgrade (1.17.1): seal the stored values in place. Without the
	 * key it changes nothing, and the sweep seals them once the key is added.
	 */
	public static function upgrade_1171(): int {
		return self::maybe_seal( true );
	}

	// ── Status ──────────────────────────────────────────────────────────

	/**
	 * Where each secret stands: "option.field" => empty | clear | sealed | locked.
	 *
	 * @return array<string,string>
	 */
	public static function status(): array {
		$out = array();
		foreach ( self::FIELDS as $option => $fields ) {
			$stored = get_option( $option, array() );
			$stored = is_array( $stored ) ? $stored : array();
			self::open_fields( $option, $stored );
			foreach ( $fields as $field ) {
				$context = $option . '.' . $field;
				$value   = is_scalar( $stored[ $field ] ?? null ) ? (string) $stored[ $field ] : '';
				if ( isset( self::$locked[ $context ] ) ) {
					$out[ $context ] = 'locked';
				} elseif ( '' === $value ) {
					$out[ $context ] = 'empty';
				} else {
					$out[ $context ] = self::is_sealed( $value ) ? 'sealed' : 'clear';
				}
			}
		}
		return $out;
	}

	/**
	 * Human name of a field.
	 *
	 * @param string $context option.field.
	 */
	public static function label( string $context ): string {
		$labels = array(
			'sfls_paddle.api_key'        => __( 'Paddle API key', 'subtleforms-license-server' ),
			'sfls_paddle.webhook_secret' => __( 'Paddle webhook secret', 'subtleforms-license-server' ),
			'sfls_paddle.client_token'   => __( 'Paddle client-side token', 'subtleforms-license-server' ),
			'sfls_github.token'          => __( 'GitHub token', 'subtleforms-license-server' ),
			'sfls_github.secret'         => __( 'GitHub webhook secret', 'subtleforms-license-server' ),
		);
		return $labels[ $context ] ?? $context;
	}

	/**
	 * One line for the Paddle and GitHub settings screens.
	 *
	 * @return array{0:string,1:string} [ notice type, text ]
	 */
	public static function summary(): array {
		$status = self::status();
		$key    = self::key_status();
		if ( in_array( 'locked', $status, true ) ) {
			return array( 'error', __( 'Some stored secrets cannot be read with the current SFLS_SECRETS_KEY. They are kept unchanged. Restore the key that sealed them, or replace each one below.', 'subtleforms-license-server' ) );
		}
		if ( 'missing' === $key ) {
			return array( 'warning', __( 'Secrets are stored unsealed. Add SFLS_SECRETS_KEY to wp-config.php to seal them.', 'subtleforms-license-server' ) );
		}
		if ( 'invalid' === $key ) {
			return array( 'warning', __( 'SFLS_SECRETS_KEY is not a valid key, so secrets are stored unsealed. It must be 32 random bytes, base64 encoded.', 'subtleforms-license-server' ) );
		}
		if ( in_array( 'clear', $status, true ) ) {
			return array( 'warning', __( 'Some secrets are not sealed yet. They are sealed on the next page load.', 'subtleforms-license-server' ) );
		}
		return array( 'success', __( 'Stored secrets are sealed with SFLS_SECRETS_KEY.', 'subtleforms-license-server' ) );
	}

	/**
	 * Admin notice until every stored secret is sealed, and an error while a
	 * sealed one cannot be read.
	 */
	public static function admin_notice(): void {
		if ( ! current_user_can( SFLS_Admin::CAP ) ) {
			return;
		}
		$status = self::status();
		$locked = array_keys( array_filter( $status, static fn( $s ) => 'locked' === $s ) );
		$link   = ' <a href="' . esc_url( admin_url( 'admin.php?page=sfls-settings&tab=paddle' ) ) . '">' . esc_html__( 'Paddle settings', 'subtleforms-license-server' ) . '</a>';
		if ( $locked ) {
			$reason = 'ok' === self::key_status()
				? __( 'SFLS_SECRETS_KEY does not open them.', 'subtleforms-license-server' )
				: __( 'SFLS_SECRETS_KEY is missing or not valid.', 'subtleforms-license-server' );
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'SubtleForms licenses: stored secrets cannot be read.', 'subtleforms-license-server' ) . '</strong> ' . esc_html(
				sprintf(
					/* translators: 1: list of secrets, 2: reason */
					__( '%1$s: %2$s The stored values are kept unchanged and are not used until this is fixed. Restore the key that sealed them, or replace each value in its settings.', 'subtleforms-license-server' ),
					wp_sprintf_l( '%l', array_map( array( self::class, 'label' ), $locked ) ),
					$reason
				)
			) . wp_kses_post( $link ) . '</p></div>';
			return;
		}
		$key = self::key_status();
		if ( 'ok' === $key && ! in_array( 'clear', $status, true ) ) {
			return;
		}
		$text = 'invalid' === $key
			? __( 'SFLS_SECRETS_KEY is not a valid key, so the Paddle and GitHub secrets are stored unsealed. It must be 32 random bytes, base64 encoded.', 'subtleforms-license-server' )
			: ( 'missing' === $key
				? __( 'Add SFLS_SECRETS_KEY to wp-config.php to seal the stored Paddle and GitHub secrets. Until then they keep working unsealed.', 'subtleforms-license-server' )
				: __( 'Some Paddle or GitHub secrets are not sealed yet. They are sealed on the next page load.', 'subtleforms-license-server' ) );
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'SubtleForms licenses:', 'subtleforms-license-server' ) . '</strong> ' . esc_html( $text ) . '</p></div>';
	}
}
