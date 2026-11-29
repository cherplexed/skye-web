<?php
declare(strict_types=1);

namespace Skye\Render;

use Skye\Units;

/**
 * The "Things to do" page: every activity with an operator, grouped by kind, each with what a
 * visitor asks before booking and where the facts come from (CONTRACTS.md §7). Pure: takes the
 * view built by Frontend::experiences_shortcode().
 */
final class Experiences {

	/** Order of the page, and which experience types share a heading. */
	public const GROUPS = [
		'boat'      => [ 'cruise' ],
		'wildlife'  => [ 'wildlife' ],
		'tasting'   => [ 'tasting' ],
		'water'     => [ 'kayak' ],
		'mountain'  => [ 'mountain_guide', 'adventure' ],
		'fishing'   => [ 'fishing' ],
		'guided'    => [ 'private_tour' ],
		'cycling'   => [ 'cycling' ],
		'wellbeing' => [ 'wellness', 'sport' ],
		'craft'     => [ 'craft' ],
		'ticket'    => [ 'ticket' ],
	];

	/** @return array<string, string> Heading of each group. */
	private static function group_titles(): array {
		return [
			'boat'      => Html::t( 'Boat trips' ),
			'wildlife'  => Html::t( 'Wildlife watching' ),
			'tasting'   => Html::t( 'Distilleries and tastings' ),
			'water'     => Html::t( 'Kayaking' ),
			'mountain'  => Html::t( 'Mountain guides and adventure' ),
			'fishing'   => Html::t( 'Fishing' ),
			'guided'    => Html::t( 'Private tours' ),
			'cycling'   => Html::t( 'Bike hire' ),
			'wellbeing' => Html::t( 'Sport and wellbeing' ),
			'craft'     => Html::t( 'Crafts and workshops' ),
			'ticket'    => Html::t( 'Tickets' ),
		];
	}

	/** @return array<string, string> */
	private static function language_names(): array {
		return [
			'en' => Html::t( 'English' ),
			'es' => Html::t( 'Spanish' ),
			'it' => Html::t( 'Italian' ),
			'de' => Html::t( 'German' ),
			'fr' => Html::t( 'French' ),
			'pt' => Html::t( 'Portuguese' ),
			'nl' => Html::t( 'Dutch' ),
			'zh' => Html::t( 'Chinese' ),
			'ja' => Html::t( 'Japanese' ),
		];
	}

	/** @return array<string, string> */
	private static function suitability(): array {
		return [
			'children'         => Html::t( 'Children' ),
			'stroller'         => Html::t( 'Pushchairs' ),
			'dogs'             => Html::t( 'Dogs' ),
			'reduced_mobility' => Html::t( 'Reduced mobility' ),
		];
	}

	/** Minutes as a visitor reads them: "25 min", "2 h", "1 h 30 min". */
	public static function duration( int $minutes ): string {
		if ( $minutes <= 0 ) {
			return '';
		}
		$h = intdiv( $minutes, 60 );
		$m = $minutes % 60;
		/* translators: %d: hours. */
		$hours = $h > 0 ? sprintf( Html::t( '%d h' ), $h ) : '';
		/* translators: %d: minutes. */
		$mins = $m > 0 ? sprintf( Html::t( '%d min' ), $m ) : '';
		return trim( $hours . ' ' . $mins );
	}

	public static function card( array $x, string $market ): string {
		$facts = [];
		if ( '' !== trim( (string) ( $x['provider'] ?? '' ) ) ) {
			$facts[] = [ Html::t( 'Operator' ), Html::e( (string) $x['provider'] ) ];
		}
		if ( ! empty( $x['zone_name'] ) ) {
			$facts[] = [ Html::t( 'Area' ), Html::e( (string) $x['zone_name'] ) ];
		}
		if ( ! empty( $x['departure']['title'] ) ) {
			$name    = Html::e( (string) $x['departure']['title'] );
			$facts[] = [ Html::t( 'Leaves from' ), ! empty( $x['departure']['url'] ) ? sprintf( '<a href="%s">%s</a>', Html::e( (string) $x['departure']['url'] ), $name ) : $name ];
		}
		$duration = self::duration( (int) ( $x['duration_min'] ?? 0 ) );
		if ( '' !== $duration ) {
			$facts[] = [ Html::t( 'Duration' ), Html::e( $duration ) ];
		}
		if ( isset( $x['price_from_gbp'] ) && (float) $x['price_from_gbp'] > 0 ) {
			/* translators: %s: a price. */
			$facts[] = [ Html::t( 'Price' ), Html::e( sprintf( Html::t( 'From %s' ), Units::format_money( (float) $x['price_from_gbp'], 'GBP', $market ) ) ) ];
		}
		if ( '' !== trim( (string) ( $x['season'] ?? '' ) ) ) {
			$facts[] = [ Html::t( 'Season' ), Html::e( (string) $x['season'] ) ];
		}
		$names = array_intersect_key( self::language_names(), array_flip( array_map( 'strval', (array) ( $x['languages'] ?? [] ) ) ) );
		if ( $names ) {
			$facts[] = [ Html::t( 'Languages' ), Html::e( implode( ', ', $names ) ) ];
		}
		$rows = '';
		foreach ( $facts as [ $label, $value ] ) {
			$rows .= '<div><dt>' . Html::e( $label ) . '</dt><dd>' . $value . '</dd></div>';
		}
		$chips = '';
		foreach ( array_intersect_key( self::suitability(), array_flip( array_map( 'strval', (array) ( $x['suitable_for'] ?? [] ) ) ) ) as $label ) {
			$chips .= '<li>' . Html::e( $label ) . '</li>';
		}
		$sources = '';
		foreach ( (array) ( $x['sources'] ?? [] ) as $src ) {
			if ( ! empty( $src['url'] ) && 1 === preg_match( '#^https?://#i', (string) $src['url'] ) ) {
				$sources .= ( '' !== $sources ? ' · ' : '' ) . sprintf( '<a href="%s" rel="noopener nofollow">%s</a>', Html::e( $src['url'] ), Html::e( $src['title'] ?? $src['url'] ) );
			}
		}
		$checked = 'verified' === ( $x['verification']['status'] ?? '' );
		$text    = (string) ( $x['text'] ?? '' );

		return '<article class="skye-card skye-spot skye-xp" id="' . Html::e( $x['slug'] ?? '' ) . '">'
			. '<h3>' . Html::e( $x['title'] ?? '' ) . '</h3>'
			. ( '' !== trim( (string) ( $x['summary'] ?? '' ) ) ? '<p class="skye-xp__summary">' . Html::e( $x['summary'] ) . '</p>' : '' )
			. ( '' !== $chips ? '<ul class="skye-spot__services" aria-label="' . Html::e( Html::t( 'Suitable for' ) ) . '">' . $chips . '</ul>' : '' )
			. ( '' !== $rows ? '<dl class="skye-spot__facts">' . $rows . '</dl>' : '' )
			. ( '' !== trim( $text ) ? '<div class="skye-spot__notes">' . ( function_exists( 'wp_kses_post' ) ? wp_kses_post( $text ) : $text ) . '</div>' : '' )
			. ( ! empty( $x['booking_url'] ) ? '<div class="skye-spot__links">' . sprintf( '<a class="skye-btn skye-btn--outline" href="%s" rel="noopener">%s</a>', Html::e( $x['booking_url'] ), Html::e( Html::t( 'Website and booking' ) ) ) . '</div>' : '' )
			. '<p class="skye-spot__meta">' . ( $checked ? '' : Html::e( Html::t( 'Not yet checked by our team.' ) ) . ' ' )
			. ( '' !== $sources ? Html::e( Html::t( 'Sources' ) ) . ': ' . $sources : '' ) . '</p>'
			. '</article>';
	}

	/**
	 * @param array{experiences:list<array<string,mixed>>, links?:array<string,?string>} $v
	 */
	public static function page( array $v, string $market ): string {
		$html = '';
		if ( ! empty( $v['links']['home'] ) ) {
			$html .= '<nav class="skye-breadcrumb" aria-label="' . Html::e( Html::t( 'Breadcrumb' ) ) . '">'
				. sprintf( '<a href="%s">%s</a>', Html::e( $v['links']['home'] ), Html::e( Html::t( 'Home' ) ) )
				. ' <span aria-hidden="true">›</span> <span aria-current="page">' . Html::e( Html::t( 'Things to do' ) ) . '</span></nav>';
		}
		$html .= '<header class="skye-listing__intro"><span class="skye-eyebrow">' . Html::e( Html::t( 'Beyond the viewpoints' ) ) . '</span>'
			. '<h1 class="skye-listing__title">' . Html::e( Html::t( 'Things to do on the Isle of Skye' ) ) . '</h1>'
			. '<p class="skye-listing__lead">' . Html::e( Html::t( 'Boat trips, wildlife, distilleries, kayaking, mountain guides and more: who runs each one, where it leaves from, how long it takes and what it costs when the operator says so.' ) ) . '</p></header>';

		$titles = self::group_titles();
		$index  = '';
		$body   = '';
		foreach ( self::GROUPS as $group => $types ) {
			$cards = '';
			foreach ( $v['experiences'] as $x ) {
				if ( in_array( (string) ( $x['experience_type'] ?? '' ), $types, true ) ) {
					$cards .= self::card( $x, $market );
				}
			}
			if ( '' !== $cards ) {
				$index .= sprintf( '<li><a href="#%s">%s</a></li>', Html::e( $group ), Html::e( $titles[ $group ] ) );
				$body  .= '<section class="skye-mh__section" id="' . Html::e( $group ) . '"><h2 class="skye-block__title">' . Html::e( $titles[ $group ] ) . '</h2><div class="skye-spots">' . $cards . '</div></section>';
			}
		}
		if ( '' === $body ) {
			return '<div class="skye-listing skye-mh">' . $html . '<p>' . Html::e( Html::t( 'There are no activities listed yet.' ) ) . '</p></div>';
		}
		$html .= '<nav class="skye-xp__index" aria-label="' . Html::e( Html::t( 'Kinds of activity' ) ) . '"><ul>' . $index . '</ul></nav>' . $body
			. '<p class="skye-mh__small">' . Html::e( Html::t( 'Being listed here is not a recommendation. Dates, prices and conditions change from one season to the next, and trips on the water depend on the weather: confirm with each operator before you travel.' ) ) . '</p>';

		return '<div class="skye-listing skye-mh">' . $html . '</div>';
	}
}
