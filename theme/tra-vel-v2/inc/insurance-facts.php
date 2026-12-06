<?php
/**
 * Sourced insurance facts on /travel-insurance/ (theme 1.44.3).
 *
 * page-experience.php calls tra_vel_v2_insurance_facts_render() once, in the
 * insurance branch only, right under the existing insurance-quote-section.
 * Nothing else on the page changes: no title, heading, URL, canonical, robots
 * or structured data is added or touched.
 *
 * Laws for every fact this file prints:
 *
 *   1. Every fact comes from assets/data/insurance-facts.json, a dated record
 *      of what a named official source published (the Capital Market
 *      Authority circular and service index, the Knesset text of the Aviation
 *      Services Law, and the pages of the card issuers, health funds and
 *      insurers). The file is written only from the verified research file of
 *      6.12.2026.
 *   2. A fact prints with a visible link to its source and a visible check
 *      date, in the same row, item or caption. A fact whose source is not in
 *      the registry, or whose check date is older than the file's
 *      maxAgeDays, is not rendered. When no fact is left, or the file is
 *      missing or unreadable, nothing at all is rendered.
 *   3. Headings, intros, notes, captions and column names print no digits.
 *      A fact marked wordsOnly prints no digits either.
 *   4. No price, no ranking of our own, no affiliate or paid link, no form
 *      and no medical question. Outbound links are plain links.
 *   5. No structured data of any kind: these are quoted public facts, not
 *      our commercial product.
 *
 * @package TraVelV2
 */

defined( 'ABSPATH' ) || exit;

define( 'TRA_VEL_V2_INSURANCE_FACTS_DATA', '/assets/data/insurance-facts.json' );
define( 'TRA_VEL_V2_INSURANCE_FACTS_MAX_AGE_DAYS', 90 );
define( 'TRA_VEL_V2_INSURANCE_FACTS_SCHEMA_VERSION', 1 );
define( 'TRA_VEL_V2_INSURANCE_FACTS_GUIDE_PATH', '/travel-insurance-europe/' );

/**
 * Absolute path of the dated facts file.
 *
 * @return string
 */
function tra_vel_v2_insurance_facts_data_path() {
	/**
	 * Filter the facts file path for contract tests and controlled hosting.
	 *
	 * @param string $path Bundled data file path.
	 */
	return (string) apply_filters( 'tra_vel_v2_insurance_facts_path', TRA_VEL_V2_PATH . TRA_VEL_V2_INSURANCE_FACTS_DATA );
}

/**
 * The instant freshness is measured against.
 *
 * @return int Unix timestamp.
 */
function tra_vel_v2_insurance_facts_now() {
	$now = apply_filters( 'tra_vel_v2_insurance_facts_now', time() );
	return is_numeric( $now ) ? (int) $now : time();
}

/**
 * Load and decode the facts file once per request.
 *
 * @param string $path Optional explicit path.
 * @return array<string,mixed>|null Decoded data, or null when unusable.
 */
function tra_vel_v2_insurance_facts_load( $path = '' ) {
	static $cache = array();
	$path = '' !== $path ? (string) $path : tra_vel_v2_insurance_facts_data_path();
	if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
		return null;
	}
	$key = $path . '|' . (string) filemtime( $path ) . '|' . (string) filesize( $path );
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	$raw  = file_get_contents( $path ); // Bundled theme data, never a remote source.
	$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
	$ok   = is_array( $data )
		&& 'tra-vel-insurance-facts' === ( $data['schema'] ?? '' )
		&& TRA_VEL_V2_INSURANCE_FACTS_SCHEMA_VERSION === ( $data['schemaVersion'] ?? 0 )
		&& isset( $data['sources'], $data['sections'] )
		&& is_array( $data['sources'] )
		&& is_array( $data['sections'] );

	$cache[ $key ] = $ok ? $data : null;
	return $cache[ $key ];
}

/**
 * Keep only a real ISO calendar date.
 *
 * @param mixed $value Candidate.
 * @return string YYYY-MM-DD, or an empty string.
 */
function tra_vel_v2_insurance_facts_iso_date( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
		return '';
	}
	return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $value : '';
}

/**
 * An ISO date as the site prints dates, for example 6.12.2026.
 *
 * Formatted straight from the calendar string so a site timezone can never
 * move the day a source was read.
 *
 * @param string $iso YYYY-MM-DD.
 * @return string
 */
function tra_vel_v2_insurance_facts_date_label( $iso ) {
	$iso = tra_vel_v2_insurance_facts_iso_date( $iso );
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
function tra_vel_v2_insurance_facts_is_fresh( $checked, $max_days, $now ) {
	$checked = tra_vel_v2_insurance_facts_iso_date( $checked );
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
function tra_vel_v2_insurance_facts_filled( $value ) {
	return is_string( $value ) && '' !== trim( $value );
}

/**
 * Whether a value is an absolute https URL with a real host.
 *
 * @param mixed $url Candidate.
 * @return bool
 */
function tra_vel_v2_insurance_facts_is_https( $url ) {
	return is_string( $url ) && (bool) preg_match( '#^https://[a-z0-9.-]+\.[a-z]{2,}/[^\s"\'<>]*$#i', $url );
}

/**
 * Whether a text names a price or a currency amount.
 *
 * @param string $text Candidate copy.
 * @return bool
 */
function tra_vel_v2_insurance_facts_has_amount( $text ) {
	return (bool) preg_match( '/[$₪€£]|\d\s*(?:ש"ח|ש״ח|שקל|דולר|יורו)|(?:ש"ח|ש״ח)\s*\d/u', (string) $text );
}

/**
 * Tags a fact may carry, with their visible label and style.
 *
 * @return array<string,array<string,string>>
 */
function tra_vel_v2_insurance_facts_tags() {
	return array(
		'first-layer' => array(
			'label' => __( 'רובד ראשון', 'tra-vel-v2' ),
			'class' => 'is-law',
		),
		'statute'     => array(
			'label' => __( 'חוק', 'tra-vel-v2' ),
			'class' => 'is-law',
		),
		'circular'    => array(
			'label' => __( 'חוזר', 'tra-vel-v2' ),
			'class' => 'is-law',
		),
		'extension'   => array(
			'label' => __( 'הרחבה', 'tra-vel-v2' ),
			'class' => 'is-extension',
		),
	);
}

/**
 * Every reason one stored source may not be cited.
 *
 * @param mixed $source Stored source.
 * @return array<int,string> Problems, empty when the record is complete.
 */
function tra_vel_v2_insurance_facts_source_problems( $source ) {
	if ( ! is_array( $source ) ) {
		return array( 'source is not an object' );
	}
	$problems = array();
	foreach ( array( 'label', 'publisher' ) as $field ) {
		if ( ! tra_vel_v2_insurance_facts_filled( $source[ $field ] ?? null ) ) {
			$problems[] = "missing {$field}";
		}
	}
	if ( ! tra_vel_v2_insurance_facts_is_https( $source['url'] ?? null ) ) {
		$problems[] = 'missing or non https url';
	}
	return $problems;
}

/**
 * Every reason one stored fact may not be printed.
 *
 * Shared with the CI validators, so the rule that drops a fact on the page is
 * the same rule that fails the build.
 *
 * @param mixed               $fact    Stored fact.
 * @param array<string,mixed> $sources Stored source registry.
 * @param string              $kind    Block kind the fact belongs to.
 * @return array<int,string> Problems, empty when the fact is complete.
 */
function tra_vel_v2_insurance_facts_fact_problems( $fact, $sources, $kind ) {
	if ( ! is_array( $fact ) ) {
		return array( 'fact is not an object' );
	}
	$problems = array();
	if ( ! is_string( $fact['id'] ?? null ) || ! preg_match( '/^[a-z0-9-]+$/', $fact['id'] ) ) {
		$problems[] = 'id must be a lowercase slug';
	}

	$required = array( 'table' => array( 'label', 'text' ), 'list' => array( 'label', 'text' ), 'items' => array( 'label', 'text' ), 'documents' => array( 'label' ), 'matrix' => array( 'caption' ) );
	if ( ! isset( $required[ $kind ] ) ) {
		return array( "unknown block kind {$kind}" );
	}
	foreach ( $required[ $kind ] as $field ) {
		if ( ! tra_vel_v2_insurance_facts_filled( $fact[ $field ] ?? null ) ) {
			$problems[] = "missing {$field}";
		}
	}
	foreach ( array( 'amount', 'amounts', 'price', 'prices', 'currency', 'rate', 'rating', 'rank' ) as $field ) {
		if ( array_key_exists( $field, $fact ) ) {
			$problems[] = "a fact never carries a typed price or rank ({$field})";
		}
	}

	// Every visible string of the fact.
	$texts = array();
	foreach ( array( 'label', 'text', 'note', 'caption', 'locator' ) as $field ) {
		if ( isset( $fact[ $field ] ) ) {
			if ( ! is_string( $fact[ $field ] ) ) {
				$problems[] = "{$field} must be text";
				continue;
			}
			$texts[ $field ] = $fact[ $field ];
		}
	}
	if ( isset( $fact['items'] ) || 'items' === $kind ) {
		$items = isset( $fact['items'] ) && is_array( $fact['items'] ) ? $fact['items'] : array();
		if ( ! $items ) {
			$problems[] = 'missing items';
		}
		foreach ( $items as $index => $item ) {
			if ( ! tra_vel_v2_insurance_facts_filled( $item ) ) {
				$problems[] = "item {$index} must be text";
				continue;
			}
			if ( preg_match( '/\d/', $item ) ) {
				$problems[] = "item {$index} prints digits";
			}
			$texts[ "item {$index}" ] = $item;
		}
	}
	if ( 'documents' === $kind ) {
		$documents = isset( $fact['documents'] ) && is_array( $fact['documents'] ) ? $fact['documents'] : array();
		if ( ! $documents ) {
			$problems[] = 'missing documents';
		}
		foreach ( $documents as $index => $document ) {
			if ( ! is_array( $document ) || ! tra_vel_v2_insurance_facts_filled( $document['label'] ?? null ) || ! tra_vel_v2_insurance_facts_is_https( $document['url'] ?? null ) ) {
				$problems[] = "document {$index} needs a label and an https url";
				continue;
			}
			$texts[ "document {$index}" ] = $document['label'];
		}
	}
	if ( 'matrix' === $kind ) {
		$columns = isset( $fact['columns'] ) && is_array( $fact['columns'] ) ? $fact['columns'] : array();
		$rows    = isset( $fact['rows'] ) && is_array( $fact['rows'] ) ? $fact['rows'] : array();
		if ( count( $columns ) < 2 ) {
			$problems[] = 'a matrix needs a name column and at least one value column';
		}
		foreach ( $columns as $index => $column ) {
			if ( ! tra_vel_v2_insurance_facts_filled( $column ) || preg_match( '/\d/', $column ) ) {
				$problems[] = "column {$index} needs a name with no digits";
			}
		}
		if ( ! $rows ) {
			$problems[] = 'missing rows';
		}
		foreach ( $rows as $index => $row ) {
			$values = is_array( $row ) && isset( $row['values'] ) && is_array( $row['values'] ) ? $row['values'] : null;
			if ( ! is_array( $row ) || ! tra_vel_v2_insurance_facts_filled( $row['label'] ?? null ) || null === $values || count( $values ) !== count( $columns ) - 1 ) {
				$problems[] = "row {$index} needs a label and one value per column";
				continue;
			}
			foreach ( $values as $value ) {
				if ( ! is_int( $value ) || $value < 0 || $value > 100 ) {
					$problems[] = "row {$index} holds a value that is not a whole score from zero to one hundred";
					break;
				}
			}
			$texts[ "row {$index}" ] = $row['label'];
		}
	}

	foreach ( $texts as $field => $text ) {
		if ( tra_vel_v2_insurance_facts_has_amount( $text ) ) {
			$problems[] = "{$field} names a price or currency amount";
		}
		if ( false !== strpos( $text, "\u{2014}" ) || false !== strpos( $text, "\u{2013}" ) ) {
			$problems[] = "{$field} uses em or en dash punctuation";
		}
	}
	if ( ! empty( $fact['wordsOnly'] ) ) {
		foreach ( $texts as $field => $text ) {
			if ( 'locator' !== $field && preg_match( '/\d/', $text ) ) {
				$problems[] = "{$field} prints digits in a words only fact";
			}
		}
	}

	if ( isset( $fact['tag'] ) ) {
		$tags = tra_vel_v2_insurance_facts_tags();
		if ( ! is_string( $fact['tag'] ) || ! isset( $tags[ $fact['tag'] ] ) ) {
			$problems[] = 'tag must be one of ' . implode( ', ', array_keys( $tags ) );
		}
	}

	$source_keys = array();
	if ( ! tra_vel_v2_insurance_facts_filled( $fact['source'] ?? null ) ) {
		$problems[] = 'missing source';
	} else {
		$source_keys[] = $fact['source'];
	}
	if ( isset( $fact['also'] ) ) {
		if ( ! is_array( $fact['also'] ) ) {
			$problems[] = 'also must list source ids';
		} else {
			foreach ( $fact['also'] as $also ) {
				$source_keys[] = is_string( $also ) ? $also : '';
			}
		}
	}
	foreach ( $source_keys as $source_key ) {
		if ( '' === $source_key || ! is_array( $sources ) || ! isset( $sources[ $source_key ] ) ) {
			$problems[] = 'source ' . ( '' !== $source_key ? $source_key : '(empty)' ) . ' is not in the source registry';
			continue;
		}
		foreach ( tra_vel_v2_insurance_facts_source_problems( $sources[ $source_key ] ) as $problem ) {
			$problems[] = "source {$source_key}: {$problem}";
		}
	}

	if ( '' === tra_vel_v2_insurance_facts_iso_date( $fact['checkedAt'] ?? '' ) ) {
		$problems[] = 'missing checkedAt';
	}
	if ( isset( $fact['printedDate'] ) ) {
		$printed = tra_vel_v2_insurance_facts_iso_date( $fact['printedDate'] );
		if ( '' === $printed ) {
			$problems[] = 'printedDate must be an ISO date';
		} elseif ( '' !== tra_vel_v2_insurance_facts_iso_date( $fact['checkedAt'] ?? '' ) && $printed > $fact['checkedAt'] ) {
			$problems[] = 'printedDate is after checkedAt';
		}
	}
	return $problems;
}

/**
 * Every reason one stored copy string outside a fact may not be printed.
 *
 * Headings, intros, notes, titles, captions and column names carry no source
 * of their own, so they print no digits and no amount.
 *
 * @param mixed $text Candidate copy.
 * @return array<int,string> Problems, empty when the copy may print.
 */
function tra_vel_v2_insurance_facts_copy_problems( $text ) {
	if ( ! tra_vel_v2_insurance_facts_filled( $text ) ) {
		return array( 'copy must be text' );
	}
	$problems = array();
	if ( preg_match( '/\d/', $text ) ) {
		$problems[] = 'copy without a source prints digits';
	}
	if ( tra_vel_v2_insurance_facts_has_amount( $text ) ) {
		$problems[] = 'copy names a price or currency amount';
	}
	if ( false !== strpos( $text, "\u{2014}" ) || false !== strpos( $text, "\u{2013}" ) ) {
		$problems[] = 'copy uses em or en dash punctuation';
	}
	return $problems;
}

/**
 * Escape a text and isolate every number left to right, with tabular digits.
 *
 * The text is split before escaping, so an HTML entity is never mistaken for
 * a number.
 *
 * @param string $text Plain text.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_inline( $text ) {
	$parts = preg_split( '/(\d+(?:[.,:\/-]\d+)*)/u', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	$html  = '';
	foreach ( (array) $parts as $index => $part ) {
		if ( '' === $part ) {
			continue;
		}
		$html .= 1 === $index % 2
			? '<bdi class="insurance-facts-num" dir="ltr">' . esc_html( $part ) . '</bdi>'
			: esc_html( $part );
	}
	return $html;
}

/**
 * One fact's tag chip, or an empty string.
 *
 * @param array<string,mixed> $fact Stored fact.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_tag_markup( $fact ) {
	$tags = tra_vel_v2_insurance_facts_tags();
	$tag  = isset( $fact['tag'] ) && is_string( $fact['tag'] ) && isset( $tags[ $fact['tag'] ] ) ? $tags[ $fact['tag'] ] : null;
	if ( ! $tag ) {
		return '';
	}
	return '<span class="insurance-facts-tag ' . esc_attr( $tag['class'] ) . '" data-insurance-tag="' . esc_attr( $fact['tag'] ) . '">' . esc_html( $tag['label'] ) . '</span>';
}

/**
 * The check date of one fact, as printed.
 *
 * @param array<string,mixed> $fact Stored fact.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_checked_markup( $fact ) {
	return '<span class="insurance-facts-checked" data-insurance-checked>' . esc_html__( 'נבדק', 'tra-vel-v2' ) . ' ' . tra_vel_v2_insurance_facts_inline( tra_vel_v2_insurance_facts_date_label( $fact['checkedAt'] ) ) . '</span>';
}

/**
 * A plain outbound link to one registered source.
 *
 * @param array<string,mixed> $source Stored source.
 * @param string              $text   Optional link text; the source label by default.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_source_link( $source, $text = '' ) {
	$text = '' !== $text ? $text : (string) $source['label'];
	return '<a href="' . esc_url( (string) $source['url'] ) . '" data-insurance-source>' . tra_vel_v2_insurance_facts_inline( $text ) . '</a>';
}

/**
 * The source stamp of one fact: link, publisher, locator, document date and
 * our check date.
 *
 * @param array<string,mixed> $fact    Stored fact.
 * @param array<string,mixed> $sources Stored source registry.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_stamp( $fact, $sources ) {
	$source = $sources[ $fact['source'] ];
	$parts  = array();
	$first  = tra_vel_v2_insurance_facts_source_link( $source );
	if ( false === strpos( (string) $source['label'], (string) $source['publisher'] ) ) {
		$first .= ' (' . tra_vel_v2_insurance_facts_inline( $source['publisher'] ) . ')';
	}
	if ( tra_vel_v2_insurance_facts_filled( $fact['locator'] ?? null ) ) {
		$first .= ', ' . tra_vel_v2_insurance_facts_inline( $fact['locator'] );
	}
	$parts[] = $first;
	foreach ( (array) ( $fact['also'] ?? array() ) as $also ) {
		$parts[] = tra_vel_v2_insurance_facts_source_link( $sources[ $also ] );
	}
	if ( isset( $fact['printedDate'] ) ) {
		$parts[] = esc_html__( 'תאריך המסמך', 'tra-vel-v2' ) . ' ' . tra_vel_v2_insurance_facts_inline( tra_vel_v2_insurance_facts_date_label( $fact['printedDate'] ) );
	}
	$parts[] = tra_vel_v2_insurance_facts_checked_markup( $fact );
	return '<small class="insurance-facts-stamp" data-insurance-stamp>' . implode( ' · ', $parts ) . '</small>';
}

/**
 * Whether one fact may print now.
 *
 * @param mixed               $fact     Stored fact.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param string              $kind     Block kind.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return bool
 */
function tra_vel_v2_insurance_facts_printable( $fact, $sources, $kind, $max_days, $now ) {
	return ! tra_vel_v2_insurance_facts_fact_problems( $fact, $sources, $kind )
		&& tra_vel_v2_insurance_facts_is_fresh( $fact['checkedAt'], $max_days, $now );
}

/**
 * The scroll box every table sits in, so a wide table never widens the page.
 *
 * @param string $table      Table markup.
 * @param string $caption_id ID of the table caption.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_scroll( $table, $caption_id ) {
	return '<div class="insurance-facts-scroll" role="region" tabindex="0" aria-labelledby="' . esc_attr( $caption_id ) . '">' . $table . '</div>';
}

/**
 * Column headers, which print no digits.
 *
 * @param array<int,string> $columns Column names.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_thead( $columns ) {
	$cells = '';
	foreach ( $columns as $column ) {
		$cells .= '<th scope="col">' . esc_html( (string) $column ) . '</th>';
	}
	return '<thead><tr>' . $cells . '</tr></thead>';
}

/**
 * One table of facts: what, the fact, an optional status tag, source and date.
 *
 * @param array<string,mixed> $block    Stored block.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return string Safe HTML, or an empty string when no fact may print.
 */
function tra_vel_v2_insurance_facts_table_markup( $block, $sources, $max_days, $now ) {
	$columns = isset( $block['columns'] ) && is_array( $block['columns'] ) ? array_values( $block['columns'] ) : array();
	$tagged  = 4 === count( $columns );
	if ( ! in_array( count( $columns ), array( 3, 4 ), true ) || tra_vel_v2_insurance_facts_copy_problems( $block['caption'] ?? null ) ) {
		return '';
	}
	foreach ( $columns as $column ) {
		if ( tra_vel_v2_insurance_facts_copy_problems( $column ) ) {
			return '';
		}
	}
	$rows = '';
	foreach ( (array) ( $block['facts'] ?? array() ) as $fact ) {
		if ( ! tra_vel_v2_insurance_facts_printable( $fact, $sources, 'table', $max_days, $now ) ) {
			continue;
		}
		$note  = tra_vel_v2_insurance_facts_filled( $fact['note'] ?? null ) ? '<small class="insurance-facts-aside">' . tra_vel_v2_insurance_facts_inline( $fact['note'] ) . '</small>' : '';
		$rows .= '<tr data-insurance-fact="' . esc_attr( $fact['id'] ) . '">'
			. '<th scope="row">' . tra_vel_v2_insurance_facts_inline( $fact['label'] ) . '</th>'
			. '<td class="insurance-facts-text">' . tra_vel_v2_insurance_facts_inline( $fact['text'] ) . $note . '</td>'
			. ( $tagged ? '<td class="insurance-facts-status">' . tra_vel_v2_insurance_facts_tag_markup( $fact ) . '</td>' : '' )
			. '<td class="insurance-facts-source">' . tra_vel_v2_insurance_facts_stamp( $fact, $sources ) . '</td>'
			. '</tr>';
	}
	if ( '' === $rows ) {
		return '';
	}
	$caption_id = 'insurance-facts-' . sanitize_key( (string) $block['id'] ) . '-caption';
	$table      = '<table class="insurance-facts-table' . ( $tagged ? ' is-tagged' : '' ) . '" data-insurance-table="' . esc_attr( sanitize_key( (string) $block['id'] ) ) . '">'
		. '<caption id="' . esc_attr( $caption_id ) . '">' . esc_html( (string) $block['caption'] ) . '</caption>'
		. tra_vel_v2_insurance_facts_thead( $columns )
		. '<tbody>' . $rows . '</tbody>'
		. '</table>';
	return tra_vel_v2_insurance_facts_scroll( $table, $caption_id );
}

/**
 * One fact that is a list of named items, such as the permitted extensions.
 *
 * @param array<string,mixed> $block    Stored block.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return string Safe HTML, or an empty string when the fact may not print.
 */
function tra_vel_v2_insurance_facts_items_markup( $block, $sources, $max_days, $now ) {
	$fact = $block['fact'] ?? null;
	if ( ! tra_vel_v2_insurance_facts_printable( $fact, $sources, 'items', $max_days, $now ) ) {
		return '';
	}
	$tag   = isset( $fact['tag'] ) && is_string( $fact['tag'] ) ? $fact['tag'] : '';
	$items = '';
	foreach ( $fact['items'] as $item ) {
		$items .= '<li' . ( '' !== $tag ? ' data-insurance-tag="' . esc_attr( $tag ) . '"' : '' ) . '>' . esc_html( $item ) . '</li>';
	}
	return '<div class="insurance-facts-items" data-insurance-fact="' . esc_attr( $fact['id'] ) . '">'
		. '<p class="insurance-facts-items-lead">' . tra_vel_v2_insurance_facts_tag_markup( $fact ) . ' <strong>' . tra_vel_v2_insurance_facts_inline( $fact['label'] ) . '</strong> ' . tra_vel_v2_insurance_facts_inline( $fact['text'] ) . '</p>'
		. '<ul class="insurance-facts-chips">' . $items . '</ul>'
		. tra_vel_v2_insurance_facts_stamp( $fact, $sources )
		. '</div>';
}

/**
 * A list of facts, each with its own source stamp.
 *
 * @param array<string,mixed> $block    Stored block.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return string Safe HTML, or an empty string when no fact may print.
 */
function tra_vel_v2_insurance_facts_list_markup( $block, $sources, $max_days, $now ) {
	$items = '';
	foreach ( (array) ( $block['facts'] ?? array() ) as $fact ) {
		if ( ! tra_vel_v2_insurance_facts_printable( $fact, $sources, 'list', $max_days, $now ) ) {
			continue;
		}
		$tag    = tra_vel_v2_insurance_facts_tag_markup( $fact );
		$items .= '<li data-insurance-fact="' . esc_attr( $fact['id'] ) . '">'
			. '<p class="insurance-facts-item-text">' . ( '' !== $tag ? $tag . ' ' : '' ) . '<strong>' . tra_vel_v2_insurance_facts_inline( $fact['label'] ) . '.</strong> ' . tra_vel_v2_insurance_facts_inline( $fact['text'] ) . '</p>'
			. tra_vel_v2_insurance_facts_stamp( $fact, $sources )
			. '</li>';
	}
	if ( '' === $items ) {
		return '';
	}
	$title = tra_vel_v2_insurance_facts_filled( $block['title'] ?? null ) && ! tra_vel_v2_insurance_facts_copy_problems( $block['title'] ) ? '<h3>' . esc_html( $block['title'] ) . '</h3>' : '';
	return $title . '<ul class="insurance-facts-list" data-insurance-list="' . esc_attr( sanitize_key( (string) $block['id'] ) ) . '">' . $items . '</ul>';
}

/**
 * The regulator's score table, copied in the order and with the names of the
 * slide. Its caption carries the source link and the check date.
 *
 * @param array<string,mixed> $block    Stored block.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return string Safe HTML, or an empty string when the fact may not print.
 */
function tra_vel_v2_insurance_facts_matrix_markup( $block, $sources, $max_days, $now ) {
	$fact = $block['fact'] ?? null;
	if ( ! tra_vel_v2_insurance_facts_printable( $fact, $sources, 'matrix', $max_days, $now ) ) {
		return '';
	}
	$rows = '';
	foreach ( $fact['rows'] as $row ) {
		$cells = '';
		foreach ( $row['values'] as $value ) {
			$cells .= '<td>' . tra_vel_v2_insurance_facts_inline( (string) $value ) . '</td>';
		}
		$rows .= '<tr' . ( ! empty( $row['average'] ) ? ' class="is-average"' : '' ) . '><th scope="row">' . tra_vel_v2_insurance_facts_inline( $row['label'] ) . '</th>' . $cells . '</tr>';
	}
	$caption_id = 'insurance-facts-' . sanitize_key( (string) $fact['id'] ) . '-caption';
	$source     = $sources[ $fact['source'] ];
	$table      = '<table class="insurance-facts-table insurance-facts-matrix" data-insurance-fact="' . esc_attr( $fact['id'] ) . '">'
		. '<caption id="' . esc_attr( $caption_id ) . '" data-insurance-stamp>' . tra_vel_v2_insurance_facts_source_link( $source, (string) $fact['caption'] ) . ' · ' . tra_vel_v2_insurance_facts_checked_markup( $fact ) . '</caption>'
		. tra_vel_v2_insurance_facts_thead( array_values( $fact['columns'] ) )
		. '<tbody>' . $rows . '</tbody>'
		. '</table>';
	return tra_vel_v2_insurance_facts_scroll( $table, $caption_id );
}

/**
 * The insurer document table: official page, policy files and check date.
 *
 * @param array<string,mixed> $block    Stored block.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return string Safe HTML, or an empty string when no fact may print.
 */
function tra_vel_v2_insurance_facts_documents_markup( $block, $sources, $max_days, $now ) {
	$columns = isset( $block['columns'] ) && is_array( $block['columns'] ) ? array_values( $block['columns'] ) : array();
	if ( 4 !== count( $columns ) ) {
		return '';
	}
	foreach ( $columns as $column ) {
		if ( tra_vel_v2_insurance_facts_copy_problems( $column ) ) {
			return '';
		}
	}
	$rows = '';
	foreach ( (array) ( $block['facts'] ?? array() ) as $fact ) {
		if ( ! tra_vel_v2_insurance_facts_printable( $fact, $sources, 'documents', $max_days, $now ) ) {
			continue;
		}
		$documents = '';
		foreach ( $fact['documents'] as $document ) {
			$documents .= '<li><a href="' . esc_url( $document['url'] ) . '" data-insurance-document>' . tra_vel_v2_insurance_facts_inline( $document['label'] ) . '</a></li>';
		}
		$note  = tra_vel_v2_insurance_facts_filled( $fact['note'] ?? null ) ? '<small class="insurance-facts-aside">' . tra_vel_v2_insurance_facts_inline( $fact['note'] ) . '</small>' : '';
		$rows .= '<tr data-insurance-fact="' . esc_attr( $fact['id'] ) . '">'
			. '<th scope="row">' . tra_vel_v2_insurance_facts_inline( $fact['label'] ) . '</th>'
			. '<td>' . tra_vel_v2_insurance_facts_source_link( $sources[ $fact['source'] ] ) . '</td>'
			. '<td><ul class="insurance-facts-documents">' . $documents . '</ul>' . $note . '</td>'
			. '<td class="insurance-facts-source">' . tra_vel_v2_insurance_facts_checked_markup( $fact ) . '</td>'
			. '</tr>';
	}
	if ( '' === $rows ) {
		return '';
	}
	$caption_id = 'insurance-facts-' . sanitize_key( (string) $block['id'] ) . '-caption';
	$title      = tra_vel_v2_insurance_facts_filled( $block['title'] ?? null ) && ! tra_vel_v2_insurance_facts_copy_problems( $block['title'] ) ? (string) $block['title'] : '';
	$intro      = tra_vel_v2_insurance_facts_filled( $block['intro'] ?? null ) && ! tra_vel_v2_insurance_facts_copy_problems( $block['intro'] ) ? '<p class="insurance-facts-intro">' . esc_html( $block['intro'] ) . '</p>' : '';
	$table      = '<table class="insurance-facts-table insurance-facts-docs-table" data-insurance-table="' . esc_attr( sanitize_key( (string) $block['id'] ) ) . '">'
		. '<caption id="' . esc_attr( $caption_id ) . '" class="insurance-facts-visually-hidden">' . esc_html( '' !== $title ? $title : (string) $columns[2] ) . '</caption>'
		. tra_vel_v2_insurance_facts_thead( $columns )
		. '<tbody>' . $rows . '</tbody>'
		. '</table>';
	return ( '' !== $title ? '<h3>' . esc_html( $title ) . '</h3>' : '' ) . $intro . tra_vel_v2_insurance_facts_scroll( $table, $caption_id );
}

/**
 * One block of a section, or an empty string.
 *
 * @param mixed               $block    Stored block.
 * @param array<string,mixed> $sources  Stored source registry.
 * @param int                 $max_days Maximum age in days.
 * @param int                 $now      Reference instant.
 * @return array{0:string,1:bool} Markup, and whether it holds a sourced fact.
 */
function tra_vel_v2_insurance_facts_block( $block, $sources, $max_days, $now ) {
	if ( ! is_array( $block ) || ! is_string( $block['kind'] ?? null ) || ! is_string( $block['id'] ?? null ) ) {
		return array( '', false );
	}
	switch ( $block['kind'] ) {
		case 'table':
			$html = tra_vel_v2_insurance_facts_table_markup( $block, $sources, $max_days, $now );
			break;
		case 'items':
			$html = tra_vel_v2_insurance_facts_items_markup( $block, $sources, $max_days, $now );
			break;
		case 'list':
			$html = tra_vel_v2_insurance_facts_list_markup( $block, $sources, $max_days, $now );
			break;
		case 'matrix':
			$html = tra_vel_v2_insurance_facts_matrix_markup( $block, $sources, $max_days, $now );
			break;
		case 'documents':
			$html = tra_vel_v2_insurance_facts_documents_markup( $block, $sources, $max_days, $now );
			break;
		case 'note':
			$html = tra_vel_v2_insurance_facts_copy_problems( $block['text'] ?? null ) ? '' : '<p class="insurance-facts-note" data-insurance-note="' . esc_attr( sanitize_key( $block['id'] ) ) . '">' . esc_html( $block['text'] ) . '</p>';
			return array( $html, false );
		default:
			return array( '', false );
	}
	return array( $html, '' !== $html );
}

/**
 * The whole sourced block, or an empty string when nothing may print.
 *
 * @param array|null $data Optional decoded data; the bundled file by default.
 * @return string Safe HTML.
 */
function tra_vel_v2_insurance_facts_markup( $data = null ) {
	$data = is_array( $data ) ? $data : tra_vel_v2_insurance_facts_load();
	if ( ! is_array( $data ) || ! isset( $data['sources'], $data['sections'] ) || ! is_array( $data['sources'] ) || ! is_array( $data['sections'] ) ) {
		return '';
	}
	$now      = tra_vel_v2_insurance_facts_now();
	$max_days = (int) ( $data['maxAgeDays'] ?? TRA_VEL_V2_INSURANCE_FACTS_MAX_AGE_DAYS );
	$sources  = $data['sources'];
	$sections = '';

	foreach ( $data['sections'] as $section ) {
		if ( ! is_array( $section ) || ! is_string( $section['id'] ?? null ) || tra_vel_v2_insurance_facts_copy_problems( $section['heading'] ?? null ) ) {
			continue;
		}
		$body     = '';
		$has_fact = false;
		foreach ( (array) ( $section['blocks'] ?? array() ) as $block ) {
			list( $html, $sourced ) = tra_vel_v2_insurance_facts_block( $block, $sources, $max_days, $now );
			$body                  .= $html;
			$has_fact               = $has_fact || $sourced;
		}
		if ( ! $has_fact ) {
			continue;
		}
		$id        = 'insurance-facts-' . sanitize_key( $section['id'] );
		$intro     = tra_vel_v2_insurance_facts_filled( $section['intro'] ?? null ) && ! tra_vel_v2_insurance_facts_copy_problems( $section['intro'] ) ? '<p class="insurance-facts-intro">' . esc_html( $section['intro'] ) . '</p>' : '';
		$sections .= '<section class="insurance-facts-part" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-title' ) . '" data-insurance-section="' . esc_attr( sanitize_key( $section['id'] ) ) . '">'
			. '<h2 id="' . esc_attr( $id . '-title' ) . '">' . esc_html( $section['heading'] ) . '</h2>'
			. $intro
			. $body
			. '</section>';
	}
	if ( '' === $sections ) {
		return '';
	}

	$guide = '<p class="insurance-facts-guide" data-insurance-facts-guide>' . esc_html__( 'מדריך נוסף באתר:', 'tra-vel-v2' ) . ' <a href="' . esc_url( home_url( TRA_VEL_V2_INSURANCE_FACTS_GUIDE_PATH ) ) . '">' . esc_html__( 'ביטוח נסיעות לאירופה: מה לבדוק לפני רכישה', 'tra-vel-v2' ) . '</a></p>';
	$limit = '<p class="insurance-facts-boundary" data-insurance-facts-boundary>' . esc_html__( 'המידע כאן הוא מידע בלבד. הוא לא ייעוץ, לא המלצה ולא הצעת ביטוח. אנחנו לא מוכרים ביטוח, ועל הקישורים בחלק הזה אנחנו לא מקבלים עמלה. הפוליסה והמבטח הם הקובעים.', 'tra-vel-v2' ) . '</p>';

	return '<div class="insurance-facts" id="insurance-facts" data-insurance-facts><div class="page-width">'
		. $sections
		. $guide
		. $limit
		. '</div></div>';
}

/**
 * Print the sourced insurance facts block. Called once, from the insurance
 * branch of page-experience.php.
 *
 * @return void
 */
function tra_vel_v2_insurance_facts_render() {
	echo tra_vel_v2_insurance_facts_markup(); // Built from escaped parts above.
}

/**
 * Search-facing title of /travel-insurance/ (theme 1.44.4).
 *
 * Wording from the coordinator's own Google Israel search of 6.12.2026: the
 * head phrase is "ביטוח נסיעות לחו\"ל" and Google suggests "מה כולל ביטוח
 * נסיעות בסיסי". Informational only: no quote, sale or brokering promise.
 * Previous title: the WordPress page title "ביטוח נסיעות" through Yoast
 * ("ביטוח נסיעות - Tra-Vel"). Returning '' restores it.
 *
 * @return string
 */
function tra_vel_v2_insurance_public_title() {
	if ( ! is_page( 'travel-insurance' ) ) {
		return '';
	}

	return __( 'ביטוח נסיעות לחו"ל: מה כולל ביטוח בסיסי ואיך משווים', 'tra-vel-v2' );
}

/**
 * Give /travel-insurance/ its search-facing document title.
 *
 * @param array<string, string> $parts Generated document title parts.
 * @return array<string, string>
 */
function tra_vel_v2_insurance_document_title_parts( $parts ) {
	$title = tra_vel_v2_insurance_public_title();
	if ( '' !== $title ) {
		$parts['title'] = $title;
	}

	return $parts;
}
add_filter( 'document_title_parts', 'tra_vel_v2_insurance_document_title_parts', 20 );

/** Carry the same title through Yoast, which bypasses core title parts. */
function tra_vel_v2_insurance_plugin_title( $title ) {
	$insurance_title = tra_vel_v2_insurance_public_title();

	return '' !== $insurance_title ? $insurance_title . ' | Tra-Vel' : $title;
}
add_filter( 'wpseo_title', 'tra_vel_v2_insurance_plugin_title', 30 );
add_filter( 'wpseo_opengraph_title', 'tra_vel_v2_insurance_plugin_title', 30 );
add_filter( 'wpseo_twitter_title', 'tra_vel_v2_insurance_plugin_title', 30 );
