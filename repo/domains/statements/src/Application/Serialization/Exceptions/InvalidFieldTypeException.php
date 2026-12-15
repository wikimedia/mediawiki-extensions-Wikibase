<?php declare( strict_types=1 );

namespace Wikibase\Repo\Domains\Statements\Application\Serialization\Exceptions;

use Throwable;

/**
 * @license GPL-2.0-or-later
 */
class InvalidFieldTypeException extends SerializationException {

	private string $path;

	private mixed $value;

	public function __construct( mixed $value, string $path, string $message = '', ?Throwable $previous = null ) {
		$this->path = $path;
		$this->value = $value;
		parent::__construct( $message, 0, $previous );
	}

	public function getPath(): string {
		return $this->path;
	}

	public function getValue(): mixed {
		return $this->value;
	}

}
