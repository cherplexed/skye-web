<?php
declare(strict_types=1);

namespace Skye\Bot;

use Skye\Api;
use Skye\Lang;
use Skye\PostTypes;
use Skye\Taxonomies;
use Skye\Text;
use Skye\Units;

/**
 * What the assistant can read: everything published on this site, in the language of the
 * conversation, taken from the same serializers the API uses. Nothing else: no drafts, no
 * internal fields, no network.
 */
final class Knowledge {

	/** How long the index of a language is kept before it is rebuilt. */
	private const CACHE = 900;
	/** Keys that mean nothing to a reader, or that are not for the public. */
	private const DROP = [ 'id', 'uuid', 'image', 'gallery', 'html', '_links', '_checkout', '_loopback', 'commission_pct', 'photo_credit', 'location', 'parking_location', 'verification', 'audioguide', 'price_from', 'price_stale', 'next_available', 'bokun_product_id', 'booking_widget' ];

	public static function register(): void {
		// A change to any item is seen by the assistant at once.
		add_action( 'save_post', [ self::class, 'forget' ] );
		add_action( 'deleted_post', [ self::class, 'forget' ] );
	}

	public static function forget(): void {
		foreach ( Lang::codes() ?: [ Lang::default() ] as $code ) {
			delete_transient( 'skye_bot_index_' . $code );
		}
	}

	/** One line per item: the index the model always has in front of it. */
	public static function catalogue( string $lang ): string {
		$lines = [];
		foreach ( self::index( $lang ) as $e ) {
			$lines[] = implode( ' | ', [ $e['type'] . '/' . $e['slug'], $e['title'], $e['zone'], $e['kind'], $e['summary'], $e['url'] ] );
		}
		return implode( "\n", $lines );
	}

	/** The full record of one item, or null. @return array<string, mixed>|null */
	public static function details( string $type, string $slug, string $lang ): ?array {
		return self::find( self::index( $lang ), $type, $slug );
	}

	/**
	 * The record of an item by its slug, or by the slug its address has in the visitor's language: the
	 * model sees both and often asks with the translated one, which used to cost it a second round.
	 *
	 * @param list<array<string, mixed>> $index
	 */
	public static function find( array $index, string $type, string $slug ): ?array {
		$slug = strtolower( trim( $slug, " /#\t\n" ) );
		foreach ( $index as $e ) {
			if ( $e['type'] === $type && $e['slug'] === $slug ) {
				return $e['record'];
			}
		}
		foreach ( $index as $e ) {
			$url  = (string) ( $e['url'] ?? '' );
			$tail = str_contains( $url, '#' ) ? substr( $url, (int) strrpos( $url, '#' ) + 1 ) : basename( rtrim( (string) preg_replace( '#[?].*$#', '', $url ), '/' ) );
			if ( $e['type'] === $type && '' !== $slug && strtolower( $tail ) === $slug ) {
				return $e['record'];
			}
		}
		return null;
	}

	/**
	 * Items whose text contains every word of the query, best first, each with the passage around the first match.
	 *
	 * @return list<array{type:string, slug:string, title:string, url:string, extract:string}>
	 */
	public static function search( string $query, string $lang, int $limit = 6 ): array {
		$words = array_values( array_filter( preg_split( '/[^\p{L}\p{N}]+/u', self::fold( $query ) ) ?: [], static fn( string $w ) => mb_strlen( $w ) >= 3 ) );
		if ( ! $words ) {
			return [];
		}
		$hits = [];
		foreach ( self::index( $lang ) as $e ) {
			$folded = self::fold( $e['text'] );
			$score  = 0;
			foreach ( $words as $w ) {
				$n = substr_count( $folded, $w );
				if ( 0 === $n ) {
					continue 2;
				}
				$score += $n + ( str_contains( self::fold( $e['title'] ), $w ) ? 5 : 0 );
			}
			$at     = max( 0, (int) mb_strpos( $folded, $words[0] ) - 140 );
			$hits[] = [ 'score' => $score, 'type' => $e['type'], 'slug' => $e['slug'], 'title' => $e['title'], 'url' => $e['url'], 'extract' => trim( mb_substr( $e['text'], $at, 420 ) ) ];
		}
		usort( $hits, static fn( array $a, array $b ) => $b['score'] <=> $a['score'] );
		return array_map( static fn( array $h ) => array_diff_key( $h, [ 'score' => 1 ] ), array_slice( $hits, 0, $limit ) );
	}

	/** Lower case without accents, so "cuillin" finds "Cuillín" and "garrapatas" finds "Garrapatas". */
	public static function fold( string $s ): string {
		$s = mb_strtolower( $s );
		return strtr( $s, [ 'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c' ] );
	}

	/** Removes what a reader has no use for, at any depth, and empty values with it. */
	public static function prune( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return is_string( $value ) ? self::plain( $value ) : $value;
		}
		$out = [];
		foreach ( $value as $k => $v ) {
			if ( is_string( $k ) && in_array( $k, self::DROP, true ) ) {
				continue;
			}
			$v = self::prune( $v );
			if ( null === $v || '' === $v || [] === $v ) {
				continue;
			}
			$out[ $k ] = $v;
		}
		return $out;
	}

	/** Text without markup or entities, on one line per paragraph. */
	public static function plain( string $s ): string {
		$s = (string) preg_replace( '#</(p|li|h[1-6]|div)>|<br\s*/?>#i', "\n", $s );
		$s = html_entity_decode( strip_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( [ '/[ \t]+/', '/\n\s*\n+/' ], [ ' ', "\n" ], $s ) );
	}

	/** Every string of a record, joined: the text that is searched. */
	public static function flatten( mixed $value ): string {
		if ( is_array( $value ) ) {
			return implode( ' · ', array_filter( array_map( [ self::class, 'flatten' ], $value ), static fn( string $s ) => '' !== $s ) );
		}
		return is_string( $value ) && ! preg_match( '#^https?://#', $value ) ? $value : '';
	}

	/**
	 * @return list<array{type:string, slug:string, title:string, zone:string, kind:string, summary:string, url:string, text:string, record:array<string,mixed>}>
	 */
	public static function index( string $lang ): array {
		$lang   = in_array( $lang, Lang::codes() ?: [ Lang::default() ], true ) ? $lang : Lang::default();
		$cached = get_transient( 'skye_bot_index_' . $lang );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$before = Lang::current();
		Lang::switch( $lang );
		$market = Units::market_for_lang( $lang );
		$index  = [];
		foreach ( Service::TYPES as $type ) {
			foreach ( get_posts( [ 'post_type' => $type, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 400, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
				$item = PostTypes::PLACE === $type ? Api\Places::item( $post, $lang, $market ) : Api\Collection::item( $post, $market, true );
				$url  = PostTypes::MOTORHOME === $type || PostTypes::EXPERIENCE === $type
					? (string) get_post_type_archive_link( $type ) . '#' . Lang::slug( $post )
					: (string) get_permalink( $post );
				$terms  = get_the_terms( $post, Taxonomies::ZONE );
				$record = (array) self::prune( $item );
				unset( $record['slug'], $record['offer']['currency'] );
				$text = self::plain( (string) $post->post_content );
				if ( '' !== $text && empty( $record['content'] ) && empty( $record['description'] ) ) {
					$record['text'] = $text;
				}
				$record['url'] = $url;
				$kind          = $item['experience_type'] ?? $item['spot_type'] ?? $item['route_type'] ?? ( isset( $item['categories'] ) && is_array( $item['categories'] ) ? implode( ', ', array_map( static fn( $c ) => is_array( $c ) ? (string) ( $c['slug'] ?? '' ) : (string) $c, $item['categories'] ) ) : '' );
				if ( isset( $item['days_count'] ) && (int) $item['days_count'] > 0 ) {
					$kind = trim( $kind . ' ' . (int) $item['days_count'] . ' days' );
				}
				$title   = Text::title( $post );
				$index[] = [
					'type'    => $type,
					'slug'    => Lang::slug( $post ),
					'title'   => $title,
					'zone'    => is_array( $terms ) && $terms ? Text::plain( $terms[0]->name ) : '',
					'kind'    => (string) $kind,
					'summary' => self::plain( (string) ( $item['summary'] ?? $post->post_excerpt ) ),
					'url'     => $url,
					'text'    => $title . ' · ' . self::flatten( $record ),
					'record'  => $record,
				];
			}
		}
		Lang::switch( $before );
		set_transient( 'skye_bot_index_' . $lang, $index, self::CACHE );
		return $index;
	}
}
