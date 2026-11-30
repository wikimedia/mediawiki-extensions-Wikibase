<?php

declare( strict_types = 1 );

namespace Wikibase\Client\Parsoid;

use Wikibase\Client\Hooks\ShortDescHandler;
use Wikibase\Client\Store\DescriptionLookup;
use Wikibase\Lib\SettingsArray;
use Wikimedia\Parsoid\Core\DOMCompat;
use Wikimedia\Parsoid\DOM\Node;
use Wikimedia\Parsoid\Ext\DOMProcessor;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;

/**
 * Sets the local short description from the {{SHORTDESC:...}} metas in the Parsoid DOM.
 *
 * @license GPL-2.0-or-later
 */
class ShortDescDomProcessor extends DOMProcessor {

	private bool $allowLocalShortDesc;

	public function __construct( SettingsArray $clientSettings ) {
		$this->allowLocalShortDesc = $clientSettings->getSetting( 'allowLocalShortDesc' );
	}

	/** @inheritDoc */
	public function wtPostprocess( ParsoidExtensionAPI $extApi, Node $root, array $options ): void {
		if ( !$this->allowLocalShortDesc ) {
			return;
		}

		$shortDesc = null;
		// here we assume that we're not getting these shortdescs in indicators or stuffed in some attribute.
		// if this ends up being the case, we'll need to either revisit "store it in metas and process later", or put a DOM traversal here
		// instead.
		$metas = DOMCompat::querySelectorAll( $root, 'meta[property="' . ShortDescHandler::SHORTDESC_PROP_NAME . '"]' );
		foreach ( $metas as $node ) {
			$metaContentStr = $node->getAttribute( 'content' );
			$metaContent = json_decode( $metaContentStr, true );
			if ( $shortDesc === null || ( $metaContent[ 'noreplace' ] ?? false ) === false ) {
				$shortDesc = $metaContent[ 'description' ] ?? '';
			}
			$node->remove();
		}

		if ( $shortDesc !== null ) {
			$extApi->getMetadata()->setUnsortedPageProperty( DescriptionLookup::LOCAL_PROPERTY_NAME, $shortDesc );
		}
	}

}
