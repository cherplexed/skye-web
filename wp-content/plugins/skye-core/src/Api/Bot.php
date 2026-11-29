<?php
declare(strict_types=1);

namespace Skye\Api;

use Skye\Bot\Anthropic;
use Skye\Bot\BotException;
use Skye\Bot\Knowledge;
use Skye\Bot\Service;
use Skye\Config;
use Skye\Render\BotReply;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST face of the trip assistant: POST /skye/v1/bot/message.
 * Open to visitors and paid per use, so it is rationed: a few messages per address every ten
 * minutes and a ceiling for the whole site each day. Nothing a visitor writes is stored.
 */
final class Bot {

	/** Messages one address may send in ten minutes, and all addresses in a day unless BOT_DAILY_LIMIT says otherwise. */
	private const PER_VISITOR = 15;
	private const PER_DAY     = 400;

	/** A key is configured: the page can offer the assistant. */
	public static function enabled(): bool {
		return '' !== Config::get( 'ANTHROPIC_API_KEY' );
	}

	public static function service(): ?Service {
		$claude = Anthropic::from_config();
		return $claude ? new Service( $claude, [ Knowledge::class, 'catalogue' ], [ Knowledge::class, 'details' ], [ Knowledge::class, 'search' ] ) : null;
	}

	public static function routes( string $ns ): void {
		register_rest_route( $ns, '/bot/message', [ 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => [ self::class, 'message' ] ] );
	}

	public static function message( WP_REST_Request $r ): WP_REST_Response {
		$service = self::service();
		if ( ! $service ) {
			return self::error( 'unavailable', 503 );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		$mine  = 'skye_bot_rate_' . md5( $ip );
		$today = 'skye_bot_day_' . gmdate( 'Ymd' );
		$limit = (int) Config::get( 'BOT_DAILY_LIMIT' );
		if ( (int) get_transient( $mine ) >= self::PER_VISITOR ) {
			return self::error( 'too_many', 429 );
		}
		if ( (int) get_transient( $today ) >= ( $limit > 0 ? $limit : self::PER_DAY ) ) {
			return self::error( 'busy', 429 );
		}
		set_transient( $mine, (int) get_transient( $mine ) + 1, 600 );
		set_transient( $today, (int) get_transient( $today ) + 1, DAY_IN_SECONDS );

		$in   = (array) $r->get_json_params();
		$lang = strtolower( substr( preg_replace( '/[^a-zA-Z]/', '', (string) ( $in['lang'] ?? '' ) ), 0, 2 ) );
		$page = is_array( $in['page'] ?? null ) ? [ 'type' => (string) ( $in['page']['type'] ?? '' ), 'slug' => (string) ( $in['page']['slug'] ?? '' ) ] : null;
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		try {
			$out = $service->reply( is_array( $in['messages'] ?? null ) ? $in['messages'] : [], '' !== $lang ? $lang : \Skye\Lang::default(), $host, $page );
		} catch ( BotException $e ) {
			if ( 'invalid' !== $e->reason ) {
				error_log( 'skye bot: ' . $e->reason . ' · ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return self::error( $e->reason, $e->status );
		}
		if ( $out['truncated'] ) {
			error_log( 'skye bot: an answer ran out of room and was cut' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		$response = new WP_REST_Response( [ 'data' => [ 'reply' => $out['reply'], 'html' => BotReply::html( $out['reply'], $host ), 'truncated' => $out['truncated'] ] ], 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function error( string $reason, int $status ): WP_REST_Response {
		$response = new WP_REST_Response( [ 'error' => [ 'reason' => $reason ] ], $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
