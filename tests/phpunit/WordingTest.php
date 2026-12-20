<?php
/**
 * The plugin's own words: the readme and the strings of src/ and assets/.
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Covers SPEC §6 Must never 8 and §13 (the text check of §12): the plugin is
 * called a layout check, and "screenshot" appears only where it says it takes none.
 */
class WordingTest extends TestCase {

	/**
	 * The layout-check sentence of SPEC F7, also the readme's opening (Must never 8).
	 */
	const LAYOUT_SENTENCE = 'This is a layout check. It compares where each part of a page sits, its size, colours and fonts, and what failed to load. It does not compare the content of images, video, maps or drawings.';

	/**
	 * Every sentence allowed to contain "screenshot": each one says the plugin does not take them.
	 */
	const NOT_SCREENSHOTS = array(
		'It is a layout comparison, not screenshots: the check reads each page in your own browser and takes no pictures.',
		'No pictures: it takes no screenshots and makes no pixel comparison.',
	);

	public function test_first_paragraph_of_the_description_calls_it_a_layout_check(): void {
		$paragraph = self::first_paragraph( self::readme(), '== Description ==' );

		$this->assertStringContainsString( self::LAYOUT_SENTENCE, $paragraph );
		$this->assertStringContainsString( 'layout comparison, not screenshots', $paragraph );
	}

	public function test_readme_says_screenshot_only_in_allowed_sentences(): void {
		$this->assertSame( array(), self::disallowed( self::sentences( self::readme() ) ) );
	}

	public function test_plugin_strings_say_screenshot_only_in_allowed_sentences(): void {
		$sentences = array();
		foreach ( self::string_literals() as $literal ) {
			$sentences = array_merge( $sentences, self::sentences( $literal ) );
		}

		$this->assertSame( array(), self::disallowed( $sentences ) );
	}

	public function test_external_services_section_says_none(): void {
		$lines = self::section_lines( self::readme(), '== External services ==' );

		$this->assertNotEmpty( $lines );
		$this->assertSame( 'None.', $lines[0] );
	}

	/**
	 * Sentences that mention screenshots and are not on the allow-list.
	 *
	 * @param string[] $sentences Sentences.
	 * @return string[]
	 */
	private static function disallowed( array $sentences ): array {
		$bad = array();
		foreach ( $sentences as $sentence ) {
			if ( false !== stripos( $sentence, 'screenshot' ) && ! in_array( $sentence, self::NOT_SCREENSHOTS, true ) ) {
				$bad[] = $sentence;
			}
		}
		return $bad;
	}

	/**
	 * Splits text into sentences on ". " and line ends, without list or heading marks.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function sentences( string $text ): array {
		$out = array();
		foreach ( preg_split( '/(?<=\.)\s+|\R+/', $text ) as $piece ) {
			$piece = trim( preg_replace( '/^\s*(?:\*|=+)\s*|\s*=+\s*$/', '', $piece ) );
			if ( '' !== $piece ) {
				$out[] = $piece;
			}
		}
		return $out;
	}

	/**
	 * The non-empty, trimmed lines of a readme section, up to the next "== " heading.
	 *
	 * @param string $readme  The readme.
	 * @param string $heading The section's heading line.
	 * @return string[]
	 */
	private static function section_lines( string $readme, string $heading ): array {
		$lines = preg_split( '/\R/', $readme );
		$start = array_search( $heading, array_map( 'trim', $lines ), true );
		if ( false === $start ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $lines, $start + 1 ) as $line ) {
			if ( str_starts_with( $line, '== ' ) ) {
				break;
			}
			if ( '' !== trim( $line ) ) {
				$out[] = trim( $line );
			}
		}
		return $out;
	}

	/**
	 * The first paragraph (up to a blank line) after a heading.
	 *
	 * @param string $readme  The readme.
	 * @param string $heading The section's heading line.
	 */
	private static function first_paragraph( string $readme, string $heading ): string {
		$at = strpos( $readme, $heading );
		if ( false === $at ) {
			return '';
		}
		$rest       = ltrim( substr( $readme, $at + strlen( $heading ) ) );
		$paragraphs = preg_split( '/\R\s*\R/', $rest, 2 );
		return trim( preg_replace( '/\s+/', ' ', $paragraphs[0] ) );
	}

	/**
	 * Every string literal in src/**\/*.php and assets/*.js.
	 *
	 * @return string[]
	 */
	private static function string_literals(): array {
		$literals = array();
		$files    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			foreach ( token_get_all( self::read( $file->getPathname() ) ) as $token ) {
				if ( is_array( $token ) && in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true ) ) {
					$literals[] = stripcslashes( trim( $token[1], '\'"' ) );
				}
			}
		}
		foreach ( glob( self::root() . '/assets/*.js' ) as $script ) {
			preg_match_all( '/\'(?:[^\'\\\\\n]|\\\\.)*\'|"(?:[^"\\\\\n]|\\\\.)*"|`(?:[^`\\\\]|\\\\.)*`/', self::read( $script ), $found );
			foreach ( $found[0] as $literal ) {
				$literals[] = stripcslashes( substr( $literal, 1, -1 ) );
			}
		}
		return $literals;
	}

	private static function readme(): string {
		return self::read( self::root() . '/readme.txt' );
	}

	/**
	 * Reads a file of this repo (a local path, never an address).
	 *
	 * @param string $path Absolute path.
	 */
	private static function read( string $path ): string {
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	private static function root(): string {
		return dirname( __DIR__, 2 );
	}
}
