<?php
declare( strict_types=1 );

namespace Wikibase\Lib\Tests\FederatedItems;

use InvalidArgumentException;
use MediaWikiTestCaseTrait;
use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Entity\Item;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\Lib\FederatedItems\RemoteItemId;

/**
 * @covers \Wikibase\Lib\FederatedItems\RemoteItemId
 * @group Wikibase
 * @license GPL-2.0-or-later
 */
class RemoteItemIdTest extends TestCase {

	use MediaWikiTestCaseTrait;

	protected static function provideInvalidConceptUri(): array {
		return [
			[ '' ],
			[ 'htp://www.wikidata.org/entity/Q1234' ],
			[ 'http://www.wikidata.org/entity/Q01234' ],
			[ 'http://www.wikidata.org/entity/q1234' ],
			[ "http://www.wikidata.org/entity/Q1234\n" ],
		];
	}

	/**
	 * @dataProvider provideInvalidConceptUri
	 */
	public function testConstructionInvalid( string $conceptUri ) {
		$this->expectException( InvalidArgumentException::class );
		new RemoteItemId( $conceptUri );
	}

	public function testGetConceptUri() {
		$conceptUri = 'http://www.wikidata.org/entity/Q1234';
		$id = new RemoteItemId( $conceptUri );
		$this->assertSame( $conceptUri, $id->getConceptUri() );
	}

	public function testGetEntityType() {
		$this->assertSame(
			Item::ENTITY_TYPE,
			( new RemoteItemId( 'http://www.wikidata.org/entity/Q1' ) )->getEntityType()
		);
	}

	public function testGetSerialization() {
		$conceptUri = 'http://www.wikidata.org/entity/Q1234';
		$id = new RemoteItemId( $conceptUri );
		$this->assertSame( $conceptUri, $id->getSerialization() );
	}

	public function testSerializationRoundtrip() {
		$conceptUri = 'http://www.wikidata.org/entity/Q42';
		$id = new RemoteItemId( $conceptUri );
		$id2 = unserialize( serialize( $id ) );

		$this->assertNotSame( $id, $id2 );
		$this->assertEquals( $id, $id2 );
		$this->assertTrue( $id->equals( $id2 ) );
	}

	public function testToString() {
		$conceptUri = 'http://www.wikidata.org/entity/Q1234';
		$id = new RemoteItemId( $conceptUri );
		$this->assertSame( $conceptUri, (string)$id );
	}

	public function testEquals() {
		$conceptUri = 'http://www.wikidata.org/entity/Q1234';
		$id = new RemoteItemId( $conceptUri );

		$this->assertTrue( $id->equals( $id ) );
		$this->assertTrue( $id->equals( new RemoteItemId( $conceptUri ) ) );
		$this->assertFalse( $id->equals( new RemoteItemId( $conceptUri . '5' ) ) );
		$this->assertFalse( $id->equals( new ItemId( 'Q1234' ) ) );
	}
}
