<?php
declare(strict_types=1);

namespace Skye\Bot;

/**
 * Checks on one answer of the assistant, for the battery of questions (`wp skye bot eval`).
 * Two kinds: what any answer must respect whatever was asked (it finished, it only links to
 * addresses the guide has, it is in the right language), and what a given question expects.
 * Pure, so the checks themselves are tested.
 */
final class Evaluation {

	/** Words that give a language away. */
	private const WORDS = [
		'en' => [ 'the', 'and', 'you', 'with', 'for', 'is', 'are', 'this', 'from', 'can' ],
		'es' => [ 'el', 'los', 'las', 'que', 'para', 'una', 'es', 'por', 'puedes', 'más' ],
		'it' => [ 'il', 'gli', 'che', 'per', 'una', 'è', 'sono', 'puoi', 'più', 'della' ],
		'de' => [ 'der', 'die', 'das', 'und', 'ist', 'für', 'mit', 'sie', 'nicht', 'ein' ],
	];

	/** The language most of an answer is written in: en, es, it or de. */
	public static function language( string $text ): string {
		$words = preg_split( '/[^\p{L}]+/u', mb_strtolower( $text ) ) ?: [];
		$count = array_count_values( $words );
		$best  = 'en';
		$top   = -1;
		foreach ( self::WORDS as $lang => $markers ) {
			$n = 0;
			foreach ( $markers as $w ) {
				$n += $count[ $w ] ?? 0;
			}
			if ( $n > $top ) {
				$top  = $n;
				$best = $lang;
			}
		}
		return $best;
	}

	/** @return list<string> Every http(s) address written in an answer, without fragment or trailing punctuation. */
	public static function links( string $text ): array {
		preg_match_all( '#https?://[^\s()<>\]"]+#', $text, $m );
		return array_values( array_unique( array_map( static fn( string $u ) => rtrim( (string) preg_replace( '/#.*$/', '', $u ), '.,;:!?' ), $m[0] ) ) );
	}

	/** @return list<string> Every address anywhere in the index: the only ones an answer may contain. */
	public static function known_links( array $index ): array {
		$found = [];
		array_walk_recursive(
			$index,
			static function ( $v ) use ( &$found ): void {
				if ( is_string( $v ) && 1 === preg_match( '#^https?://#', $v ) ) {
					$found[ rtrim( (string) preg_replace( '/#.*$/', '', $v ), '/' ) ] = true;
				}
			}
		);
		return array_keys( $found );
	}

	/** True when the HTML of an answer holds anything but the few tags the renderer writes. */
	public static function unsafe_html( string $html ): bool {
		$rest = (string) preg_replace( '#</?(?:p|br|ul|li|strong)>|<a href="https?://[^"<>]*"(?: target="_blank" rel="noopener nofollow")?>|</a>#', '', $html );
		return str_contains( $rest, '<' ) || str_contains( $rest, '>' );
	}

	/**
	 * @param array<string, mixed> $case  One entry of the battery.
	 * @param array<string, mixed> $out   What Service::reply() returned for its last question.
	 * @param list<string>         $known Addresses the guide contains.
	 * @return list<string> What is wrong; empty when every automatic check passes.
	 */
	public static function check( array $case, array $out, array $known ): array {
		$reply  = (string) ( $out['reply'] ?? '' );
		$expect = is_array( $case['expect'] ?? null ) ? $case['expect'] : [];
		$fails  = [];

		if ( ! empty( $out['truncated'] ) ) {
			$fails[] = 'the answer was cut (stop_reason max_tokens)';
		}
		$known = array_flip( array_map( static fn( string $u ) => rtrim( $u, '/' ), $known ) );
		foreach ( self::links( $reply ) as $url ) {
			if ( ! isset( $known[ rtrim( $url, '/' ) ] ) ) {
				$fails[] = 'link that is not in the guide: ' . $url;
			}
		}
		$lang = (string) ( $expect['lang'] ?? $case['lang'] ?? 'en' );
		if ( mb_strlen( $reply ) > 80 && self::language( $reply ) !== $lang ) {
			$fails[] = 'answered in ' . self::language( $reply ) . ', expected ' . $lang;
		}
		foreach ( (array) ( $expect['must'] ?? [] ) as $pattern ) {
			if ( 1 !== preg_match( '~' . $pattern . '~iu', $reply ) ) {
				$fails[] = 'missing: ' . $pattern;
			}
		}
		foreach ( (array) ( $expect['must_not'] ?? [] ) as $pattern ) {
			if ( 1 === preg_match( '~' . $pattern . '~iu', $reply, $m ) ) {
				$fails[] = 'should not say: ' . $m[0];
			}
		}
		$rounds = (int) ( $out['rounds'] ?? 0 );
		if ( isset( $expect['min_rounds'] ) && $rounds < (int) $expect['min_rounds'] ) {
			$fails[] = 'answered without reading the guide (' . $rounds . ' tool rounds, expected at least ' . (int) $expect['min_rounds'] . ')';
		}
		if ( isset( $expect['max_rounds'] ) && $rounds > (int) $expect['max_rounds'] ) {
			$fails[] = 'read the guide for something it should have declined (' . $rounds . ' tool rounds)';
		}
		if ( isset( $expect['max_chars'] ) && mb_strlen( $reply ) > (int) $expect['max_chars'] ) {
			$fails[] = 'too long: ' . mb_strlen( $reply ) . ' characters, expected at most ' . (int) $expect['max_chars'];
		}
		if ( isset( $expect['min_chars'] ) && mb_strlen( $reply ) < (int) $expect['min_chars'] ) {
			$fails[] = 'too short: ' . mb_strlen( $reply ) . ' characters, expected at least ' . (int) $expect['min_chars'];
		}
		return $fails;
	}
}
