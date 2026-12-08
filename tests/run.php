<?php
/**
 * A tiny test runner. Usage: php tests/run.php
 * No WordPress, no Composer, no network: see tests/wp-stubs.php.
 *
 * @package obo-travel
 */

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );
set_error_handler(
	static function ( int $severity, string $message, string $file, int $line ): bool {
		throw new ErrorException( $message, 0, $severity, $file, $line );
	}
);

require __DIR__ . '/wp-stubs.php';
require dirname( __DIR__ ) . '/obo-travel.php';
do_action( 'init' );

$GLOBALS['obo_tests'] = array();

function test( string $name, callable $body ): void {
	$GLOBALS['obo_tests'][ $name ] = $body;
}

function check( bool $condition, string $message = 'check failed' ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function same( $expected, $actual, string $message = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( ( '' !== $message ? $message . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

function contains( string $needle, string $haystack, string $message = '' ): void {
	check( str_contains( $haystack, $needle ), ( '' !== $message ? $message . ': ' : '' ) . 'missing ' . $needle . ' in ' . $haystack );
}

function lacks( string $needle, string $haystack, string $message = '' ): void {
	check( ! str_contains( $haystack, $needle ), ( '' !== $message ? $message . ': ' : '' ) . 'unexpected ' . $needle . ' in ' . $haystack );
}

/** Calls a registered shortcode the way WordPress does. */
function shortcode( string $tag, array $atts = array() ): string {
	return call_user_func( $GLOBALS['obo_test']['shortcodes'][ $tag ], $atts );
}

/** The single form of some HTML as action, attributes and named fields in order. */
function form_of( string $html ): array {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();
	$forms = $doc->getElementsByTagName( 'form' );
	same( 1, $forms->length, 'one form' );
	$form   = $forms->item( 0 );
	$fields = array();
	$xpath  = new DOMXPath( $doc );
	foreach ( $xpath->query( './/input|.//select', $form ) as $node ) {
		$name = $node->getAttribute( 'name' );
		if ( '' === $name ) {
			continue;
		}
		$fields[ $name ] = array(
			'tag'   => $node->nodeName,
			'type'  => $node->getAttribute( 'type' ),
			'value' => $node->getAttribute( 'value' ),
			'node'  => $node,
		);
	}
	$names = array();
	foreach ( $xpath->query( './/button[@name]', $form ) as $node ) {
		$names[] = $node->getAttribute( 'name' );
	}
	same( array(), $names, 'no named buttons' );
	return array(
		'action' => $form->getAttribute( 'action' ),
		'method' => $form->getAttribute( 'method' ),
		'target' => $form->getAttribute( 'target' ),
		'rel'    => $form->getAttribute( 'rel' ),
		'fields' => $fields,
		'doc'    => $doc,
		'xpath'  => $xpath,
		'form'   => $form,
	);
}

function selected_value( DOMElement $select ): string {
	foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
		if ( $option->hasAttribute( 'selected' ) ) {
			return $option->getAttribute( 'value' );
		}
	}
	return '';
}

function option_values( DOMElement $select ): array {
	$values = array();
	foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
		$values[] = $option->getAttribute( 'value' );
	}
	return $values;
}

/** A fake HTTP answer. */
function answer( int $code, string $body ): array {
	return array(
		'response' => array( 'code' => $code ),
		'body'     => $body,
		'headers'  => array(),
	);
}

/** A JSON-RPC success around a structuredContent object. */
function tool_answer( array $structured ): array {
	return answer(
		200,
		json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'result'  => array(
					'content'           => array(
						array(
							'type' => 'text',
							'text' => 'weekends',
						),
					),
					'structuredContent' => $structured,
					'isError'           => false,
					'_meta'             => array( 'correlation_id' => 'test-1' ),
				),
			)
		)
	);
}

function fixture(): array {
	return json_decode( file_get_contents( __DIR__ . '/fixtures/find_cheapest_weekends.json' ), true );
}

function queue( ...$answers ): void {
	foreach ( $answers as $a ) {
		$GLOBALS['obo_test']['http_queue'][] = $a;
	}
}

function calls(): array {
	return $GLOBALS['obo_test']['http_calls'];
}

function only_transient(): array {
	$t = $GLOBALS['obo_test']['transients'];
	same( 1, count( $t ), 'one transient' );
	return reset( $t );
}

const UTM_EXPECTED = array(
	'utm_source'   => 'github',
	'utm_medium'   => 'wordpress',
	'utm_campaign' => 'obo-travel-wordpress',
);

/* Registration */

test(
	'registers three shortcodes, three blocks and the assets',
	function () {
		same( array( 'obo_hotel_search', 'obo_budget_planner', 'obo_cheapest_weekends' ), array_keys( $GLOBALS['obo_test']['shortcodes'] ) );
		same( 3, count( $GLOBALS['obo_test']['blocks'] ) );
		foreach ( $GLOBALS['obo_test']['blocks'] as $path => $args ) {
			check( is_callable( $args['render_callback'] ), 'render callback for ' . $path );
			$meta = json_decode( file_get_contents( $path . '/block.json' ), true );
			same( 3, $meta['apiVersion'] );
			same( 'obo-travel', $meta['textdomain'] );
			check( str_starts_with( $meta['name'], 'obo-travel/' ) );
		}
		check( isset( $GLOBALS['obo_test']['registered']['obo-travel'], $GLOBALS['obo_test']['registered']['obo-travel-budget-planner'] ) );
	}
);

test(
	'block attributes equal the shortcode attributes',
	function () {
		$map = array(
			'hotel-search'      => OBO_Travel_Plugin::SEARCH_DEFAULTS,
			'budget-planner'    => OBO_Travel_Plugin::PLANNER_DEFAULTS,
			'cheapest-weekends' => OBO_Travel_Plugin::WEEKENDS_DEFAULTS,
		);
		foreach ( $map as $dir => $defaults ) {
			$meta  = json_decode( file_get_contents( dirname( __DIR__ ) . '/blocks/' . $dir . '/block.json' ), true );
			$found = array();
			foreach ( $meta['attributes'] as $name => $spec ) {
				$found[ $name ] = $spec['default'];
			}
			same( $defaults, $found, $dir );
		}
	}
);

test(
	'nothing is enqueued until a box renders',
	function () {
		same( array(), $GLOBALS['obo_test']['enqueued'] );
		shortcode( 'obo_hotel_search' );
		same( array( 'obo-travel' => true ), $GLOBALS['obo_test']['enqueued'] );
	}
);

/* Hotel search form */

test(
	'hotel search form: exact action, fields and utm values',
	function () {
		$f = form_of( shortcode( 'obo_hotel_search', array( 'destination' => 'Lisbon' ) ) );
		same( 'https://onebookingonline.com/search', $f['action'] );
		same( 'get', $f['method'] );
		same( '_blank', $f['target'] );
		same( 'noopener noreferrer', $f['rel'] );
		same( array( 'destination', 'check_in', 'check_out', 'adults', 'rooms', 'utm_source', 'utm_medium', 'utm_campaign' ), array_keys( $f['fields'] ) );
		same( 'Lisbon', $f['fields']['destination']['value'] );
		$dest = $f['fields']['destination']['node'];
		same( '2', $dest->getAttribute( 'minlength' ) );
		same( '80', $dest->getAttribute( 'maxlength' ) );
		check( $dest->hasAttribute( 'required' ) );
		foreach ( array( 'check_in', 'check_out' ) as $d ) {
			same( 'date', $f['fields'][ $d ]['type'] );
			check( $f['fields'][ $d ]['node']->hasAttribute( 'required' ) );
		}
		same( array( '1', '2', '3', '4', '5', '6', '7', '8' ), option_values( $f['fields']['adults']['node'] ) );
		same( '2', selected_value( $f['fields']['adults']['node'] ) );
		same( array( '1', '2', '3', '4' ), option_values( $f['fields']['rooms']['node'] ) );
		same( '1', selected_value( $f['fields']['rooms']['node'] ) );
		foreach ( UTM_EXPECTED as $name => $value ) {
			same( 'hidden', $f['fields'][ $name ]['type'] );
			same( $value, $f['fields'][ $name ]['value'] );
		}
		contains( 'Adults per room', $f['doc']->saveHTML() );
	}
);

test(
	'currency is a hidden cur field only when valid',
	function () {
		$f = form_of( shortcode( 'obo_hotel_search', array( 'currency' => 'eur' ) ) );
		same( 'hidden', $f['fields']['cur']['type'] );
		same( 'EUR', $f['fields']['cur']['value'] );
		foreach ( array( '', 'EU', 'EURO', 'E1R', '"><x', 'US D' ) as $bad ) {
			$f = form_of( shortcode( 'obo_hotel_search', array( 'currency' => $bad ) ) );
			check( ! isset( $f['fields']['cur'] ), 'cur for ' . $bad );
		}
	}
);

test(
	'invalid destinations fall back to an empty field',
	function () {
		foreach ( array( 'L', str_repeat( 'x', 81 ), "\xC3", array( 'x' ) ) as $bad ) {
			$f = form_of( shortcode( 'obo_hotel_search', array( 'destination' => $bad ) ) );
			same( '', $f['fields']['destination']['value'] );
		}
		$f = form_of( shortcode( 'obo_hotel_search', array( 'destination' => "  S\xC3\xA3o   Paulo " ) ) );
		same( "S\xC3\xA3o Paulo", $f['fields']['destination']['value'] );
	}
);

test(
	'hostile attributes are escaped',
	function () {
		$html = shortcode( 'obo_hotel_search', array( 'destination' => '"><script>alert(1)</script>' ) );
		lacks( '<script', $html );
		contains( '&quot;&gt;&lt;script&gt;', $html );
		$f = form_of( $html );
		same( '"><script>alert(1)</script>', $f['fields']['destination']['value'] );

		$html = shortcode( 'obo_budget_planner', array( 'budget' => '"><script>', 'nights' => "'onmouseover=x", 'stars' => '<b>' ) );
		lacks( '<script', $html );
		lacks( 'onmouseover', $html );
		lacks( '<b>', $html );
	}
);

/* Budget planner form */

test(
	'budget planner form: exact action, fields, vibes without names, utm values',
	function () {
		$html = shortcode( 'obo_budget_planner', array( 'budget' => '1500', 'nights' => '4', 'stars' => '4' ) );
		$f    = form_of( $html );
		same( 'https://onebookingonline.com/travel-budget-planner', $f['action'] );
		same( 'get', $f['method'] );
		same( '_blank', $f['target'] );
		same( 'noopener noreferrer', $f['rel'] );
		check( $f['form']->hasAttribute( 'data-obo-travel-planner' ) );
		same( array( 'budget', 'n', 'stars', 'utm_source', 'utm_medium', 'utm_campaign' ), array_keys( $f['fields'] ) );
		$budget = $f['fields']['budget']['node'];
		same( 'number', $budget->getAttribute( 'type' ) );
		same( '100', $budget->getAttribute( 'min' ) );
		same( '100000', $budget->getAttribute( 'max' ) );
		same( '1500', $f['fields']['budget']['value'] );
		same( array( '2', '3', '4', '5', '7' ), option_values( $f['fields']['n']['node'] ) );
		same( '4', selected_value( $f['fields']['n']['node'] ) );
		same( array( '0', '3', '4', '5' ), option_values( $f['fields']['stars']['node'] ) );
		same( '4', selected_value( $f['fields']['stars']['node'] ) );
		foreach ( UTM_EXPECTED as $name => $value ) {
			same( $value, $f['fields'][ $name ]['value'] );
		}
		$vibes = array();
		foreach ( $f['xpath']->query( './/input[@type="checkbox"]', $f['form'] ) as $box ) {
			check( ! $box->hasAttribute( 'name' ), 'a vibe checkbox has a name' );
			$vibes[] = $box->getAttribute( 'value' );
		}
		same( array( 'beach', 'ski', 'party', 'spa', 'adults_only' ), $vibes );
		contains( 'Adults only', $html );
		contains( '>Any<', $html );
		contains( '<option value="3">3 and up</option>', $html );
		contains( '<option value="4" selected>4 and up</option>', $html );
		contains( '<option value="5">5</option>', $html );
		$hint_id = $f['fields']['budget']['node']->getAttribute( 'aria-describedby' );
		check( str_starts_with( $hint_id, 'obo-travel-budget-hint-' ), 'budget hint id' );
		$hint = $f['doc']->getElementById( $hint_id );
		check( null !== $hint, 'budget hint element' );
		contains( 'In your own currency on the planner page; the lowest is about 100 US dollars, converted.', $hint->textContent );
		check( isset( $GLOBALS['obo_test']['enqueued']['obo-travel-budget-planner'] ), 'planner script enqueued' );
	}
);

test(
	'budget planner defaults for invalid values',
	function () {
		foreach ( array( array( '99', '6', '2' ), array( '100001', '1', '1' ), array( 'abc', '', 'x' ), array( '1e3', '3.0', '-4' ) ) as $bad ) {
			$f = form_of( shortcode( 'obo_budget_planner', array( 'budget' => $bad[0], 'nights' => $bad[1], 'stars' => $bad[2] ) ) );
			same( '', $f['fields']['budget']['value'] );
			same( '3', selected_value( $f['fields']['n']['node'] ) );
			same( '0', selected_value( $f['fields']['stars']['node'] ) );
		}
	}
);

test(
	'the planner script is small and builds one comma list',
	function () {
		$js = file_get_contents( dirname( __DIR__ ) . '/assets/budget-planner.js' );
		check( strlen( $js ) < 1024, 'under 1 KB' );
		contains( 'join(",")', $js );
		contains( '"vibes"', $js );
		contains( 'remove()', $js );
	}
);

/* Weekends */

test(
	'weekends: the call is one exact JSON-RPC tools/call with the right transport options',
	function () {
		queue( tool_answer( fixture() ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon', 'weeks' => '8', 'currency' => 'eur' ) );
		same( 1, count( calls() ) );
		$call = calls()[0];
		same( 'https://onebookingonline.com/mcp', $call['url'] );
		same(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'find_cheapest_weekends',
					'arguments' => array(
						'destination' => 'Lisbon',
						'weeks'       => 8,
						'currency'    => 'EUR',
					),
				),
			),
			json_decode( $call['args']['body'], true )
		);
		same( 5, $call['args']['timeout'] );
		same( 0, $call['args']['redirection'] );
		same( 8388608, $call['args']['limit_response_size'] );
		same( 'application/json', $call['args']['headers']['Content-Type'] );
		same( 'application/json', $call['args']['headers']['Accept'] );
		same( 'obo-travel-wordpress/0.1.0 (+https://github.com/obo-travel/obo-travel-wordpress)', $call['args']['headers']['User-Agent'] );
		contains( 'Weekend prices in Lisbon', $html );
		contains( '<a href="https://onebookingonline.com/search?destination=Lisbon&#038;check_in=2027-05-14&#038;check_out=2027-05-16&#038;adults=2&#038;rooms=1" target="_blank" rel="noopener noreferrer">Fri 14 May to Sun 16 May</a>', $html );
		contains( '2027-05-14 to 2027-05-16', $html );
		contains( '180 USD', $html );
		contains( '200 USD', $html );
		contains( 'Indicative, from tracked prices; the live price shows on the site.', $html );
	}
);

test(
	'weekends: links are passed on exactly as received',
	function () {
		queue( tool_answer( fixture() ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		$doc  = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		$hrefs = array();
		foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
			$hrefs[] = $a->getAttribute( 'href' );
		}
		same( array_column( fixture()['weekends'], 'search_url' ), $hrefs );
	}
);

test(
	'weekends: currency left out of the call when not given or invalid',
	function () {
		queue( tool_answer( fixture() ), tool_answer( fixture() ) );
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Porto', 'weeks' => '99', 'currency' => 'EURO' ) );
		same( 2, count( calls() ) );
		same( array( 'destination' => 'Lisbon', 'weeks' => 8 ), json_decode( calls()[0]['args']['body'], true )['params']['arguments'] );
		same( array( 'destination' => 'Porto', 'weeks' => 8 ), json_decode( calls()[1]['args']['body'], true )['params']['arguments'] );
	}
);

test(
	'weekends: success is cached 12 hours and a cache hit makes no second call',
	function () {
		queue( tool_answer( fixture() ) );
		$first = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon', 'weeks' => '8' ) );
		same( 12 * 3600, only_transient()['ttl'] );
		OBO_Travel_Weekends::forget_request_cache();
		$second = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'lisbon', 'weeks' => '8' ) );
		same( 1, count( calls() ) );
		same( $first, $second );
		check( str_starts_with( array_key_first( $GLOBALS['obo_test']['transients'] ), 'obo_travel_wk_' ) );
	}
);

test(
	'weekends: two boxes of the same key in one request make one call',
	function () {
		queue( tool_answer( fixture() ) );
		$GLOBALS['obo_test']['transients'] = array();
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		$GLOBALS['obo_test']['transients'] = array();
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		same( 1, count( calls() ) );
	}
);

test(
	'weekends: rows link with noopener noreferrer only',
	function () {
		queue( tool_answer( fixture() ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		same( count( fixture()['weekends'] ), substr_count( $html, 'rel="noopener noreferrer"' ) );
		same( substr_count( $html, '<a ' ), substr_count( $html, 'rel="noopener noreferrer"' ) );
	}
);

test(
	'weekends: a pending marker means no call and no data',
	function () {
		$key = OBO_Travel_Weekends::cache_key( 'Lisbon', 8, '' );
		set_transient( $key, array( 'ok' => false, 'reason' => 'pending' ), 60 );
		queue( tool_answer( fixture() ) );
		same( '<!-- obo-travel: no weekend data -->', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( 0, count( calls() ) );
		$GLOBALS['obo_test']['can_edit'] = true;
		OBO_Travel_Weekends::forget_request_cache();
		contains( 'a fetch is under way', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( 0, count( calls() ) );
	}
);

test(
	'weekends: the pending marker is stored before the call goes out',
	function () {
		$key  = OBO_Travel_Weekends::cache_key( 'Lisbon', 8, '' );
		$seen = array();
		$GLOBALS['obo_test']['on_http'] = function () use ( $key, &$seen ) {
			$seen = $GLOBALS['obo_test']['transients'][ $key ] ?? array();
		};
		queue( tool_answer( fixture() ) );
		contains( 'Weekend prices in Lisbon', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( array( 'ok' => false, 'reason' => 'pending' ), $seen['value'] ?? null, 'marker during the call' );
		same( 60, $seen['ttl'] ?? null, 'marker ttl' );
		same( true, only_transient()['value']['ok'] );
		same( 12 * 3600, only_transient()['ttl'] );
	}
);

test(
	'weekends: a failure arriving after a success was stored does not overwrite it',
	function () {
		$key  = OBO_Travel_Weekends::cache_key( 'Lisbon', 8, '' );
		$good = array(
			'ok'          => true,
			'destination' => 'Lisbon',
			'rows'        => array(
				array(
					'check_in'  => '2027-05-14',
					'check_out' => '2027-05-16',
					'label'     => 'Other view',
					'price'     => '180 USD',
					'url'       => '',
				),
			),
		);
		// Another page view stores a good answer while this call is still open.
		$GLOBALS['obo_test']['on_http'] = function () use ( $key, $good ) {
			set_transient( $key, $good, 12 * 3600 );
		};
		queue( answer( 429, '' ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		contains( 'Other view', $html );
		$t = only_transient();
		same( $good, $t['value'] );
		same( 12 * 3600, $t['ttl'] );
		same( 1, count( calls() ) );
	}
);

test(
	'weekends: errors that waiting cannot heal are kept 12 hours, others 1 hour',
	function () {
		foreach ( OBO_Travel_Weekends::LASTING_ERRORS as $code ) {
			same( 12 * 3600, OBO_Travel_Weekends::failure_ttl( 'tool_error:' . $code ), $code );
		}
		foreach ( array( 'tool_error:RATE_LIMITED', 'tool_error:UPSTREAM_ERROR', 'tool_error:NO_AVAILABILITY', 'tool_error', 'rate_limited', 'unavailable', 'bad_answer', 'request_failed', 'pending' ) as $reason ) {
			same( 3600, OBO_Travel_Weekends::failure_ttl( $reason ), $reason );
		}
		$GLOBALS['obo_test']['can_edit'] = true;
		queue( answer( 200, '{"jsonrpc":"2.0","id":1,"result":{"content":[],"isError":true,"structuredContent":{"error":{"code":"UNSUPPORTED_CURRENCY","message":"x","retryable":false}}}}' ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon', 'currency' => 'XYZ' ) );
		same( 12 * 3600, only_transient()['ttl'] );
		contains( 'at most 12 hours', $html );
	}
);

test(
	'weekends: no feed check before the main query exists',
	function () {
		$GLOBALS['obo_test']['did_wp'] = false;
		queue( tool_answer( fixture() ) );
		contains( 'Weekend prices in Lisbon', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( 1, count( calls() ) );
	}
);

$failures = array(
	'503'             => answer( 503, '{"error":"unavailable"}' ),
	'429'             => answer( 429, '{"error":"too many"}' ),
	'301'             => answer( 301, '' ),
	'302'             => answer( 302, '' ),
	'500'             => answer( 500, 'oops' ),
	'malformed JSON'  => answer( 200, '{"jsonrpc":"2.0","result":' ),
	'not an object'   => answer( 200, '"just a string"' ),
	'empty body'      => answer( 200, '' ),
	'rpc error'       => answer( 200, '{"jsonrpc":"2.0","id":1,"error":{"code":-32000,"message":"limit","data":{"code":"RATE_LIMITED","retry_after_seconds":30}}}' ),
	'tool error'      => answer( 200, '{"jsonrpc":"2.0","id":1,"result":{"content":[],"isError":true,"structuredContent":{"error":{"code":"DESTINATION_NOT_FOUND","message":"x","retryable":false}}}}' ),
	'rate limit tool' => answer( 200, '{"jsonrpc":"2.0","id":1,"result":{"content":[],"isError":true,"structuredContent":{"error":{"code":"RATE_LIMITED","message":"x","retryable":true,"details":{"retry_after_seconds":20}}}}}' ),
	'no weekends'     => answer( 200, '{"jsonrpc":"2.0","id":1,"result":{"content":[],"isError":false,"structuredContent":{"destination":"Lisbon"}}}' ),
	'transport error' => new WP_Error( 'http_request_failed', 'timed out' ),
);
foreach ( $failures as $label => $fake ) {
	test(
		'weekends: ' . $label . ' gives no data, cached ' . ( 'tool error' === $label ? '12 hours' : '1 hour' ) . ', no second call',
		function () use ( $fake, $label ) {
			queue( $fake, tool_answer( fixture() ) );
			$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
			same( '<!-- obo-travel: no weekend data -->', $html );
			$t = only_transient();
			same( 'tool error' === $label ? 12 * 3600 : 3600, $t['ttl'] );
			same( false, $t['value']['ok'] );
			OBO_Travel_Weekends::forget_request_cache();
			same( '<!-- obo-travel: no weekend data -->', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
			same( 1, count( calls() ) );
		}
	);
}

test(
	'weekends: people who can edit posts see a one line note on no data',
	function () {
		$GLOBALS['obo_test']['can_edit'] = true;
		queue( answer( 429, '' ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		contains( '<p class="obo-travel-note">', $html );
		contains( 'rate_limited', $html );
		same( 1, substr_count( $html, '<p' ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => '' ) );
		contains( 'set a destination', $html );
		same( 1, count( calls() ) );
	}
);

test(
	'weekends: a tool error code is shown to editors only when it looks like a code',
	function () {
		$GLOBALS['obo_test']['can_edit'] = true;
		queue( answer( 200, '{"jsonrpc":"2.0","id":1,"result":{"isError":true,"structuredContent":{"error":{"code":"<img src=x onerror=alert(1)>"}}}}' ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		lacks( '<img', $html );
		lacks( 'onerror', $html );
		contains( '(tool_error)', $html );
	}
);

test(
	'weekends: hostile server answers are escaped and bad links dropped',
	function () {
		$data                = fixture();
		$data['destination'] = '<script>alert(1)</script>';
		$base                = $data['weekends'][0];
		$bad_urls            = array(
			'javascript:alert(1)',
			'JAVASCRIPT:alert(1)',
			'http://onebookingonline.com/search?destination=Lisbon',
			'https://evil.example/search',
			'https://onebookingonline.com.evil.example/search',
			'https://user' . '@' . 'onebookingonline.com/search', // user info before the host
			'https://onebookingonline.com:8443/search',
			'//onebookingonline.com/search',
			'data:text/html,hi',
			' https://onebookingonline.com/search',
			"https://onebookingonline.com/search\n",
			'https://onebookingonline.com\\@evil.example/',
			array( 'https://onebookingonline.com/search' ),
		);
		$data['weekends'] = array();
		foreach ( $bad_urls as $i => $url ) {
			$row               = $base;
			$row['search_url'] = $url;
			$row['label']      = '"><script>x(' . $i . ')</script>';
			$row['price']      = array( 'total' => array( 'amount' => '1<b>', 'currency' => 'US"D' ) );
			$data['weekends'][] = $row;
		}
		$evil_dates              = $base;
		$evil_dates['check_in']  = '<script>';
		$data['weekends'][]      = $evil_dates;
		queue( tool_answer( $data ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		lacks( '<script', $html );
		lacks( '<b>', $html );
		lacks( 'href=', $html );
		lacks( 'javascript', strtolower( $html ) );
		lacks( 'evil.example', $html );
		lacks( 'US"D', $html );
		contains( 'Weekend prices in &lt;script&gt;', $html );
		same( count( $bad_urls ), substr_count( $html, '<li>' ) );
		foreach ( $bad_urls as $url ) {
			same( '', OBO_Travel_Weekends::safe_url( $url ), is_string( $url ) ? $url : 'array' );
		}
		same( 'https://onebookingonline.com/search?a=1&b=2', OBO_Travel_Weekends::safe_url( 'https://onebookingonline.com/search?a=1&b=2' ) );
	}
);

test(
	'weekends: price falls back to amount plus currency, formatted text wins',
	function () {
		$data                                        = fixture();
		$data['weekends'][0]['price']['total']['formatted'] = 'EUR 180';
		$data['weekends'][1]['price']                = null;
		$data['weekends'][1]['total_price']          = 200.5;
		queue( tool_answer( $data ) );
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		contains( '<span class="obo-travel__price">EUR 180</span>', $html );
		contains( '<span class="obo-travel__price">200.50 USD</span>', $html );
	}
);

test(
	'weekends: unknown and missing fields do not fail',
	function () {
		queue(
			tool_answer(
				array(
					'destination' => 'Lisbon',
					'weekends'    => array(
						array(
							'check_in'  => '2027-05-14',
							'check_out' => '2027-05-16',
							'new_field' => array( 'x' => 1 ),
						),
						'not a row',
					),
					'extra'       => true,
				)
			)
		);
		$html = shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		same( 1, substr_count( $html, '<li>' ) );
		contains( '<span>2027-05-14 to 2027-05-16</span>', $html );
	}
);

test(
	'weekends: nothing at all in a feed, and no call',
	function () {
		$GLOBALS['obo_test']['is_feed']  = true;
		$GLOBALS['obo_test']['can_edit'] = true;
		queue( tool_answer( fixture() ) );
		same( '', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( 0, count( calls() ) );
	}
);

test(
	'weekends: no call during an admin request, cached data still shown',
	function () {
		$GLOBALS['obo_test']['is_admin'] = true;
		queue( tool_answer( fixture() ) );
		same( '<!-- obo-travel: no weekend data -->', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( 0, count( calls() ) );
		same( array(), $GLOBALS['obo_test']['transients'] );

		$GLOBALS['obo_test']['is_admin'] = false;
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		OBO_Travel_Weekends::forget_request_cache();
		$GLOBALS['obo_test']['is_admin'] = true;
		contains( 'Weekend prices in Lisbon', shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) ) );
		same( 1, count( calls() ) );
	}
);

test(
	'weekends: an invalid destination makes no call',
	function () {
		foreach ( array( '', 'L', str_repeat( 'a', 81 ) ) as $bad ) {
			same( '<!-- obo-travel: no weekend data -->', shortcode( 'obo_cheapest_weekends', array( 'destination' => $bad ) ) );
		}
		same( 0, count( calls() ) );
	}
);

test(
	'blocks: render through the same code with a wrapper, nothing visible wraps nothing',
	function () {
		$args = array_values( $GLOBALS['obo_test']['blocks'] );
		$html = call_user_func( $args[0]['render_callback'], array( 'destination' => 'Rome' ), '', null );
		check( str_starts_with( $html, '<div class="wp-block-test"><div class="obo-travel obo-travel--search">' ) );
		$html = call_user_func( $args[2]['render_callback'], array( 'destination' => '' ), '', null );
		same( '<!-- obo-travel: no weekend data -->', $html );
		queue( tool_answer( fixture() ) );
		$html = call_user_func( $args[2]['render_callback'], array( 'destination' => 'Lisbon', 'weeks' => '8', 'currency' => '' ), '', null );
		contains( 'Weekend prices in Lisbon', $html );
	}
);

/* Uninstall */

test(
	'uninstall removes the plugin transients and nothing else',
	function () {
		queue( tool_answer( fixture() ), answer( 503, '' ) );
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Lisbon' ) );
		shortcode( 'obo_cheapest_weekends', array( 'destination' => 'Porto' ) );
		set_transient( 'someone_else', 'keep', 60 );
		same( 3, count( $GLOBALS['obo_test']['transients'] ) );
		define( 'WP_UNINSTALL_PLUGIN', 'obo-travel/obo-travel.php' );
		require dirname( __DIR__ ) . '/uninstall.php';
		same( array( 'someone_else' ), array_keys( $GLOBALS['obo_test']['transients'] ) );
		contains( "LIKE '\\\\_transient\\\\_obo\\\\_travel\\\\_%'", $GLOBALS['obo_test']['queries'][0] );
	}
);

/* Hygiene */

function repo_files(): array {
	$root  = dirname( __DIR__ );
	$files = array();
	$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = substr( $file->getPathname(), strlen( $root ) + 1 );
		if ( str_starts_with( $path, '.git' . DIRECTORY_SEPARATOR ) || '.git' === $path ) {
			continue;
		}
		$files[ $path ] = file_get_contents( $file->getPathname() );
	}
	return $files;
}

test(
	'hygiene: no long dashes and no emoji in any file',
	function () {
		$files = repo_files();
		check( count( $files ) > 10, 'files found' );
		foreach ( $files as $path => $text ) {
			lacks( "\u{2013}", $text, $path );
			lacks( "\u{2014}", $text, $path );
			same( 0, preg_match( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', $text ), 'emoji in ' . $path );
		}
	}
);

test(
	'hygiene: the plugin code has no waits, schedules or raw curl',
	function () {
		foreach ( repo_files() as $path => $text ) {
			if ( str_starts_with( $path, 'tests' ) || ! preg_match( '/\.(php|js)$/', $path ) ) {
				continue;
			}
			foreach ( array( '/\bu?sleep\s*\(/', '/wp_schedule_event/', '/\bcurl_/' ) as $pattern ) {
				same( 0, preg_match( $pattern, $text ), $pattern . ' in ' . $path );
			}
		}
	}
);

test(
	'hygiene: at most three links to the site in README.md',
	function () {
		$readme = file_get_contents( dirname( __DIR__ ) . '/README.md' );
		check( substr_count( $readme, 'https://onebookingonline.com' ) <= 3, 'too many links' );
	}
);

test(
	'every PHP file starts with an open tag and stops outside WordPress',
	function () {
		foreach ( repo_files() as $path => $text ) {
			if ( ! str_ends_with( $path, '.php' ) || str_starts_with( $path, 'tests' ) ) {
				continue;
			}
			check( str_starts_with( $text, "<?php\n" ), $path );
			check( str_contains( $text, "defined( 'ABSPATH' ) || exit;" ) || str_contains( $text, "defined( 'WP_UNINSTALL_PLUGIN' ) || exit;" ), $path );
		}
	}
);

/* Run */

$passed = 0;
$failed = 0;
foreach ( $GLOBALS['obo_tests'] as $name => $body ) {
	obo_test_reset();
	OBO_Travel_Weekends::forget_request_cache();
	try {
		$body();
		++$passed;
		echo 'ok   ', $name, "\n";
	} catch ( Throwable $e ) {
		++$failed;
		echo 'FAIL ', $name, "\n     ", $e->getMessage(), "\n";
	}
}
echo "\n", $passed, ' passed, ', $failed, ' failed (PHP ', PHP_VERSION, ")\n";
exit( $failed ? 1 : 0 );
