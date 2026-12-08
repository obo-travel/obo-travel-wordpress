<?php
/**
 * Hooks, assets, shortcodes, blocks and attribute validation.
 *
 * @package obo-travel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress. Holds no state and stores nothing.
 */
final class OBO_Travel_Plugin {

	/** The only host the plugin links to or calls. */
	public const SITE = 'https://onebookingonline.com';

	/** Sent with both forms so the site can count visits from this plugin. Nothing else is added. */
	public const UTM = array(
		'utm_source'   => 'github',
		'utm_medium'   => 'wordpress',
		'utm_campaign' => 'obo-travel-wordpress',
	);

	public const STYLE         = 'obo-travel';
	public const PLANNER_SCRIPT = 'obo-travel-budget-planner';
	public const EDITOR_SCRIPT = 'obo-travel-blocks-editor';

	/**
	 * Registers the init hook. Called once from the main plugin file.
	 */
	public static function add_hooks(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	/**
	 * Registers (does not enqueue) the assets, the shortcodes and the blocks.
	 */
	public static function init(): void {
		load_plugin_textdomain( 'obo-travel', false, dirname( plugin_basename( OBO_TRAVEL_FILE ) ) . '/languages' );

		wp_register_style( self::STYLE, plugins_url( 'assets/obo-travel.css', OBO_TRAVEL_FILE ), array(), OBO_TRAVEL_VERSION );
		wp_register_script(
			self::PLANNER_SCRIPT,
			plugins_url( 'assets/budget-planner.js', OBO_TRAVEL_FILE ),
			array(),
			OBO_TRAVEL_VERSION,
			array( 'in_footer' => true )
		);
		wp_register_script(
			self::EDITOR_SCRIPT,
			plugins_url( 'assets/blocks-editor.js', OBO_TRAVEL_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			OBO_TRAVEL_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::EDITOR_SCRIPT, 'obo-travel', OBO_TRAVEL_DIR . '/languages' );

		add_shortcode( 'obo_hotel_search', array( self::class, 'shortcode_hotel_search' ) );
		add_shortcode( 'obo_budget_planner', array( self::class, 'shortcode_budget_planner' ) );
		add_shortcode( 'obo_cheapest_weekends', array( self::class, 'shortcode_cheapest_weekends' ) );

		register_block_type( OBO_TRAVEL_DIR . '/blocks/hotel-search', array( 'render_callback' => array( self::class, 'block_hotel_search' ) ) );
		register_block_type( OBO_TRAVEL_DIR . '/blocks/budget-planner', array( 'render_callback' => array( self::class, 'block_budget_planner' ) ) );
		register_block_type( OBO_TRAVEL_DIR . '/blocks/cheapest-weekends', array( 'render_callback' => array( self::class, 'block_cheapest_weekends' ) ) );
	}

	/** Default attributes, shared by the shortcodes and the blocks. */
	public const SEARCH_DEFAULTS   = array(
		'destination' => '',
		'currency'    => '',
	);
	public const PLANNER_DEFAULTS  = array(
		'budget' => '',
		'nights' => '3',
		'stars'  => '0',
	);
	public const WEEKENDS_DEFAULTS = array(
		'destination' => '',
		'weeks'       => '8',
		'currency'    => '',
	);

	/**
	 * [obo_hotel_search destination="" currency=""]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode_hotel_search( $atts ): string {
		return OBO_Travel_Forms::hotel_search( shortcode_atts( self::SEARCH_DEFAULTS, (array) $atts, 'obo_hotel_search' ) );
	}

	/**
	 * [obo_budget_planner budget="" nights="" stars=""]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode_budget_planner( $atts ): string {
		return OBO_Travel_Forms::budget_planner( shortcode_atts( self::PLANNER_DEFAULTS, (array) $atts, 'obo_budget_planner' ) );
	}

	/**
	 * [obo_cheapest_weekends destination="Lisbon" weeks="8" currency="EUR"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode_cheapest_weekends( $atts ): string {
		return OBO_Travel_Weekends::render( shortcode_atts( self::WEEKENDS_DEFAULTS, (array) $atts, 'obo_cheapest_weekends' ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function block_hotel_search( $attributes ): string {
		return self::wrap( self::shortcode_hotel_search( is_array( $attributes ) ? $attributes : array() ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function block_budget_planner( $attributes ): string {
		return self::wrap( self::shortcode_budget_planner( is_array( $attributes ) ? $attributes : array() ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function block_cheapest_weekends( $attributes ): string {
		return self::wrap( self::shortcode_cheapest_weekends( is_array( $attributes ) ? $attributes : array() ) );
	}

	/**
	 * Adds the block wrapper (alignment, class names) around visible output only.
	 *
	 * @param string $html Rendered box.
	 */
	private static function wrap( string $html ): string {
		if ( '' === $html || str_starts_with( $html, '<!--' ) ) {
			return $html;
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/* Attribute validation. Every invalid value falls back to the default. */

	/**
	 * A scalar as a trimmed string with single spaces, or '' for anything else.
	 *
	 * @param mixed $value Raw attribute.
	 */
	public static function text( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$clean = preg_replace( '/\s+/u', ' ', trim( (string) $value ) );
		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * A destination of 2 to 80 characters, or ''.
	 *
	 * @param mixed $value Raw attribute.
	 */
	public static function destination( $value ): string {
		$text = self::text( $value );
		return 1 === preg_match( '/^.{2,80}$/su', $text ) ? $text : '';
	}

	/**
	 * A three letter currency code in capitals, or ''.
	 *
	 * @param mixed $value Raw attribute.
	 */
	public static function currency( $value ): string {
		$text = self::text( $value );
		return 1 === preg_match( '/^[A-Za-z]{3}$/', $text ) ? strtoupper( $text ) : '';
	}

	/**
	 * A whole number in a range, or the default.
	 *
	 * @param mixed $value   Raw attribute.
	 * @param int   $min     Lowest allowed.
	 * @param int   $max     Highest allowed.
	 * @param int   $default Fallback.
	 */
	public static function int_in( $value, int $min, int $max, int $default ): int {
		$text = self::text( $value );
		if ( 1 !== preg_match( '/^\d{1,6}$/', $text ) ) {
			return $default;
		}
		$number = (int) $text;
		return ( $number >= $min && $number <= $max ) ? $number : $default;
	}

	/**
	 * A whole number from a fixed list, or the default.
	 *
	 * @param mixed $value   Raw attribute.
	 * @param int[] $allowed Allowed values.
	 * @param int   $default Fallback.
	 */
	public static function one_of( $value, array $allowed, int $default ): int {
		$number = self::int_in( $value, 0, 999999, $default );
		return in_array( $number, $allowed, true ) ? $number : $default;
	}

	/**
	 * Hidden inputs for the utm fields.
	 */
	public static function utm_fields(): string {
		$html = '';
		foreach ( self::UTM as $name => $value ) {
			$html .= self::hidden( $name, $value );
		}
		return $html;
	}

	/**
	 * One hidden input.
	 *
	 * @param string $name  Field name.
	 * @param string $value Field value.
	 */
	public static function hidden( string $name, string $value ): string {
		return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
}
