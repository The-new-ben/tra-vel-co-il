<?php
/**
 * Sourced cost tables inside destination guides (theme 1.44.0).
 *
 * The first table sits in the Thailand guide section "כמה עולה חופשה בתאילנד
 * ואיך בונים תקציב אמיתי". It is injected at render time right after that
 * section's heading, so the stored guide, its URL, title, H1 and every other
 * section stay exactly as they are.
 *
 * Laws for every number this file prints:
 *
 *   1. A number has a visible source and a visible date in the same row or
 *      the same clause, or it is not printed.
 *   2. The flight price is read live from inc/prices.php at render time. It is
 *      the same found fare the page hero shows, with its provider and the
 *      date it was found. No price is typed anywhere. When the engine holds no
 *      price the row turns into words with no digits at all.
 *   3. Every other fact comes from assets/data/cost-observations.json, a dated
 *      record of what a named source published. The source must carry an
 *      open-data or permitted licence: a source marked not-permitted is listed
 *      there only to say why it is not used, a row that points at it is never
 *      rendered, and CI fails. A row whose check date is older than the file's
 *      maxAgeDays is not rendered.
 *   4. A cost we have no licensed source for is written in words, with no
 *      digits, and a link to an existing page or section where it is checked.
 *   5. No Offer, Product or AggregateOffer vocabulary and no microdata: these
 *      are observations, not our commercial offer.
 *
 * @package TraVelV2
 */

defined( 'ABSPATH' ) || exit;

define( 'TRA_VEL_V2_COST_TABLE_DATA', '/assets/data/cost-observations.json' );
define( 'TRA_VEL_V2_COST_TABLE_MAX_AGE_DAYS', 90 );
define( 'TRA_VEL_V2_COST_TABLE_SCHEMA_VERSION', 2 );

/**
 * Licences a stored source may carry, and whether a row may use it.
 *
 * @return array<string,bool>
 */
function tra_vel_v2_cost_table_licences() {
	return array(
		'open-data'     => true,
		'permitted'     => true,
		'not-permitted' => false,
	);
}

/**
 * Absolute path of the dated observation file.
 *
 * @return string
 */
function tra_vel_v2_cost_table_data_path() {
	/**
	 * Filter the observation file path for contract tests and controlled hosting.
	 *
	 * @param string $path Bundled data file path.
	 */
	return (string) apply_filters( 'tra_vel_v2_cost_observations_path', TRA_VEL_V2_PATH . TRA_VEL_V2_COST_TABLE_DATA );
}

/**
 * The instant freshness is measured against.
 *
 * @return int Unix timestamp.
 */
function tra_vel_v2_cost_table_now() {
	$now = apply_filters( 'tra_vel_v2_cost_table_now', time() );
	return is_numeric( $now ) ? (int) $now : time();
}

/**
 * Load and decode the observation file once per request.
 *
 * @param string $path Optional explicit path.
 * @return array<string,mixed>|null Decoded data, or null when unusable.
 */
function tra_vel_v2_cost_table_load( $path = '' ) {
	static $cache = array();
	$path = '' !== $path ? (string) $path : tra_vel_v2_cost_table_data_path();
	if ( '' === $path || ! is_readable( $path ) ) {
		return null;
	}
	$key = $path . '|' . (string) filemtime( $path );
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	$raw  = file_get_contents( $path ); // Bundled theme data, never a remote source.
	$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
	$data = is_array( $data ) && 'tra-vel-cost-observations' === ( $data['schema'] ?? '' ) && TRA_VEL_V2_COST_TABLE_SCHEMA_VERSION === ( $data['schemaVersion'] ?? 0 ) ? $data : null;

	$cache[ $key ] = $data;
	return $data;
}

/**
 * Keep only a real ISO calendar date.
 *
 * @param mixed $value Candidate.
 * @return string YYYY-MM-DD, or an empty string.
 */
function tra_vel_v2_cost_table_iso_date( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
		return '';
	}
	return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $value : '';
}

/**
 * An ISO date as the site prints dates, for example 6.12.2026.
 *
 * Formatted straight from the calendar string so a site timezone can never
 * move the day the source published.
 *
 * @param string $iso YYYY-MM-DD.
 * @return string
 */
function tra_vel_v2_cost_table_date_label( $iso ) {
	$iso = tra_vel_v2_cost_table_iso_date( $iso );
	if ( '' === $iso ) {
		return '';
	}
	$parts = explode( '-', $iso );
	return (int) $parts[2] . '.' . (int) $parts[1] . '.' . (int) $parts[0];
}

/**
 * Whether a check date is recent enough to print.
 *
 * @param string $checked  YYYY-MM-DD.
 * @param int    $max_days Maximum age in days.
 * @param int    $now      Reference instant.
 * @return bool
 */
function tra_vel_v2_cost_table_is_fresh( $checked, $max_days, $now ) {
	$checked = tra_vel_v2_cost_table_iso_date( $checked );
	if ( '' === $checked ) {
		return false;
	}
	$checked_at = strtotime( $checked . ' 00:00:00 UTC' );
	if ( false === $checked_at || $checked_at > $now + DAY_IN_SECONDS ) {
		return false;
	}
	return ( $now - $checked_at ) <= max( 1, (int) $max_days ) * DAY_IN_SECONDS;
}

/**
 * Whether a value is a non empty string.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function tra_vel_v2_cost_table_filled( $value ) {
	return is_string( $value ) && '' !== trim( $value );
}

/**
 * Every reason one stored source may not be cited.
 *
 * A not-permitted source is valid as a record (it must say why and link the
 * terms that say so), but no row may use it.
 *
 * @param mixed $source Stored source.
 * @return array<int,string> Problems, empty when the record is complete.
 */
function tra_vel_v2_cost_table_source_problems( $source ) {
	if ( ! is_array( $source ) ) {
		return array( 'source is not an object' );
	}
	$problems = array();
	$licences = tra_vel_v2_cost_table_licences();
	$licence  = $source['licence'] ?? '';
	if ( ! tra_vel_v2_cost_table_filled( $source['name'] ?? null ) ) {
		$problems[] = 'missing name';
	}
	if ( ! is_string( $source['url'] ?? null ) || ! preg_match( '#^https://[a-z0-9.-]+\.[a-z]{2,}/\S*$#i', $source['url'] ) ) {
		$problems[] = 'missing or non https url';
	}
	if ( ! is_string( $licence ) || ! isset( $licences[ $licence ] ) ) {
		$problems[] = 'licence must be one of ' . implode( ', ', array_keys( $licences ) );
		return $problems;
	}
	if ( $licences[ $licence ] ) {
		if ( ! tra_vel_v2_cost_table_filled( $source['label'] ?? null ) || preg_match( '/\d/', $source['label'] ) ) {
			$problems[] = 'a usable source needs a label with no digits';
		}
		if ( ! tra_vel_v2_cost_table_filled( $source['publisher'] ?? null ) ) {
			$problems[] = 'a usable source needs its publisher';
		}
	} elseif ( ! tra_vel_v2_cost_table_filled( $source['licenceNote'] ?? null ) || ! is_string( $source['licenceUrl'] ?? null ) || 0 !== strpos( $source['licenceUrl'], 'https://' ) ) {
		$problems[] = 'a not-permitted source must say why and link the terms';
	}
	return $problems;
}

/**
 * Every reason one stored fact row may not be printed.
 *
 * Shared with the CI validator, so the rule that blocks a row on the page is
 * the same rule that fails the build. A row that points at a source marked
 * licence not-permitted is always a problem.
 *
 * @param mixed                $row     Stored fact row.
 * @param array<string,mixed>  $sources Stored source registry.
 * @return array<int,string> Problems, empty when the row is complete.
 */
function tra_vel_v2_cost_table_fact_problems( $row, $sources ) {
	if ( ! is_array( $row ) ) {
		return array( 'row is not an object' );
	}
	$problems = array();
	foreach ( array( 'id', 'label', 'text', 'source' ) as $field ) {
		if ( ! tra_vel_v2_cost_table_filled( $row[ $field ] ?? null ) ) {
			$problems[] = "missing {$field}";
		}
	}
	foreach ( array( 'label', 'text', 'note' ) as $field ) {
		if ( isset( $row[ $field ] ) && ( ! is_string( $row[ $field ] ) || preg_match( '/\d/', $row[ $field ] ) ) ) {
			$problems[] = "{$field} prints digits outside the sourced codes";
		}
	}
	foreach ( array( 'amount', 'amounts', 'price', 'prices', 'currency', 'rate' ) as $field ) {
		if ( array_key_exists( $field, $row ) ) {
			$problems[] = "a fact row never carries a typed price ({$field})";
		}
	}

	$source_key = is_string( $row['source'] ?? null ) ? $row['source'] : '';
	$source     = is_array( $sources ) && '' !== $source_key && isset( $sources[ $source_key ] ) ? $sources[ $source_key ] : null;
	$licences   = tra_vel_v2_cost_table_licences();
	if ( '' !== $source_key && null === $source ) {
		$problems[] = "source {$source_key} is not in the source registry";
	} elseif ( null !== $source ) {
		$licence = $source['licence'] ?? '';
		if ( ! is_string( $licence ) || empty( $licences[ $licence ] ) ) {
			$problems[] = "source {$source_key} is marked licence " . ( is_string( $licence ) && '' !== $licence ? $licence : 'unknown' ) . ' and may not be used on the site';
		}
		foreach ( tra_vel_v2_cost_table_source_problems( $source ) as $problem ) {
			$problems[] = "source {$source_key}: {$problem}";
		}
	}

	$from    = tra_vel_v2_cost_table_iso_date( $row['observedFrom'] ?? '' );
	$to      = tra_vel_v2_cost_table_iso_date( $row['observedTo'] ?? '' );
	$checked = tra_vel_v2_cost_table_iso_date( $row['checkedAt'] ?? '' );
	if ( '' === $from || '' === $to ) {
		$problems[] = 'missing observedFrom or observedTo';
	}
	if ( '' === $checked ) {
		$problems[] = 'missing checkedAt';
	}
	if ( '' !== $from && '' !== $to && $from > $to ) {
		$problems[] = 'observedFrom is after observedTo';
	}
	if ( '' !== $from && '' !== $checked && $from > $checked ) {
		$problems[] = 'observedFrom is after checkedAt';
	}

	$items = isset( $row['items'] ) && is_array( $row['items'] ) ? $row['items'] : array();
	if ( ! $items ) {
		$problems[] = 'missing items';
	}
	foreach ( $items as $index => $item ) {
		if ( ! is_array( $item ) || ! tra_vel_v2_cost_table_filled( $item['label'] ?? null ) || ! tra_vel_v2_cost_table_filled( $item['name'] ?? null ) || preg_match( '/\d/', $item['label'] ) ) {
			$problems[] = "item {$index} needs a name and a label with no digits";
			continue;
		}
		$codes = isset( $item['codes'] ) && is_array( $item['codes'] ) ? $item['codes'] : array();
		if ( ! $codes ) {
			$problems[] = "item {$index} has no codes";
		}
		foreach ( $codes as $code ) {
			if ( ! is_string( $code ) || ! preg_match( '/^[A-Z0-9]{2}\d{1,4}$/', $code ) ) {
				$problems[] = "item {$index} code is not a flight number";
			}
		}
	}
	return $problems;
}

/**
 * Every reason one stored word row may not be printed.
 *
 * @param mixed $row Stored unpriced row.
 * @return array<int,string> Problems, empty when the row is complete.
 */
function tra_vel_v2_cost_table_unpriced_problems( $row ) {
	if ( ! is_array( $row ) ) {
		return array( 'row is not an object' );
	}
	$problems = array();
	foreach ( array( 'id', 'label', 'text', 'linkLabel', 'url' ) as $field ) {
		if ( ! tra_vel_v2_cost_table_filled( $row[ $field ] ?? null ) ) {
			$problems[] = "missing {$field}";
			continue;
		}
		if ( 'url' !== $field && preg_match( '/\d/', $row[ $field ] ) ) {
			$problems[] = "{$field} prints digits without a source and date";
		}
	}
	$url = isset( $row['url'] ) && is_string( $row['url'] ) ? $row['url'] : '';
	if ( '' !== $url && ! tra_vel_v2_cost_table_is_site_link( $url ) ) {
		$problems[] = 'url must be a same site path or an anchor on this page';
	}
	return $problems;
}

/**
 * Whether a stored link is a same site path (with at most one simple query
 * argument) or an anchor on the same page. Never an absolute URL.
 *
 * @param mixed $url Candidate.
 * @return bool
 */
function tra_vel_v2_cost_table_is_site_link( $url ) {
	return is_string( $url ) && (bool) preg_match( '#^(?:/[a-z0-9/_-]*/(?:\?[a-z_]+=[A-Za-z0-9_-]+)?|\#[a-z0-9-]+)$#', $url );
}

/**
 * One table configuration by the guide path it belongs to.
 *
 * @param string     $guide_path Canonical site relative path.
 * @param array|null $data       Optional decoded data.
 * @return array<string,mixed>|null
 */
function tra_vel_v2_cost_table_for_path( $guide_path, $data = null ) {
	$data = is_array( $data ) ? $data : tra_vel_v2_cost_table_load();
	if ( ! is_array( $data ) || empty( $data['tables'] ) || ! is_array( $data['tables'] ) ) {
		return null;
	}
	foreach ( $data['tables'] as $table ) {
		if ( is_array( $table ) && isset( $table['guidePath'] ) && $guide_path === $table['guidePath'] ) {
			return $table;
		}
	}
	return null;
}

/**
 * The Hebrew name of the flight destination, from the single destination table.
 *
 * @param string $map_state Destination map state.
 * @return string
 */
function tra_vel_v2_cost_table_city( $map_state ) {
	if ( ! function_exists( 'tra_vel_v2_seo_opportunity_destinations' ) ) {
		return '';
	}
	$destinations = tra_vel_v2_seo_opportunity_destinations();
	return isset( $destinations[ $map_state ]['name'] ) ? (string) $destinations[ $map_state ]['name'] : '';
}

/**
 * The live flight row, read from the price engine at render time.
 *
 * @param array<string,mixed> $flight Flight configuration from the data file.
 * @return array<string,mixed> Row view. 'priced' is false when no number may print.
 */
function tra_vel_v2_cost_table_flight_view( $flight ) {
	$map_state = sanitize_key( (string) ( $flight['mapState'] ?? '' ) );
	$currency  = sanitize_key( (string) ( $flight['currency'] ?? 'ils' ) );
	$fallback  = isset( $flight['fallbackUrl'] ) ? $flight['fallbackUrl'] : '';
	$view      = array(
		'priced'       => false,
		'city'         => tra_vel_v2_cost_table_city( $map_state ),
		'fallback_url' => tra_vel_v2_cost_table_is_site_link( $fallback ) && 0 === strpos( $fallback, '/' ) ? $fallback : '/flights/',
	);
	$price = function_exists( 'tra_vel_v2_get_destination_price' ) ? tra_vel_v2_get_destination_price( $map_state, $currency ) : null;
	if ( ! is_array( $price ) || empty( $price['price'] ) || empty( $price['deep_link'] ) ) {
		return $view;
	}
	$amount  = function_exists( 'tra_vel_v2_format_found_price' ) ? tra_vel_v2_format_found_price( $price ) : '';
	$fetched = isset( $price['fetched_at'] ) ? strtotime( (string) $price['fetched_at'] ) : false;
	if ( '' === $amount || ! $fetched || strtoupper( $currency ) !== strtoupper( (string) ( $price['currency'] ?? '' ) ) ) {
		return $view;
	}
	$transfers = max( 0, (int) ( $price['transfers'] ?? 0 ) );
	if ( 0 === $transfers ) {
		$shape = __( 'בטיסה ישירה', 'tra-vel-v2' );
	} elseif ( 1 === $transfers ) {
		$shape = __( 'עם עצירה אחת', 'tra-vel-v2' );
	} else {
		$shape = __( 'עם עצירות', 'tra-vel-v2' );
	}

	return array_merge(
		$view,
		array(
			'priced'    => true,
			'amount'    => $amount,
			'date'      => wp_date( 'j.n.Y', $fetched ),
			'is_stale'  => ! empty( $price['is_stale'] ),
			'shape'     => $shape,
			'deep_link' => (string) $price['deep_link'],
		)
	);
}

/**
 * The complete view of one cost table, or null when the page has none.
 *
 * @param string     $guide_path Canonical guide path.
 * @param array|null $data       Optional decoded data.
 * @return array<string,mixed>|null
 */
function tra_vel_v2_cost_table_view( $guide_path, $data = null ) {
	$data  = is_array( $data ) ? $data : tra_vel_v2_cost_table_load();
	$table = tra_vel_v2_cost_table_for_path( $guide_path, $data );
	if ( ! $table ) {
		return null;
	}
	$now      = tra_vel_v2_cost_table_now();
	$max_days = (int) ( $data['maxAgeDays'] ?? TRA_VEL_V2_COST_TABLE_MAX_AGE_DAYS );
	$sources  = isset( $data['sources'] ) && is_array( $data['sources'] ) ? $data['sources'] : array();
	$flight   = tra_vel_v2_cost_table_flight_view( isset( $table['flight'] ) && is_array( $table['flight'] ) ? $table['flight'] : array() );

	$facts = array();
	foreach ( (array) ( $table['facts'] ?? array() ) as $row ) {
		if ( tra_vel_v2_cost_table_fact_problems( $row, $sources ) || ! tra_vel_v2_cost_table_is_fresh( $row['checkedAt'], $max_days, $now ) ) {
			continue;
		}
		$source = $sources[ $row['source'] ];
		$items  = array();
		foreach ( $row['items'] as $item ) {
			$items[] = array(
				'label' => (string) $item['label'],
				'codes' => array_values( array_map( 'strval', $item['codes'] ) ),
			);
		}
		$facts[] = array(
			'id'               => sanitize_key( (string) $row['id'] ),
			'label'            => (string) $row['label'],
			'text'             => (string) $row['text'],
			'note'             => tra_vel_v2_cost_table_filled( $row['note'] ?? null ) ? (string) $row['note'] : '',
			'items'            => $items,
			'licence'          => (string) $source['licence'],
			'source_label'     => (string) $source['label'],
			'source_publisher' => (string) $source['publisher'],
			'source_url'       => (string) $source['url'],
			'observed_from'    => tra_vel_v2_cost_table_date_label( $row['observedFrom'] ),
			'observed_to'      => tra_vel_v2_cost_table_date_label( $row['observedTo'] ),
			'checked_date'     => tra_vel_v2_cost_table_date_label( $row['checkedAt'] ),
		);
	}

	$unpriced = array();
	foreach ( (array) ( $table['unpriced'] ?? array() ) as $row ) {
		if ( tra_vel_v2_cost_table_unpriced_problems( $row ) ) {
			continue;
		}
		$unpriced[] = array(
			'id'         => sanitize_key( (string) $row['id'] ),
			'label'      => (string) $row['label'],
			'text'       => (string) $row['text'],
			'link_label' => (string) $row['linkLabel'],
			'url'        => (string) $row['url'],
		);
	}

	return array(
		'id'       => sanitize_key( (string) ( $table['id'] ?? 'cost-table' ) ),
		'title'    => (string) ( $table['title'] ?? '' ),
		'anchor'   => sanitize_key( (string) ( $table['anchor'] ?? 'costs' ) ),
		'flight'   => $flight,
		'facts'    => $facts,
		'unpriced' => $unpriced,
	);
}

/**
 * One number, isolated left to right inside the right to left text.
 *
 * @param string $text Formatted number.
 * @return string Safe HTML.
 */
function tra_vel_v2_cost_table_num( $text ) {
	return '<bdi class="cost-num" dir="ltr">' . esc_html( $text ) . '</bdi>';
}

/**
 * The opening sentence above the table: the live flight price and the date
 * it was found, or words when there is no price.
 *
 * @param array<string,mixed> $view Table view.
 * @return string Safe HTML.
 */
function tra_vel_v2_cost_table_lead_markup( $view ) {
	$flight = $view['flight'];
	$city   = '' !== $flight['city'] ? $flight['city'] : __( 'היעד', 'tra-vel-v2' );

	if ( $flight['priced'] ) {
		$clause = '<span class="cost-claim" data-cost-claim="flight">'
			. sprintf(
				/* translators: 1: destination, 2: found fare, 3: route shape, 4: price provider, 5: found date. */
				esc_html__( 'טיסה הלוך ושוב מתל אביב ל%1$s נמצאה לאחרונה ב-%2$s לאדם, %3$s (לפי %4$s, נמצא ב-%5$s).', 'tra-vel-v2' ),
				esc_html( $city ),
				tra_vel_v2_cost_table_num( $flight['amount'] ),
				esc_html( $flight['shape'] ),
				'<bdi>Travelpayouts</bdi>',
				tra_vel_v2_cost_table_num( $flight['date'] )
			)
			. '</span>';
	} else {
		$clause = '<span class="cost-claim" data-cost-claim="flight-words">'
			. sprintf(
				/* translators: %s: destination. */
				esc_html__( 'מחיר הטיסה מתל אביב ל%s תלוי בתאריכים, ולכן הוא מופיע כאן רק כשנמצא מחיר עדכני.', 'tra-vel-v2' ),
				esc_html( $city )
			)
			. '</span>';
	}

	return '<p class="cost-table-lead">' . $clause . '</p>';
}

/**
 * The footnote under the table.
 *
 * @param array<string,mixed> $view Table view.
 * @return string Safe HTML.
 */
function tra_vel_v2_cost_table_note_markup( $view ) {
	$text = $view['flight']['priced']
		? esc_html__( 'מחיר הטיסה מתעדכן אוטומטית ויכול להשתנות עד ההזמנה.', 'tra-vel-v2' )
		: esc_html__( 'מחיר הטיסה יופיע כאן אוטומטית כשנמצא מחיר עדכני.', 'tra-vel-v2' );
	return '<p class="cost-table-note">' . $text . '</p>';
}

/**
 * The item list of one fact row, such as אל על (LY081, LY083) וארקיע (IZ591).
 *
 * @param array<int,array<string,mixed>> $items Fact items.
 * @return string Safe HTML.
 */
function tra_vel_v2_cost_table_items_markup( $items ) {
	$parts = array();
	foreach ( $items as $item ) {
		$parts[] = '<strong>' . esc_html( $item['label'] ) . '</strong> (<bdi class="cost-num cost-codes" dir="ltr">' . esc_html( implode( ', ', $item['codes'] ) ) . '</bdi>)';
	}
	$last = array_pop( $parts );
	return $parts ? implode( ', ', $parts ) . ' ' . esc_html__( 'ו', 'tra-vel-v2' ) . $last : (string) $last;
}

/**
 * Render one cost table view as markup.
 *
 * @param array<string,mixed>|null $view Table view.
 * @return string Safe HTML, or an empty string.
 */
function tra_vel_v2_cost_table_markup( $view ) {
	if ( ! is_array( $view ) ) {
		return '';
	}
	$title_id = 'cost-table-' . $view['id'] . '-title';
	$flight   = $view['flight'];
	$city     = '' !== $flight['city'] ? $flight['city'] : __( 'היעד', 'tra-vel-v2' );
	$rows     = array();

	$flight_label = '<strong>' . sprintf( esc_html__( 'טיסה תל אביב ↔ %s', 'tra-vel-v2' ), esc_html( $city ) ) . '</strong>' . esc_html__( ', לאדם, הלוך ושוב', 'tra-vel-v2' );
	if ( $flight['priced'] ) {
		$found = sprintf(
			/* translators: %s: date the fare was found. */
			esc_html__( 'נמצא לאחרונה ב-%s', 'tra-vel-v2' ),
			tra_vel_v2_cost_table_num( $flight['date'] )
		) . ( $flight['is_stale'] ? esc_html__( ', ייתכן שהשתנה', 'tra-vel-v2' ) : '' );
		$rows[] = '<tr class="cost-row is-live" data-cost-row="flight" data-cost-kind="live">'
			. '<th scope="row" class="cost-cell-what">' . $flight_label . '</th>'
			. '<td class="cost-cell-found">' . tra_vel_v2_cost_table_num( $flight['amount'] ) . '</td>'
			. '<td class="cost-cell-source">'
			. '<span data-cost-source>' . esc_html__( 'מנוע המחירים של Tra-Vel', 'tra-vel-v2' ) . ' (<bdi>Travelpayouts / Aviasales</bdi>)</span>'
			. ' · <span class="cost-date" data-cost-date>' . $found . '</span>'
			. ' · <a href="' . esc_url( $flight['deep_link'] ) . '" target="_blank" rel="sponsored nofollow noopener">' . esc_html__( 'לבדוק אצל הספק', 'tra-vel-v2' ) . '</a>'
			. '</td></tr>';
	} else {
		$rows[] = '<tr class="cost-row is-unpriced" data-cost-row="flight" data-cost-kind="words">'
			. '<th scope="row" class="cost-cell-what">' . $flight_label . '</th>'
			. '<td class="cost-cell-words">' . esc_html__( 'לפי התאריכים, בלי מספר: עוד לא נמצא מחיר עדכני', 'tra-vel-v2' ) . '</td>'
			. '<td class="cost-cell-source"><a href="' . esc_url( home_url( $flight['fallback_url'] ) ) . '">' . esc_html__( 'בחרו תאריכים והשוו טיסות', 'tra-vel-v2' ) . '</a></td>'
			. '</tr>';
	}

	foreach ( $view['facts'] as $fact ) {
		$licence = 'open-data' === $fact['licence'] ? __( 'מידע פתוח', 'tra-vel-v2' ) : __( 'ברישיון', 'tra-vel-v2' );
		$dates   = sprintf(
			/* translators: 1: first day seen, 2: last day seen, 3: our check date. */
			esc_html__( 'המראות בין %1$s ל-%2$s · נבדק %3$s', 'tra-vel-v2' ),
			tra_vel_v2_cost_table_num( $fact['observed_from'] ),
			tra_vel_v2_cost_table_num( $fact['observed_to'] ),
			tra_vel_v2_cost_table_num( $fact['checked_date'] )
		);
		$rows[] = '<tr class="cost-row is-fact" data-cost-row="' . esc_attr( $fact['id'] ) . '" data-cost-kind="fact" data-cost-licence="' . esc_attr( $fact['licence'] ) . '">'
			. '<th scope="row" class="cost-cell-what">' . esc_html( $fact['label'] ) . '</th>'
			. '<td class="cost-cell-found">' . tra_vel_v2_cost_table_items_markup( $fact['items'] ) . ' ' . esc_html( $fact['text'] )
			. ( '' !== $fact['note'] ? '<small class="cost-aside">' . esc_html( $fact['note'] ) . '</small>' : '' )
			. '</td>'
			. '<td class="cost-cell-source">'
			. '<a href="' . esc_url( $fact['source_url'] ) . '" rel="external noopener" data-cost-source>' . esc_html( $fact['source_label'] ) . '</a>'
			. ' (<bdi>' . esc_html( $fact['source_publisher'] ) . '</bdi>, ' . esc_html( $licence ) . ')'
			. ' · <span class="cost-date" data-cost-date>' . $dates . '</span>'
			. '</td></tr>';
	}

	foreach ( $view['unpriced'] as $row ) {
		$url    = 0 === strpos( $row['url'], '#' ) ? $row['url'] : home_url( $row['url'] );
		$rows[] = '<tr class="cost-row is-unpriced" data-cost-row="' . esc_attr( $row['id'] ) . '" data-cost-kind="words">'
			. '<th scope="row" class="cost-cell-what">' . esc_html( $row['label'] ) . '</th>'
			. '<td class="cost-cell-words">' . esc_html( $row['text'] ) . '</td>'
			. '<td class="cost-cell-source"><a href="' . esc_url( $url ) . '">' . esc_html( $row['link_label'] ) . '</a></td>'
			. '</tr>';
	}

	return '<section class="cost-table" id="' . esc_attr( 'cost-table-' . $view['id'] ) . '" aria-labelledby="' . esc_attr( $title_id ) . '" data-cost-table="' . esc_attr( $view['id'] ) . '">'
		. '<h3 id="' . esc_attr( $title_id ) . '">' . esc_html( $view['title'] ) . '</h3>'
		. tra_vel_v2_cost_table_lead_markup( $view )
		. '<table class="cost-table-grid">'
		. '<thead><tr><th scope="col">' . esc_html__( 'מה', 'tra-vel-v2' ) . '</th><th scope="col">' . esc_html__( 'מה מצאנו', 'tra-vel-v2' ) . '</th><th scope="col">' . esc_html__( 'מקור ותאריך', 'tra-vel-v2' ) . '</th></tr></thead>'
		. '<tbody>' . implode( '', $rows ) . '</tbody>'
		. '</table>'
		. tra_vel_v2_cost_table_note_markup( $view )
		. '</section>';
}

/**
 * Insert markup right after the heading that carries one anchor ID.
 *
 * @param string $content Guide HTML.
 * @param string $anchor  Heading ID.
 * @param string $markup  Markup to insert.
 * @return string Content, unchanged when the heading is absent.
 */
function tra_vel_v2_cost_table_insert_after_heading( $content, $anchor, $markup ) {
	if ( '' === $markup || '' === $anchor ) {
		return $content;
	}
	$pattern = '#<h2\b[^>]*\bid\s*=\s*(["\'])' . preg_quote( $anchor, '#' ) . '\1[^>]*>.*?</h2>#is';
	if ( ! preg_match( $pattern, $content, $match, PREG_OFFSET_CAPTURE ) ) {
		return $content;
	}
	$end = $match[0][1] + strlen( $match[0][0] );
	return substr( $content, 0, $end ) . "\n" . $markup . "\n" . substr( $content, $end );
}

/**
 * The canonical site relative path of one post.
 *
 * @param int $post_id Post ID.
 * @return string Such as /destinations/thailand/, or an empty string.
 */
function tra_vel_v2_cost_table_post_path( $post_id ) {
	$url = (string) get_permalink( $post_id );
	if ( function_exists( 'tra_vel_v2_seo_opportunity_path_from_url' ) ) {
		return (string) tra_vel_v2_seo_opportunity_path_from_url( $url );
	}
	$path = wp_parse_url( $url, PHP_URL_PATH );
	return is_string( $path ) ? '/' . trim( $path, '/' ) . '/' : '';
}

/**
 * Add the cost table that belongs to one guide post, if it has one.
 *
 * @param string $content Guide HTML.
 * @param int    $post_id Guide post ID.
 * @return string Content with the table under its heading, or unchanged.
 */
function tra_vel_v2_cost_table_apply( $content, $post_id ) {
	if ( false !== strpos( $content, 'data-cost-table=' ) ) {
		return $content;
	}
	$view = tra_vel_v2_cost_table_view( tra_vel_v2_cost_table_post_path( $post_id ) );
	if ( ! $view ) {
		return $content;
	}
	return tra_vel_v2_cost_table_insert_after_heading( $content, $view['anchor'], tra_vel_v2_cost_table_markup( $view ) );
}

/**
 * Add the sourced cost table to the guide that owns one.
 *
 * Runs after wpautop and shortcodes so the table markup arrives unaltered,
 * only for the main destination guide in the loop, and only once. The
 * destination template asks for an excerpt inside the loop before it prints
 * the body, and WordPress builds that excerpt through the_content; that pass
 * is skipped so it can neither carry the table nor use up the single render.
 * SEO plugins that read the_content outside the loop never see the table, and
 * the publication contract keeps reading stored content, so indexability is
 * unaffected.
 *
 * @param string $content Rendered post content.
 * @return string
 */
function tra_vel_v2_cost_table_filter_content( $content ) {
	static $done = false;
	if ( $done || ! is_string( $content ) || is_admin() || is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( function_exists( 'doing_filter' ) && ( doing_filter( 'get_the_excerpt' ) || doing_filter( 'wp_trim_excerpt' ) ) ) {
		return $content;
	}
	$post_id = (int) get_the_ID();
	if ( ! $post_id || $post_id !== (int) get_queried_object_id() || ! function_exists( 'tra_vel_v2_is_destination_guide' ) || ! tra_vel_v2_is_destination_guide( $post_id ) ) {
		return $content;
	}
	$updated = tra_vel_v2_cost_table_apply( $content, $post_id );
	if ( $updated !== $content ) {
		$done = true;
	}
	return $updated;
}
add_filter( 'the_content', 'tra_vel_v2_cost_table_filter_content', 20 );
