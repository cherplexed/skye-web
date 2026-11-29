<?php
declare(strict_types=1);

namespace Skye\Render;

/**
 * The assistant's answer as HTML. The model writes plain text with a little markdown; nothing it
 * writes is trusted: everything is escaped first, and only bold, lists and links to http(s)
 * addresses are turned back into markup. Links to this site stay in the tab; others open apart.
 */
final class BotReply {

	public static function html( string $text, string $home_host = '' ): string {
		$text = str_replace( [ "\r\n", "\r" ], "\n", trim( $text ) );
		$out  = '';
		$list = '';
		$para = [];
		$flush = static function () use ( &$out, &$list, &$para, $home_host ): void {
			if ( $para ) {
				$out .= '<p>' . implode( '<br>', array_map( static fn( string $l ) => self::inline( $l, $home_host ), $para ) ) . '</p>';
				$para = [];
			}
			if ( '' !== $list ) {
				$out .= '<ul>' . $list . '</ul>';
				$list = '';
			}
		};
		foreach ( explode( "\n", $text ) as $line ) {
			$line = rtrim( $line );
			if ( '' === trim( $line ) ) {
				$flush();
			} elseif ( 1 === preg_match( '/^\s*(?:[-*•]|\d{1,2}[.)])\s+(.*)$/u', $line, $m ) ) {
				if ( $para ) {
					$out .= '<p>' . implode( '<br>', array_map( static fn( string $l ) => self::inline( $l, $home_host ), $para ) ) . '</p>';
					$para = [];
				}
				$list .= '<li>' . self::inline( $m[1], $home_host ) . '</li>';
			} else {
				if ( '' !== $list ) {
					$out .= '<ul>' . $list . '</ul>';
					$list = '';
				}
				// A heading, if the model writes one anyway, is just an emphasised line.
				$para[] = 1 === preg_match( '/^#{1,6}\s+(.*)$/', $line, $h ) ? '**' . trim( $h[1], " *\t" ) . '**' : $line;
			}
		}
		$flush();
		return $out;
	}

	private static function inline( string $line, string $home_host ): string {
		$safe = Html::e( $line );
		$safe = (string) preg_replace_callback(
			'/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s()<>"]{1,500})\)/',
			static function ( array $m ) use ( $home_host ): string {
				$host = strtolower( (string) parse_url( html_entity_decode( $m[2], ENT_QUOTES ), PHP_URL_HOST ) );
				$own  = '' !== $home_host && $host === strtolower( $home_host );
				return sprintf( '<a href="%s"%s>%s</a>', $m[2], $own ? '' : ' target="_blank" rel="noopener nofollow"', $m[1] );
			},
			$safe
		);
		return (string) preg_replace( '/\*\*([^*\n]{1,300})\*\*/', '<strong>$1</strong>', $safe );
	}
}
