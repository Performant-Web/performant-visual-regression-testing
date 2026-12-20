<?php
/**
 * The event log: one entry per finished run (CORE C6, SPEC §9).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression\Core;

/**
 * One autoload-off option, a list oldest first. Entries hold only numbers and words, never a user or an address (SPEC §13).
 */
final class Events {

	public const OPTION = 'perfvrt_log';
	public const DAYS   = 30;
	public const CAP    = 1000;

	/**
	 * Append an entry, then drop the old ones and the oldest beyond the cap.
	 *
	 * @param string               $kind `before` or `check`.
	 * @param array<string, mixed> $data Ints, strings and lists of them.
	 */
	public static function record( string $kind, array $data ): void {
		$now   = time();
		$log   = self::read();
		$log[] = array(
			't'    => $now,
			'kind' => $kind,
			'data' => $data,
		);
		$limit = $now - self::DAYS * DAY_IN_SECONDS;
		$log   = array_values(
			array_filter(
				$log,
				static function ( array $entry ) use ( $limit ): bool {
					return $entry['t'] >= $limit;
				}
			)
		);
		// Oldest first by time; the sort is stable, so equal times keep their order.
		usort(
			$log,
			static function ( array $a, array $b ): int {
				return $a['t'] <=> $b['t'];
			}
		);
		if ( count( $log ) > self::CAP ) {
			$log = array_slice( $log, -self::CAP );
		}
		update_option( self::OPTION, $log, false );
	}

	/**
	 * The newest entries, newest first.
	 *
	 * @param int $n How many at most.
	 * @return array<int, array{t: int, kind: string, data: array<string, mixed>}>
	 */
	public static function latest( int $n ): array {
		return array_slice( array_reverse( self::read() ), 0, max( 0, $n ) );
	}

	/**
	 * The stored list; a missing or broken option reads as empty.
	 *
	 * @return array<int, array{t: int, kind: string, data: array<string, mixed>}>
	 */
	private static function read(): array {
		$log = get_option( self::OPTION, array() );
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['t'], $entry['kind'] ) ) {
				$out[] = array(
					't'    => (int) $entry['t'],
					'kind' => (string) $entry['kind'],
					'data' => is_array( $entry['data'] ?? null ) ? $entry['data'] : array(),
				);
			}
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $a['t'] <=> $b['t'];
			}
		);
		return $out;
	}
}
