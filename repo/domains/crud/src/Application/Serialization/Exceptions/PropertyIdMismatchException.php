<?php declare( strict_types=1 );

namespace Wikibase\Repo\Domains\Crud\Application\Serialization\Exceptions;

/**
 * @license GPL-2.0-or-later
 */
class PropertyIdMismatchException extends SerializationException {

	private string $propertyIdKey;
	private string $path;

	private mixed $propertyIdValue;

	public function __construct( string $propertyIdKey, mixed $propertyIdValue, string $path ) {
		parent::__construct();
		$this->propertyIdKey = $propertyIdKey;
		$this->propertyIdValue = $propertyIdValue;
		$this->path = $path;
	}

	public function getPropertyIdKey(): string {
		return $this->propertyIdKey;
	}

	public function getPropertyIdValue(): mixed {
		return $this->propertyIdValue;
	}

	public function getPath(): string {
		return $this->path;
	}

}
