<?php

declare( strict_types = 1 );

namespace Wikibase\Lib\FederatedItems;

use InvalidArgumentException;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Entity\Item;

/**
 * EntityId implementation for an Item that lives in a remote Wikibase repository.
 * @license GPL-2.0-or-later
 */
class RemoteItemId implements EntityId {

	private const PATTERN = '/^http\:\/\/www\.wikidata\.org\/entity\/Q[1-9]\d{0,9}\z/';

	public function __construct( private string $conceptUri ) {
		if ( !preg_match( self::PATTERN, $conceptUri ) ) {
			throw new InvalidArgumentException( '$conceptUri must match ' . self::PATTERN );
		}
	}

	public function getConceptUri(): string {
		return $this->conceptUri;
	}

	public function getEntityType(): string {
		return Item::ENTITY_TYPE;
	}

	public function getSerialization(): string {
		// Canonical serialization is the concept URI
		return $this->conceptUri;
	}

	/**
	 * Compare by conceptUri
	 * @param mixed $target
	 * @return bool
	 */
	public function equals( $target ) {
		return $target instanceof self
			&& $target->conceptUri === $this->conceptUri;
	}

	public function __toString(): string {
		return $this->getSerialization();
	}

	/**
	 * Magic serialization support required by EntityId.
	 */
	public function __serialize(): array {
		return [ 'conceptUri' => $this->conceptUri ];
	}

	/**
	 * Magic unserialization support required by EntityId.
	 */
	public function __unserialize( array $data ): void {
		$this->conceptUri = (string)( $data['conceptUri'] ?? '' );
		if ( $this->conceptUri === '' ) {
			throw new InvalidArgumentException( '$data contained invalid serialization' );
		}
	}
}
