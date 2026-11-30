<?php

declare( strict_types = 1 );

namespace Wikibase\Repo\Tests\Specials;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\ConfirmEdit\Store\CaptchaHashStore;
use MediaWiki\Extension\ConfirmEdit\Store\CaptchaStore;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Request\FauxResponse;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use MediaWiki\Tests\User\TempUser\TempUserTestTrait;
use MockHttpTrait;
use Wikibase\DataModel\Entity\Item;
use Wikibase\Repo\Specials\SpecialMergeItems;
use Wikibase\Repo\WikibaseRepo;

/**
 * @covers \Wikibase\Repo\Specials\SpecialMergeItems
 *
 * @group Wikibase
 * @group SpecialPage
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class SpecialMergeItemsCaptchaTest extends SpecialPageTestBase {

	use CaptchaTestHelperProxyTrait;
	use TempUserTestTrait;
	use MockHttpTrait;

	private const PRIVACY_POLICY_NOTICE =
		'<div class="h-captcha-privacy-policy">(hcaptcha-privacy-policy)</div>';

	private Item $itemFrom;
	private Item $itemTo;

	protected function setUp(): void {
		parent::setUp();
		$this->setUserLang( 'qqx' );
		$this->clearCaptchaFactoryGlobalInstances();
		$this->unsetCaptchaStore();

		$this->itemTo = new Item();
		$this->itemTo->setLabel( 'en', 'label' );
		$this->itemTo->setDescription( 'en', 'description' );
		$this->itemTo->setAliases( 'en', [ 'alias' ] );
		WikibaseRepo::getEntityStore()->saveEntity(
			$this->itemTo, 'test', $this->getTestUser()->getUser(), EDIT_NEW
		);

		$this->itemFrom = new Item();
		$this->itemFrom->setLabel( 'en', 'label' );
		$this->itemFrom->setDescription( 'en', 'description' );
		$this->itemFrom->setAliases( 'en', [ 'alias' ] );
		WikibaseRepo::getEntityStore()->saveEntity(
			$this->itemFrom, 'test', $this->getTestUser()->getUser(), EDIT_NEW
		);
	}

	private function unsetCaptchaStore() {
		if ( !ExtensionRegistry::getInstance()->isLoaded( 'ConfirmEdit' ) ) {
			return;
		}
		CaptchaStore::unsetInstanceForTests();
	}

	protected function tearDown(): void {
		$this->clearCaptchaFactoryGlobalInstances();

		parent::tearDown();
	}

	protected function newSpecialPage(): SpecialMergeItems {
		$services = $this->getServiceContainer();

		$captchaFactory = ExtensionRegistry::getInstance()->isLoaded( 'ConfirmEdit' )
			? $this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			: null;
		return new SpecialMergeItems(
			WikibaseRepo::getAnonymousEditWarningBuilder( $services ),
			WikibaseRepo::getEntityIdParser( $services ),
			WikibaseRepo::getEntityNamespaceLookup( $services ),
			WikibaseRepo::getEntityTitleStoreLookup( $services ),
			WikibaseRepo::getExceptionLocalizer( $services ),
			WikibaseRepo::getItemMergeInteractor( $services ),
			false,
			WikibaseRepo::getSettings( $services ),
			WikibaseRepo::getTokenCheckInteractor( $services ),
			$captchaFactory
		);
	}

	public function testCaptchaWidgetRendered_WhenHCaptchaTriggersForNamespace(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringContainsString( 'h-captcha', $html );
		$this->assertStringContainsString( 'data-sitekey', $html );
	}

	public function testPrivacyPolicyNoticeRenderedBelowSubmitButton_WhenHCaptchaTriggers(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertSame( 1, substr_count( $html, self::PRIVACY_POLICY_NOTICE ) );
		$this->assertGreaterThan(
			strpos( $html, 'mw-htmlform-submit-buttons' ),
			strpos( $html, self::PRIVACY_POLICY_NOTICE )
		);
	}

	public function testPrivacyPolicyNoticeRenderedOnceBelowSubmitButton_InInvisibleMode(): void {
		$this->configureHCaptcha( [ 'edit' => true ], [ 'HCaptchaInvisibleMode' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertSame( 1, substr_count( $html, self::PRIVACY_POLICY_NOTICE ) );
		$this->assertGreaterThan(
			strpos( $html, 'mw-htmlform-submit-buttons' ),
			strpos( $html, self::PRIVACY_POLICY_NOTICE )
		);
	}

	public function testPrivacyPolicyNoticeNotRendered_WhenActiveCaptchaIsNotHCaptcha(): void {
		$this->configureHCaptcha( [ 'edit' => true ], [ 'CaptchaClass' => 'SimpleCaptcha' ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringNotContainsString( '(hcaptcha-privacy-policy)', $html );
	}

	public function testCaptchaWidgetNotRendered_WhenUserCanSkipCaptcha(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->setGroupPermissions( [ '*' => [ 'skipcaptcha' => true ] ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringNotContainsString( 'id="h-captcha"', $html );
		$this->assertStringNotContainsString( '(hcaptcha-privacy-policy)', $html );
	}

	public function testCaptchaWidgetNotRendered_WhenTriggerDisabledForNamespace(): void {
		$itemNamespace = WikibaseRepo::getEntityNamespaceLookup()->getEntityNamespace( Item::ENTITY_TYPE );
		$this->configureHCaptcha( [ 'edit' => true ], [
			'CaptchaTriggersOnNamespace' => [
				$itemNamespace => [ 'edit' => false ],
			],
		] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringNotContainsString( 'id="h-captcha"', $html );
	}

	public function testCaptchaWidgetRendered_WhenActiveCaptchaIsNotHCaptcha(): void {
		$this->configureHCaptcha( [ 'edit' => true ], [ 'CaptchaClass' => 'SimpleCaptcha' ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		// The generic API wraps any captcha's HTML in <div class="captcha">.
		$this->assertStringContainsString( 'class="captcha"', $html );
	}

	private function newSubmitRequest( array $extraData = [] ): FauxRequest {
		$request = new FauxRequest( $extraData + [
			'wpEditToken' => RequestContext::getMain()->getUser()->getEditToken(),
		], true );
		// ConfirmEdit reads the token from $wgRequest
		$this->setRequest( $request );
		return $request;
	}

	private function mockHCaptchaSiteVerify( bool $success ): void {
		$this->installMockHttp( $this->makeFakeHttpRequest(
			json_encode( [ 'success' => $success ] + ( $success ? [] : [ 'error-codes' => [ 'invalid-input-response' ] ] ) )
		) );
	}

	private function assertCaptchaFailureShown( string $html, string $messageKey ): void {
		$this->assertMatchesRegularExpression(
			'/cdx-message--error[^>]*><span class="cdx-message__icon"><\/span>' .
				'<div class="cdx-message__content">\(' . $messageKey . '\)/',
			$html
		);
		$this->assertSame( 1, substr_count( $html, "($messageKey)" ) );
		$this->assertMatchesRegularExpression( '/<div id="h-captcha" class="[^"]*mw-confirmedit-captcha-fail/', $html );
	}

	public function testSubmitWithoutCaptcha_DoesNotSaveAndShowsErrorKeepingInput(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		/** @var FauxResponse $response */
		[ $html, $response ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'fromid' => $this->itemFrom->getId()->getSerialization(),
			'toid' => $this->itemTo->getId()->getSerialization(),
		] ) );

		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertCaptchaFailureShown( $html, 'wikibase-mergeitems-hcaptcha-fail' );
		$this->assertStringContainsString( "value='" . $this->itemFrom->getId()->getSerialization() . "'", $html );
		$this->assertStringContainsString( "value='" . $this->itemTo->getId()->getSerialization() . "'", $html );
	}

	public function testSubmitWithInvalidCaptcha_DoesNotSaveAndShowsVerificationFailed(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->mockHCaptchaSiteVerify( false );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		/** @var FauxResponse $response */
		[ $html, $response ] = $this->executeSpecialPage(
			'',
			$this->newSubmitRequest( [
				'fromid' => $this->itemFrom->getId()->getSerialization(),
				'toid' => $this->itemTo->getId()->getSerialization(),
				'h-captcha-response' => 'invalid-token',
			] )
		);

		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertCaptchaFailureShown( $html, 'wikibase-captcha-fail' );
	}

	public function testSubmitWithForceShowCaptcha_DoesNotShowResubmitError(): void {
		$this->configureHCaptcha( [ 'edit' => [
			'trigger' => true,
			'config' => [ 'HCaptchaAlwaysChallengeSiteKey' => 'challenge-key' ],
		] ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		// As set by AbuseFilter's "showcaptcha".
		$this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			->getGlobalInstance( 'edit' )
			->setForceShowCaptcha( true );
		[ $html, $response ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'fromid' => $this->itemFrom->getId()->getSerialization(),
			'toid' => $this->itemTo->getId()->getSerialization(),
		] ) );

		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertStringNotContainsString( '(hcaptcha-force-show-captcha-edit)', $html );
	}

	public function testItemMergeExceptionShownWhenTriggeredAndNoCaptchaFails(): void {
		$unmergeableitemFrom = new Item();
		$unmergeableitemFrom->setLabel( 'en', 'label' );
		$unmergeableitemFrom->setDescription( 'en', 'unmergeable description' );
		$unmergeableitemFrom->setAliases( 'en', [ 'alias' ] );
		WikibaseRepo::getEntityStore()->saveEntity(
			$unmergeableitemFrom, 'test', $this->getTestUser()->getUser(), EDIT_NEW
		);
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );
		$this->configureHCaptcha( [ 'edit' => true ], [
			'CaptchaClass' => 'SimpleCaptcha',
			'CaptchaStorageClass' => CaptchaHashStore::class,
		] );

		// As set by AbuseFilter's "showcaptcha".
		$this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			->getGlobalInstance( 'edit' )
			->setForceShowCaptcha( true );
		[ $html ] = $this->executeSpecialPage( '' );
		$matches = [];
		preg_match( "/<input id='wpCaptchaId' type='hidden' value='([^']+)'/", $html, $matches );
		$this->assertNotEmpty( $matches );
		$captchaInfo = CaptchaStore::get()->retrieve( $matches[1] );

		[ $html, $response ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'fromid' => $unmergeableitemFrom->getId()->getSerialization(),
			'toid' => $this->itemTo->getId()->getSerialization(),
			'captchaword' => $captchaInfo['answer'],
			'captchaid' => $captchaInfo['index'],
		] ) );
		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertStringNotContainsString( '(wikibase-captcha-fail)', $html );
	}

	public function testItemMergeSucceedsWhenCaptchaSolved(): void {
		// Disable AutoCreateTempUser so that we are not redirected after item merge
		$this->disableAutoCreateTempUser();
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );
		$this->configureHCaptcha( [ 'edit' => true ], [
			'CaptchaClass' => 'SimpleCaptcha',
			'CaptchaStorageClass' => CaptchaHashStore::class,
		] );

		// As set by AbuseFilter's "showcaptcha".
		$this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			->getGlobalInstance( 'edit' )
			->setForceShowCaptcha( true );
		[ $html ] = $this->executeSpecialPage( '' );
		$matches = [];
		preg_match( "/<input id='wpCaptchaId' type='hidden' value='([^']+)'/", $html, $matches );
		$this->assertNotEmpty( $matches );
		$captchaInfo = CaptchaStore::get()->retrieve( $matches[1] );

		[ $html ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'fromid' => $this->itemFrom->getId()->getSerialization(),
			'toid' => $this->itemTo->getId()->getSerialization(),
			'captchaword' => $captchaInfo['answer'],
			'captchaid' => $captchaInfo['index'],
		] ) );
		$this->assertStringNotContainsString( 'class="error"', $html );
		$this->assertMatchesRegularExpression( '!\(wikibase-mergeitems-success: .*' . $this->itemFrom->getId()->getSerialization() .
			'.*, \d+, .*' . $this->itemTo->getId()->getSerialization() . '.*, \d+\)!', $html, 'Expected success message' );
	}

	public static function provideFeatureFlag(): iterable {
		yield 'flag enabled' => [ true ];
		yield 'flag disabled' => [ false ];
	}

	/** @dataProvider provideFeatureFlag */
	public function testCaptchaWidgetRendered_OnlyWhenFeatureFlagEnabled( bool $flag ): void {
		// TODO: Remove this test once the feature flag is removed and hCaptcha is always enabled.
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( $flag );

		[ $html ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'fromid' => $this->itemFrom->getId()->getSerialization(),
			'toid' => $this->itemTo->getId()->getSerialization(),
		] ) );

		if ( $flag ) {
			$this->assertStringContainsString( 'id="h-captcha"', $html );
		} else {
			$this->assertStringNotContainsString( 'id="h-captcha"', $html );
		}
	}

	public function testSubmitButtonNameIsNotSubmit(): void {
		[ $html ] = $this->executeSpecialPage();
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		$this->assertMatchesRegularExpression(
			'~\bname=[\'"]wikibase-mergeitems-submit[\'"]~',
			$html,
			'Submit button must use the namespaced name'
		);
		$this->assertDoesNotMatchRegularExpression(
			'~\bname=[\'"]submit[\'"]~',
			$html,
			'name="submit" shadows HTMLFormElement.submit() and must not appear'
		);
	}

	private function configureTmpEnableHCaptchaIntegrationFlag( bool $flag ) {
		$settings = clone WikibaseRepo::getSettings();
		$settings->setSetting( 'tmpEnableHCaptchaIntegration', $flag );
		$this->setService( 'WikibaseRepo.Settings', $settings );
	}

}
