<?php

namespace Wikibase\Client\Tests\Unit\Hooks;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use PHPUnit\Framework\TestCase;
use UtfNormal\Utils;
use Wikibase\Client\Hooks\ShortDescHandler;
use Wikibase\Client\Store\DescriptionLookup;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * @covers \Wikibase\Client\Hooks\ShortDescHandler
 *
 * @group WikibaseClient
 * @group Wikibase
 *
 * @license GPL-2.0-or-later
 */
class ShortDescHandlerTest extends TestCase {

	/**
	 * @var ShortDescHandler
	 */
	private $handler;

	protected function setUp(): void {
		parent::setUp();
		$this->handler = new ShortDescHandler();
	}

	/**
	 * @dataProvider provideIsValid
	 * @param string $shortDesc
	 * @param bool $isValid
	 */
	public function testIsValid( $shortDesc, $isValid ) {
		$this->assertSame( $isValid, $this->handler->isValid( $shortDesc ) );
	}

	public static function provideIsValid() {
		return [
			// sanitized parser function parameter, is valid
			'empty is valid' => [ '', true ],
			'punctuation (period)' => [ '.', false ],
			'punctuation (middle dot)' => [ '·', false ],
			'whitespace (space)' => [ ' ', false ],
			'whitespace (tab)' => [ "\t", false ],
			'whitespace (non-breaking)' => [ Utils::codepointToUtf8( 0x00A0 ), false ],
			'combination' => [ '. .', false ],
			'valid' => [ ' foo ', true ],
		];
	}

	/**
	 * @dataProvider provideSanitize
	 * @param string $raw
	 * @param string $sanitized
	 */
	public function testSanitize( $raw, $sanitized ) {
		$this->assertSame( $sanitized, $this->handler->sanitize( $raw ) );
	}

	public static function provideSanitize() {
		return [
			// expanded parser function parameter, sanitized value
			'trim' => [ ' foo ', 'foo' ],
			'remove HTML' => [ 'a<i>b</i>c', 'abc' ],
			'remove HTML #2' => [ '<b></b>', '' ],
			'remove newline' => [ "a\nb\n \nc", 'a b c' ],
			'decode' => [ 'a&lt;div&gt;b', 'a<div>b' ],
			'decode and trim' => [ '&#32;a', 'a' ],
			'decode and remove newline' => [ 'a&#10;b', 'a b' ],
			'decode, remove newline and trim' => [ '&#10;b', 'b' ],
			'do not decode twice' => [ 'a&amp;lt;b', 'a&lt;b' ],
			'do not remove HTML after decode' => [ '&lt;b>a&lt;/b>', '<b>a</b>' ],
		];
	}

	/**
	 * @dataProvider provideDoHandle
	 * @param string $inputString
	 * @param string|null $pageProperty
	 */
	public function testDoHandle( $inputString, $pageProperty ) {
		$parserOutput = $this->createMock( ParserOutput::class );
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutput' )->willReturn( $parserOutput );
		$options = ParserOptions::newFromAnon();
		$options->setUseParsoid( false );
		$parser->method( 'getOptions' )->willReturn( $options );
		$parser->method( 'getMagicWordFactory' )->willReturn(
			MediaWikiServices::getInstance()->getMagicWordFactory() );
		if ( $pageProperty === null ) {
			$parserOutput->expects( $this->never() )->method( 'setUnsortedPageProperty' );
		} else {
			$parserOutput->expects( $this->once() )
				->method( 'setUnsortedPageProperty' )
				->with( DescriptionLookup::LOCAL_PROPERTY_NAME, $pageProperty );
		}
		ShortDescHandler::handle( $parser, $inputString, '' );
	}

	/**
	 * @dataProvider provideDoHandle
	 * @param string $inputString
	 * @param string|null $pageProperty
	 */
	public function testHandle_parsoid( $inputString, $pageProperty ) {
		$parserOutput = $this->createMock( ParserOutput::class );
		$parserOutput->expects( $this->never() )->method( 'setUnsortedPageProperty' );
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutput' )->willReturn( $parserOutput );
		$options = ParserOptions::newFromAnon();
		$options->setUseParsoid( true );
		$parser->method( 'getOptions' )->willReturn( $options );
		$parser->method( 'getMagicWordFactory' )->willReturn(
			MediaWikiServices::getInstance()->getMagicWordFactory() );

		$output = ShortDescHandler::handle( $parser, $inputString, '' );

		if ( $pageProperty === null ) {
			$this->assertSame( '', $output );
			return;
		}
		$this->assertTrue( $output['isHTML'] );
		$metas = DOMUtils::parseHTML( $output[0] )->getElementsByTagName( 'meta' );
		$this->assertSame( 1, $metas->length );
		$meta = $metas->item( 0 );
		$this->assertSame( ShortDescHandler::SHORTDESC_PROP_NAME, $meta->getAttribute( 'property' ) );
		$this->assertSame(
			[ 'description' => $pageProperty, 'noreplace' => false ],
			json_decode( $meta->getAttribute( 'content' ), true )
		);
	}

	public static function provideDoHandle() {
		return [
			// expanded parser function parameter, expected page property
			'empty is valid' => [ '', '' ],
			'invalid' => [ '<b></b>', null ],
			'invalid #2' => [ ' ', null ],
			'invalid #3' => [ '&nbsp;', null ],
			'valid' => [ 'foo', 'foo' ],
			'valid #2' => [ ' <span> &lt;div&gt; ', '<div>' ],
		];
	}

	public function testDoHandle_noreplace() {
		$shortDesc = null;

		$parserOutput = $this->createMock( ParserOutput::class );
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutput' )->willReturn( $parserOutput );
		$parserOutput->method( 'getPageProperty' )
			->willReturn( 'bogus' );
		$parserOutput->method( 'setUnsortedPageProperty' )
			->with( DescriptionLookup::LOCAL_PROPERTY_NAME, $this->isType( 'string' ) )
			->willReturnCallback( function ( $propName, $value ) use ( &$shortDesc ) {
				$shortDesc = $value;
			} );

		$this->handler->legacyHandle( $parser, 'foo', false );
		$this->assertSame( 'foo', $shortDesc );

		$this->handler->legacyHandle( $parser, 'bar', false );
		$this->assertSame( 'bar', $shortDesc );

		$this->handler->legacyHandle( $parser, 'baz', true );
		$this->assertSame( 'bar', $shortDesc );
	}

}
