<?php
/**
 * 1.15.0 extension images: the attachment checks, the save and remove
 * handler, the history and the catalog field.
 *
 * @package SFLS
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Image per extension.
 */
class SFLS_Extension_Image_Test extends SFLS_Test_Case {

	/**
	 * Run a handler; return the redirect location, "die" when wp_die() ran, or ''.
	 *
	 * @param callable $handler Handler.
	 * @param array    $post    Request values.
	 * @param int      $user    User ID.
	 */
	private function call( callable $handler, array $post, int $user = 1 ): string {
		wp_set_current_user( $user );
		$_REQUEST = $post;
		$_POST    = $post;
		$this->filter( 'wp_redirect', static fn( $l ) => throw new RuntimeException( "redirect:$l" ) );
		$this->filter( 'wp_die_handler', static fn() => static function () {
			throw new RuntimeException( 'die' );
		} );
		ob_start();
		try {
			$handler();
			return '';
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			ob_end_clean();
			$_POST = $_REQUEST = array();
		}
	}

	/**
	 * An attachment with a real file.
	 *
	 * @param string $type PNG, JPG, WEBP or SVG.
	 * @param int    $w    Width.
	 * @param int    $h    Height.
	 */
	private function make_image( string $type = 'png', int $w = 300, int $h = 300 ): int {
		$dir  = wp_upload_dir();
		$file = trailingslashit( $dir['path'] ) . 'sfltest-' . wp_generate_password( 8, false ) . '.' . $type;
		if ( 'svg' === $type ) {
			file_put_contents( $file, '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '"><script>alert(1)</script></svg>' );
			$mime = 'image/svg+xml';
		} else {
			$img = imagecreatetruecolor( $w, $h );
			'png' === $type ? imagepng( $img, $file ) : ( 'jpg' === $type ? imagejpeg( $img, $file ) : imagewebp( $img, $file ) );
			$mime = array(
				'png' => 'image/png',
				'jpg' => 'image/jpeg',
				'webp' => 'image/webp',
			)[ $type ];
		}
		$id = wp_insert_attachment(
			array(
				'post_title'     => 'sfltest image',
				'post_mime_type' => $mime,
				'post_status'    => 'inherit',
			),
			$file
		);
		$this->posts[] = $id;
		return (int) $id;
	}

	/**
	 * Assert a WP_Error with a code.
	 *
	 * @param mixed  $value Value.
	 * @param string $code  Code.
	 */
	private function assertWPError( $value, string $code ): void {
		$this->assertInstanceOf( WP_Error::class, $value );
		$this->assertSame( $code, $value->get_error_code() );
	}

	/**
	 * Save, replace and remove, with a history line each time.
	 */
	public function test_save_replace_and_remove(): void {
		$slug = $this->make_extension( 'img' );
		$a    = $this->make_image( 'png' );
		$b    = $this->make_image( 'jpg', 600, 560 );

		$this->assertNull( SFLS_Extensions::get( $slug )['image_id'] );
		$this->assertSame( $a, SFLS_Extensions::update( $slug, array( 'image_id' => $a ) )['image_id'] );
		$this->assertSame( $b, SFLS_Extensions::update( $slug, array( 'image-id' => (string) $b ) )['image_id'], 'CLI style key and string value.' );
		$this->assertSame( 'draft', SFLS_Extensions::update( $slug, array( 'status' => 'draft' ) )['status'] );
		$this->assertSame( $b, SFLS_Extensions::get( $slug )['image_id'], 'Other updates leave the image.' );
		$this->assertNull( SFLS_Extensions::update( $slug, array( 'image_id' => 0 ) )['image_id'] );

		$rows = array_values( array_filter( SFLS_Audit::extension_entries( $slug ), static fn( $r ) => 'image' === $r['field'] ) );
		$this->assertSame( array( (string) $b . '>0', $a . '>' . $b, '0>' . $a ), array_map( static fn( $r ) => ( (string) $r['old_value'] ?: '0' ) . '>' . ( (string) $r['new_value'] ?: '0' ), $rows ), 'Set, replaced, removed (newest first).' );
	}

	/**
	 * Only PNG, JPG and WebP files from the library, never SVG or a made-up ID.
	 */
	public function test_non_image_and_svg_are_rejected(): void {
		$slug = $this->make_extension( 'bad' );
		$svg  = $this->make_image( 'svg' );
		$text = (int) wp_insert_attachment( array( 'post_title' => 'sfltest text', 'post_mime_type' => 'text/plain', 'post_status' => 'inherit' ), '' );
		$post = $this->factory_post();
		foreach ( array( $svg, $text, $post, 99999999, 'abc' ) as $bad ) {
			$this->assertWPError( SFLS_Extensions::update( $slug, array( 'image_id' => $bad ) ), 'invalid_image' );
		}
		$this->posts[] = $text;
		$this->assertNull( SFLS_Extensions::get( $slug )['image_id'] );
	}

	/**
	 * A plain post that is not an attachment.
	 */
	private function factory_post(): int {
		$id            = (int) wp_insert_post( array( 'post_title' => 'sfltest post', 'post_status' => 'publish' ) );
		$this->posts[] = $id;
		return $id;
	}

	/**
	 * Under 256 px, over 1024 px or not square is refused with the size in the message.
	 */
	public function test_too_small_and_not_square_are_rejected(): void {
		$slug  = $this->make_extension( 'size' );
		$small = $this->make_image( 'png', 200, 200 );
		$wide  = $this->make_image( 'png', 400, 300 );
		$edge  = $this->make_image( 'png', 330, 300 );
		$err   = SFLS_Extensions::update( $slug, array( 'image_id' => $small ) );
		$this->assertWPError( $err, 'image_too_small' );
		$this->assertStringContainsString( '256', $err->get_error_message() );
		$this->assertWPError( SFLS_Extensions::update( $slug, array( 'image_id' => $wide ) ), 'image_not_square' );
		$err = SFLS_Extensions::update( $slug, array( 'image_id' => $this->make_image( 'png', 1100, 1100 ) ) );
		$this->assertWPError( $err, 'image_too_large' );
		$this->assertSame( 'Use an image between 256 and 1024 pixels wide.', $err->get_error_message() );
		$max = $this->make_image( 'png', 1024, 1024 );
		$this->assertSame( $max, SFLS_Extensions::update( $slug, array( 'image_id' => $max ) )['image_id'], '1024 is allowed.' );
		$this->assertSame( $edge, SFLS_Extensions::update( $slug, array( 'image_id' => $edge ) )['image_id'], 'A ratio of 1.1 is allowed.' );
	}

	/**
	 * The catalog has `image` (https) only while an image is set.
	 */
	public function test_catalog_has_image_only_when_set(): void {
		$slug = $this->make_extension( 'cat' );
		$find = fn() => array_values( array_filter( SFLS_Extensions::public_catalog(), static fn( $e ) => $e['slug'] === $slug ) )[0];
		$this->assertArrayNotHasKey( 'image', $find() );
		$this->assertArrayHasKey( 'icon', $find() );

		SFLS_Extensions::update( $slug, array( 'image_id' => $this->make_image( 'webp', 700, 700 ) ) );
		$item = $find();
		$this->assertStringStartsWith( 'https://', $item['image'] );
		$this->assertArrayHasKey( 'icon', $item, 'Icon stays for older Pro versions.' );

		SFLS_Extensions::update( $slug, array( 'image_id' => 0 ) );
		$this->assertArrayNotHasKey( 'image', $find() );
	}

	/**
	 * Capability and nonce on the save, and the handler saves and removes.
	 */
	public function test_handler_checks_capability_and_nonce_and_saves(): void {
		$slug       = $this->make_extension( 'hnd' );
		$id         = $this->make_image();
		$subscriber = (int) wp_insert_user(
			array(
				'user_login' => 'sfls-sub-' . wp_generate_password( 6, false ),
				'user_email' => 'sub' . wp_generate_password( 6, false ) . '@sfls-audit.example.net',
				'user_pass'  => wp_generate_password(),
				'role'       => 'subscriber',
			)
		);
		$this->users[] = $subscriber;
		$admin         = new SFLS_Admin_Extensions( new SFLS_Admin() );
		$post          = array(
			'slug'     => $slug,
			'title'    => 'Test hnd',
			'image_id' => (string) $id,
		);
		wp_set_current_user( 1 );
		$nonce = wp_create_nonce( 'sfls_ext_save_' . $slug );
		$this->assertSame( 'die', $this->call( array( $admin, 'handle_save' ), $post + array( '_wpnonce' => $nonce ), $subscriber ) );
		$this->assertSame( 'die', $this->call( array( $admin, 'handle_save' ), $post + array( '_wpnonce' => 'bad' ) ) );
		$this->assertNull( SFLS_Extensions::get( $slug )['image_id'] );

		$this->assertStringStartsWith( 'redirect:', $this->call( array( $admin, 'handle_save' ), $post + array( '_wpnonce' => $nonce ) ) );
		$this->assertSame( $id, SFLS_Extensions::get( $slug )['image_id'] );

		$post['image_id'] = '0';
		$this->call( array( $admin, 'handle_save' ), $post + array( '_wpnonce' => $nonce ) );
		$this->assertNull( SFLS_Extensions::get( $slug )['image_id'], 'Remove image.' );

		$post['image_id'] = (string) $this->make_image( 'svg' );
		$this->call( array( $admin, 'handle_save' ), $post + array( '_wpnonce' => $nonce ) );
		$this->assertNull( SFLS_Extensions::get( $slug )['image_id'], 'SVG through the form is refused.' );
	}
}
