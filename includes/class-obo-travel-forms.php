<?php
/**
 * The two plain GET forms. They send nothing until the visitor presses the button.
 *
 * @package obo-travel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the hotel search box and the trip budget box.
 */
final class OBO_Travel_Forms {

	public const NIGHTS = array( 2, 3, 4, 5, 7 );
	public const STARS  = array( 0, 3, 4, 5 );
	public const VIBES  = array( 'beach', 'ski', 'party', 'spa', 'adults_only' );

	/**
	 * Counts budget boxes on the page, for a unique hint id.
	 *
	 * @var int
	 */
	private static int $planner_count = 0;

	/**
	 * The hotel search box: a GET form to /search that opens in a new tab.
	 *
	 * @param array $atts Attributes (destination, currency).
	 */
	public static function hotel_search( array $atts ): string {
		$destination = OBO_Travel_Plugin::destination( $atts['destination'] ?? '' );
		$currency    = OBO_Travel_Plugin::currency( $atts['currency'] ?? '' );

		wp_enqueue_style( OBO_Travel_Plugin::STYLE );

		$html  = '<div class="obo-travel obo-travel--search">';
		$html .= self::form_open( OBO_Travel_Plugin::SITE . '/search', esc_attr__( 'Hotel search', 'obo-travel' ) );
		$html .= '<label class="obo-travel__wide"><span>' . esc_html__( 'Destination', 'obo-travel' ) . '</span>'
			. '<input type="text" name="destination" value="' . esc_attr( $destination ) . '" required minlength="2" maxlength="80" autocomplete="off"></label>';
		$html .= '<label><span>' . esc_html__( 'Check-in', 'obo-travel' ) . '</span><input type="date" name="check_in" required></label>';
		$html .= '<label><span>' . esc_html__( 'Check-out', 'obo-travel' ) . '</span><input type="date" name="check_out" required></label>';
		$html .= '<label><span>' . esc_html__( 'Adults per room', 'obo-travel' ) . '</span>' . self::select( 'adults', range( 1, 8 ), 2 ) . '</label>';
		$html .= '<label><span>' . esc_html__( 'Rooms', 'obo-travel' ) . '</span>' . self::select( 'rooms', range( 1, 4 ), 1 ) . '</label>';
		if ( '' !== $currency ) {
			$html .= OBO_Travel_Plugin::hidden( 'cur', $currency );
		}
		$html .= OBO_Travel_Plugin::utm_fields();
		$html .= '<button type="submit" class="obo-travel__button">' . esc_html__( 'Search hotels', 'obo-travel' ) . '</button>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * The trip budget box: a GET form to /travel-budget-planner that opens in a new tab.
	 * The vibe checkboxes carry no name; assets/budget-planner.js joins them into one
	 * hidden "vibes" field on submit. Without JavaScript the form works without vibes.
	 *
	 * @param array $atts Attributes (budget, nights, stars).
	 */
	public static function budget_planner( array $atts ): string {
		$budget = OBO_Travel_Plugin::int_in( $atts['budget'] ?? '', 100, 100000, 0 );
		$nights = OBO_Travel_Plugin::one_of( $atts['nights'] ?? '', self::NIGHTS, 3 );
		$stars  = OBO_Travel_Plugin::one_of( $atts['stars'] ?? '', self::STARS, 0 );

		wp_enqueue_style( OBO_Travel_Plugin::STYLE );
		wp_enqueue_script( OBO_Travel_Plugin::PLANNER_SCRIPT );

		$star_labels = array(
			0 => __( 'Any', 'obo-travel' ),
			3 => __( '3 and up', 'obo-travel' ),
			4 => __( '4 and up', 'obo-travel' ),
			5 => '5',
		);
		$vibe_labels = array(
			'beach'       => __( 'Beach', 'obo-travel' ),
			'ski'         => __( 'Ski', 'obo-travel' ),
			'party'       => __( 'Party', 'obo-travel' ),
			'spa'         => __( 'Spa', 'obo-travel' ),
			'adults_only' => __( 'Adults only', 'obo-travel' ),
		);

		$hint_id = 'obo-travel-budget-hint-' . ( ++self::$planner_count );

		$html  = '<div class="obo-travel obo-travel--planner">';
		$html .= self::form_open( OBO_Travel_Plugin::SITE . '/travel-budget-planner', esc_attr__( 'Trip budget planner', 'obo-travel' ), ' data-obo-travel-planner' );
		$html .= '<label class="obo-travel__wide"><span>' . esc_html__( 'Total budget', 'obo-travel' ) . '</span>'
			. '<input type="number" name="budget" value="' . esc_attr( $budget > 0 ? (string) $budget : '' ) . '" min="100" max="100000" step="1" inputmode="numeric" required aria-describedby="' . esc_attr( $hint_id ) . '">'
			. '<span class="obo-travel__small" id="' . esc_attr( $hint_id ) . '">' . esc_html__( 'In your own currency on the planner page; the lowest is about 100 US dollars, converted.', 'obo-travel' ) . '</span></label>';
		$html .= '<label><span>' . esc_html__( 'Nights', 'obo-travel' ) . '</span>' . self::select( 'n', self::NIGHTS, $nights ) . '</label>';
		$html .= '<label><span>' . esc_html__( 'Stars', 'obo-travel' ) . '</span>' . self::select( 'stars', self::STARS, $stars, $star_labels ) . '</label>';
		$html .= '<fieldset class="obo-travel__wide obo-travel__vibes"><legend>' . esc_html__( 'Vibe', 'obo-travel' ) . '</legend>';
		foreach ( self::VIBES as $vibe ) {
			$html .= '<label><input type="checkbox" class="obo-travel__vibe" value="' . esc_attr( $vibe ) . '"> ' . esc_html( $vibe_labels[ $vibe ] ) . '</label>';
		}
		$html .= '</fieldset>';
		$html .= OBO_Travel_Plugin::utm_fields();
		$html .= '<button type="submit" class="obo-travel__button">' . esc_html__( 'Show trips', 'obo-travel' ) . '</button>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * Opening form tag: GET, new tab, no opener, no referrer.
	 *
	 * @param string $action     Absolute https address on the site.
	 * @param string $label      Escaped accessible name.
	 * @param string $extra_attr Extra attribute HTML (constant).
	 */
	private static function form_open( string $action, string $label, string $extra_attr = '' ): string {
		return '<form class="obo-travel__form" action="' . esc_url( $action, array( 'https' ) ) . '" method="get" target="_blank" rel="noopener noreferrer" aria-label="' . $label . '"' . $extra_attr . '>';
	}

	/**
	 * A select of whole numbers.
	 *
	 * @param string            $name     Field name.
	 * @param int[]             $values   Option values.
	 * @param int               $selected Selected value.
	 * @param array<int,string> $labels   Optional visible texts by value.
	 */
	private static function select( string $name, array $values, int $selected, array $labels = array() ): string {
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $values as $value ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . ( $value === $selected ? ' selected' : '' ) . '>'
				. esc_html( $labels[ $value ] ?? (string) $value ) . '</option>';
		}
		return $html . '</select>';
	}
}
