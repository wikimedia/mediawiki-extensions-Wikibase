<?php

namespace Wikibase\Repo\Tests\Specials;

use MediaWiki\Message\Message;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use Wikibase\DataModel\Entity\Item;
use Wikibase\Repo\Content\EntityContent;
use Wikibase\Repo\WikibaseRepo;

/**
 * Test case for modify term special pages
 *
 * @license GPL-2.0-or-later
 * @author Bene* < benestar.wikimedia@gmail.com >
 */
abstract class SpecialModifyTermTestCase extends SpecialPageTestBase {

	use HtmlAssertionHelpers;

	private const USER_LANGUAGE = 'en';

	protected function setUp(): void {
		parent::setUp();

		$this->setMwGlobals( 'wgGroupPermissions', [ '*' => [ 'read' => true, 'edit' => true, 'item-term' => true ] ] );
	}

	/**
	 * Creates a new item and returns its id.
	 *
	 * @param string $language
	 * @param string $termValue
	 *
	 * @return string
	 */
	private function createNewItemWithTerms( $language, $termValue ) {
		$item = new Item();
		// add data and check if it is shown in the form
		$item->setLabel( $language, $termValue );
		$item->setDescription( $language, $termValue );
		$item->setAliases( $language, [ $termValue ] );

		// save the item
		$store = WikibaseRepo::getEntityStore();
		$store->saveEntity( $item, "testing", $this->getTestUser()->getUser(), EDIT_NEW | EntityContent::EDIT_IGNORE_CONSTRAINTS );

		// return the id
		return $item->getId()->getSerialization();
	}

	public function testRenderWithoutSubPage_AllInputFieldsPresent() {
		[ $output ] = $this->executeSpecialPage( '', null, self::USER_LANGUAGE );

		$expectedLanguage = self::USER_LANGUAGE;
		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='id'[^>]+>/",
			$output
		);
		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='language' value='" . preg_quote( $expectedLanguage, '/' ) . "'[^>]+>/",
			$output
		);
		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='value'[^>]+>/",
			$output
		);

		$this->assertHtmlContainsSubmitControl( $output );
	}

	public function testRenderWithOneSubpageValue_TreatsValueAsItemIdAndShowsOnlyTermInputField() {
		$notUserLanguage = 'de';
		$id = $this->createNewItemWithTerms( $notUserLanguage, 'some-term-value' );

		[ $output ] = $this->executeSpecialPage( $id, null, self::USER_LANGUAGE );

		$expectedLanguage = self::USER_LANGUAGE;
		$this->assertMatchesRegularExpression(
			'/<input [^>]+\bname="id" type="hidden" value="' . preg_quote( $id, '/' ) . '">/',
			$output
		);
		$this->assertMatchesRegularExpression(
			'/<input [^>]+\bname="language" type="hidden" value="' . preg_quote( $expectedLanguage, '/' ) . '">/',
			$output
		);
		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='value'[^>]+>/",
			$output
		);
		$this->assertMatchesRegularExpression(
			'/<input [^>]+\bname="remove" type="hidden" value="remove">/',
			$output
		);

		$this->assertHtmlContainsSubmitControl( $output );
	}

	public function testRenderWithTwoSubpageValues_TreatsSecondValueAsLanguageAndShowsOnlyTermInputField() {
		$id = $this->createNewItemWithTerms( $itemTermLanguage = 'de', $termValue = 'foo' );

		// execute with two subpage values
		[ $output ] = $this->executeSpecialPage( $id . '/' . $itemTermLanguage, null, self::USER_LANGUAGE );

		$this->assertMatchesRegularExpression(
			'/<input [^>]+\bname="id" type="hidden" value="' . preg_quote( $id, '/' ) . '">/',
			$output
		);
		$this->assertMatchesRegularExpression(
			'/<input [^>]+\bname="language" type="hidden" value="' . preg_quote( $itemTermLanguage, '/' ) . '">/',
			$output
		);
		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='value' value='" . preg_quote( $termValue, '/' ) . "'[^>]+>/",
			$output
		);
		$this->assertMatchesRegularExpression(
			'/<input [^>]+\bname="remove" type="hidden" value="remove">/',
			$output
		);

		$this->assertHtmlContainsSubmitControl( $output );
	}

	public function testValuePreservesWhenNothingEntered() {
		$id = $this->createNewItemWithTerms( $language = 'de', $termValue = 'foo' );

		$request = new FauxRequest( [ 'id' => $id, 'language' => $language, 'value' => '' ], true );

		[ $output ] = $this->executeSpecialPage( '', $request );

		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='value' value='" . preg_quote( $termValue, '/' ) . "'[^>]+>/",
			$output
		);
	}

	public function testGivenUserHasInsufficientPermissions_errorIsShown() {
		$this->setMwGlobals( 'wgGroupPermissions', [ '*' => [ 'read' => true, 'edit' => true, 'item-term' => false ] ] );

		$id = $this->createNewItemWithTerms( $language = 'de', $termValue = 'foo' );

		$request = new FauxRequest( [ 'id' => $id, 'language' => $language, 'value' => 'test' ], true );

		[ $output ] = $this->executeSpecialPage( '', $request, self::USER_LANGUAGE );

		$lang = $this->getServiceContainer()->getLanguageFactory()->getLanguage( self::USER_LANGUAGE );
		$this->assertStringContainsString(
			'<p class="error">' . ( new Message( 'permissionserrors', [], $lang ) )->escaped() . '</p>',
			$output
		);
	}

	public function testEscapesLanguageAndValue(): void {
		$id = $this->createNewItemWithTerms( 'en', 'foo' );

		$request = new FauxRequest( [
			'id' => $id,
			'language' => '<script>alert("language")</script>',
			'value' => '<script>alert("value")</script>',
		], true );

		[ $output ] = $this->executeSpecialPage( '', $request );

		$this->assertStringNotContainsString( '<script>alert', $output );
	}

}
