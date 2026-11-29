<?php
declare(strict_types=1);

namespace Skye\Bot;

/** Something went wrong answering: `reason` is what the page can show, the message is for the log. */
final class BotException extends \RuntimeException {

	public function __construct( public readonly string $reason, string $message = '', public readonly int $status = 502, ?\Throwable $previous = null ) {
		parent::__construct( '' !== $message ? $message : $reason, 0, $previous );
	}
}
