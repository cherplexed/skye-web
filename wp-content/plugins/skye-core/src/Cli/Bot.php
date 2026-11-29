<?php
declare(strict_types=1);

namespace Skye\Cli;

use Skye\Api;
use Skye\Bot\Anthropic;
use Skye\Bot\BotException;
use Skye\Bot\Knowledge;
use Skye\Config;
use Skye\Lang;
use WP_CLI;

/** The trip assistant from the command line: check the setup and ask it something. Never prints the key. */
final class Bot {

	/**
	 * Says whether the assistant is configured, which model it uses and how much it can read.
	 *
	 * ## EXAMPLES
	 *
	 *     wp skye bot doctor
	 */
	public function doctor(): void {
		$key = Config::get( 'ANTHROPIC_API_KEY' );
		if ( '' === $key ) {
			WP_CLI::warning( 'ANTHROPIC_API_KEY is not set: add it to .env and restart the stack. The assistant stays hidden until then.' );
		} else {
			WP_CLI::log( sprintf( 'ANTHROPIC_API_KEY: set (%d characters, %s).', strlen( $key ), str_starts_with( $key, 'sk-ant-' ) ? 'looks like a Claude API key' : 'does NOT start with sk-ant-: check it' ) );
		}
		$model = Config::get( 'BOT_MODEL' );
		WP_CLI::log( 'Model: ' . ( '' !== $model ? $model : Anthropic::MODEL . ' (default)' ) );
		foreach ( Lang::codes() ?: [ Lang::default() ] as $lang ) {
			Knowledge::forget();
			$index = Knowledge::index( $lang );
			$types = array_count_values( array_column( $index, 'type' ) );
			WP_CLI::log( sprintf( '%s: %d items (%s); catalogue of about %d tokens.', $lang, count( $index ), implode( ', ', array_map( static fn( $t, $n ) => "$n $t", array_keys( $types ), $types ) ), (int) ( strlen( Knowledge::catalogue( $lang ) ) / 4 ) ) );
		}
		if ( '' === $key ) {
			return;
		}
		try {
			$out = Api\Bot::service()->reply( [ [ 'role' => 'user', 'content' => 'Reply with the single word: ready' ] ], Lang::default(), 'this guide' );
			WP_CLI::success( 'Claude answered: ' . mb_substr( $out['reply'], 0, 60 ) );
		} catch ( BotException $e ) {
			WP_CLI::error( 'Claude did not answer: ' . $e->getMessage() );
		}
	}

	/**
	 * Asks the assistant one question and prints the answer, the tool rounds and the tokens used.
	 *
	 * ## OPTIONS
	 *
	 * <question>
	 * : What to ask.
	 *
	 * [--lang=<lang>]
	 * : Language of the conversation (en, es, it). Default: the site's.
	 *
	 * ## EXAMPLES
	 *
	 *     wp skye bot ask "Tengo dos días y no tengo coche, ¿qué hago?" --lang=es
	 */
	public function ask( array $args, array $assoc ): void {
		$service = Api\Bot::service();
		if ( ! $service ) {
			WP_CLI::error( 'ANTHROPIC_API_KEY is not set.' );
		}
		$lang = strtolower( (string) ( $assoc['lang'] ?? Lang::default() ) );
		try {
			$out = $service->reply( [ [ 'role' => 'user', 'content' => (string) $args[0] ] ], $lang, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		} catch ( BotException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		WP_CLI::log( $out['reply'] );
		WP_CLI::log( '' );
		WP_CLI::log( sprintf( '[%d tool round(s); tokens: %d in, %d out, %d read from cache, %d written to cache]', $out['rounds'], $out['usage']['input_tokens'], $out['usage']['output_tokens'], $out['usage']['cache_read_input_tokens'], $out['usage']['cache_creation_input_tokens'] ) );
	}
}
