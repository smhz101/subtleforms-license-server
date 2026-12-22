<?php
/**
 * The visitor's IP address, resolved in one place.
 *
 * REMOTE_ADDR is the answer unless it is inside the trusted proxy list of
 * Licenses > Settings. Only then CF-Connecting-IP and X-Forwarded-For are read.
 * Ported from the Free plugin's ClientIp helper.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trusted-proxy aware client IP lookup.
 */
final class SFLS_Client_IP {

	/**
	 * The client IP, or an empty string when none is known.
	 */
	public static function get(): string {
		$remote = self::server_value( 'REMOTE_ADDR' );
		if ( ! self::valid( $remote ) ) {
			return '';
		}
		$trusted = SFLS_Settings::trusted_proxies();
		if ( ! self::in_ranges( $remote, $trusted ) ) {
			return $remote;
		}

		$cf = self::server_value( 'HTTP_CF_CONNECTING_IP' );
		if ( self::valid( $cf ) ) {
			return $cf;
		}

		// X-Forwarded-For lists the client first and each proxy after it. Read
		// from the right and skip trusted proxies; the first address that is not
		// one of them is the nearest hop that is not our own.
		$forwarded = self::server_value( 'HTTP_X_FORWARDED_FOR' );
		if ( '' !== $forwarded ) {
			foreach ( array_reverse( array_map( 'trim', explode( ',', $forwarded ) ) ) as $hop ) {
				if ( ! self::valid( $hop ) ) {
					return $remote;
				}
				if ( ! self::in_ranges( $hop, $trusted ) ) {
					return $hop;
				}
			}
		}
		return $remote;
	}

	/**
	 * Whether a string is an IPv4 or IPv6 address.
	 *
	 * @param string $ip Candidate.
	 */
	public static function valid( string $ip ): bool {
		return '' !== $ip && false !== filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * Whether a string is an address or a CIDR range with a sensible prefix length.
	 *
	 * @param string $range Address or "address/bits".
	 */
	public static function valid_range( string $range ): bool {
		$parts = explode( '/', trim( $range ), 2 );
		if ( ! self::valid( $parts[0] ) ) {
			return false;
		}
		if ( ! isset( $parts[1] ) ) {
			return true;
		}
		$bits = false !== strpos( $parts[0], ':' ) ? 128 : 32;
		return ctype_digit( $parts[1] ) && (int) $parts[1] <= $bits;
	}

	/**
	 * Whether an address is inside any of the given addresses or ranges.
	 *
	 * @param string   $ip     Address.
	 * @param string[] $ranges Addresses and CIDR ranges.
	 */
	public static function in_ranges( string $ip, array $ranges ): bool {
		foreach ( $ranges as $range ) {
			if ( is_string( $range ) && self::in_range( $ip, trim( $range ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an address is inside one address or CIDR range.
	 *
	 * @param string $ip    Address.
	 * @param string $range Address or CIDR range.
	 */
	public static function in_range( string $ip, string $range ): bool {
		if ( '' === $range ) {
			return false;
		}
		$parts  = explode( '/', $range, 2 );
		$subnet = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input is handled below.
		$addr   = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input is handled below.
		// An IPv4 address a dual-stack server reports as ::ffff:a.b.c.d is checked as IPv4.
		if ( false !== $addr && 16 === strlen( $addr ) && false !== $subnet && 4 === strlen( $subnet ) && str_starts_with( $addr, "\0\0\0\0\0\0\0\0\0\0\xff\xff" ) ) {
			$addr = substr( $addr, 12 );
		}
		if ( false === $subnet || false === $addr || strlen( $subnet ) !== strlen( $addr ) ) {
			return false;
		}
		$bits = strlen( $subnet ) * 8;
		$mask = isset( $parts[1] ) && ctype_digit( $parts[1] ) ? (int) $parts[1] : $bits;
		if ( $mask > $bits ) {
			return false;
		}

		$full = intdiv( $mask, 8 );
		if ( $full > 0 && substr( $subnet, 0, $full ) !== substr( $addr, 0, $full ) ) {
			return false;
		}
		$rest = $mask % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$byte_mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $subnet[ $full ] ) & $byte_mask ) === ( ord( $addr[ $full ] ) & $byte_mask );
	}

	/**
	 * Valid, trimmed, unique addresses and ranges from text (one per line, commas and spaces work too).
	 *
	 * @param string $raw Text.
	 * @return string[]
	 */
	public static function clean_list( string $raw ): array {
		$out = array();
		foreach ( (array) preg_split( '/[\s,]+/', $raw ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line && self::valid_range( $line ) ) {
				$out[] = $line;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * One $_SERVER value, sanitized, or an empty string.
	 *
	 * @param string $key Server key.
	 */
	private static function server_value( string $key ): string {
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}
}
