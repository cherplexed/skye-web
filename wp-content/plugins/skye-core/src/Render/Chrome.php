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
	 * @param array{home:string, tagline:string, columns:list<array{title:string, links:list<array{label:string,url:string}>}>, languages:list<array{label:string,url:string}>, brands:list<string>} $d
	 */
	public static function footer( array $d ): string {
		$about = '<span class="skye-footer__logo">skyeguide</span><span>' . Html::e( $d['tagline'] ) . '</span>';
		if ( $d['brands'] ) {
			$about .= '<span>' . Html::e( sprintf( Html::t( 'Tours operated by TA Scotland (%s).' ), implode( ', ', $d['brands'] ) ) ) . '</span>';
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
		if ( $d['languages'] ) {
			$links = '';
			foreach ( $d['languages'] as $l ) {
				$links .= sprintf( '<a href="%s">%s</a>', Html::e( $l['url'] ), Html::e( $l['label'] ) );
			}
			$cols .= '<div class="skye-footer__col"><strong>' . Html::e( Html::t( 'Languages' ) ) . '</strong>' . $links . '</div>';
		}
		return '<div class="skye-footer"><div class="skye-wrap skye-footer__inner">' . $cols . '</div></div>';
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
