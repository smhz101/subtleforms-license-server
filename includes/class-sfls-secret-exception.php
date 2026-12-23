<?php
/**
 * Error of SFLS_Secrets: a sealed value could not be opened or written.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * A sealed value could not be opened or written. The message is a reason
 * code (missing, invalid, damaged, wrong_key, wrong_field, seal_check).
 */
final class SFLS_Secret_Exception extends RuntimeException {}
