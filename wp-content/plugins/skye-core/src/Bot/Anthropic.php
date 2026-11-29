<?php
declare(strict_types=1);

namespace Skye\Bot;

use Skye\Config;

/**
 * The Claude Messages API, server side only: the key never reaches the page.
 *
 * The transport is injectable so the client is unit-tested without WordPress or network:
 * fn( string $method, string $url, array $headers, ?string $body ): array{ status:int, body:string }
 */
final class Anthropic {

	public const URL     = 'https://api.anthropic.com/v1/messages';
	public const VERSION = '2023-06-01';
	/** The small, fast model: enough to answer from the data it is given, and the cheapest to leave open to the public. */
	public const MODEL = 'claude-haiku-5-5';

	/** @var callable */
	private $transport;

	public function __construct( private readonly string $api_key, private readonly string $model = self::MODEL, ?callable $transport = null ) {
		$this->transport = $transport ?? [ self::class, 'wp_transport' ];
	}

	/** Client built from configuration; null when there is no key. */
	public static function from_config(): ?self {
		$key = Config::get( 'ANTHROPIC_API_KEY' );
		if ( '' === $key ) {
			return null;
		}
		$model = Config::get( 'BOT_MODEL' );
		return new self( $key, '' !== $model ? $model : self::MODEL );
	}

	public function model(): string {
		return $this->model;
	}

	/**
	 * @param list<array<string, mixed>> $system   Content blocks of the system prompt.
	 * @param list<array<string, mixed>> $messages
	 * @param list<array<string, mixed>> $tools
	 * @return array<string, mixed> The message: content blocks, stop_reason, usage.
	 * @throws BotException
	 */
	public function message( array $system, array $messages, array $tools = [], int $max_tokens = 1200 ): array {
		$payload = [ 'model' => $this->model, 'max_tokens' => $max_tokens, 'system' => $system, 'messages' => $messages ];
		if ( $tools ) {
			$payload['tools'] = $tools;
		}
		$headers = [ 'x-api-key' => $this->api_key, 'anthropic-version' => self::VERSION, 'content-type' => 'application/json', 'accept' => 'application/json' ];
		try {
			$res = ( $this->transport )( 'POST', self::URL, $headers, (string) json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		} catch ( \Throwable $e ) {
			throw new BotException( 'unavailable', 'Claude request failed: ' . $e->getMessage(), 502, $e );
		}
		$status = (int) ( $res['status'] ?? 0 );
		$data   = json_decode( (string) ( $res['body'] ?? '' ), true );
		if ( $status < 200 || $status >= 300 ) {
			// The API's error type helps to fix a setup (authentication_error, rate_limit_error…); nothing else of the body is kept.
			$type = is_array( $data ) && is_string( $data['error']['type'] ?? null ) ? preg_replace( '/[^a-z_]/', '', $data['error']['type'] ) : '';
			throw new BotException( 429 === $status || 529 === $status ? 'busy' : 'unavailable', "Claude answered HTTP $status" . ( '' !== $type ? " ($type)" : '' ), 429 === $status ? 429 : 502 );
		}
		if ( ! is_array( $data ) || ! is_array( $data['content'] ?? null ) ) {
			throw new BotException( 'unavailable', 'Claude returned an unexpected body' );
		}
		return $data;
	}

	/** Default transport: the WordPress HTTP API. */
	public static function wp_transport( string $method, string $url, array $headers, ?string $body = null ): array {
		$r = wp_remote_request( $url, [ 'method' => $method, 'headers' => $headers, 'timeout' => 45, 'redirection' => 0, 'body' => $body ] );
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( $r->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed.
		}
		return [ 'status' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ) ];
	}
}
