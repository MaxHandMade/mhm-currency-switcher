<?php
/**
 * WordPress.org truncates long readme sections; nothing in the build noticed.
 *
 * The WordPress.org readme parser (the same class Plugin Check ships,
 * `WordPress\Plugin_Check\Lib\Readme\Parser`) folds every section it does not
 * know ("Known limits", "External services", "Source code", ...) into
 * Description, then cuts each section at a word budget: 2500 for Description,
 * 5000 for Changelog and FAQ. What is cut never reaches the plugin page.
 *
 * 2.4.0's first readme added a 1,024-word "For developers" section and took
 * Description plus the folded sections from 2,264 to 3,288 words: the plugin
 * page would have lost "Source code" and most of "External services". CI was
 * green; only Plugin Check on the release ZIP said "truncated". The section
 * moved into the FAQ, and this test now holds every budget.
 *
 * The section walk and the word count mirror the parser's own code
 * (`parse_readme_contents()` and `trim_length( ..., 'words' )`): a section is
 * kept whole while `preg_split( '/(\s+)/u', ..., PREG_SPLIT_DELIM_CAPTURE )`
 * yields fewer than twice the budget pieces.
 *
 * @package MhmCurrencySwitcher\Tests\Unit\Compliance
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit\Compliance;

use PHPUnit\Framework\TestCase;

/**
 * Class ReadmeLengthBudgetTest
 */
class ReadmeLengthBudgetTest extends TestCase {

	/**
	 * Budgets from the parser's `$maximum_field_lengths` (words).
	 */
	private const BUDGET = array(
		'description' => 2500,
		'faq'         => 5000,
		'changelog'   => 5000,
	);

	private const KNOWN = array( 'description', 'installation', 'faq', 'screenshots', 'changelog', 'upgrade_notice' );

	private const ALIAS = array(
		'frequently_asked_questions' => 'faq',
		'change_log'                 => 'changelog',
		'screenshot'                 => 'screenshots',
	);

	/**
	 * Sections as the parser assembles them, unknown ones folded into Description.
	 *
	 * @param string $readme Readme text.
	 * @return array<string,string>
	 */
	public static function sections( string $readme ): array {
		$lines    = preg_split( '/\r\n|\r|\n/', $readme );
		$sections = array_fill_keys( array_merge( self::KNOWN, array( 'other_notes' ) ), '' );
		$current  = '';
		$name     = '';
		$started  = false;

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );

			// The parser has already consumed the "=== Name ===" title and the header block.
			if ( ! $started ) {
				if ( 0 === strpos( $trimmed, '==' ) && 0 !== strpos( $trimmed, '===' ) ) {
					$started = true;
				} else {
					continue;
				}
			}

			if ( '' === $trimmed ) {
				$current .= "\n";
				continue;
			}

			if ( '=' === $trimmed[0] && isset( $trimmed[1] ) && '=' === $trimmed[1] ) {
				if ( '' !== $name ) {
					$sections[ $name ] .= trim( $current );
				}
				$current = '';
				$title   = trim( $line, "#= \t" );
				$name    = strtolower( str_replace( ' ', '_', $title ) );
				$name    = self::ALIAS[ $name ] ?? $name;
				if ( ! in_array( $name, self::KNOWN, true ) ) {
					$current .= '<h3>' . $title . '</h3>';
					$name     = 'other_notes';
				}
				continue;
			}

			$current .= $line . "\n";
		}
		if ( '' !== $name ) {
			$sections[ $name ] .= trim( $current );
		}

		if ( '' !== $sections['other_notes'] ) {
			$sections['description'] .= "\n" . $sections['other_notes'];
		}
		unset( $sections['other_notes'] );

		return $sections;
	}

	/**
	 * The parser's measure: pieces of a whitespace split that keeps the whitespace.
	 *
	 * @param string $text Section text.
	 * @return int
	 */
	public static function pieces( string $text ): int {
		return count( preg_split( '/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE ) );
	}

	/**
	 * Every section the parser trims fits its budget.
	 *
	 * @return void
	 */
	public function test_no_readme_section_is_truncated_on_wordpress_org(): void {
		$readme = file_get_contents( dirname( __DIR__, 3 ) . '/readme.txt' );
		$this->assertIsString( $readme );

		$sections = self::sections( $readme );

		$this->assertStringContainsString( '<h3>External services</h3>', $sections['description'], 'The section walk lost the folded sections: the measure below would be empty.' );
		$this->assertStringContainsString( 'mhmcs_convert', $sections['faq'], 'The FAQ was not found: the measure below would be empty.' );

		foreach ( self::BUDGET as $section => $words ) {
			$this->assertLessThan(
				$words * 2,
				self::pieces( $sections[ $section ] ),
				sprintf(
					'readme.txt "%1$s" is %2$d words; WordPress.org cuts it at %3$d and the rest never reaches the plugin page. %4$s',
					$section,
					intdiv( self::pieces( $sections[ $section ] ) + 1, 2 ),
					$words,
					'description' === $section ? 'Description also carries every section WordPress.org does not know (Known limits, External services, Source code): move text into the FAQ or shorten it.' : 'Shorten it (older changelog entries can move to CHANGELOG.md).'
				)
			);
		}
	}
}
