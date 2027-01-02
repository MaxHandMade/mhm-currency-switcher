<?php
/**
 * What the WordPress.org listing says about the plugin, and where it says it.
 *
 * The name, the short description and the number of documentation languages
 * each live in two places. WordPress.org reads the readme, the Plugins screen
 * reads the plugin header, and nothing else compares the two.
 *
 * @package MhmCurrencySwitcher\Tests\Unit\Compliance
 */

declare(strict_types=1);

namespace MhmCurrencySwitcher\Tests\Unit\Compliance;

use MhmCurrencySwitcher\Admin\Settings;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Class ListingTextTest
 */
class ListingTextTest extends TestCase {

	/**
	 * Read a file from the repository root, with unix line ends.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	private function source( string $file ): string {
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/' . $file );
		$this->assertIsString( $source, $file . ' must be readable.' );

		return str_replace( "\r\n", "\n", $source );
	}

	/**
	 * First capture of a pattern that must match.
	 *
	 * @param string $pattern Pattern with one group.
	 * @param string $subject Text.
	 * @return string
	 */
	private function capture( string $pattern, string $subject ): string {
		$this->assertSame( 1, preg_match( $pattern, $subject, $found ), 'Nothing matches ' . $pattern );

		return trim( $found[1] );
	}

	/**
	 * Value of a plugin header field.
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	private function header( string $field ): string {
		return $this->capture( '/^ \* ' . preg_quote( $field, '/' ) . ':\s+(.+)$/m', $this->source( 'mhm-currency-switcher.php' ) );
	}

	/**
	 * The one-line description under the readme's header block.
	 *
	 * @return string
	 */
	private function short_description(): string {
		return $this->capture( '/^WC tested up to:[^\n]*\n\n([^\n]+)\n\n== Description ==$/m', $this->source( 'readme.txt' ) );
	}

	/**
	 * Versions that have an entry under a readme-style section heading.
	 *
	 * @param string $file    File name.
	 * @param string $section Section title.
	 * @return array<int, string>
	 */
	private function versions( string $file, string $section ): array {
		$body = $this->capture( '/^== ' . $section . ' ==\n(.*?)(?=^== |\z)/ms', $this->source( $file ) );
		// A heading counts only when a note follows it.
		preg_match_all( '/^= (\d+\.\d+\.\d+) =\n[^=\s]/m', $body, $found );
		$this->assertNotEmpty( $found[1], "{$file} has no versions under {$section}: the scan is broken." );

		return $found[1];
	}

	/**
	 * One name in both places; the slug and the text domain never follow it.
	 *
	 * @return void
	 */
	public function test_the_name_is_the_same_in_the_readme_and_the_plugin_header(): void {
		$name = $this->header( 'Plugin Name' );

		$this->assertSame( $name, $this->capture( '/\A=== (.+) ===\n/', $this->source( 'readme.txt' ) ) );
		$this->assertStringStartsWith( 'MHM Currency Switcher', $name );
		$this->assertStringEndsWith( 'for WooCommerce', $name, 'WordPress.org allows the trademark only in this form.' );
		$this->assertSame( 'mhm-currency-switcher', $this->header( 'Text Domain' ) );
	}

	/**
	 * WordPress.org cuts the short description at 150 characters and reads 5 tags.
	 *
	 * @return void
	 */
	public function test_short_description_and_tags_fit_the_directory_limits(): void {
		$this->assertLessThanOrEqual( 150, mb_strlen( $this->short_description() ) );

		$tags = array_map( 'trim', explode( ',', $this->capture( '/^Tags:(.+)$/m', $this->source( 'readme.txt' ) ) ) );
		$this->assertLessThanOrEqual( 5, count( $tags ) );
		$this->assertSame( $tags, array_unique( $tags ) );
	}

	/**
	 * The Plugins screen shows the beginning of the same sentence.
	 *
	 * @return void
	 */
	public function test_the_plugin_header_describes_the_plugin_in_the_same_words(): void {
		$this->assertStringStartsWith( $this->header( 'Description' ), $this->short_description() );
	}

	/**
	 * Rates are fetched on demand or on a schedule, never live.
	 *
	 * @return void
	 */
	public function test_exchange_rates_are_not_called_real_time(): void {
		foreach ( array( 'readme.txt', 'mhm-currency-switcher.php', 'composer.json', 'README.md' ) as $file ) {
			$this->assertDoesNotMatchRegularExpression( '/real[- ]time/i', $this->source( $file ), $file );
		}
	}

	/**
	 * The readme names as many documentation languages as the About tab links to.
	 *
	 * @return void
	 */
	public function test_the_readme_counts_the_documentation_languages(): void {
		$languages = ( new ReflectionClass( Settings::class ) )->getConstant( 'DOCS_LANGUAGES' );
		$this->assertIsArray( $languages );

		$words = array( 8 => 'eight', 9 => 'nine', 10 => 'ten', 11 => 'eleven', 12 => 'twelve' );
		$count = count( $languages ) + 1; // English is the site's own language.

		$this->assertArrayHasKey( $count, $words, 'Add the word for this number.' );
		$this->assertStringContainsString( 'in ' . $words[ $count ] . ' languages', $this->source( 'readme.txt' ) );
	}

	/**
	 * Every released version keeps its notes, in exactly one of the two files.
	 *
	 * @return void
	 */
	public function test_no_release_note_was_lost_between_the_readme_and_changelog_txt(): void {
		preg_match_all( '/^## \[([1-9]\d*\.\d+\.\d+)\]/m', $this->source( 'CHANGELOG.md' ), $released );
		$this->assertNotEmpty( $released[1], 'Found no releases in CHANGELOG.md: the scan is broken.' );

		$recent = $this->versions( 'readme.txt', 'Changelog' );
		$older  = $this->versions( 'changelog.txt', 'Changelog' );

		$this->assertSame( array(), array_values( array_intersect( $recent, $older ) ), 'In both files.' );
		$this->assertSame( array(), array_values( array_diff( $released[1], $recent, $older ) ), 'In neither file.' );

		// Upgrade notices exist since 2.2.0, and follow their version's notes.
		$noticed = static fn( array $versions ): array => array_values( array_filter( $versions, static fn( string $version ): bool => version_compare( $version, '2.2.0', '>=' ) ) );
		$this->assertSame( $noticed( $recent ), $this->versions( 'readme.txt', 'Upgrade Notice' ), 'readme.txt: each release note needs its upgrade notice.' );
		$this->assertSame( $noticed( $older ), $this->versions( 'changelog.txt', 'Upgrade Notice' ), 'changelog.txt: a moved release note takes its upgrade notice along.' );
		$this->assertStringContainsString( '/changelog.txt', $this->source( 'readme.txt' ), 'The readme must say where the older notes are.' );
	}
}
