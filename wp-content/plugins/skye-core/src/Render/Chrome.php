<?php
declare(strict_types=1);

namespace Skye\Render;

/**
 * Site header and footer. Pure: the front end passes the links, languages and brand names.
 * No JavaScript: on small screens the navigation becomes a horizontally scrollable row and the
 * language switcher is a native <details>.
 */
final class Chrome {

	private static function logo( string $home ): string {
		return sprintf( '<a class="skye-logo" href="%s">skye<span>guide</span></a>', Html::e( $home ) );
	}

	/**
	 * The main menu, in the order a visitor decides: the product first, then what there is to see, how to
	 * string it together, what to do, where to sleep, and the practical side. A type with nothing
	 * published has no url and is left out, so the menu never leads to an empty page.
	 *
	 * @param array<string, string> $urls    Archive url of each content type that has something published.
	 * @param string                $current Content type of the page being viewed, if any.
	 * @return list<array{label:string, url:string, current:bool}>
	 */
	public static function menu( array $urls, string $current = '' ): array {
		$labels = [
			'tour'           => Html::t( 'Tours' ),
			'place'          => Html::t( 'What to see' ),
			'route'          => Html::t( 'Routes' ),
			'experience'     => Html::t( 'Things to do' ),
			'lodging'        => Html::t( 'Where to stay' ),
			'motorhome_spot' => Html::t( 'Motorhome' ),
			'guide'          => Html::t( 'Practical info' ),
		];
		$links  = [];
		foreach ( $labels as $type => $label ) {
			if ( ! empty( $urls[ $type ] ) ) {
				$links[] = [ 'label' => $label, 'url' => $urls[ $type ], 'current' => $type === $current ];
			}
		}
		return $links;
	}

	/**
	 * @param array{home:string, links:list<array{label:string,url:string,current?:bool}>, languages:list<array{code:string,label:string,url:string,active?:bool}>, cta:?array{label:string,url:string}} $d
	 */
	public static function header( array $d ): string {
		$nav = '';
		foreach ( $d['links'] as $link ) {
			$nav .= sprintf( '<a href="%s"%s>%s</a>', Html::e( $link['url'] ), ! empty( $link['current'] ) ? ' aria-current="page"' : '', Html::e( $link['label'] ) );
		}

		$lang = '';
		if ( count( $d['languages'] ) > 1 ) {
			$active = '';
			$items  = '';
			foreach ( $d['languages'] as $l ) {
				if ( ! empty( $l['active'] ) ) {
					$active = strtoupper( $l['code'] );
					continue;
				}
				$items .= sprintf( '<li><a href="%s" lang="%s" hreflang="%s">%s</a></li>', Html::e( $l['url'] ), Html::e( $l['code'] ), Html::e( $l['code'] ), Html::e( $l['label'] ) );
			}
			$lang = sprintf( '<details class="skye-lang"><summary class="skye-chip" aria-label="%s">%s</summary><ul>%s</ul></details>', Html::e( Html::t( 'Change language' ) ), Html::e( $active ), $items );
		}
		$cta = ! empty( $d['cta'] ) ? sprintf( '<a class="skye-btn skye-btn--primary" href="%s">%s</a>', Html::e( $d['cta']['url'] ), Html::e( $d['cta']['label'] ) ) : '';

		return '<div class="skye-header"><div class="skye-wrap skye-header__inner">'
			. self::logo( $d['home'] )
			. ( '' !== $nav ? '<nav class="skye-nav" aria-label="' . Html::e( Html::t( 'Main' ) ) . '">' . $nav . '</nav>' : '' )
			. '<div class="skye-header__actions">' . $lang . $cta . '</div>'
			. '</div></div>';
	}

	/**
	 * @param array{home:string, tagline:string, columns:list<array{title:string, links:list<array{label:string,url:string}>}>, languages:list<array{label:string,url:string}>, brands:list<string>, legal?:list<array{label:string,url:string}>, copyright?:string} $d
	 */
	public static function footer( array $d ): string {
		$about = '<span class="skye-footer__logo">skyeguide</span><span>' . Html::e( $d['tagline'] ) . '</span>';
		if ( $d['brands'] ) {
			$about .= '<span>' . Html::e( sprintf( Html::t( 'Tours operated by TA Scotland (%s).' ), implode( ', ', $d['brands'] ) ) ) . '</span>';
		}
		// The languages sit under the description, so the link columns fit on one row on a desktop.
		if ( $d['languages'] ) {
			$about .= '<strong class="skye-footer__sub">' . Html::e( Html::t( 'Languages' ) ) . '</strong>';
			foreach ( $d['languages'] as $l ) {
				$about .= sprintf( '<a href="%s">%s</a>', Html::e( $l['url'] ), Html::e( $l['label'] ) );
			}
		}
		$cols = '<div class="skye-footer__col">' . $about . '</div>';
		foreach ( $d['columns'] as $col ) {
			if ( ! $col['links'] ) {
				continue;
			}
			$links = '';
			foreach ( $col['links'] as $link ) {
				$links .= sprintf( '<a href="%s">%s</a>', Html::e( $link['url'] ), Html::e( $link['label'] ) );
			}
			$cols .= '<div class="skye-footer__col"><strong>' . Html::e( $col['title'] ) . '</strong>' . $links . '</div>';
		}
		$bar = '';
		foreach ( $d['legal'] ?? [] as $link ) {
			$bar .= sprintf( '<a href="%s">%s</a>', Html::e( $link['url'] ), Html::e( $link['label'] ) );
		}
		$copy = (string) ( $d['copyright'] ?? '' );
		if ( '' !== $bar || '' !== $copy ) {
			$bar = '<div class="skye-footer__bar"><div class="skye-wrap skye-footer__bar-inner">' . ( '' !== $copy ? '<span>' . Html::e( $copy ) . '</span>' : '' ) . ( '' !== $bar ? '<nav aria-label="' . Html::e( Html::t( 'Legal' ) ) . '">' . $bar . '</nav>' : '' ) . '</div></div>';
		}
		return '<div class="skye-footer"><div class="skye-wrap skye-footer__inner">' . $cols . '</div>' . $bar . '</div>';
	}

	/** @return array<string, string> Every text of the assistant's panel. */
	public static function assistant_strings(): array {
		return [
			'open'            => Html::t( 'Ask or plan your trip' ),
			'title'           => Html::t( 'Skye trip assistant' ),
			'close'           => Html::t( 'Close the assistant' ),
			'hello'           => Html::t( 'Hello. Ask me anything about visiting Skye, or tell me how many days you have and whether you will have a car, and I will draft a plan.' ),
			'placeholder'     => Html::t( 'Write your question…' ),
			'send'            => Html::t( 'Send' ),
			'thinking'        => Html::t( 'Looking it up in the guide…' ),
			'restart'         => Html::t( 'Start again' ),
			'notice'          => Html::t( 'Answers are written by an AI from the pages of this guide and can be wrong. Confirm times, prices and conditions before you rely on them. Do not write personal data.' ),
			'chip_plan'       => Html::t( 'Plan 2 days without a car' ),
			'chip_see'        => Html::t( 'What should I not miss?' ),
			'chip_tour'       => Html::t( 'What does the 3-day tour include?' ),
			'err_unavailable' => Html::t( 'The assistant is not available right now. Please try again in a few minutes.' ),
			'err_busy'        => Html::t( 'The assistant has reached its limit for today. Please try again tomorrow.' ),
			'err_too_many'    => Html::t( 'That is a lot of questions in a short time. Please wait a few minutes.' ),
			'err_invalid'     => Html::t( 'I could not read that message. Please write it again.' ),
		];
	}

	/**
	 * The assistant's shell: a button that the script turns into a conversation. Without JavaScript
	 * nothing is shown, and nothing is lost: it only reads pages the visitor can read.
	 *
	 * @param array{api:string, lang:string, page:?array<string,string>, strings:array<string,string>} $config
	 */
	public static function assistant( array $config ): string {
		$json = (string) json_encode( $config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		return sprintf( '<div class="skye-bot" data-skye-bot="%s" hidden></div>', Html::e( $json ) );
	}
}
