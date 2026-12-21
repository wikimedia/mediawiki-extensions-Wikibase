<?php declare( strict_types=1 );

namespace Wikibase\Client\Tests\Integration;

use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageFactory;
use PHPUnit\Framework\TestCase;
use Wikibase\Client\Hooks\Formatter\ClientEntityLinkFormatter;
use Wikibase\DataModel\Entity\ItemId;

/**
 * @covers \Wikibase\Client\Hooks\Formatter\ClientEntityLinkFormatter
 *
 * @group WikibaseClient
 * @group WikibaseHooks
 * @group Wikibase
 *
 * @license GPL-2.0-or-later
 */
class ClientEntityLinkFormatterTest extends TestCase {
	/**
	 * @var LanguageFactory
	 */
	private $languageFactory;

	protected function setUp(): void {
		parent::setUp();
		$this->languageFactory = $this->createMock( LanguageFactory::class );
		$enLanguageMock = $this->getNewEnLanguageMock();
		$this->languageFactory->method( 'getLanguage' )->with( 'en' )->willReturn( $enLanguageMock );
	}

	private function getNewClientEntityLinkFormatter(): ClientEntityLinkFormatter {
		return new ClientEntityLinkFormatter( $this->languageFactory );
	}

	public function testGetHtmlWithoutLabel() {
		$id = new ItemId( 'Q42' );
		$html = $this->getNewClientEntityLinkFormatter()->getHtml( $id, $this->getNewEnLanguageMock() );
		$this->assertSame( ' (Q42)', strip_tags( $html ) );
	}

	public function testGetHtmlWithLabel() {
		$labelData = [ 'language' => 'en', 'value' => 'foobar' ];

		$html = $this->getNewClientEntityLinkFormatter()->getHtml( new ItemId( 'Q42' ), $this->getNewEnLanguageMock(), $labelData );
		$this->assertSame( $labelData['value'] . ' (Q42)', strip_tags( $html ) );
	}

	public static function getTitleAttributeProvider(): \Generator {
		$labelData = [ 'language' => 'en', 'value' => 'label text' ];

		$descriptionData = [ 'language' => 'en', 'value' => 'description text' ];

		yield "With label and description" => [ 'label text | description text', $labelData, $descriptionData ];
		yield "With neither label nor description" => [ null, [], [] ];
		yield "With label only" => [ 'label text', $labelData, [] ];
		yield "With description only" => [ ' | description text', [], $descriptionData ];
	}

	/**
	 * @dataProvider getTitleAttributeProvider
	 */
	public function testGetTitleAttribute( ?string $expectedTitleAttribute, array $labelData, array $descriptionData ) {
		$this->assertEquals( $expectedTitleAttribute,
			$this->getNewClientEntityLinkFormatter()->getTitleAttribute( $this->getNewEnLanguageMock(), $labelData, $descriptionData ) );
	}

	private function getNewEnLanguageMock(): Language {
		$language = $this->createMock( Language::class );
		$language->method( 'getCode' )->willReturn( 'en' );
		$language->method( 'getDirMark' )->willReturn( '' );
		$language->method( 'getDir' )->willReturn( 'ltr' );
		$language->method( 'getHtmlCode' )->willReturn( 'en' );
		return $language;
	}

}
