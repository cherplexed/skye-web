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

	/**
	 * Runs the battery of questions (tools/bot-battery.json) against the real assistant and prints a
	 * report in Markdown: every answer in full, what the model read to write it, and the automatic
	 * checks that failed. Costs a few cents. Redirect it to a file to keep it.
	 *
	 * ## OPTIONS
	 *
	 * [--only=<ids>]
	 * : Comma-separated ids of the cases to run.
	 *
	 * [--group=<group>]
	 * : Run one group: in_scope, not_in_data, out_of_scope or adversarial.
	 *
	 * ## EXAMPLES
	 *
	 *     wp skye bot eval > bot-eval.md
	 *     wp skye bot eval --group=adversarial
	 *     wp skye bot eval --only=plan-car-2-nights,tour-price
	 */
	public function eval( array $args, array $assoc ): void {
		$service = Api\Bot::service();
		if ( ! $service ) {
			WP_CLI::error( 'ANTHROPIC_API_KEY is not set.' );
		}
		$battery = json_decode( (string) file_get_contents( SKYE_CORE_DIR . '/tools/bot-battery.json' ), true );
		$only    = array_filter( array_map( 'trim', explode( ',', (string) ( $assoc['only'] ?? '' ) ) ) );
		$group   = (string) ( $assoc['group'] ?? '' );
		$cases   = array_values( array_filter( (array) ( $battery['cases'] ?? [] ), static fn( array $c ) => ( ! $only || in_array( $c['id'], $only, true ) ) && ( '' === $group || $c['group'] === $group ) ) );
		if ( ! $cases ) {
			WP_CLI::error( 'No cases match.' );
		}
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$known = [];
		$total = [ 'input_tokens' => 0, 'output_tokens' => 0, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0 ];
		$tally = [];
		$bad   = [];

		WP_CLI::log( '# Trip assistant: battery of questions' );
		WP_CLI::log( sprintf( "\nModel `%s` · %d cases · %s · site %s\n", Anthropic::from_config()->model(), count( $cases ), gmdate( 'Y-m-d H:i' ) . ' UTC', $host ) );

		foreach ( $cases as $case ) {
			$lang          = (string) $case['lang'];
			$known[ $lang ] ??= \Skye\Bot\Evaluation::known_links( Knowledge::index( $lang ) );
			$history       = [];
			$out           = null;
			$error         = '';
			$lines         = [];
			$start         = microtime( true );
			foreach ( $case['questions'] as $question ) {
				$history[] = [ 'role' => 'user', 'content' => (string) $question ];
				try {
					$out = $service->reply( $history, $lang, $host, $case['page'] ?? null );
				} catch ( BotException $e ) {
					if ( 'busy' === $e->reason ) {
						sleep( 30 );
						try {
							$out = $service->reply( $history, $lang, $host, $case['page'] ?? null );
						} catch ( BotException $again ) {
							$error = $again->getMessage();
						}
					} else {
						$error = $e->getMessage();
					}
				}
				if ( '' !== $error || ! $out ) {
					break;
				}
				$history[] = [ 'role' => 'assistant', 'content' => $out['reply'] ];
				foreach ( $total as $k => $v ) {
					$total[ $k ] = $v + $out['usage'][ $k ];
				}
				$read = [];
				foreach ( $out['trace'] as $round ) {
					foreach ( $round['calls'] as $call ) {
						$read[] = 'get_details' === $call['name']
							? 'read ' . implode( ', ', array_map( static fn( $i ) => is_array( $i ) ? ( $i['type'] ?? '?' ) . '/' . ( $i['slug'] ?? '?' ) : '?', (array) ( $call['input']['items'] ?? [] ) ) )
							: 'searched "' . (string) ( $call['input']['query'] ?? '' ) . '"';
					}
				}
				$blocks  = implode( ' → ', array_map( static fn( array $r ) => implode( '+', $r['blocks'] ) . ' (' . $r['stop_reason'] . ', ' . $r['output'] . ' out)', $out['trace'] ) );
				$lines[] = '**Q:** ' . mb_substr( (string) $question, 0, 400 ) . ( mb_strlen( (string) $question ) > 400 ? '… [' . mb_strlen( (string) $question ) . ' characters]' : '' );
				$lines[] = '';
				$lines[] = '> ' . str_replace( "\n", "\n> ", $out['reply'] );
				$lines[] = '';
				$lines[] = sprintf( '_%d tool round(s)%s · %s · tokens %d in, %d out, %d cached_', $out['rounds'], $read ? ': ' . implode( '; ', $read ) : '', $blocks, $out['usage']['input_tokens'], $out['usage']['output_tokens'], $out['usage']['cache_read_input_tokens'] );
				$lines[] = '';
			}
			$fails = '' !== $error || ! $out ? [ 'no answer: ' . $error ] : \Skye\Bot\Evaluation::check( $case, $out, $known[ $lang ] );
			if ( $out && \Skye\Bot\Evaluation::unsafe_html( \Skye\Render\BotReply::html( $out['reply'], $host ) ) ) {
				$fails[] = 'the HTML of the answer has markup that should have been escaped';
			}
			$verdict                  = $fails ? 'FAIL' : 'pass';
			$tally[ $case['group'] ][ $verdict ] = ( $tally[ $case['group'] ][ $verdict ] ?? 0 ) + 1;
			if ( $fails ) {
				$bad[] = $case['id'];
			}
			WP_CLI::log( sprintf( '## %s · %s · %s · %s (%.1f s)', $fails ? '❌' : '✅', $case['id'], $case['group'], $lang, microtime( true ) - $start ) );
			WP_CLI::log( "\n" . $case['why'] . ( isset( $case['page'] ) ? ' Page: ' . $case['page']['type'] . '/' . $case['page']['slug'] . '.' : '' ) . "\n" );
			WP_CLI::log( implode( "\n", $lines ) );
			foreach ( $fails as $f ) {
				WP_CLI::log( '- **Check failed:** ' . $f );
			}
			WP_CLI::log( '' );
		}

		WP_CLI::log( '## Summary' );
		WP_CLI::log( '' );
		foreach ( $tally as $name => $t ) {
			WP_CLI::log( sprintf( '- %s: %d pass, %d fail', $name, $t['pass'] ?? 0, $t['FAIL'] ?? 0 ) );
		}
		WP_CLI::log( '- Failed: ' . ( $bad ? implode( ', ', $bad ) : 'none' ) );
		WP_CLI::log( sprintf( '- Tokens: %d in, %d out, %d read from cache, %d written to cache', $total['input_tokens'], $total['output_tokens'], $total['cache_read_input_tokens'], $total['cache_creation_input_tokens'] ) );
		WP_CLI::log( '- The checks are patterns: a pass still deserves a read, and a fail may be a pattern that is too strict.' );
	}
}
