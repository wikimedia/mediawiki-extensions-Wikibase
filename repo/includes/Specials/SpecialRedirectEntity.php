<?php

declare( strict_types = 1 );

namespace Wikibase\Repo\Specials;

use Exception;
use MediaWiki\Extension\ConfirmEdit\CaptchaTriggers;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\Title\Title;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Entity\EntityIdParser;
use Wikibase\DataModel\Entity\EntityIdParsingException;
use Wikibase\DataModel\Entity\Item;
use Wikibase\Lib\Store\EntityNamespaceLookup;
use Wikibase\Lib\UserInputException;
use Wikibase\Repo\AnonymousEditWarningBuilder;
use Wikibase\Repo\Interactors\ItemRedirectCreationInteractor;
use Wikibase\Repo\Interactors\TokenCheckInteractor;
use Wikibase\Repo\Localizer\ExceptionLocalizer;
use Wikibase\Repo\View\CaptchaFormFieldsService;

/**
 * Special page for creating redirects between entities
 *
 * @license GPL-2.0-or-later
 * @author Addshore
 */
class SpecialRedirectEntity extends SpecialWikibasePage {

	private AnonymousEditWarningBuilder $anonymousEditWarningBuilder;
	private CaptchaFormFieldsService $captchaFormFieldsService;
	private EntityIdParser $idParser;
	private ExceptionLocalizer $exceptionLocalizer;
	private ItemRedirectCreationInteractor $interactor;
	private TokenCheckInteractor $tokenCheck;

	private EntityNamespaceLookup $entityNamespaceLookup;

	private ?SimpleCaptcha $captcha = null;

	private ?string $successHtml = null;

	public function __construct(
		AnonymousEditWarningBuilder $anonymousEditWarningBuilder,
		CaptchaFormFieldsService $captchaFormFieldsService,
		EntityIdParser $idParser,
		EntityNamespaceLookup $entityNamespaceLookup,
		ExceptionLocalizer $exceptionLocalizer,
		ItemRedirectCreationInteractor $interactor,
		TokenCheckInteractor $tokenCheck,
	) {
		parent::__construct( 'RedirectEntity' );

		$this->anonymousEditWarningBuilder = $anonymousEditWarningBuilder;
		$this->captchaFormFieldsService = $captchaFormFieldsService;
		$this->idParser = $idParser;
		$this->exceptionLocalizer = $exceptionLocalizer;
		$this->interactor = $interactor;
		$this->tokenCheck = $tokenCheck;
		$this->entityNamespaceLookup = $entityNamespaceLookup;
	}

	/**
	 * @throws UserInputException
	 */
	private function getEntityIdParam( string $name ): ?EntityId {
		$rawId = $this->getTextParam( $name );

		if ( $rawId === '' ) {
			return null;
		}

		try {
			return $this->idParser->parse( $rawId );
		} catch ( EntityIdParsingException ) {
			throw new UserInputException(
				'wikibase-wikibaserepopage-invalid-id',
				[ $rawId ],
				"$name \"$rawId\" is not valid"
			);
		}
	}

	private function getTextParam( string $name ): string {
		$value = $this->getRequest()->getText( $name, '' );
		return trim( $value );
	}

	/**
	 * @see SpecialWikibasePage::execute
	 *
	 * @param string|null $subPage
	 */
	public function execute( $subPage ) {
		parent::execute( $subPage );

		$this->checkPermissions();
		$this->checkBlocked();
		$this->checkReadOnly();

		$this->setHeaders();
		$this->outputHeader();
		$errorHtml = null;

		try {
			$fromId = $this->getEntityIdParam( 'fromid' );
			$toId = $this->getEntityIdParam( 'toid' );

			if ( $fromId && $toId ) {
				if ( $this->getRequest()->getBool( 'success' ) ) {
					// redirected back here after a successful edit + temp user, show success now
					// (the success may be inaccurate if users created this URL manually, but that’s harmless)
					$this->showSuccess( $fromId, $toId );
				} else {
					$this->redirectEntity( $fromId, $toId );
				}
			}
		} catch ( Exception $ex ) {
			$this->captcha = $this->captchaFormFieldsService->hasCaptchaFactory() ? $this->getCaptchaForPage() : null;
			if ( $this->captcha !== null && $this->isCaptchaFailure( $this->captcha ) ) {
				$errorHtml = $this->msg( $this->captcha->getError() === 'missing-token'
					? 'wikibase-entityform-hcaptcha-fail'
					: 'wikibase-captcha-fail' )->parse();
			} else {
				$this->showExceptionMessage( $ex );
			}
		}

		$this->captcha ??= $this->getCaptchaForPage();
		$this->createForm( $errorHtml );
	}

	private function isCaptchaFailure( SimpleCaptcha $captcha ): bool {
		return $captcha->getError() === 'missing-token'
			|| $captcha->isCaptchaSolved() === false;
	}

	private function getCaptchaForPage(): ?SimpleCaptcha {
		// ConfirmEdit may not be installed, so avoid touching its classes.
		if ( !$this->captchaFormFieldsService->hasCaptchaFactory() ) {
			return null;
		}
		$namespace = $this->entityNamespaceLookup->getEntityNamespace( Item::ENTITY_TYPE );
		$title = Title::makeTitle( $namespace, 'RedirectEntity' );
		return $this->captchaFormFieldsService->getTriggeredCaptcha( CaptchaTriggers::EDIT, $title, $this->getUser() );
	}

	protected function showExceptionMessage( Exception $ex ): void {
		$msg = $this->exceptionLocalizer->getExceptionMessage( $ex );

		$this->showErrorHTML( $msg->parse() );

		// Report chained exceptions recursively
		$previousEx = $ex->getPrevious();
		if ( $previousEx ) {
			$this->showExceptionMessage( $previousEx );
		}
	}

	private function redirectEntity( EntityId $fromId, EntityId $toId ): void {
		$this->tokenCheck->checkRequestToken( $this->getContext(), 'wpEditToken' );

		$status = $this->interactor->createRedirect( $fromId, $toId, false, [], $this->getContext() );
		$savedTempUser = $status->getTempUserToAnnounce();

		if ( $savedTempUser !== null ) {
			$redirectUrl = '';
			$this->getHookRunner()->onTempUserCreatedRedirect(
				$this->getRequest()->getSession(),
				$savedTempUser,
				$this->getPageTitle()->getPrefixedDBkey(),
				"fromid={$fromId->getSerialization()}&toid={$toId->getSerialization()}&success=1",
				'',
				$redirectUrl
			);
			if ( $redirectUrl ) {
				$this->getOutput()->redirect( $redirectUrl );
				return; // success will be shown when returning here from redirect
			}
		}

		$this->showSuccess( $fromId, $toId );
	}

	private function showSuccess( EntityId $fromId, EntityId $toId ): void {
		$this->successHtml = $this->msg(
			'wikibase-redirectentity-success',
			$fromId->getSerialization(),
			$toId->getSerialization()
		)->parse();
	}

	/**
	 * Creates the HTML form for redirecting an entity
	 */
	protected function createForm( ?string $errorHtml = null ): void {
		$pre = '';
		if ( !$this->getUser()->isRegistered() ) {
			$this->getOutput()->addModuleStyles( 'mediawiki.codex.messagebox.styles' );
			$pre = Html::warningBox(
				$this->msg( $this->anonymousEditWarningBuilder->buildAnonymousEditWarningMessage( $this->getFullTitle() ) )
					->parse()
			);
		}

		$this->getOutput()->addModuleStyles( 'wikibase.special.redirectEntity.styles' );
		if ( $errorHtml !== null || $this->successHtml !== null ) {
			$this->getOutput()->addModuleStyles( 'mediawiki.codex.messagebox.styles' );
		}

		$formElements = $this->getFormElements();
		$captcha = $this->captcha;
		if ( $captcha !== null ) {
			$formElements['captcha'] = [
				'type' => 'info',
				// Rendered lazily so the widget can show a failed attempt.
				'nodata' => true,
				// Drop ConfirmEdit's invisible-mode privacy notice; it is added below the button instead.
				'default' => fn (): string => preg_replace( '~<div class="h-captcha-privacy-policy">.*?</div>~s', '',
					$this->captchaFormFieldsService->renderCaptcha(
						$captcha, CaptchaTriggers::EDIT, 'redirect entity', $this->getOutput()
					) ),
				'raw' => true,
			];
		}

		HTMLForm::factory( 'ooui', $formElements, $this->getContext() )
			->setId( 'wb-redirectentity-form1' )
			->setPreHtml( $pre )
			->addHeaderHtml( $errorHtml !== null ? Html::errorBox( $errorHtml ) : '' )
			->addHeaderHtml( $this->successHtml !== null ? Html::successBox( $this->successHtml ) : '' )
			->setSubmitID( 'wb-redirectentity-submit' )
			->setSubmitName( 'wikibase-redirectentity-submit' )
			->setSubmitTextMsg( 'wikibase-redirectentity-submit' )
			->setWrapperLegendMsg( 'special-redirectentity' )
			->addFooterHtml(
				$this->captchaFormFieldsService->getCaptchaPrivacyNoticeHtml( $this->captcha, $this->getConfig(), $this, true )
			)
			->setSubmitCallback( function () {// no-op
			} )->show();
	}

	/**
	 * @return array[]
	 */
	protected function getFormElements(): array {
		return [
			'fromid' => [
				'name' => 'fromid',
				'default' => $this->getRequest()->getVal( 'fromid' ),
				'type' => 'text',
				'id' => 'wb-redirectentity-fromid',
				'label-message' => 'wikibase-redirectentity-fromid',
				'required' => true,
			],
			'toid' => [
				'name' => 'toid',
				'default' => $this->getRequest()->getVal( 'toid' ),
				'type' => 'text',
				'id' => 'wb-redirectentity-toid',
				'label-message' => 'wikibase-redirectentity-toid',
				'required' => true,
			],
		];
	}

}
