<?php
/**
 * Runtime contract tests for the sourced insurance facts on /travel-insurance/
 * (theme 1.44.3).
 *
 * Executed against the real theme/tra-vel-v2/inc/insurance-facts.php and the
 * real dated data file theme/tra-vel-v2/assets/data/insurance-facts.json, with
 * a stub WordPress, so every assertion is a statement about shipped code,
 * shipped data and markup a visitor would actually receive.
 *
 * Proves, in order:
 *   a. the stored data passes the shared checkers, and the checkers really
 *      reject each broken case (unknown source, missing date, a price, digits
 *      in a words only fact, a non https link);
 *   b. the render carries the four fixed headings, the regulator service index
 *      with its nine rows and eight score columns in the slide's order, the
 *      first layer and the eleven permitted extensions, the free days rows,
 *      the insurer policy table, the war cancellation facts, the guide link
 *      and the boundary line;
 *   c. every printed digit sits in an element that carries a source link and
 *      a check date, or inside the captioned, sourced score table;
 *   d. a stale copy of the data renders no fact at all, a fact from an
 *      unregistered source is dropped, and a missing, unreadable or foreign
 *      file renders nothing;
 *   e. no price, ranking wording, affiliate or sponsored link, form, structured
 *      data, em or en dash, and no unescaped text reaches the page.
 */

define( 'ABSPATH', __DIR__ );
define( 'TRA_VEL_V2_PATH', dirname( __DIR__, 2 ) . '/theme/tra-vel-v2' );
define( 'DAY_IN_SECONDS', 86400 );

$test_failures  = array();
$test_checks    = 0;
$test_data_path = '';
$test_now       = 0;

function apply_filters( $tag, $value ) {
	global $test_data_path, $test_now;
	if ( 'tra_vel_v2_insurance_facts_path' === $tag && '' !== $test_data_path ) {
		return $test_data_path;
	}
	if ( 'tra_vel_v2_insurance_facts_now' === $tag && $test_now ) {
		return $test_now;
	}
	return $value;
}
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function __( $text ) { return $text; }
function esc_html__( $text ) { return esc_html( $text ); }
function home_url( $path = '/' ) { return 'https://tra-vel.test' . ( '/' === $path ? '/' : '/' . ltrim( (string) $path, '/' ) ); }
$test_filters        = array();
$test_insurance_page = false;
function add_filter( $tag, $callback, $priority = 10 ) {
	global $test_filters;
	$test_filters[] = array( $tag, $callback, $priority );
	return true;
}
function is_page( $page = '' ) {
	global $test_insurance_page;
	return $test_insurance_page && 'travel-insurance' === $page;
}

require_once TRA_VEL_V2_PATH . '/inc/insurance-facts.php';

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

/** Write a data fixture and point the loader at it. */
function use_fixture( $fixture ) {
	global $test_data_path;
	$path = sys_get_temp_dir() . '/tra-vel-insurance-facts-' . getmypid() . '-' . md5( is_string( $fixture ) ? $fixture : json_encode( $fixture ) ) . '.json';
	file_put_contents( $path, is_string( $fixture ) ? $fixture : json_encode( $fixture, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	$test_data_path = $path;
	return $path;
}

/** Render through the shipped echo entry point, the one the template calls. */
function render_block() {
	ob_start();
	tra_vel_v2_insurance_facts_render();
	return (string) ob_get_clean();
}

/** Every element that carries one fact. */
function fact_units( $html ) {
	preg_match_all( '#<(tr|li|div|table)\b[^>]*\bdata-insurance-fact="([^"]+)"[^>]*>.*?</\1>#s', $html, $matches, PREG_SET_ORDER );
	return $matches;
}

/**
 * The single rule this block exists to keep: every printed digit sits in an
 * element that also carries a source link and a check date, or inside the
 * captioned, sourced score table.
 */
function assert_every_digit_sourced( $html, $scenario ) {
	$checked_pattern = '/נבדק \d{1,2}\.\d{1,2}\.\d{4}/u';
	$rest            = $html;
	foreach ( fact_units( $html ) as $unit ) {
		$text = visible_text( $unit[0] );
		$rest = str_replace( $unit[0], '', $rest );
		if ( 'table' === $unit[1] ) {
			check( (bool) preg_match( '#<caption\b[^>]*>(.*?)</caption>#s', $unit[0], $caption ), "{$scenario}: score table {$unit[2]} must have a caption." );
			$caption = isset( $caption[1] ) ? $caption[1] : '';
			check( (bool) preg_match( '#<a href="https://[^"]+" data-insurance-source>#', $caption ), "{$scenario}: score table {$unit[2]} caption must link its source." );
			check( (bool) preg_match( $checked_pattern, visible_text( $caption ) ), "{$scenario}: score table {$unit[2]} caption must show the check date." );
			continue;
		}
		if ( ! preg_match( '/\d/', $text ) ) {
			continue;
		}
		check( (bool) preg_match( '#<a href="https://[^"]+" data-insurance-source>[^<]*(?:<bdi[^>]*>[^<]*</bdi>[^<]*)*</a>#', $unit[0] ), "{$scenario}: fact {$unit[2]} prints digits without a source link: {$text}" );
		check( (bool) preg_match( $checked_pattern, $text ), "{$scenario}: fact {$unit[2]} prints digits without a check date: {$text}" );
	}
	check( ! preg_match( '/\d/', visible_text( $rest ) ), "{$scenario}: digits printed outside a sourced fact: " . visible_text( preg_replace( '/[^\d]*?(.{0,40}\d.{0,40})/us', '$1 | ', visible_text( $rest ), 3 ) ) );
}

/** Forbidden vocabulary and markup. */
function assert_clean( $html, $scenario ) {
	foreach ( array( 'nofollow', 'sponsored', 'target=', 'itemprop', 'itemscope', 'schema.org', 'application/ld+json', '<form', '<input', '<script' ) as $forbidden ) {
		check( false === stripos( $html, $forbidden ), "{$scenario}: the facts block must never carry {$forbidden}." );
	}
	// Structured data type names, matched case sensitively so a URL path such as /product-lobby/ is not mistaken for one.
	foreach ( array( 'FAQPage', 'Offer', 'Product', 'AggregateOffer', 'Question', 'Answer' ) as $forbidden ) {
		check( false === strpos( $html, $forbidden ), "{$scenario}: the facts block must never carry the structured data type {$forbidden}." );
	}
	foreach ( array( 'הכי זול', 'מומלץ', 'הכי טוב', 'הכי משתלם', 'עמלה שלנו', 'כדאי לקנות', 'כדאי' ) as $banned ) {
		check( false === strpos( $html, $banned ), "{$scenario}: the facts block must not say {$banned}." );
	}
	check( ! preg_match( '/[$₪€£]/u', visible_text( $html ) ), "{$scenario}: the facts block must print no currency amount." );
	check( false === strpos( $html, "\u{2014}" ) && false === strpos( $html, "\u{2013}" ), "{$scenario}: the facts block must not use em or en dash punctuation." );
}

$data_path = TRA_VEL_V2_PATH . '/assets/data/insurance-facts.json';
$data_raw  = (string) file_get_contents( $data_path );
$data      = json_decode( $data_raw, true );

// ---------------------------------------------------------------------------
// a. The data file contract and the shared checkers.
// ---------------------------------------------------------------------------
check( is_array( $data ), 'insurance-facts.json must be valid JSON.' );
$data = is_array( $data ) ? $data : array();
check( is_array( tra_vel_v2_insurance_facts_load( $data_path ) ), 'insurance-facts.json must declare schema tra-vel-insurance-facts version 1.' );
check( 90 === ( $data['maxAgeDays'] ?? null ), 'Facts must expire after exactly ninety days.' );
$sources = isset( $data['sources'] ) && is_array( $data['sources'] ) ? $data['sources'] : array();
foreach ( $sources as $source_key => $source ) {
	$problems = tra_vel_v2_insurance_facts_source_problems( $source );
	check( ! $problems, "Source {$source_key} is incomplete: " . implode( '; ', $problems ) );
}
$fact_count = 0;
foreach ( (array) ( $data['sections'] ?? array() ) as $section ) {
	foreach ( (array) ( $section['blocks'] ?? array() ) as $block ) {
		$kind  = (string) ( $block['kind'] ?? '' );
		$facts = in_array( $kind, array( 'items', 'matrix' ), true ) ? array( $block['fact'] ?? null ) : (array) ( $block['facts'] ?? array() );
		if ( 'note' === $kind ) {
			check( ! tra_vel_v2_insurance_facts_copy_problems( $block['text'] ?? null ), "Note {$block['id']} must print no digits and no amount." );
			continue;
		}
		foreach ( $facts as $fact ) {
			$fact_count++;
			$problems = tra_vel_v2_insurance_facts_fact_problems( $fact, $sources, $kind );
			check( ! $problems, 'Fact ' . ( $fact['id'] ?? 'unknown' ) . ' is invalid: ' . implode( '; ', $problems ) );
			check( in_array( $fact['checkedAt'] ?? '', array( '2026-12-06', '2026-12-07' ), true ), 'Fact ' . ( $fact['id'] ?? 'unknown' ) . ' must carry a check date of the research file, 2026-12-06 (or 2026-12-07 for the Cal and Meuhedet rows).' );
		}
	}
}
check( $fact_count >= 30, "The data must hold the researched facts, found only {$fact_count}." );

$first_layer = $data['sections'][0]['blocks'][0]['facts'][0] ?? array();
check( array() === tra_vel_v2_insurance_facts_fact_problems( $first_layer, $sources, 'table' ), 'The stored medical expenses row must pass the shared checker.' );
$broken           = $first_layer;
$broken['source'] = 'unregistered-source';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), 'The checker must reject a fact whose source is not registered.' );
foreach ( array( 'source', 'checkedAt', 'label', 'text', 'id' ) as $field ) {
	$broken = $first_layer;
	unset( $broken[ $field ] );
	check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), "The checker must reject a fact without {$field}." );
}
$broken         = $first_layer;
$broken['text'] = 'החל מ-$1.78 ליום';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), 'The checker must reject a price in a fact.' );
$broken         = $first_layer;
$broken['text'] = 'עולה 40 ש"ח';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), 'The checker must reject a shekel amount in a fact.' );
$broken          = $first_layer;
$broken['price'] = 12;
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), 'The checker must reject a typed price field.' );
$broken              = $first_layer;
$broken['wordsOnly'] = true;
$broken['text']      = '5 ימים חינם';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), 'The checker must reject digits in a words only fact.' );
$broken              = $first_layer;
$broken['checkedAt'] = '2026-13-01';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $broken, $sources, 'table' ), 'The checker must reject an impossible check date.' );
$broken_sources                                  = $sources;
$broken_sources[ $first_layer['source'] ]['url'] = 'http://www.gov.il/circular.pdf';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $first_layer, $broken_sources, 'table' ), 'The checker must reject a non https source.' );
$broken_sources[ $first_layer['source'] ]['url'] = 'javascript:alert(1)';
check( array() !== tra_vel_v2_insurance_facts_fact_problems( $first_layer, $broken_sources, 'table' ), 'The checker must reject a script source.' );
check( array() !== tra_vel_v2_insurance_facts_copy_problems( 'מדד 2025' ), 'The copy checker must reject digits outside a fact.' );

// ---------------------------------------------------------------------------
// b, c, e. The live render of the shipped data.
// ---------------------------------------------------------------------------
$test_now = strtotime( '2026-12-07 09:00:00 UTC' );
$html     = render_block();
check( '' !== $html, 'The facts block must render on the day after the check.' );
check( 0 === strpos( $html, '<div class="insurance-facts" id="insurance-facts" data-insurance-facts>' ), 'The block must open with its own scoped wrapper.' );
assert_every_digit_sourced( $html, 'fresh data' );
assert_clean( $html, 'fresh data' );

preg_match_all( '#<h2\b[^>]*>(.*?)</h2>#s', $html, $headings );
$expected_headings = array(
	'מה כולל ביטוח נסיעות בסיסי',
	'ביטוח נסיעות חינם בכרטיס אשראי ובקופת חולים',
	'השוואת ביטוח נסיעות: מדד השירות של רשות שוק ההון',
	'ביטוח ביטול נסיעה עקב מלחמה',
);
check( $expected_headings === array_map( 'visible_text', $headings[1] ), 'The block must carry exactly the four fixed H2 headings, in order. Got: ' . implode( ' | ', array_map( 'visible_text', $headings[1] ) ) );
check( 0 === substr_count( $html, '<h1' ), 'The block must never add an H1.' );
preg_match_all( '#<h3\b[^>]*>(.*?)</h3>#s', $html, $subheadings );
check( in_array( 'נוסח הפוליסה באתר כל מבטח', array_map( 'visible_text', $subheadings[1] ), true ), 'The insurer policy table must sit under the H3 נוסח הפוליסה באתר כל מבטח.' );

// The regulator service index: nine rows, eight score columns, slide order.
check( (bool) preg_match( '#<table class="insurance-facts-table insurance-facts-matrix" data-insurance-fact="service-index-2025">(.*?)</table>#s', $html, $matrix ), 'The service index table must render.' );
$matrix = isset( $matrix[1] ) ? $matrix[1] : '';
preg_match( '#<tbody>(.*?)</tbody>#s', $matrix, $matrix_body );
preg_match_all( '#<tr\b[^>]*>(.*?)</tr>#s', isset( $matrix_body[1] ) ? $matrix_body[1] : '', $matrix_rows );
check( 9 === count( $matrix_rows[1] ), 'The service index must render nine rows (eight companies and the average), got ' . count( $matrix_rows[1] ) . '.' );
$expected_rows = array(
	'דיויד שילד 95 99 98 100 91 98 83 99',
	'ביטוח ישיר 93 95 95 95 91 95 89 88',
	'הפניקס 92 97 97 96 88 93 81 100',
	'AIG 90 99 99 100 91 84 54 99',
	'הראל 89 88 95 81 89 91 79 100',
	'כלל 87 87 87 88 91 83 77 99',
	'מנורה 84 88 92 83 84 83 64 94',
	'מגדל 79 80 82 79 81 83 57 96',
	'ממוצע 89 92 93 90 88 89 73 97',
);
foreach ( $matrix_rows[1] as $index => $row ) {
	$cells = array();
	preg_match_all( '#<t[hd]\b[^>]*>(.*?)</t[hd]>#s', $row, $row_cells );
	foreach ( $row_cells[1] as $cell ) {
		$cells[] = visible_text( $cell );
	}
	check( ( $expected_rows[ $index ] ?? '' ) === implode( ' ', $cells ), 'Service index row ' . ( $index + 1 ) . ' must match the slide, got: ' . implode( ' ', $cells ) );
}
check( 1 === substr_count( $matrix, 'class="is-average"' ), 'Only the average row may be marked as the average.' );
preg_match( '#<thead>(.*?)</thead>#s', $matrix, $matrix_head );
preg_match_all( '#<th\b[^>]*>(.*?)</th>#s', isset( $matrix_head[1] ) ? $matrix_head[1] : '', $matrix_columns );
check( array( 'חברה', 'משוקלל', 'תשלום תביעות: משוקלל', 'שיעור תשלום תביעות', 'מהירות טיפול בתביעות', 'טיפול בלקוחות', 'תלונות ציבור', 'זמן מענה טלפוני', 'כלים דיגיטליים' ) === array_map( 'visible_text', $matrix_columns[1] ), 'The service index columns must be named as on the slide.' );
check( false !== strpos( visible_text( $matrix ), 'מדד השירות 2025, רשות שוק ההון, ביטוח וחיסכון, פורסם אוקטובר 2026, עמוד 18 · נבדק 6.12.2026' ), 'The service index caption must name the index, the regulator, the publication month, the page and the check date.' );
check( false !== strpos( $html, 'זה מדד השירות של הרגולטור, לא המלצה שלנו ולא מחיר.' ), 'The service index must say it is the regulator index, not our recommendation and not a price.' );

// First layer and extensions, as the circular lists them.
foreach ( array( 'medical-expenses', 'third-party', 'special-expenses', 'search-rescue' ) as $row_id ) {
	check( (bool) preg_match( '#<tr data-insurance-fact="' . $row_id . '">.*?data-insurance-tag="first-layer".*?</tr>#s', $html ), "First layer row {$row_id} must render with its first layer tag." );
}
check( false !== strpos( $html, 'היריון עד שבוע <bdi class="insurance-facts-num" dir="ltr">12</bdi> שאובחן לראשונה בחו&quot;ל' ), 'The pregnancy cover must read as in the circular, with the week isolated left to right.' );
check( false !== strpos( $html, 'רק &quot;במדינות שבהן ניתן להפעיל כיסוי זה&quot;' ), 'Search and rescue must carry the circular country limit.' );
check( (bool) preg_match( '#<div class="insurance-facts-items" data-insurance-fact="permitted-extensions">(.*?)</div>#s', $html, $extensions ), 'The permitted extensions must render.' );
$extensions = isset( $extensions[1] ) ? $extensions[1] : '';
check( 11 === substr_count( $extensions, '<li data-insurance-tag="extension">' ), 'All eleven permitted extensions must render, each tagged as an extension.' );
check( false !== strpos( $extensions, '<li data-insurance-tag="extension">טלפון סלולארי</li>' ), 'The phone extension must read טלפון סלולארי, as in the circular.' );
foreach ( array( 'prior-condition', 'cancel-from-sale', 'nuclear-family', 'reservists', 'extend-period', 'online-purchase', 'circular-date' ) as $rule_id ) {
	check( (bool) preg_match( '#<li data-insurance-fact="' . $rule_id . '">.*?סעיף.*?</li>#s', $html ) || (bool) preg_match( '#<li data-insurance-fact="' . $rule_id . '">.*?עמוד.*?</li>#s', $html ), "Circular rule {$rule_id} must render with its locator." );
}
check( false !== strpos( $html, 'ששת החדשים שקדמו לצאתו' ), 'The prior medical condition rule must quote the six months.' );
check( false !== strpos( $html, 'תחל ממועד מכירת הכיסוי' ), 'Cancel and shorten entitlement must start from the sale of the cover.' );
check( false !== strpos( visible_text( $html ), 'מיום 1.1.2017' ) && false !== strpos( visible_text( $html ), 'שיימכרו או שיחודשו החל ביום 3 בספטמבר 2017' ), 'The circular date and its application to policies sold or renewed must print.' );
check( false !== strpos( $html, 'data-insurance-note="circular-as-published"' ), 'The honest line about later amendments must print.' );

// Free days: the verified rows, and the Max row in words only.
foreach ( array( 'isracard', 'isracard-agency', 'leumi', 'max', 'clalit-members', 'clalit-discharged', 'maccabi', 'leumit' ) as $row_id ) {
	check( false !== strpos( $html, '<tr data-insurance-fact="' . $row_id . '">' ), "Free days row {$row_id} must render." );
}
check( (bool) preg_match( '#<tr data-insurance-fact="max">.*?<td class="insurance-facts-text">(.*?)</td>#s', $html, $max_row ), 'The Max row must render its text cell.' );
check( isset( $max_row[1] ) && ! preg_match( '/\d/', visible_text( $max_row[1] ) ), 'The Max row must print no digits.' );
check( (bool) preg_match( '#<tr data-insurance-fact="clalit-discharged">(.*?)</tr>#s', $html, $clalit_row ) && false === strpos( visible_text( $clalit_row[1] ), 'כולל ביטול' ), 'The Clalit discharged soldiers row must not claim that cancellation is included.' );
check( false === strpos( $html, 'data-insurance-note="not-read"' ), 'Cal and Meuhedet were read on 7.12.2026; the not-read note must be gone.' );
check( false !== strpos( $html, 'כאל' ) && false !== strpos( $html, 'פירסט קלאס' ) && false !== strpos( $html, 'מאוחדת' ) && false !== strpos( $html, 'ההנחה לא חלה על עובדי מאוחדת' ), 'The Cal and Meuhedet free days rows must render.' );

// Insurer policy table.
foreach ( array( 'harel', 'migdal', 'phoenix', 'menora', 'aig', 'direct', 'passportcard', 'clal' ) as $row_id ) {
	check( (bool) preg_match( '#<tr data-insurance-fact="' . $row_id . '">.*?data-insurance-source.*?data-insurance-document.*?נבדק <bdi class="insurance-facts-num" dir="ltr">6\.12\.2026</bdi>.*?</tr>#s', $html ), "Insurer row {$row_id} must link the official page, the policy file and the check date." );
}
check( (bool) preg_match( '#<tr data-insurance-fact="clal">.*?פוליסת הפרט.*?</tr>#s', $html ), 'The Clal row must say only the group policies were found.' );

// War cancellation facts.
foreach ( array( 'cancelled-flight', 'airline-duty', 'special-circumstances', 'swords-of-iron', 'reservists-war' ) as $fact_id ) {
	check( false !== strpos( $html, '<li data-insurance-fact="' . $fact_id . '">' ), "War cancellation fact {$fact_id} must render." );
}
check( (bool) preg_match( '#<li data-insurance-fact="swords-of-iron">.*?href="https://fs\.knesset\.gov\.il/25/law/25_lsr_5694585\.pdf".*?href="https://he\.wikisource\.org/wiki/[^"]+".*?</li>#s', $html ), 'The amendment fact must link the official Knesset text and the consolidated version.' );
check( (bool) preg_match( '#<li data-insurance-fact="airline-duty">.*?href="https://fs\.knesset\.gov\.il/18/law/18_lsr_301013\.pdf".*?</li>#s', $html ), 'The airline duty must link the official Knesset text of the law.' );
check( false === strpos( $html, '80%' ) && false === strpos( $html, 'מכל סיבה' ), 'No claim outside the research file (cancel for any reason) may print.' );
check( false !== strpos( $html, 'data-insurance-note="read-exclusions"' ), 'The read the exclusions instruction must print.' );

// Guide link and boundary.
check( false !== strpos( $html, '<a href="https://tra-vel.test/travel-insurance-europe/">ביטוח נסיעות לאירופה: מה לבדוק לפני רכישה</a>' ), 'The block must link the Europe guide with its own title.' );
check( (bool) preg_match( '#<p class="insurance-facts-boundary" data-insurance-facts-boundary>([^<]+)</p>\s*</div></div>$#', $html, $boundary ), 'The boundary line must close the block.' );
$boundary = isset( $boundary[1] ) ? $boundary[1] : '';
foreach ( array( 'מידע בלבד', 'לא ייעוץ', 'לא המלצה', 'לא הצעת ביטוח', 'לא מוכרים ביטוח', 'לא מקבלים עמלה', 'הפוליסה והמבטח הם הקובעים' ) as $phrase ) {
	check( false !== strpos( $boundary, $phrase ), "The boundary line must say {$phrase}." );
}

// Every outbound link is a plain https link to a registered source or policy file.
preg_match_all( '#<a\b([^>]*)>#', $html, $anchors );
$allowed_urls = array( 'https://tra-vel.test/travel-insurance-europe/' );
foreach ( $sources as $source ) {
	$allowed_urls[] = esc_url( $source['url'] );
}
foreach ( (array) ( $data['sections'] ?? array() ) as $section ) {
	foreach ( (array) ( $section['blocks'] ?? array() ) as $block ) {
		foreach ( (array) ( $block['facts'] ?? array() ) as $fact ) {
			foreach ( (array) ( $fact['documents'] ?? array() ) as $document ) {
				$allowed_urls[] = esc_url( $document['url'] );
			}
		}
	}
}
foreach ( $anchors[1] as $attributes ) {
	check( (bool) preg_match( '#^ href="([^"]+)"(?: data-insurance-(?:source|document))?$#', $attributes, $href ), "An outbound link must be a plain href, got: {$attributes}" );
	check( isset( $href[1] ) && in_array( $href[1], $allowed_urls, true ), 'An outbound link must point at a registered source, a policy file or the Europe guide, got: ' . ( isset( $href[1] ) ? $href[1] : $attributes ) );
}

// Every table sits in its own labelled scroll box.
preg_match_all( '#<div class="insurance-facts-scroll" role="region" tabindex="0" aria-labelledby="([^"]+)"><table\b#', $html, $scrolls );
check( 4 === count( $scrolls[1] ) && 4 === substr_count( $html, '<table' ), 'Each of the four tables must sit in its own scroll box.' );
foreach ( $scrolls[1] as $caption_id ) {
	check( false !== strpos( $html, '<caption id="' . $caption_id . '"' ), "Scroll box label {$caption_id} must be its table caption." );
}

// ---------------------------------------------------------------------------
// d. Freshness, broken sources and unusable files.
// ---------------------------------------------------------------------------
$test_now = strtotime( '2026-12-06 00:00:00 UTC' ) + 90 * DAY_IN_SECONDS;
check( '' !== render_block(), 'Facts exactly ninety days old must still render.' );
// Each fact expires on its own date: 91 days after 6.12 the rows read that day are gone, the rows read on 7.12 remain.
$test_now   = strtotime( '2026-12-06 00:00:00 UTC' ) + 91 * DAY_IN_SECONDS;
$mixed_html = render_block();
check( false !== strpos( $mixed_html, 'פירסט קלאס' ) && false === strpos( $mixed_html, 'מיועדת לבעל הכרטיס בלבד' ), 'A fact expires on its own check date: the 7.12 rows stay, the 6.12 rows go.' );
$test_now   = strtotime( '2026-12-07 00:00:00 UTC' ) + 91 * DAY_IN_SECONDS;
$stale_html = render_block();
check( '' === $stale_html, 'Ninety one days after the check no fact, heading or table may render.' );
check( array() === fact_units( $stale_html ), 'A stale copy must render no fact rows.' );

// A stale copy of the data file itself, read on the day after the check.
$test_now = strtotime( '2026-12-07 09:00:00 UTC' );
$stale    = str_replace( array( '"checkedAt": "2026-12-06"', '"checkedAt": "2026-12-07"' ), '"checkedAt": "2026-08-01"', $data_raw );
check( $stale !== $data_raw, 'The stale fixture must really change the check dates.' );
$fixture_path = use_fixture( $stale );
$stale_copy   = render_block();
check( '' === $stale_copy && array() === fact_units( $stale_copy ), 'A copy of the data checked more than ninety days ago must render no rows.' );
unlink( $fixture_path );

// One fact from an unregistered source, and one stale fact, are dropped alone.
$fixture = $data;
$fixture['sections'][1]['blocks'][0]['facts'][0]['source']    = 'unregistered-source';
$fixture['sections'][1]['blocks'][0]['facts'][1]['checkedAt'] = '2026-08-01';
unset( $fixture['sections'][2]['blocks'][1]['facts'][0]['source'] );
$fixture_path = use_fixture( $fixture );
$partial      = render_block();
check( false === strpos( $partial, 'data-insurance-fact="isracard"' ), 'A fact whose source is not registered must not render.' );
check( false === strpos( $partial, 'data-insurance-fact="isracard-agency"' ), 'A stale fact must not render.' );
check( false === strpos( $partial, 'data-insurance-fact="harel"' ), 'A fact without a source must not render.' );
check( false !== strpos( $partial, 'data-insurance-fact="leumi"' ) && false !== strpos( $partial, 'data-insurance-fact="migdal"' ), 'The other facts must still render.' );
assert_every_digit_sourced( $partial, 'partial data' );
unlink( $fixture_path );

// A whole section whose facts are all stale disappears with its heading.
$fixture = $data;
foreach ( $fixture['sections'][3]['blocks'] as $block_index => $block ) {
	foreach ( (array) ( $block['facts'] ?? array() ) as $fact_index => $fact ) {
		$fixture['sections'][3]['blocks'][ $block_index ]['facts'][ $fact_index ]['checkedAt'] = '2026-08-01';
	}
}
$fixture_path = use_fixture( $fixture );
$no_war       = render_block();
check( false === strpos( $no_war, 'ביטוח ביטול נסיעה עקב מלחמה' ) && false === strpos( $no_war, 'data-insurance-note="read-exclusions"' ), 'A section with no fresh fact must not print its heading or notes.' );
check( 3 === substr_count( $no_war, '<h2' ), 'The other three sections must still render.' );
unlink( $fixture_path );

// Text is escaped, never trusted.
$fixture = $data;
$fixture['sections'][1]['blocks'][0]['facts'][2]['text'] = '<script>alert(1)</script><img src=x onerror=alert(1)>';
$fixture_path = use_fixture( $fixture );
$escaped      = render_block();
check( false === strpos( $escaped, '<script>' ) && false === strpos( $escaped, '<img' ) && false !== strpos( $escaped, '&lt;script&gt;' ), 'Stored text must be escaped.' );
unlink( $fixture_path );

// Unusable files render nothing.
$test_data_path = TRA_VEL_V2_PATH . '/assets/data/insurance-facts-missing.json';
check( '' === render_block(), 'A missing data file must render nothing.' );
$fixture_path = use_fixture( '{"schema": "tra-vel-insurance-facts", "schemaVersion": 1, ' );
check( '' === render_block(), 'An unreadable data file must render nothing.' );
unlink( $fixture_path );
$fixture           = $data;
$fixture['schema'] = 'tra-vel-cost-observations';
$fixture_path      = use_fixture( $fixture );
check( '' === render_block(), 'A file with another schema must render nothing.' );
unlink( $fixture_path );
$fixture                  = $data;
$fixture['schemaVersion'] = 2;
$fixture_path             = use_fixture( $fixture );
check( '' === render_block(), 'A file with an unknown schema version must render nothing.' );
unlink( $fixture_path );
$test_data_path = '';

// Theme 1.44.4: the search-facing title belongs to /travel-insurance/ only.
$test_insurance_page = false;
check( '' === tra_vel_v2_insurance_public_title(), 'The insurance title must not apply outside /travel-insurance/.' );
check( 'Other page' === tra_vel_v2_insurance_plugin_title( 'Other page' ), 'Yoast titles of other pages must pass through unchanged.' );
check( array( 'title' => 'Other' ) === tra_vel_v2_insurance_document_title_parts( array( 'title' => 'Other' ) ), 'Core title parts of other pages must pass through unchanged.' );
$test_insurance_page = true;
$insurance_title     = tra_vel_v2_insurance_public_title();
check( 0 === strpos( $insurance_title, 'ביטוח נסיעות לחו"ל' ), 'The insurance title must open with the searched head phrase.' );
check( $insurance_title . ' | Tra-Vel' === tra_vel_v2_insurance_plugin_title( 'ביטוח נסיעות - Tra-Vel' ), 'Yoast must carry the insurance title with the site name.' );
$insurance_parts = tra_vel_v2_insurance_document_title_parts( array( 'title' => 'ביטוח נסיעות', 'site' => 'Tra-Vel' ) );
check( $insurance_title === $insurance_parts['title'] && 'Tra-Vel' === $insurance_parts['site'], 'Core title parts must carry the insurance title and keep the site name.' );
foreach ( array( 'זול', 'הצעת מחיר', 'הצעה' ) as $test_banned ) {
	check( false === strpos( $insurance_title, $test_banned ), 'The insurance title must not promise a price or a quote: ' . $test_banned );
}
$test_insurance_page = false;
foreach ( array( array( 'document_title_parts', 'tra_vel_v2_insurance_document_title_parts' ), array( 'wpseo_title', 'tra_vel_v2_insurance_plugin_title' ), array( 'wpseo_opengraph_title', 'tra_vel_v2_insurance_plugin_title' ), array( 'wpseo_twitter_title', 'tra_vel_v2_insurance_plugin_title' ) ) as $test_hook ) {
	$test_hooked = false;
	foreach ( $test_filters as $test_filter ) {
		$test_hooked = $test_hooked || ( $test_hook[0] === $test_filter[0] && $test_hook[1] === $test_filter[1] );
	}
	check( $test_hooked, 'The insurance title is not hooked to ' . $test_hook[0] . '.' );
}

if ( $test_failures ) {
	fwrite( STDERR, "Tra-Vel insurance facts runtime validation failed:\n" );
	foreach ( $test_failures as $failure ) {
		fwrite( STDERR, "- {$failure}\n" );
	}
	exit( 1 );
}

echo "Tra-Vel insurance facts runtime validation passed ({$test_checks} checks).\n";
