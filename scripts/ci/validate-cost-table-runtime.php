<?php
/**
 * Runtime contract tests for the sourced guide cost table (theme 1.44.0).
 *
 * Executed against the real theme/tra-vel-v2/inc/prices.php, the real
 * theme/tra-vel-v2/inc/cost-table.php, the real dated data file
 * theme/tra-vel-v2/assets/data/cost-observations.json and the real stored
 * Thailand guide content/guides/thailand-2026.he.html, with a stub WordPress
 * and a stub HTTP transport, so every assertion is a statement about shipped
 * code, shipped data and markup a visitor would actually receive.
 *
 * Proves, in order:
 *   a. every stored source is complete and carries a known licence; no row
 *      uses a source marked licence not-permitted; every fact row has a
 *      source, observation dates and a check date and never a typed price;
 *      every word row prints no digits; every link points at a page or anchor
 *      that exists; and the shared checkers really reject each broken case;
 *   b. the table is inserted right after the guide's cost heading and leaves
 *      every other byte of the guide untouched;
 *   c. every rendered row, the opening sentence and the footnote print digits
 *      only next to a visible source and a visible date;
 *   d. the flight row is the live price engine fare with its provider and found
 *      date, and becomes words with no digits when the engine holds no price;
 *   e. fact rows older than ninety days are not rendered, and a row from a not
 *      permitted source is dropped at runtime too;
 *   f. no Offer, Product, AggregateOffer or microdata vocabulary, no converted
 *      or crowd reported price, and no em or en dash, reaches the page;
 *   g. no other page, no excerpt pass and no render outside the main guide
 *      loop is touched.
 */

define( 'ABSPATH', __DIR__ );
define( 'TRA_VEL_V2_PATH', dirname( __DIR__, 2 ) . '/theme/tra-vel-v2' );
define( 'TRA_VEL_REPO_ROOT', dirname( __DIR__, 2 ) );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'YEAR_IN_SECONDS', 31536000 );

$test_transients = array();
$test_responses  = array();
$test_failures   = array();
$test_checks     = 0;
$test_permalink  = 'https://tra-vel.test/destinations/thailand/';
$test_post_id    = 72;
$test_queried_id = 72;
$test_in_loop    = true;
$test_is_guide   = true;
$test_is_admin   = false;
$test_doing      = array();
$test_data_path  = '';
$test_now        = 0;

class WP_Error_Stub {}

function add_action() {}
function add_filter() {}
function do_action() {}
function is_admin() { global $test_is_admin; return (bool) $test_is_admin; }
function is_feed() { return false; }
function is_singular( $post_type = '' ) { return true; }
function in_the_loop() { global $test_in_loop; return (bool) $test_in_loop; }
function is_main_query() { return true; }
function doing_filter( $hook_name = null ) { global $test_doing; return in_array( $hook_name, $test_doing, true ); }
function get_the_ID() { global $test_post_id; return (int) $test_post_id; }
function get_queried_object_id() { global $test_queried_id; return (int) $test_queried_id; }
function get_permalink( $post_id = 0 ) { global $test_permalink; return $test_permalink; }
function tra_vel_v2_is_destination_guide( $post_id = null ) { global $test_is_guide; return (bool) $test_is_guide; }
function wp_doing_cron() { return false; }
function get_option( $name, $default = '' ) { return 'tra_vel_v2_travelpayouts_api_token' === $name ? str_repeat( 'c3d4', 8 ) : $default; }
function apply_filters( $tag, $value ) {
	global $test_data_path, $test_now;
	if ( 'tra_vel_v2_price_request_fetch_budget' === $tag ) {
		return 500;
	}
	if ( 'tra_vel_v2_cost_observations_path' === $tag && '' !== $test_data_path ) {
		return $test_data_path;
	}
	if ( 'tra_vel_v2_cost_table_now' === $tag && $test_now ) {
		return $test_now;
	}
	return $value;
}
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_parse_str( $string, &$array ) { parse_str( (string) $string, $array ); }
function esc_url_raw( $url ) { return (string) $url; }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function __( $text ) { return $text; }
function esc_html__( $text ) { return esc_html( $text ); }
function esc_attr__( $text ) { return esc_attr( $text ); }
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, (int) $decimals ); }
function wp_date( $format, $timestamp = null ) { return gmdate( (string) $format, null === $timestamp ? time() : (int) $timestamp ); }
function home_url( $path = '/' ) { return 'https://tra-vel.test' . ( '/' === $path ? '/' : '/' . ltrim( (string) $path, '/' ) ); }
function is_wp_error( $thing ) { return $thing instanceof WP_Error_Stub; }
function wp_remote_retrieve_response_code( $response ) { return isset( $response['response']['code'] ) ? $response['response']['code'] : 0; }
function wp_remote_retrieve_body( $response ) { return isset( $response['body'] ) ? $response['body'] : ''; }
function add_query_arg( $key, $value = null, $url = null ) {
	$query  = is_array( $key ) ? $key : array( $key => $value );
	$target = is_array( $key ) ? (string) $value : (string) $url;
	return $target . ( false === strpos( $target, '?' ) ? '?' : '&' ) . http_build_query( $query );
}
function get_transient( $key ) { global $test_transients; return array_key_exists( $key, $test_transients ) ? $test_transients[ $key ] : false; }
function set_transient( $key, $value ) { global $test_transients; $test_transients[ $key ] = $value; return true; }
function wp_remote_get( $url ) {
	global $test_responses;
	return $test_responses ? array_shift( $test_responses ) : new WP_Error_Stub();
}
function tra_vel_v2_seo_opportunity_destinations() {
	// Mirrors the single source of truth in inc/seo-opportunities.php; the
	// mirror is proven against that file below rather than trusted.
	return array(
		'bangkok' => array( 'name' => 'בנגקוק', 'airport' => 'BKK', 'latitude' => '13.7563', 'longitude' => '100.5018' ),
	);
}

require_once TRA_VEL_V2_PATH . '/inc/prices.php';
require_once TRA_VEL_V2_PATH . '/inc/cost-table.php';

/** Report one assertion. */
function check( $condition, $message ) {
	global $test_failures, $test_checks;
	$test_checks++;
	if ( ! $condition ) {
		$test_failures[] = $message;
	}
}

/** Visible text of a markup fragment. */
function visible_text( $html ) {
	return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

/** One upstream response with one Bangkok fare whose own link proves shekels. */
function bangkok_response( $price, $transfers ) {
	$link = '/search/TLV0601BKK20011?t=bkk1&expected_price_currency=ils&expected_price=' . $price . '&expected_price_source=share';
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode(
			array(
				'success' => true,
				'data'    => array(
					array(
						'origin'       => 'TLV',
						'destination'  => 'BKK',
						'price'        => $price,
						'airline'      => 'ET',
						'transfers'    => $transfers,
						'duration'     => 1500,
						'departure_at' => '2027-01-06T01:20:00+02:00',
						'return_at'    => '2027-01-20T23:40:00+07:00',
						'gate'         => 'Aviasales',
						'link'         => $link,
					),
				),
			)
		),
	);
}

/** Forget every cached fare and queue the next upstream answer. */
function reset_prices( $responses = array() ) {
	global $test_transients, $test_responses;
	$test_transients = array();
	$test_responses  = $responses;
}

/**
 * Render one guide body through the shipped core the content filter calls.
 *
 * The filter itself keeps a once-per-request latch, which is correct inside
 * WordPress; every scenario below is a separate request, so scenarios render
 * through tra_vel_v2_cost_table_apply() and the filter's own guards and latch
 * are proven separately at the end.
 */
function render_guide( $content ) {
	return tra_vel_v2_cost_table_apply( $content, get_the_ID() );
}

/** The inserted cost table section, or an empty string. */
function cost_section( $html ) {
	return preg_match( '#<section class="cost-table"[^>]*>.*?</section>#s', $html, $match ) ? $match[0] : '';
}

/** Write a data fixture and point the loader at it. */
function use_fixture( $fixture ) {
	global $test_data_path;
	$path = sys_get_temp_dir() . '/tra-vel-cost-observations-' . getmypid() . '-' . md5( json_encode( $fixture ) ) . '.json';
	file_put_contents( $path, json_encode( $fixture, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	$test_data_path = $path;
	return $path;
}

/**
 * The single rule this table exists to keep: digits appear only beside a
 * visible source and a visible date.
 */
function assert_every_number_sourced( $section, $scenario ) {
	$date_pattern = '/\d{1,2}\.\d{1,2}\.\d{4}/';
	check( '' !== $section, "{$scenario}: the cost table must render." );

	preg_match( '#<h3[^>]*>(.*?)</h3>#s', $section, $title );
	check( isset( $title[1] ) && ! preg_match( '/\d/', visible_text( $title[1] ) ), "{$scenario}: the table title must print no digits." );
	preg_match( '#<thead>(.*?)</thead>#s', $section, $head );
	check( isset( $head[1] ) && ! preg_match( '/\d/', visible_text( $head[1] ) ), "{$scenario}: the table header must print no digits." );

	preg_match( '#<tbody>(.*?)</tbody>#s', $section, $body );
	preg_match_all( '#<tr\b[^>]*>.*?</tr>#s', isset( $body[1] ) ? $body[1] : '', $rows );
	check( ! empty( $rows[0] ), "{$scenario}: the table must render rows." );
	foreach ( $rows[0] as $row ) {
		$text = visible_text( $row );
		preg_match( '#data-cost-row="([^"]*)"#', $row, $row_id );
		$row_id = isset( $row_id[1] ) ? $row_id[1] : 'unknown';
		if ( false !== strpos( $row, 'data-cost-kind="words"' ) ) {
			check( ! preg_match( '/\d/', $text ), "{$scenario}: word row {$row_id} must print no digits, got: {$text}" );
			check( (bool) preg_match( '#<a href="[^"]+">[^<]+</a>#', $row ), "{$scenario}: word row {$row_id} must link to where the cost is checked." );
			continue;
		}
		if ( false !== strpos( $row, 'data-cost-kind="fact"' ) ) {
			check( (bool) preg_match( '#data-cost-licence="(open-data|permitted)"#', $row ), "{$scenario}: fact row {$row_id} must come from a source we may use." );
		}
		if ( ! preg_match( '/\d/', $text ) ) {
			continue;
		}
		$has_source = preg_match( '#<(?:a|span)\b[^>]*data-cost-source[^>]*>(.*?)</(?:a|span)>#s', $row, $source ) && '' !== visible_text( $source[1] );
		$has_date   = preg_match( '#<span\b[^>]*data-cost-date[^>]*>(.*?)</span>#s', $row, $date ) && preg_match( $date_pattern, visible_text( $date[1] ) );
		check( $has_source, "{$scenario}: row {$row_id} prints digits without a visible source: {$text}" );
		check( $has_date, "{$scenario}: row {$row_id} prints digits without a visible date: {$text}" );
	}

	foreach ( array( 'cost-table-lead', 'cost-table-note' ) as $paragraph_class ) {
		check( (bool) preg_match( '#<p class="' . $paragraph_class . '">(.*?)</p>#s', $section, $paragraph ), "{$scenario}: the {$paragraph_class} paragraph must render." );
		$paragraph = isset( $paragraph[1] ) ? $paragraph[1] : '';
		preg_match_all( '#<span class="cost-claim" data-cost-claim="([^"]+)">(.*?)</span>(?=\s|$)#s', $paragraph, $claims, PREG_SET_ORDER );
		$outside = $paragraph;
		foreach ( $claims as $claim ) {
			$outside = str_replace( $claim[0], '', $outside );
			$text    = visible_text( $claim[2] );
			if ( ! preg_match( '/\d/', $text ) ) {
				continue;
			}
			check( (bool) preg_match( $date_pattern, $text ), "{$scenario}: {$paragraph_class} claim {$claim[1]} prints digits without a date: {$text}" );
			check( (bool) preg_match( '/Travelpayouts|data-cost-source/', $claim[2] ), "{$scenario}: {$paragraph_class} claim {$claim[1]} prints digits without a source: {$text}" );
		}
		check( ! preg_match( '/\d/', visible_text( $outside ) ), "{$scenario}: {$paragraph_class} prints digits outside a sourced, dated claim: " . visible_text( $outside ) );
	}

	foreach ( array( 'Offer', 'Product', 'itemprop', 'itemscope', 'schema.org', 'application/ld+json' ) as $forbidden ) {
		check( false === strpos( $section, $forbidden ), "{$scenario}: the cost table must never carry {$forbidden}." );
	}
	foreach ( array( 'numbeo', '฿', '≈', 'באט', 'THB' ) as $forbidden ) {
		check( false === stripos( $section, $forbidden ), "{$scenario}: the cost table must carry no unlicensed or converted price ({$forbidden})." );
	}
	check( false === strpos( $section, '—' ) && false === strpos( $section, '–' ), "{$scenario}: the cost table must not use em dash or en dash punctuation." );
}

$data_path  = TRA_VEL_V2_PATH . '/assets/data/cost-observations.json';
$data_raw   = (string) file_get_contents( $data_path );
$data       = json_decode( $data_raw, true );
$guide_path = '/destinations/thailand/';

// The destination mirror above must never drift from the single source of truth.
$destinations_source = (string) file_get_contents( TRA_VEL_V2_PATH . '/inc/seo-opportunities.php' );
check( false !== strpos( $destinations_source, "'bangkok'  => array( 'name' => 'בנגקוק', 'airport' => 'BKK'" ), 'The Bangkok fixture no longer mirrors tra_vel_v2_seo_opportunity_destinations().' );

// ---------------------------------------------------------------------------
// a. The data file contract.
// ---------------------------------------------------------------------------
check( is_array( $data ), 'cost-observations.json must be valid JSON.' );
$data = is_array( $data ) ? $data : array();
check( is_array( tra_vel_v2_cost_table_load( $data_path ) ), 'cost-observations.json must declare schema tra-vel-cost-observations version 2.' );
check( 90 === ( $data['maxAgeDays'] ?? null ), 'Rows must expire after exactly ninety days.' );
check( false === strpos( $data_raw, '—' ) && false === strpos( $data_raw, '–' ), 'The cost data must not carry em dash or en dash punctuation.' );
check( false === strpos( $data_raw, '฿' ) && ! preg_match( '/"(amounts?|prices?|rangeLow|rangeHigh|perBase)"\s*:/', $data_raw ), 'The cost data must store no typed price, range or conversion rate.' );

$sources = isset( $data['sources'] ) && is_array( $data['sources'] ) ? $data['sources'] : array();
check( count( $sources ) >= 1, 'The cost data must declare its source registry.' );
$usable_sources = array();
foreach ( $sources as $source_key => $source ) {
	$problems = tra_vel_v2_cost_table_source_problems( $source );
	check( ! $problems, "Source {$source_key} is incomplete: " . implode( '; ', $problems ) );
	if ( ! $problems && 'not-permitted' !== $source['licence'] ) {
		$usable_sources[] = $source_key;
	}
	// Numbeo's terms (read 6.12.2026) allow personal and academic use only.
	if ( false !== stripos( (string) ( $source['url'] ?? '' ), 'numbeo.com' ) ) {
		check( 'not-permitted' === ( $source['licence'] ?? '' ), "Source {$source_key} is Numbeo, whose terms do not permit commercial use; it must stay licence not-permitted." );
	}
}

$known_routes = array();
foreach ( preg_split( '/\r?\n/', (string) file_get_contents( TRA_VEL_REPO_ROOT . '/scripts/deploy/smoke-routes.tsv' ) ) as $line ) {
	$route = trim( (string) strtok( $line, "\t" ) );
	if ( '' !== $route ) {
		$known_routes[ $route ] = 'smoke route';
	}
}
$registry = json_decode( (string) file_get_contents( TRA_VEL_REPO_ROOT . '/content/seo/content-opportunity-registry.json' ), true );
foreach ( (array) ( $registry['entries'] ?? array() ) as $entry ) {
	if ( 'live' === ( $entry['status'] ?? '' ) && ! empty( $entry['canonicalPath'] ) ) {
		$known_routes[ $entry['canonicalPath'] ] = 'live registry entry';
	}
}
$guide_contents = array();
foreach ( glob( TRA_VEL_REPO_ROOT . '/content/guides/*.sources.json' ) as $sources_file ) {
	$guide_sources = json_decode( (string) file_get_contents( $sources_file ), true );
	if ( is_array( $guide_sources ) && ! empty( $guide_sources['canonicalPath'] ) && ! empty( $guide_sources['contentPath'] ) ) {
		$known_routes[ $guide_sources['canonicalPath'] ] = 'guide';
		$guide_contents[ $guide_sources['canonicalPath'] ] = TRA_VEL_REPO_ROOT . '/' . $guide_sources['contentPath'];
	}
}

$tables = (array) ( $data['tables'] ?? array() );
check( count( $tables ) >= 1, 'The cost data must declare at least one table.' );
foreach ( $tables as $table ) {
	$table_id = (string) ( $table['id'] ?? 'unknown' );
	check( ! empty( $table['guidePath'] ) && isset( $guide_contents[ $table['guidePath'] ] ), "Table {$table_id} must belong to an existing guide." );
	check( ! empty( $table['title'] ) && ! preg_match( '/\d/', (string) $table['title'] ), "Table {$table_id} title must exist and print no digits." );
	check( ! isset( $table['rate'] ) && ! isset( $table['observations'] ), "Table {$table_id} must not carry a conversion rate or priced observations." );
	$guide_html = isset( $guide_contents[ $table['guidePath'] ?? '' ] ) ? (string) file_get_contents( $guide_contents[ $table['guidePath'] ] ) : '';
	check( (bool) preg_match( '#<h2\b[^>]*\bid="' . preg_quote( (string) ( $table['anchor'] ?? '' ), '#' ) . '"#', $guide_html ), "Table {$table_id} anchor must be an existing h2 in its guide." );
	$flight       = isset( $table['flight'] ) && is_array( $table['flight'] ) ? $table['flight'] : array();
	$destinations = tra_vel_v2_seo_opportunity_destinations();
	check( isset( $destinations[ (string) ( $flight['mapState'] ?? '' ) ] ), "Table {$table_id} flight must read a priced destination." );
	check( 'ils' === ( $flight['currency'] ?? '' ), "Table {$table_id} flight must be read in shekels." );
	check( ! isset( $flight['price'] ) && ! isset( $flight['amount'] ), "Table {$table_id} flight must never carry a typed price." );

	$links = array( (string) ( $flight['fallbackUrl'] ?? '' ) );
	$ids   = array();
	foreach ( (array) ( $table['facts'] ?? array() ) as $row ) {
		$id       = (string) ( $row['id'] ?? 'unknown' );
		$ids[]    = $id;
		$problems = tra_vel_v2_cost_table_fact_problems( $row, $sources );
		check( ! $problems, "Fact row {$table_id}/{$id} is invalid: " . implode( '; ', $problems ) );
	}
	foreach ( (array) ( $table['unpriced'] ?? array() ) as $row ) {
		$id       = (string) ( $row['id'] ?? 'unknown' );
		$ids[]    = $id;
		$problems = tra_vel_v2_cost_table_unpriced_problems( $row );
		check( ! $problems, "Word row {$table_id}/{$id} is invalid: " . implode( '; ', $problems ) );
		$links[] = (string) ( $row['url'] ?? '' );
	}
	check( count( $ids ) === count( array_unique( $ids ) ), "Table {$table_id} row ids must be unique." );
	foreach ( $links as $link ) {
		check( tra_vel_v2_cost_table_is_site_link( $link ), "Table {$table_id} link {$link} must be a same site path or an anchor." );
		if ( 0 === strpos( $link, '#' ) ) {
			check( (bool) preg_match( '#\bid="' . preg_quote( substr( $link, 1 ), '#' ) . '"#', $guide_html ), "Table {$table_id} anchor link {$link} must exist in its guide." );
			continue;
		}
		$path = (string) strtok( $link, '?' );
		check( isset( $known_routes[ $path ] ), "Table {$table_id} link {$link} must point at an existing page, not a new URL." );
	}
}

// The shared checkers must really reject each broken case, not just pass.
$valid_fact = $tables[0]['facts'][0] ?? array();
check( array() === tra_vel_v2_cost_table_fact_problems( $valid_fact, $sources ), 'The stored direct flight row must pass the shared checker.' );
$not_permitted = array_keys( array_filter( $sources, function ( $source ) { return 'not-permitted' === ( $source['licence'] ?? '' ); } ) );
check( count( $not_permitted ) >= 1, 'The registry must keep at least one not-permitted source so the licence rule is exercised against real data.' );
foreach ( $not_permitted as $source_key ) {
	$broken           = $valid_fact;
	$broken['source'] = $source_key;
	$problems         = tra_vel_v2_cost_table_fact_problems( $broken, $sources );
	check( (bool) preg_grep( '/licence not-permitted/', $problems ), "CI must fail on a row from {$source_key}, which is marked licence not-permitted." );
}
$broken           = $valid_fact;
$broken['source'] = 'unregistered-source';
check( array() !== tra_vel_v2_cost_table_fact_problems( $broken, $sources ), 'The checker must reject a row whose source is not registered.' );
$broken_sources                                   = $sources;
$broken_sources[ $valid_fact['source'] ]['licence'] = 'unknown';
check( array() !== tra_vel_v2_cost_table_fact_problems( $valid_fact, $broken_sources ), 'The checker must reject a row whose source licence is unknown.' );
foreach ( array( 'source', 'observedFrom', 'observedTo', 'checkedAt', 'items', 'label' ) as $field ) {
	$broken = $valid_fact;
	unset( $broken[ $field ] );
	check( array() !== tra_vel_v2_cost_table_fact_problems( $broken, $sources ), "The checker must reject a fact row without {$field}." );
}
$broken                 = $valid_fact;
$broken['observedFrom'] = '2026-12-08';
check( array() !== tra_vel_v2_cost_table_fact_problems( $broken, $sources ), 'The checker must reject observations that start after the check date.' );
$broken         = $valid_fact;
$broken['text'] = 'טסות ישיר ב-1,450 שקל';
check( array() !== tra_vel_v2_cost_table_fact_problems( $broken, $sources ), 'The checker must reject digits outside the sourced codes.' );
$broken          = $valid_fact;
$broken['price'] = '1450';
check( array() !== tra_vel_v2_cost_table_fact_problems( $broken, $sources ), 'The checker must reject a typed price on a fact row.' );
$broken                       = $valid_fact;
$broken['items'][0]['codes'][] = 'about 3 a week';
check( array() !== tra_vel_v2_cost_table_fact_problems( $broken, $sources ), 'The checker must reject a code that is not a flight number.' );
$source = $sources[ $valid_fact['source'] ] ?? array();
$broken = $source;
$broken['url'] = 'http://data.gov.il/dataset/flydata';
check( array() !== tra_vel_v2_cost_table_source_problems( $broken ), 'The checker must reject a non https source.' );
$broken = $source;
unset( $broken['label'] );
check( array() !== tra_vel_v2_cost_table_source_problems( $broken ), 'The checker must reject a usable source without a label.' );
check( array() !== tra_vel_v2_cost_table_source_problems( array( 'name' => 'Example', 'url' => 'https://example.com/', 'licence' => 'not-permitted' ) ), 'A not-permitted source must say why and link its terms.' );
check( array() !== tra_vel_v2_cost_table_unpriced_problems( array( 'id' => 'x', 'label' => 'לינה', 'text' => 'בערך 300 שקל', 'linkLabel' => 'מלונות', 'url' => '/hotels/' ) ), 'The checker must reject a word row that prints digits.' );
check( array() !== tra_vel_v2_cost_table_unpriced_problems( array( 'id' => 'x', 'label' => 'לינה', 'text' => 'לפי אזור', 'linkLabel' => 'מלונות', 'url' => 'https://example.com/hotels/' ) ), 'The checker must reject an off site link.' );

// ---------------------------------------------------------------------------
// b, c, d. The live render over the real stored Thailand guide.
// ---------------------------------------------------------------------------
$guide_html = (string) file_get_contents( TRA_VEL_REPO_ROOT . '/content/guides/thailand-2026.he.html' );
$test_now   = strtotime( '2026-12-07 09:00:00 UTC' );
reset_prices( array( bangkok_response( 1687, 2 ) ) );
$rendered = render_guide( $guide_html );
$section  = cost_section( $rendered );
assert_every_number_sourced( $section, 'live price' );

preg_match( '#<h2\b[^>]*\bid="costs"[^>]*>.*?</h2>#s', $guide_html, $heading, PREG_OFFSET_CAPTURE );
$heading_end = $heading[0][1] + strlen( $heading[0][0] );
check( 0 === strpos( substr( $rendered, $heading_end ), "\n" . $section ), 'The cost table must sit directly under the cost section heading.' );
check( str_replace( "\n" . $section . "\n", '', $rendered ) === $guide_html, 'Apart from the table, the stored guide must render byte for byte unchanged.' );
check( 1 === substr_count( $rendered, 'data-cost-table=' ), 'The cost table must render exactly once.' );
check( $rendered === render_guide( $rendered ), 'Rendering an already rendered guide must not add a second table.' );

$found_label = gmdate( 'j.n.Y' );
check( false !== strpos( $section, 'data-cost-row="flight" data-cost-kind="live"' ), 'With a live fare the flight row must be the live row.' );
check( 2 === substr_count( $section, '<bdi class="cost-num" dir="ltr">₪1,687</bdi>' ), 'The live fare must print once in the opening sentence and once in its row.' );
check( false !== strpos( $section, 'נמצא לאחרונה ב-<bdi class="cost-num" dir="ltr">' . $found_label . '</bdi>' ), 'The flight row must carry the date the engine found the fare.' );
check( false !== strpos( $section, 'Travelpayouts / Aviasales' ), 'The flight row must name the price provider.' );
check( (bool) preg_match( '#href="https://www\.aviasales\.com/search/TLV0601BKK20011[^"]*marker=[^"]*" target="_blank" rel="sponsored nofollow noopener"#', $section ), 'The flight row must link to the supplier as a sponsored, nofollow, noopener link.' );
check( false !== strpos( $section, '<p class="cost-table-lead"><span class="cost-claim" data-cost-claim="flight">טיסה הלוך ושוב מתל אביב לבנגקוק נמצאה לאחרונה ב-<bdi class="cost-num" dir="ltr">₪1,687</bdi> לאדם, עם עצירות (לפי <bdi>Travelpayouts</bdi>, נמצא ב-<bdi class="cost-num" dir="ltr">' . $found_label . '</bdi>).</span></p>' ), 'The opening sentence must carry only the live fare, its route shape, provider and found date.' );

check( (bool) preg_match( '#<tr class="cost-row is-fact" data-cost-row="direct-flights-tlv" data-cost-kind="fact" data-cost-licence="open-data">(.*?)</tr>#s', $section, $fact_row ), 'The direct flight row must render from its open data source.' );
$fact_row = isset( $fact_row[1] ) ? $fact_row[1] : '';
check( false !== strpos( $fact_row, '<th scope="row" class="cost-cell-what">טיסה ישירה מנתב&quot;ג</th>' ), 'The direct flight row must be labelled as a direct flight from Ben Gurion.' );
check( false !== strpos( $fact_row, '<strong>אל על</strong> (<bdi class="cost-num cost-codes" dir="ltr">LY081, LY083, LY085</bdi>) ו<strong>ארקיע</strong> (<bdi class="cost-num cost-codes" dir="ltr">IZ591</bdi>) טסות ישיר לבנגקוק' ), 'The direct flight row must name El Al and Arkia with their flight numbers.' );
check( false !== strpos( $fact_row, 'href="https://data.gov.il/he/datasets/airport_authority/flydata" rel="external noopener" data-cost-source>לוח הטיסות של רשות שדות התעופה</a> (<bdi>data.gov.il</bdi>, מידע פתוח)' ), 'The direct flight row must link the Airports Authority flight board on data.gov.il.' );
check( false !== strpos( $fact_row, 'המראות בין <bdi class="cost-num" dir="ltr">5.12.2026</bdi> ל-<bdi class="cost-num" dir="ltr">9.12.2026</bdi> · נבדק <bdi class="cost-num" dir="ltr">6.12.2026</bdi>' ), 'The direct flight row must show the departures window and our check date.' );
check( false === strpos( $fact_row, '₪' ) && false !== strpos( $fact_row, 'בלי מחיר בשורה הזאת' ), 'The direct flight row must carry no price.' );

foreach ( array( 'daily-bangkok' => '#transport', 'hotel-night' => 'https://tra-vel.test/hotels/?destination=BKK', 'domestic-flights-ferries' => '#islands', 'travel-insurance' => 'https://tra-vel.test/travel-insurance/?trip_destination=bangkok' ) as $row_id => $href ) {
	check( (bool) preg_match( '#data-cost-row="' . $row_id . '" data-cost-kind="words">.*?href="' . preg_quote( $href, '#' ) . '"#s', $section ), "Word row {$row_id} must link to {$href}." );
}
check( false !== strpos( $section, 'עוד אין לנו מקור מורשה למחירי היום יום' ), 'Daily costs must say in words that there is no licensed source yet.' );
check( 1 === substr_count( $section, 'data-cost-kind="live"' ) + substr_count( $section, 'data-cost-row="flight" data-cost-kind="words"' ), 'Exactly one flight row must render.' );
check( 0 === substr_count( $section, 'data-cost-kind="observed"' ), 'No priced observation row may render.' );
check( '<p class="cost-table-note">מחיר הטיסה מתעדכן אוטומטית ויכול להשתנות עד ההזמנה.</p>' === ( preg_match( '#<p class="cost-table-note">.*?</p>#s', $section, $note ) ? $note[0] : '' ), 'The footnote must only say the flight price updates automatically.' );

// A visitor who chose dollars still reads the shekel fare the hero shows.
$_COOKIE[ TRA_VEL_V2_CURRENCY_COOKIE ] = 'usd';
reset_prices( array( bangkok_response( 1687, 2 ) ) );
$usd_section = cost_section( render_guide( $guide_html ) );
check( false !== strpos( $usd_section, '₪1,687' ) && false === strpos( $usd_section, '$' ), 'The flight row must stay in published shekels regardless of the display currency cookie.' );
unset( $_COOKIE[ TRA_VEL_V2_CURRENCY_COOKIE ] );

// A non stop fare must say so in the opening sentence.
reset_prices( array( bangkok_response( 2450, 0 ) ) );
$direct_section = cost_section( render_guide( $guide_html ) );
check( false !== strpos( $direct_section, '₪2,450</bdi> לאדם, בטיסה ישירה' ), 'A non stop fare must be described as non stop.' );

// d. No price at all: the flight row is words and prints no digits.
reset_prices( array() );
$empty_section = cost_section( render_guide( $guide_html ) );
assert_every_number_sourced( $empty_section, 'no price' );
check( false !== strpos( $empty_section, 'data-cost-row="flight" data-cost-kind="words"' ), 'Without a fare the flight row must turn into words.' );
check( false === strpos( $empty_section, '₪' ) && false === strpos( $empty_section, 'aviasales' ), 'Without a fare no flight price and no supplier link may print.' );
check( false !== strpos( $empty_section, 'href="https://tra-vel.test/flights/?destination=BKK"' ), 'Without a fare the flight row must send the traveler to choose dates.' );
check( false !== strpos( $empty_section, 'data-cost-claim="flight-words"' ), 'Without a fare the opening sentence must speak about the flight in words.' );
check( false !== strpos( $empty_section, 'מחיר הטיסה יופיע כאן אוטומטית כשנמצא מחיר עדכני.' ), 'Without a fare the footnote must say the price appears automatically.' );

// e. Ninety one days after the check, the dated fact row is gone.
$test_now = strtotime( '2026-12-06 00:00:00 UTC' ) + 91 * DAY_IN_SECONDS;
reset_prices( array() );
$stale_section = cost_section( render_guide( $guide_html ) );
assert_every_number_sourced( $stale_section, 'expired facts' );
check( 0 === substr_count( $stale_section, 'data-cost-kind="fact"' ), 'Fact rows older than ninety days must not render.' );
check( ! preg_match( '/\d/', visible_text( $stale_section ) ), 'With no fare and expired facts the table must print no digits at all.' );
$test_now = strtotime( '2026-12-06 00:00:00 UTC' ) + 90 * DAY_IN_SECONDS;
reset_prices( array() );
check( 1 === substr_count( cost_section( render_guide( $guide_html ) ), 'data-cost-kind="fact"' ), 'Fact rows exactly ninety days old must still render.' );

// A row that points at a not-permitted source, or loses its dates, is dropped at runtime as well.
$test_now = strtotime( '2026-12-07 09:00:00 UTC' );
foreach ( $not_permitted as $source_key ) {
	$fixture                                  = $data;
	$fixture['tables'][0]['facts'][0]['source'] = $source_key;
	$fixture_path                             = use_fixture( $fixture );
	reset_prices( array() );
	$fixture_section = cost_section( render_guide( $guide_html ) );
	assert_every_number_sourced( $fixture_section, "row from {$source_key}" );
	check( false === strpos( $fixture_section, 'data-cost-kind="fact"' ) && false === strpos( $fixture_section, 'LY081' ), "A row from {$source_key}, marked licence not-permitted, must never render." );
	unlink( $fixture_path );
}
$fixture = $data;
$fixture['tables'][0]['facts'][0]['checkedAt']    = '2026-08-01';
$fixture['tables'][0]['facts'][0]['observedFrom'] = '2026-07-30';
$fixture['tables'][0]['facts'][0]['observedTo']   = '2026-08-03';
$fixture_path = use_fixture( $fixture );
reset_prices( array() );
check( false === strpos( cost_section( render_guide( $guide_html ) ), 'data-cost-kind="fact"' ), 'A fact row checked more than ninety days ago must not render.' );
unlink( $fixture_path );
$test_data_path = '';

// ---------------------------------------------------------------------------
// g. Nothing else is touched.
// ---------------------------------------------------------------------------
reset_prices( array( bangkok_response( 1687, 2 ) ) );
$test_permalink = 'https://tra-vel.test/destinations/thailand/bangkok/';
check( $guide_html === render_guide( $guide_html ), 'The Bangkok guide must not receive the Thailand table.' );
check( $guide_html === tra_vel_v2_cost_table_filter_content( $guide_html ), 'The shipped filter must not touch the Bangkok guide.' );
$test_permalink = 'https://tra-vel.test/destinations/thailand/';
$test_in_loop   = false;
check( $guide_html === tra_vel_v2_cost_table_filter_content( $guide_html ), 'The shipped filter must not run outside the main loop, where plugins build descriptions.' );
$test_in_loop  = true;
$test_is_guide = false;
check( $guide_html === tra_vel_v2_cost_table_filter_content( $guide_html ), 'The shipped filter must not run on a page that is not a destination guide.' );
$test_is_guide = true;
$test_post_id  = 99;
check( $guide_html === tra_vel_v2_cost_table_filter_content( $guide_html ), 'The shipped filter must not run for a secondary post rendered inside the guide.' );
$test_post_id = 72;
$without_heading = str_replace( 'id="costs"', 'id="budget-other"', $guide_html );
check( $without_heading === tra_vel_v2_cost_table_filter_content( $without_heading ), 'Without its anchor heading the guide must render unchanged.' );
// The destination template calls get_the_excerpt() inside the loop before the
// body; WordPress builds an automatic excerpt through the_content.
$test_doing = array( 'get_the_excerpt' );
check( $guide_html === tra_vel_v2_cost_table_filter_content( $guide_html ), 'The excerpt pass must not receive the table.' );
$test_doing = array();
$shipped    = tra_vel_v2_cost_table_filter_content( $guide_html );
check( 1 === substr_count( $shipped, 'data-cost-table=' ), 'After the excerpt pass the guide body must still receive the table.' );
check( $guide_html === tra_vel_v2_cost_table_filter_content( $guide_html ), 'The shipped filter must insert the table only once per request.' );

// The guide publication contract reads stored content, never the filtered render.
$guide_runtime = (string) file_get_contents( TRA_VEL_V2_PATH . '/inc/guides.php' );
check( false !== strpos( $guide_runtime, "get_post_field( 'post_content', \$post_id )" ) && false === strpos( $guide_runtime, "apply_filters( 'the_content'" ), 'Indexability must keep reading stored guide content, untouched by the table.' );

if ( $test_failures ) {
	fwrite( STDERR, "Tra-Vel cost table runtime validation failed:\n" );
	foreach ( $test_failures as $failure ) {
		fwrite( STDERR, "- {$failure}\n" );
	}
	exit( 1 );
}

echo "Tra-Vel cost table runtime validation passed ({$test_checks} checks).\n";
