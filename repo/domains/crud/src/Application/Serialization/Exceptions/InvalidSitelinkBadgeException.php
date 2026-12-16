<?php declare( strict_types=1 );

namespace Wikibase\Repo\Domains\Crud\Application\Serialization\Exceptions;

use Throwable;

/**
 * @license GPL-2.0-or-later
 */
class InvalidSitelinkBadgeException extends SerializationException {

	private mixed $value;

	public function __construct( mixed $value, string $message = '', ?Throwable $previous = null ) {
		$this->value = $value;

		parent::__construct( $message, 0, $previous );
	}

	public function getValue(): mixed {
		return $this->value;
	}

}
