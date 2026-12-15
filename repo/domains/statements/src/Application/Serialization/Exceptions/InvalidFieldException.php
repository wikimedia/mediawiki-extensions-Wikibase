<?php declare( strict_types=1 );

namespace Wikibase\Repo\Domains\Statements\Application\Serialization\Exceptions;

use Throwable;

/**
 * @license GPL-2.0-or-later
 */
class InvalidFieldException extends SerializationException {
	private string $field;
	private string $path;

	private mixed $value;

	public function __construct( string $field, mixed $value, string $path = '', string $message = '', ?Throwable $previous = null ) {
		$this->field = $field;
		$this->value = $value;
		$this->path = $path;

		parent::__construct( $message, 0, $previous );
	}

	public function getField(): string {
		return $this->field;
	}

	public function getValue(): mixed {
		return $this->value;
	}

	public function getPath(): string {
		return $this->path;
	}
}
