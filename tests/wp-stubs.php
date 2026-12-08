<?php
/**
 * The few WordPress functions the plugin calls, as small fakes. Nothing here reaches
 * the network: wp_remote_post answers from a queue the tests fill and records each call.
 *
 * @package obo-travel
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

/**
 * Test state, reset before each test.
 */
function obo_test_reset(): void {
	$keep = $GLOBALS['obo_test'] ?? array();
	$GLOBALS['obo_test'] = array(
		'actions'      => $keep['actions'] ?? array(),
		'shortcodes'   => $keep['shortcodes'] ?? array(),
		'blocks'       => $keep['blocks'] ?? array(),
		'registered'   => $keep['registered'] ?? array(),
		'transients'   => array(),
		'http_queue'   => array(),
		'http_calls'   => array(),
		'enqueued'     => array(),
		'is_admin'     => false,
		'is_feed'      => false,
		'did_wp'       => true,
		'on_http'      => null,
		'can_edit'     => false,
		'multisite'    => false,
		'queries'      => array(),
	);
}
obo_test_reset();

class WP_Error {
	public string $code;
	public string $message;
	public function __construct( string $code = '', string $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_message(): string {
		return $this->message;
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function add_action( string $hook, $callback ): void {
	$GLOBALS['obo_test']['actions'][ $hook ][] = $callback;
}

function do_action( string $hook ): void {
	foreach ( $GLOBALS['obo_test']['actions'][ $hook ] ?? array() as $callback ) {
		call_user_func( $callback );
	}
}

function add_shortcode( string $tag, $callback ): void {
	$GLOBALS['obo_test']['shortcodes'][ $tag ] = $callback;
}

function shortcode_atts( array $pairs, $atts, string $shortcode = '' ): array {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}

function register_block_type( string $path, array $args = array() ) {
	$GLOBALS['obo_test']['blocks'][ $path ] = $args;
	return true;
}

function get_block_wrapper_attributes( array $extra = array() ): string {
	return 'class="wp-block-test"';
}

function load_plugin_textdomain( string $domain, $deprecated = false, $path = false ): bool {
	return true;
}

function plugin_basename( string $file ): string {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function plugins_url( string $path = '', string $plugin = '' ): string {
	return 'https://example.test/wp-content/plugins/obo-travel/' . ltrim( $path, '/' );
}

function wp_register_style( string $handle, $src, array $deps = array(), $ver = false ): bool {
	$GLOBALS['obo_test']['registered'][ $handle ] = $src;
	return true;
}

function wp_register_script( string $handle, $src, array $deps = array(), $ver = false, $args = array() ): bool {
	$GLOBALS['obo_test']['registered'][ $handle ] = $src;
	return true;
}

function wp_set_script_translations( string $handle, string $domain = 'default', string $path = '' ): bool {
	return true;
}

function wp_enqueue_style( string $handle ): void {
	$GLOBALS['obo_test']['enqueued'][ $handle ] = true;
}

function wp_enqueue_script( string $handle ): void {
	$GLOBALS['obo_test']['enqueued'][ $handle ] = true;
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function esc_attr( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function esc_html__( string $text, string $domain = 'default' ): string {
	return esc_html( $text );
}

function esc_attr__( string $text, string $domain = 'default' ): string {
	return esc_attr( $text );
}

/**
 * Close to WordPress: a url whose scheme is not allowed becomes ''.
 */
function esc_url( $url, ?array $protocols = null ): string {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	$protocols = $protocols ?? array( 'http', 'https' );
	if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $url, $m ) ) {
		if ( ! in_array( strtolower( $m[1] ), $protocols, true ) ) {
			return '';
		}
	} else {
		return '';
	}
	$url = preg_replace( '|[^a-z0-9\-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $url );
	return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url );
}

function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}

function wp_json_encode( $data ) {
	return json_encode( $data );
}

function number_format_i18n( $number, int $decimals = 0 ): string {
	return number_format( (float) $number, $decimals );
}

function get_transient( string $key ) {
	return $GLOBALS['obo_test']['transients'][ $key ]['value'] ?? false;
}

function set_transient( string $key, $value, int $expiration = 0 ): bool {
	$GLOBALS['obo_test']['transients'][ $key ] = array(
		'value' => $value,
		'ttl'   => $expiration,
	);
	return true;
}

function delete_transient( string $key ): bool {
	unset( $GLOBALS['obo_test']['transients'][ $key ] );
	return true;
}

/**
 * Takes the next queued answer and records the call. An empty queue is an error.
 */
function wp_remote_post( string $url, array $args = array() ) {
	$GLOBALS['obo_test']['http_calls'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( is_callable( $GLOBALS['obo_test']['on_http'] ) ) {
		call_user_func( $GLOBALS['obo_test']['on_http'] );
	}
	if ( ! $GLOBALS['obo_test']['http_queue'] ) {
		return new WP_Error( 'test_queue_empty', 'no fake answer queued' );
	}
	return array_shift( $GLOBALS['obo_test']['http_queue'] );
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
}

function wp_remote_retrieve_body( $response ): string {
	return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
}

function current_user_can( string $capability ): bool {
	return 'edit_posts' === $capability && $GLOBALS['obo_test']['can_edit'];
}

function is_admin(): bool {
	return $GLOBALS['obo_test']['is_admin'];
}

/**
 * Like WordPress, is_feed() before the main query exists is a misuse (a notice there),
 * so the fake throws to prove the plugin does not ask too early.
 */
function is_feed(): bool {
	if ( ! $GLOBALS['obo_test']['did_wp'] ) {
		throw new RuntimeException( 'is_feed() called before the main query' );
	}
	return $GLOBALS['obo_test']['is_feed'];
}

function did_action( string $hook ): int {
	return ( 'wp' === $hook && $GLOBALS['obo_test']['did_wp'] ) ? 1 : 0;
}

function is_multisite(): bool {
	return $GLOBALS['obo_test']['multisite'];
}

/**
 * Enough of wpdb for uninstall.php: get_col lists the transient option names
 * that match the LIKE prefix of the prepared query.
 */
class OBO_Test_WPDB {
	public string $options = 'wp_options';

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function prepare( string $query, ...$args ): string {
		foreach ( $args as $arg ) {
			$quoted = "'" . addslashes( (string) $arg ) . "'";
			$query  = preg_replace_callback(
				'/%s/',
				static function () use ( $quoted ) {
					return $quoted;
				},
				$query,
				1
			);
		}
		return $query;
	}

	public function get_col( string $query ): array {
		$GLOBALS['obo_test']['queries'][] = $query;
		if ( ! preg_match( "/LIKE '((?:[^'\\\\]|\\\\.)*)%'/", $query, $m ) ) {
			return array();
		}
		$prefix = stripslashes( stripslashes( $m[1] ) );
		$names  = array();
		foreach ( array_keys( $GLOBALS['obo_test']['transients'] ) as $key ) {
			$name = '_transient_' . $key;
			if ( str_starts_with( $name, $prefix ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}
}
$GLOBALS['wpdb'] = new OBO_Test_WPDB();
