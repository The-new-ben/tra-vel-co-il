<?php
/**
 * Demo price guard, rendered (theme 1.44.1).
 *
 * Renders the real front-page.php and page-map.php with a stub WordPress, the
 * real inc/prices.php, the real assets/data/discovery-demo.json and two cached
 * Aviasales fares, then reads the markup a visitor would receive. Fails when a
 * price from the demo discovery source reaches a pin, the result card or the
 * dive store, when the dive store still renders the illustration footnote, or
 * when a priced pin does not carry its provider and found-on line.
 *
 * Covered surfaces: every destination pin, the homepage and map result card,
 * and the dive store on both pages. Not covered yet (known remaining demo
 * amounts, tracked separately): the homepage route board and deal cards and the
 * map route sheet.
 *
 * Run with: php scripts/ci/validate-demo-price-runtime.php
 */

define( 'ABSPATH', __DIR__ );
define( 'TRA_VEL_V2_PATH', dirname( __DIR__, 2 ) . '/theme/tra-vel-v2' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'YEAR_IN_SECONDS', 31536000 );

$test_transients     = array();
$test_failures       = array();
$test_checks         = 0;
$test_home_default   = 'bangkok';

function add_action() {}
function add_filter() {}
function apply_filters( $tag, $value ) { return $value; }
function get_option( $name, $default = '' ) { return $default; }
function wp_doing_cron() { return false; }
function wp_next_scheduled() { return time() + 3600; }
function wp_schedule_event() { return true; }
function wp_unschedule_event() { return true; }
function wp_remote_get() { return new WP_Error_Stub(); }
function is_wp_error( $thing ) { return $thing instanceof WP_Error_Stub; }
function wp_remote_retrieve_response_code() { return 0; }
function wp_remote_retrieve_body() { return ''; }
function get_transient( $key ) {
	global $test_transients;
	return array_key_exists( $key, $test_transients ) ? $test_transients[ $key ] : false;
}
function set_transient( $key, $value ) {
	global $test_transients;
	$test_transients[ $key ] = $value;
	return true;
}
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $value ); }
function wp_unslash( $value ) { return $value; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_parse_str( $string, &$array ) { parse_str( (string) $string, $array ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( (array) $defaults, (array) $args ); }
function esc_url_raw( $url ) { return (string) $url; }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_html_e( $text ) { echo esc_html( $text ); }
function esc_attr_e( $text ) { echo esc_attr( $text ); }
function __( $text ) { return $text; }
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, (int) $decimals ); }
function wp_date( $format, $timestamp = null ) { return gmdate( (string) $format, null === $timestamp ? time() : (int) $timestamp ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags | JSON_UNESCAPED_UNICODE ); }
function home_url( $path = '/' ) { return 'https://tra-vel.test' . ( '/' === $path ? '/' : '/' . ltrim( (string) $path, '/' ) ); }
function add_query_arg( $key, $value = null, $url = null ) {
	if ( is_array( $key ) ) {
		$query  = $key;
		$target = (string) $value;
	} else {
		$query  = array( $key => $value );
		$target = (string) $url;
	}
	return $target . ( false === strpos( $target, '?' ) ? '?' : '&' ) . http_build_query( $query );
}
function current_time( $format ) { return gmdate( (string) $format ); }
function current_datetime() { return new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ); }
function get_header() {}
function get_footer() {}
function tra_vel_v2_asset_uri( $path ) { return 'https://tra-vel.test/wp-content/themes/tra-vel-v2/assets/' . ltrim( (string) $path, '/' ); }
function tra_vel_v2_get_home_hero_campaign() { return array(); }
function tra_vel_v2_select_home_discovery_destination( $ids ) {
	return in_array( $GLOBALS['test_home_default'], (array) $ids, true ) ? $GLOBALS['test_home_default'] : '';
}
function tra_vel_v2_premium_planet_control() {}
function tra_vel_v2_voice_dock() {}
function tra_vel_v2_demo_disclosure() {}
function tra_vel_v2_seo_opportunity_destinations() {
	// The two priced destinations of this test plus one without an airport.
	return array(
		'bangkok'  => array( 'name' => 'בנגקוק', 'airport' => 'BKK' ),
		'budapest' => array( 'name' => 'בודפשט', 'airport' => 'BUD' ),
		'tokyo'    => array( 'name' => 'טוקיו', 'airport' => '' ),
	);
}

class WP_Error_Stub {}

require_once TRA_VEL_V2_PATH . '/inc/prices.php';

/**
 * Report one assertion.
 */
function check( $condition, $message ) {
	global $test_failures, $test_checks;
	$test_checks++;
	if ( ! $condition ) {
		$test_failures[] = $message;
	}
}

/**
 * Cache one real-shaped Aviasales fare through the production normalizer.
 */
function seed_found_fare( $map_state, $airport, $price, $transfers, $fetched_at ) {
	$raw = array(
		'origin'       => 'TLV',
		'destination'  => $airport,
		'price'        => $price,
		'airline'      => 'LY',
		'transfers'    => $transfers,
		'duration'     => 700,
		'departure_at' => '2027-01-12T06:10:00+02:00',
		'return_at'    => '2027-01-19T21:35:00+02:00',
		'gate'         => 'Aviasales',
		'link'         => '/search/TLV1201' . $airport . '1901?t=seed&expected_price_currency=ils&expected_price=' . $price . '&expected_price_source=share',
	);
	$record = tra_vel_v2_price_normalize_record( $raw, $airport, $fetched_at, 'ils' );
	check( is_array( $record ), 'The seeded ' . $map_state . ' fare must pass the production normalizer.' );
	tra_vel_v2_price_store_records( $map_state, 'ils', array( $record ) );
	return $record;
}

/**
 * Render one template file and return its markup.
 */
function render_template( $file, $query = array() ) {
	$previous = $_GET;
	$_GET     = $query;
	ob_start();
	include TRA_VEL_V2_PATH . '/' . $file;
	$html = (string) ob_get_clean();
	$_GET = $previous;
	return $html;
}

/**
 * The first element that starts with $opening, up to its closing tag.
 */
function slice_element( $html, $opening, $closing ) {
	$start = strpos( $html, $opening );
	if ( false === $start ) {
		return '';
	}
	$end = strpos( $html, $closing, $start );
	return false === $end ? '' : substr( $html, $start, $end + strlen( $closing ) - $start );
}

/**
 * Text content of the first element carrying $attribute inside $html.
 */
function attribute_text( $html, $attribute ) {
	if ( ! preg_match( '/<[a-z0-9]+[^>]*\s' . preg_quote( $attribute, '/' ) . '(?=[\s>])[^>]*>([^<]*)</u', $html, $match ) ) {
		return null;
	}
	return html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
}

// ---------------------------------------------------------------------------
// The demo source: every amount, rating and sample lodging it could leak.
// ---------------------------------------------------------------------------
$demo       = json_decode( (string) file_get_contents( TRA_VEL_V2_PATH . '/assets/data/discovery-demo.json' ), true );
$demo_marks = array();
foreach ( (array) $demo['destinations'] as $destination ) {
	foreach ( array( $destination['deal']['headline_price'], $destination['deal']['total_per_person'], $destination['hotel']['nightly'] ) as $amount ) {
		$demo_marks[] = '$' . number_format( (float) $amount );
	}
	$demo_marks[] = $destination['hotel']['rating'] . '★';
	$demo_marks[] = (string) $destination['hotel']['name'];
}
$demo_marks = array_values( array_unique( $demo_marks ) );
check( count( $demo_marks ) > 20, 'The demo source must yield its amounts, ratings and sample lodging names for this guard.' );

/**
 * Assert that one rendered surface carries nothing from the demo source.
 */
function assert_no_demo_price( $surface, $html ) {
	global $demo_marks;
	check( '' !== $html, $surface . ' must render.' );
	foreach ( $demo_marks as $mark ) {
		check( false === strpos( $html, $mark ), $surface . ' renders "' . $mark . '" from the demo discovery source.' );
	}
	check( 0 === preg_match( '/[$€£]\s?\d|החל מ-/u', $html ), $surface . ' renders a planning amount; only the real found fare may appear.' );
	check( false === strpos( $html, 'להמחשה' ), $surface . ' renders the illustration footnote.' );
}

// ---------------------------------------------------------------------------
// Two real cached fares; every other destination has none.
// ---------------------------------------------------------------------------
$fetched_at = gmdate( 'c', time() - HOUR_IN_SECONDS );
$found_on   = 'נמצא לאחרונה ב-' . gmdate( 'j.n.Y', time() - HOUR_IN_SECONDS );
$bangkok    = seed_found_fare( 'bangkok', 'BKK', 2345, 1, $fetched_at );
$budapest   = seed_found_fare( 'budapest', 'BUD', 359, 0, $fetched_at );

// ---------------------------------------------------------------------------
// a. Homepage with a priced default destination.
// ---------------------------------------------------------------------------
$test_home_default = 'bangkok';
$home              = render_template( 'front-page.php' );
$home_card         = slice_element( $home, '<article class="map-result"', '</article>' );
$home_dive         = slice_element( $home, '<section class="globe-dive-store"', '</section>' );
assert_no_demo_price( 'The homepage result card', $home_card );
assert_no_demo_price( 'The homepage dive store', $home_dive );
check( 'מ-₪2,345 הלוך ושוב, עם עצירה אחת' === attribute_text( $home_card, 'data-result-price' ), 'The homepage result card must show the default pin\'s real fare line, got "' . attribute_text( $home_card, 'data-result-price' ) . '".' );
check( tra_vel_v2_found_price_scope_note() === attribute_text( $home_card, 'data-result-note' ), 'A real fare in the result card must carry the found-price scope note.' );
check( false === strpos( $home, 'data-dive-footnote' ), 'The homepage must not render the dive-store footnote.' );

// ---------------------------------------------------------------------------
// b. Homepage with a default destination that has no real fare.
// ---------------------------------------------------------------------------
$test_home_default = 'dubai';
$home_unpriced     = render_template( 'front-page.php' );
$unpriced_card     = slice_element( $home_unpriced, '<article class="map-result"', '</article>' );
assert_no_demo_price( 'The unpriced homepage result card', $unpriced_card );
check( 'בחרו תאריכים' === attribute_text( $unpriced_card, 'data-result-price' ), 'Without a real fare the result card must ask for dates, got "' . attribute_text( $unpriced_card, 'data-result-price' ) . '".' );

// ---------------------------------------------------------------------------
// c. Map page.
// ---------------------------------------------------------------------------
$map      = render_template( 'page-map.php', array( 'destination' => 'budapest' ) );
$map_card = slice_element( $map, '<article class="map-destination-panel" data-map-result>', '</article>' );
$map_dive = slice_element( $map, '<section class="globe-dive-store"', '</section>' );
assert_no_demo_price( 'The map result card', $map_card );
assert_no_demo_price( 'The map dive store', $map_dive );
check( false === strpos( $map, 'data-dive-footnote' ), 'The map page must not render the dive-store footnote.' );

// ---------------------------------------------------------------------------
// d. Pins on both pages: the real fare, its provider and its found-on line.
// ---------------------------------------------------------------------------
$expected_pins = array(
	'bangkok'  => array( 'price' => '₪2,345', 'headline' => tra_vel_v2_found_price_headline( $bangkok ) ),
	'budapest' => array( 'price' => '₪359', 'headline' => tra_vel_v2_found_price_headline( $budapest ) ),
);
foreach ( array( 'homepage' => $home, 'map page' => $map ) as $page => $html ) {
	preg_match_all( '/<button class="price-pin[^>]*>/u', $html, $pins );
	check( count( $pins[0] ) >= 10, 'The ' . $page . ' must render every destination pin, got ' . count( $pins[0] ) . '.' );
	foreach ( $pins[0] as $pin ) {
		preg_match( '/data-destination="([a-z0-9-]+)"/', $pin, $id );
		$id = isset( $id[1] ) ? $id[1] : '';
		assert_no_demo_price( 'The ' . $page . ' pin ' . $id, $pin );
		if ( isset( $expected_pins[ $id ] ) ) {
			$expected = $expected_pins[ $id ];
			check( false !== strpos( $pin, 'data-found-price="' . $expected['price'] . '"' ), 'The ' . $page . ' pin ' . $id . ' must keep its real found fare.' );
			check( false !== strpos( $pin, 'data-found-headline="' . esc_attr( $expected['headline'] ) . '"' ), 'The ' . $page . ' pin ' . $id . ' must carry the fare headline for the result card.' );
			check( false !== strpos( $pin, 'data-found-provider="Aviasales"' ), 'The ' . $page . ' pin ' . $id . ' must name its provider.' );
			check( false !== strpos( $pin, 'data-found-freshness="' . $found_on . '"' ), 'The ' . $page . ' pin ' . $id . ' must carry the real found-on date.' );
			check( false !== strpos( $pin, 'data-book-link="https://www.aviasales.com/search/' ), 'The ' . $page . ' pin ' . $id . ' must keep its supplier link.' );
		} else {
			check( false === strpos( $pin, 'data-found-' ), 'The ' . $page . ' pin ' . $id . ' has no real fare, so it must carry no found-price attribute.' );
		}
	}
}

// ---------------------------------------------------------------------------
// e. A record without a retrieval time names its provider and invents no date.
// ---------------------------------------------------------------------------
$helpers_present = function_exists( 'tra_vel_v2_found_price_pin_attributes' ) && function_exists( 'tra_vel_v2_found_price_provider' );
check( $helpers_present, 'inc/prices.php must provide the provider and found-on pin attributes.' );
if ( $helpers_present ) {
	$timeless = $budapest;
	unset( $timeless['fetched_at'] );
	$timeless_attributes = tra_vel_v2_found_price_pin_attributes( $timeless );
	check( false !== strpos( $timeless_attributes, 'data-found-provider="Aviasales"' ), 'A fare without a retrieval time must still name its provider.' );
	check( 0 === preg_match( '/\d{1,2}\.\d{1,2}\.\d{4}/', $timeless_attributes ), 'A fare without a retrieval time must not show any date.' );
	$foreign              = $budapest;
	$foreign['deep_link'] = 'https://example.com/search/TLV1201BUD1901';
	check( '' === tra_vel_v2_found_price_provider( $foreign ), 'A record whose link is not on the Aviasales origin must name no provider.' );
	check( '' === tra_vel_v2_found_price_pin_attributes( null ), 'No fare means no pin attributes.' );
}

if ( $test_failures ) {
	echo "Tra-Vel demo price runtime validation failed:\n";
	foreach ( array_unique( $test_failures ) as $failure ) {
		echo '- ' . $failure . "\n";
	}
	exit( 1 );
}

echo 'Tra-Vel demo price runtime validation passed (' . $test_checks . ' checks: real pin fares with provider and found-on date, result card fare or ask for dates, no demo amount, rating, sample lodging or illustration footnote on pins, result cards and dive stores).' . "\n";
