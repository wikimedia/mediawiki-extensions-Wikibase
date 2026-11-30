<?php

declare( strict_types = 1 );

namespace Wikibase\Client\Tests\Integration\Parsoid;

use MediaWiki\Html\Html;
use Wikibase\Client\Hooks\ShortDescHandler;
use Wikibase\Client\Parsoid\ShortDescDomProcessor;
use Wikibase\Client\Store\DescriptionLookup;
use Wikibase\Lib\SettingsArray;
use Wikimedia\Parsoid\Config\StubMetadataCollector;
use Wikimedia\Parsoid\Core\DOMCompat;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * @covers \Wikibase\Client\Parsoid\ShortDescDomProcessor
 * @license GPL-2.0-or-later
 * @group Wikibase
 */
class ShortDescDomProcessorTest extends \MediaWikiIntegrationTestCase {
	/**
	 * @dataProvider provideWtPostprocess
	 */
	public function testWtPostprocess( string $html, ?string $expectedShortDesc ) {
		[ $body, $prop ] = $this->runProcessor( 'foo' . $html . 'bar' );
		$this->assertEquals( $expectedShortDesc, $prop );
		$this->assertEquals( 'foobar', $body );
	}

	public static function provideWtPostprocess() {
		return [
			'trivial case' => [
				self::shortDescMeta( 'foo bar' ),
				'foo bar',
			],
			'noreplace behaviour' => [
				self::shortDescMeta( 'foo' ) .
				self::shortDescMeta( 'bar' ) . self::shortDescMeta( 'baz', true ),
				'bar',
			],
			'empty description suppresses previous' => [
				self::shortDescMeta( 'foo' ) . self::shortDescMeta( '' ),
				'',
			],
		];
	}

	private function runProcessor( string $html ): array {
		$metadata = new StubMetadataCollector( $this->getServiceContainer()->getParsoidSiteConfig() );
		$extApi = $this->createMock( ParsoidExtensionAPI::class );
		$extApi->method( 'getMetadata' )->willReturn( $metadata );

		$body = DOMCompat::getBody( DOMUtils::parseHTML( $html ) );
		$processor = new ShortDescDomProcessor(
			new SettingsArray( [ 'allowLocalShortDesc' => true ] )
		);
		$processor->wtPostprocess( $extApi, $body, [] );
		return [ DOMCompat::getInnerHTML( $body ), $metadata->getPageProperty( DescriptionLookup::LOCAL_PROPERTY_NAME ) ];
	}

	private static function shortDescMeta( string $description, bool $noReplace = false ): string {
		return Html::element( 'meta',
			[
				'property' => ShortDescHandler::SHORTDESC_PROP_NAME,
				'content' => json_encode( [ 'description' => $description, 'noreplace' => $noReplace ] ),
			]
		);
	}
}
