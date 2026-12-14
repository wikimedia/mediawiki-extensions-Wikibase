<?php

declare( strict_types = 1 );

namespace Wikibase\Client;

use Wikibase\Lib\LibHooks;

/**
 * @license GPL-2.0-or-later
 */
class ClientHooks {
	public static function onRegistration(): void {
		global $wgWBClientSettings;

		LibHooks::onRegistration();
		if ( defined( 'MW_PHPUNIT_TEST' ) || defined( 'MW_QUIBBLE_CI' ) ) {
			$wgWBClientSettings['allowLocalShortDesc'] ??= true;
		}
	}
}
