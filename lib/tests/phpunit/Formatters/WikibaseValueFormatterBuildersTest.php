<?php

namespace Wikibase\Lib\Tests\Formatters;

use DataValues\DataValue;
use DataValues\Geo\Values\GlobeCoordinateValue;
use DataValues\Geo\Values\LatLongValue;
use DataValues\MonolingualTextValue;
use DataValues\QuantityValue;
use DataValues\StringValue;
use DataValues\TimeValue;
use DataValues\UnboundedQuantityValue;
use DataValues\UnDeserializableValue;
use MediaWiki\Language\Language;
use MediaWiki\MainConfigNames;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use Psr\SimpleCache\CacheInterface;
use ValueFormatters\FormatterOptions;
use ValueFormatters\ValueFormatter;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Entity\EntityIdValue;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Entity\ItemIdParser;
use Wikibase\DataModel\Entity\NumericPropertyId;
use Wikibase\DataModel\Services\Lookup\EntityLookup;
use Wikibase\DataModel\Services\Lookup\TermLookup;
use Wikibase\Lib\Formatters\CachingKartographerEmbeddingHandler;
use Wikibase\Lib\Formatters\FormatterLabelDescriptionLookupFactory;
use Wikibase\Lib\Formatters\ShowCalendarModelDecider;
use Wikibase\Lib\Formatters\SnakFormatter;
use Wikibase\Lib\Formatters\WikibaseValueFormatterBuilders;
use Wikibase\Lib\LanguageFallbackChainFactory;
use Wikibase\Lib\LanguageNameLookup;
use Wikibase\Lib\LanguageNameLookupFactory;
use Wikibase\Lib\Store\EntityExistenceChecker;
use Wikibase\Lib\Store\EntityRedirectChecker;
use Wikibase\Lib\Store\EntityTitleLookup;
use Wikibase\Lib\Store\EntityTitleTextLookup;
use Wikibase\Lib\Store\EntityUrlLookup;
use Wikibase\Lib\Store\RedirectResolvingLatestRevisionLookup;
use Wikibase\Lib\TermFallbackCache\TermFallbackCacheFacade;
use Wikibase\Lib\Tests\FakeCache;

/**
 * @covers \Wikibase\Lib\Formatters\WikibaseValueFormatterBuilders
 *
 * @group ValueFormatters
 * @group DataValueExtensions
 * @group Wikibase
 * @group Database
 *
 * @license GPL-2.0-or-later
 * @author Daniel Kinzler
 */
class WikibaseValueFormatterBuildersTest extends MediaWikiIntegrationTestCase {

	private const array NEW_FORMATTER_METHODS = [
		'bad' => 'newUnDeserializableValueFormatter',
		'commonsMedia' => 'newCommonsMediaFormatter',
		'geo-shape' => 'newGeoShapeFormatter',
		'globecoordinate' => 'newGlobeCoordinateFormatter',
		'monolingualtext' => 'newMonolingualFormatter',
		'quantity' => 'newQuantityFormatter',
		'string' => 'newStringFormatter',
		'tabular-data' => 'newTabularDataFormatter',
		'time' => 'newTimeFormatter',
		'url' => 'newUrlFormatter',
		'wikibase-entityid' => 'newEntityIdFormatter',
	];

	private const GEO_SHAPE_STORAGE_FRONTEND_URL = '//commons.wikimedia.org/wiki/';
	private const TABULAR_DATA_STORAGE_FRONTEND_URL = '//commons2.wikimedia.org/wiki/';

	protected function setUp(): void {
		parent::setUp();
		$this->overrideConfigValues( [
			MainConfigNames::ArticlePath => '/wiki/$1',
			MainConfigNames::UseInstantCommons => false,
			MainConfigNames::ForeignFileRepos => [],
		] );
	}

	/**
	 * @return WikibaseValueFormatterBuilders
	 */
	private function newWikibaseValueFormatterBuilders() {
		$termLookup = $this->createMock( TermLookup::class );
		$termLookup->method( 'getLabel' )
			->willReturnCallback( static fn ( EntityId $id, $lang ) => match ( $lang ) {
				'de' => "Name für $id",
				default => "Label for $id",
			} );
		$termLookup->method( 'getLabels' )
			->willReturnCallback( static fn ( EntityId $id ) => [
				'de' => "Name für $id",
				'en' => "Label for $id",
			] );

		$languageNameLookup = $this->createMock( LanguageNameLookup::class );
		$languageNameLookup->method( 'getName' )
			->willReturn( 'Deutsch' );
		$languageNameLookupFactory = $this->createMock( LanguageNameLookupFactory::class );
		$languageNameLookupFactory->method( 'getForLanguageCode' )
			->willReturn( $languageNameLookup );

		$urlLookup = $this->createMock( EntityUrlLookup::class );
		$urlLookup->method( 'getLinkUrl' )
			->willReturnCallback( static fn ( EntityId $id ) => "/wiki/$id" );

		$redirectResolvingLatestRevisionLookup = $this->createStub( RedirectResolvingLatestRevisionLookup::class );
		$redirectResolvingLatestRevisionLookup->method( 'lookupLatestRevisionResolvingRedirect' )
			->willReturnCallback( static fn ( EntityId $id ) => [
				123, // some non-null revision id
				$id,
			] );

		$entityTitleLookup = $this->createMock( EntityTitleLookup::class );
		$entityTitleLookup->method( 'getTitleForId' )
			->willReturnCallback(
				static fn ( EntityId $id ) => Title::makeTitle( NS_MAIN, $id->getSerialization() )
			);

		return new WikibaseValueFormatterBuilders(
			new FormatterLabelDescriptionLookupFactory(
				$termLookup,
				new TermFallbackCacheFacade( new FakeCache(), 999 ),
				$redirectResolvingLatestRevisionLookup
			),
			$languageNameLookupFactory,
			new ItemIdParser(),
			self::GEO_SHAPE_STORAGE_FRONTEND_URL,
			self::TABULAR_DATA_STORAGE_FRONTEND_URL,
			$this->createCache(),
			$this->createMock( EntityLookup::class ),
			$redirectResolvingLatestRevisionLookup,
			$this->createMock( EntityExistenceChecker::class ),
			$this->createMock( EntityTitleTextLookup::class ),
			$urlLookup,
			$this->createMock( EntityRedirectChecker::class ),
			$this->getServiceContainer()->getLanguageFactory(),
			$entityTitleLookup,
			$this->newKartographerEmbeddingHandler(),
			true,
			[ 120 ]
		);
	}

	private function newKartographerEmbeddingHandler() {
		$handler = $this->createMock( CachingKartographerEmbeddingHandler::class );

		$handler->method( 'getHtml' )
			->with(
				$this->isInstanceOf( GlobeCoordinateValue::class ),
				$this->isInstanceOf( Language::class )
			)
			->willReturn( '<kartographer-html/>' );

		$handler->method( 'getPreviewHtml' )
			->with(
				$this->isInstanceOf( GlobeCoordinateValue::class ),
				$this->isInstanceOf( Language::class )
			)
			->willReturn( '<kartographer-preview-html/>' );

		return $handler;
	}

	private static function newFormatterOptions( string $lang = 'en', array $otherOptions = [] ) {
		$fallbackChainFactory = new LanguageFallbackChainFactory();
		$fallbackChain = $fallbackChainFactory->newFromLanguageCode( $lang );

		return new FormatterOptions( [
			...$otherOptions,
			ValueFormatter::OPT_LANG => $lang,
			FormatterLabelDescriptionLookupFactory::OPT_LANGUAGE_FALLBACK_CHAIN => $fallbackChain,
		] );
	}

	private function callFactoryFunction( string $valueType, string $format, FormatterOptions $options ): ValueFormatter {
		$builders = $this->newWikibaseValueFormatterBuilders();

		$newFormatterMethod = self::NEW_FORMATTER_METHODS[$valueType];
		return $builders->$newFormatterMethod( $format, $options );
	}

	public function testNewFormatter_formats() {
		$formats = [
			SnakFormatter::FORMAT_PLAIN,
			SnakFormatter::FORMAT_WIKI,
			SnakFormatter::FORMAT_HTML,
			SnakFormatter::FORMAT_HTML_DIFF,
		];

		$options = ( new FormatterOptions() )
			->withDefaultOption( ValueFormatter::OPT_LANG, 'en' );

		foreach ( $formats as $format ) {
			foreach ( self::NEW_FORMATTER_METHODS as $valueType => $_ ) {
				$this->callFactoryFunction( $valueType, $format, $options );
				$this->addToAssertionCount( 1 );
			}
		}
	}

	/**
	 * @dataProvider provideNewFormatter
	 */
	public function testNewFormatter(
		string $valueType,
		$format,
		FormatterOptions $options,
		DataValue $value,
		$expected
	) {
		$formatter = $this->callFactoryFunction( $valueType, $format, $options );

		$text = $formatter->format( $value );
		$this->assertMatchesRegularExpression( $expected, $text );
	}

	public static function provideNewFormatter() {
		return [
			// String
			'plain string' => [
				'string',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new StringValue( 'foo bar' ),
				'@^foo bar$@',
			],
			'wikitext string' => [
				'string',
				SnakFormatter::FORMAT_WIKI,
				self::newFormatterOptions(),
				new StringValue( 'foo[bar]' ),
				'@^foo&#91;bar&#93;$@',
			],
			'html string' => [
				'string',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new StringValue( 'foo<bar>' ),
				'@^foo&lt;bar&gt;$@',
			],
			'Single-byte control characters in string' => [
				'string',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new StringValue( "\x00|\x08|\x1A|\x7F" ),
				'/^\x{FFFD}\|\x{FFFD}\|\x{FFFD}\|\x{FFFD}$/u',
			],

			// UnDeserializableValue
			'plain bad value' => [
				'bad',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new UnDeserializableValue( 'foo bar', 'xyzzy', 'broken' ),
				'@invalid@',
			],

			// Url
			'plain url' => [
				'url',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new StringValue( 'http://acme.com/' ),
				'@^http://acme\.com/$@',
			],
			'wikitext url' => [
				'url',
				SnakFormatter::FORMAT_WIKI,
				self::newFormatterOptions(),
				new StringValue( 'http://acme.com/' ),
				'@^http://acme\.com/$@',
			],
			'html url' => [
				'url',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new StringValue( 'http://acme.com/' ),
				'@^.*href="http://acme.com/".*$@',
			],

			// EntityId
			'plain item label' => [
				'wikibase-entityid',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new EntityIdValue( new ItemId( 'Q5' ) ),
				'@^Label for Q5$@',
			],
			'plain item label (with language fallback)' => [
				'wikibase-entityid',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions( 'de-ch' ), // should fall back to 'de'
				new EntityIdValue( new ItemId( 'Q5' ) ),
				'@^Name für Q5$@', // compare mock object created in newBuilders()
			],
			'item link (with entity lookup)' => [
				'wikibase-entityid',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new EntityIdValue( new ItemId( 'Q5' ) ),
				'/^<a\b[^>]* href="[^"]*\bQ5">Label for Q5<\/a>.*$/', // compare mock object created in newBuilders()
			],
			'property link (with entity lookup)' => [
				'wikibase-entityid',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new EntityIdValue( new NumericPropertyId( 'P5' ) ),
				'/^<a\b[^>]* href="[^"]*\bP5">Label for P5<\/a>.*$/',
			],

			// CommonsMedia
			'plain commons media' => [
				'commonsMedia',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new StringValue( 'Example.jpg' ),
				'@^Example.jpg$@',
			],
			'html commons link' => [
				'commonsMedia',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new StringValue( 'Example.jpg' ),
				'@^<a class="extiw" href="//commons\.wikimedia\.org/wiki/File:Example\.jpg">Example\.jpg</a>$@',
			],
			'html commons inline image' => [
				'commonsMedia',
				SnakFormatter::FORMAT_HTML_VERBOSE,
				self::newFormatterOptions(),
				new StringValue( 'DOES-NOT-EXIST-dfsdf.jpg' ),
				'@^<div.*>.*<a.*href="https://commons\.wikimedia\.org/.*DOES-NOT-EXIST.*>.*</div>$@s',
			],
			// geo-shape
			'plain geo-shape' => [
				'geo-shape',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new StringValue( 'Data:GeoShape.map' ),
				'@^Data:GeoShape.map$@',
			],
			'html geo-shape' => [
				'geo-shape',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new StringValue( 'Data:GeoShape.map' ),
				'@^<a class="extiw" href="//commons\.wikimedia\.org/wiki/Data:GeoShape\.map">Data:GeoShape\.map</a>$@',
			],
			'wikitext geo-shape' => [
				'geo-shape',
				SnakFormatter::FORMAT_WIKI,
				self::newFormatterOptions(),
				new StringValue( 'Data:GeoShape.map' ),
				'@' .
				preg_quote(
					'[//commons.wikimedia.org/wiki/Data:GeoShape.map Data:GeoShape.map]',
					'@' ) .
				'@',
			],
			// tabular-data
			'plain tabular-data' => [
				'tabular-data',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new StringValue( 'Data:TabularData.tab' ),
				'@^Data:TabularData.tab$@',
			],
			'html tabular-data' => [
				'tabular-data',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new StringValue( 'Data:TabularData.tab' ),
				'@^<a class="extiw" href="//commons2\.wikimedia\.org/wiki/Data:TabularData\.tab">Data:TabularData\.tab</a>$@',
			],
			'wikitext tabular-data' => [
				'tabular-data',
				SnakFormatter::FORMAT_WIKI,
				self::newFormatterOptions(),
				new StringValue( 'Data:TabularData.tab' ),
				'@' . preg_quote(
					'[//commons2.wikimedia.org/wiki/Data:TabularData.tab Data:TabularData.tab]',
					'@'
				) . '@',
			],
			// GlobeCoordinate
			'plain coordinate' => [
				'globecoordinate',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new GlobeCoordinateValue( new LatLongValue( -55.755786, 37.25633 ), 0.25 ),
				'@^55°45\'S, 37°15\'E$@',
			],
			'wikitext coordinate' => [
				'globecoordinate',
				SnakFormatter::FORMAT_WIKI,
				self::newFormatterOptions(),
				new GlobeCoordinateValue( new LatLongValue( 1, 2 ), 1 ),
				'@^<maplink latitude="1" longitude="2">{"type":"Feature","geometry":{"type":"Point","coordinates":\[2,1\]}}</maplink>$@',
			],
			'coordinate details' => [
				'globecoordinate',
				SnakFormatter::FORMAT_HTML_DIFF,
				self::newFormatterOptions( 'de' ),
				new GlobeCoordinateValue( new LatLongValue( -55.755786, 37.25633 ), 0.25 ),
				'@^.*55° 45\', 37° 15\'.*$@',
			],
			'coordinate kartographer html' => [
				'globecoordinate',
				SnakFormatter::FORMAT_HTML_VERBOSE,
				self::newFormatterOptions( 'de' ),
				new GlobeCoordinateValue( new LatLongValue( -55.755786, 37.25633 ), 0.25 ),
				'@^<div><kartographer-html/><div class="wikibase-kartographer-caption">55°45&apos;S, 37°15&apos;E</div></div>$@',
			],
			'coordinate kartographer preview html' => [
				'globecoordinate',
				SnakFormatter::FORMAT_HTML_VERBOSE_PREVIEW,
				self::newFormatterOptions( 'de' ),
				new GlobeCoordinateValue( new LatLongValue( -55.755786, 37.25633 ), 0.25 ),
				'@^<div><kartographer-preview-html/><div class="wikibase-kartographer-caption">55°45&apos;S, 37°15&apos;E</div></div>$@',
			],

			// Quantity
			'localized quantity' => [
				'quantity',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions( 'de' ),
				UnboundedQuantityValue::newFromNumber( '+123456.789' ),
				'@^123\.456,789$@',
			],
			'quantity details' => [
				'quantity',
				SnakFormatter::FORMAT_HTML_DIFF,
				self::newFormatterOptions( 'de' ),
				QuantityValue::newFromNumber( '+123456.789' ),
				'@^.*123\.456,789.*$@',
			],

			// Time
			'a month in 1980' => [
				'time',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new TimeValue(
					'+1980-05-01T00:00:00Z',
					0, 0, 0,
					TimeValue::PRECISION_MONTH,
					'http://www.wikidata.org/entity/Q1985727'
				),
				'/^May 1980$/',
			],
			'a gregorian day in 1520' => [
				'time',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new TimeValue(
					'+1520-05-01T00:00:00Z',
					0, 0, 0,
					TimeValue::PRECISION_DAY,
					'http://www.wikidata.org/entity/Q1985727'
				),
				'/^1 May 1520<sup class="wb-calendar-name">Gregorian<\/sup>$/',
			],
			'a gregorian day in 1520 (plain, showcalendar=auto)' => [
				'time',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions( 'en',
					[ ShowCalendarModelDecider::OPT_SHOW_CALENDAR => 'auto' ] ),
				new TimeValue(
					'+1520-05-01T00:00:00Z',
					0, 0, 0,
					TimeValue::PRECISION_DAY,
					'http://www.wikidata.org/entity/Q1985727'
				),
				'/^1 May 1520 \(Gregorian\)$/',
			],
			'a julian day in 1980' => [
				'time',
				SnakFormatter::FORMAT_HTML_DIFF,
				self::newFormatterOptions(),
				new TimeValue(
					'+1980-05-01T00:00:00Z',
					0, 0, 0,
					TimeValue::PRECISION_DAY,
					'http://www.wikidata.org/entity/Q1985786'
				),
				'/^.*>1 May 1980<sup class="wb-calendar-name">Julian<\/sup>.*$/',
			],
			'a julian day in 1980 (showcalendar=false)' => [
				'time',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions( 'en',
					[ ShowCalendarModelDecider::OPT_SHOW_CALENDAR => false ] ),
				new TimeValue(
					'+1980-05-01T00:00:00Z',
					0, 0, 0,
					TimeValue::PRECISION_DAY,
					'http://www.wikidata.org/entity/Q1985786'
				),
				'/^1 May 1980$/',
			],

			// Monolingual
			'text in english' => [
				'monolingualtext',
				SnakFormatter::FORMAT_PLAIN,
				self::newFormatterOptions(),
				new MonolingualTextValue( 'en', 'Hello World' ),
				'/^Hello World$/',
			],
			'text in german' => [
				'monolingualtext',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new MonolingualTextValue( 'de', 'Hallo Welt' ),
				'/ lang="de".*>Hallo Welt<.*Deutsch/',
			],
			'wikitext monolingual text' => [
				'monolingualtext',
				SnakFormatter::FORMAT_WIKI,
				self::newFormatterOptions(),
				new MonolingualTextValue( 'de', 'Hallo Welt' ),
				'/ lang="de".*>Hallo Welt</',
			],
			'Single-byte control characters in monolingual' => [
				'monolingualtext',
				SnakFormatter::FORMAT_HTML,
				self::newFormatterOptions(),
				new MonolingualTextValue( 'en', "\x00|\x08|\x1A|\x7F" ),
				'/>\x{FFFD}\|\x{FFFD}\|\x{FFFD}\|\x{FFFD}</u',
			],
		];
	}

	private function createCache() {
		return new TermFallbackCacheFacade(
			$this->createMock( CacheInterface::class ),
			10
		);
	}

}
