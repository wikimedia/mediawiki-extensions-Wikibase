<?php

declare( strict_types = 1 );

namespace Wikibase\Repo\Specials;

use Exception;
use MediaWiki\Extension\ConfirmEdit\CaptchaTriggers;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\Message\Message;
use MediaWiki\Title\Title;
use Wikibase\DataModel\Entity\EntityIdParser;
use Wikibase\DataModel\Entity\EntityIdParsingException;
use Wikibase\DataModel\Entity\Item;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Services\Lookup\UnresolvedEntityRedirectException;
use Wikibase\Lib\Store\EntityNamespaceLookup;
use Wikibase\Lib\Store\EntityTitleLookup;
use Wikibase\Lib\UserInputException;
use Wikibase\Repo\AnonymousEditWarningBuilder;
use Wikibase\Repo\Interactors\ItemMergeException;
use Wikibase\Repo\Interactors\ItemMergeInteractor;
use Wikibase\Repo\Interactors\TokenCheckInteractor;
use Wikibase\Repo\Localizer\ExceptionLocalizer;
use Wikibase\Repo\View\CaptchaFormFieldsService;
use Wikimedia\Message\MessageValue;

/**
 * Special page for merging one item to another.
 *
 * @license GPL-2.0-or-later
 * @author Bene* < benestar.wikimedia@gmail.com >
 * @author Daniel Kinzler
 */
class SpecialMergeItems extends SpecialWikibasePage {

	private AnonymousEditWarningBuilder $anonymousEditWarningBuilder;
	private CaptchaFormFieldsService $captchaFormFieldsService;
	private EntityIdParser $idParser;
	private ExceptionLocalizer $exceptionLocalizer;
	private ItemMergeInteractor $interactor;
	private EntityTitleLookup $titleLookup;
	private EntityNamespaceLookup $entityNamespaceLookup;
	private TokenCheckInteractor $tokenCheck;
	private bool $isMobileView;
	private ?SimpleCaptcha $captcha = null;

	public function __construct(
		AnonymousEditWarningBuilder $anonymousEditWarningBuilder,
		CaptchaFormFieldsService $captchaFormFieldsService,
		EntityIdParser $idParser,
		EntityNamespaceLookup $entityNamespaceLookup,
		EntityTitleLookup $titleLookup,
		ExceptionLocalizer $exceptionLocalizer,
		ItemMergeInteractor $interactor,
		bool $isMobileView,
		TokenCheckInteractor $tokenCheck,
	) {
		parent::__construct( 'MergeItems' );

		$this->anonymousEditWarningBuilder = $anonymousEditWarningBuilder;
		$this->captchaFormFieldsService = $captchaFormFieldsService;
		$this->idParser = $idParser;
		$this->exceptionLocalizer = $exceptionLocalizer;
		$this->interactor = $interactor;
		$this->titleLookup = $titleLookup;
		$this->entityNamespaceLookup = $entityNamespaceLookup;
		$this->tokenCheck = $tokenCheck;
		$this->isMobileView = $isMobileView;
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return 'item-merge';
	}

	/** @inheritDoc */
	public function doesWrites() {
		return true;
	}

	/**
	 * @throws UserInputException
	 */
	private function getItemIdParam( string $name ): ?ItemId {
		$rawId = $this->getTextParam( $name );

		if ( $rawId === '' ) {
			return null;
		}

		try {
			$id = $this->idParser->parse( $rawId );

			if ( !( $id instanceof ItemId ) ) {
				throw new UserInputException(
					'wikibase-itemmerge-not-item',
					[],
					"$name \"$rawId\" does not refer to an Item"
				);
			}

			return $id;
		} catch ( EntityIdParsingException ) {
			throw new UserInputException(
				'wikibase-wikibaserepopage-invalid-id',
				[ $rawId ],
				"$name \"$rawId\" is not valid"
			);
		}
	}

	private function getStringListParam( string $name ): array {
		$list = $this->getTextParam( $name );

		return $list === '' ? [] : explode( '|', $list );
	}

	private function getTextParam( string $name ): string {
		return trim( $this->getRequest()->getText( $name, '' ) );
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
			$fromId = $this->getItemIdParam( 'fromid' );
			$toId = $this->getItemIdParam( 'toid' );

			$ignoreConflicts = $this->getStringListParam( 'ignoreconflicts' );
			$summary = $this->getTextParam( 'summary' );

			if ( $fromId && $toId ) {
				$success = $this->getStringListParam( 'success' );
				if ( count( $success ) === 2 && ctype_digit( $success[0] ) && ctype_digit( $success[1] ) ) {
					// redirected back here after a successful edit + temp user, show success now
					// (the success may be inaccurate if users created this URL manually, but that’s harmless)
					$this->showSuccess( $fromId, $toId, (int)$success[0], (int)$success[1] );
				} else {
					$this->mergeItems( $fromId, $toId, $ignoreConflicts, $summary );
				}
			}
		} catch ( ItemMergeException $ex ) {
			$this->captcha = $this->captchaFormFieldsService->hasCaptchaFactory() ? $this->getCaptchaForPage() : null;
			$captchaErrorMessage = new MessageValue( 'captcha-edit-fail' );
			if (
				$this->captcha !== null &&
				array_reduce(
					$ex->getOriginalErrorMessages(),
					fn ( $match, $message ) => $match || $message->isSameAs( $captchaErrorMessage ),
					false
				)
			) {
				$message = $this->captcha->getError() === 'missing-token'
					? 'wikibase-entityform-hcaptcha-fail'
					: 'wikibase-captcha-fail';
				$errorHtml = $this->msg( $message )->parse();
			} elseif ( $ex->getPrevious() instanceof UnresolvedEntityRedirectException ) {
				$errorHtml = $this->msg( 'wikibase-itemmerge-redirect' )->parse();
			} else {
				$this->showExceptionMessage( $ex );
			}
		} catch ( Exception $ex ) {
			$this->showExceptionMessage( $ex );
		}

		$this->createForm( $errorHtml );
	}

	protected function getCaptchaForPage(): ?SimpleCaptcha {
		// Reuse the fake title the save path builds in
		// MediaWikiEditFilterHookRunner::getContextForEditFilter().
		$namespace = $this->entityNamespaceLookup->getEntityNamespace( Item::ENTITY_TYPE );
		$title = Title::makeTitle( $namespace, 'MergeItems' );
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

	/**
	 * @param ItemId $fromId
	 * @param ItemId $toId
	 * @param string[] $ignoreConflicts
	 * @param string $summary
	 */
	private function mergeItems( ItemId $fromId, ItemId $toId, array $ignoreConflicts, $summary ): void {
		$this->tokenCheck->checkRequestToken( $this->getContext(), 'wpEditToken' );

		$status = $this->interactor->mergeItems( $fromId, $toId, $this->getContext(), $ignoreConflicts, $summary );
		$newRevisionFromId = $status->getFromEntityRevision()->getRevisionId();
		$newRevisionToId = $status->getToEntityRevision()->getRevisionId();
		$savedTempUser = $status->getTempUserToAnnounce();
		if ( $savedTempUser !== null ) {
			$redirectUrl = '';
			$this->getHookRunner()->onTempUserCreatedRedirect(
				$this->getRequest()->getSession(),
				$savedTempUser,
				$this->getPageTitle()->getPrefixedDBkey(),
				"fromid={$fromId->getSerialization()}&toid={$toId->getSerialization()}" .
					"&success=$newRevisionFromId|$newRevisionToId",
				'',
				$redirectUrl
			);
			if ( $redirectUrl ) {
				$this->getOutput()->redirect( $redirectUrl );
				return; // success will be shown when returning here from redirect
			}
		}

		$this->showSuccess( $fromId, $toId, $newRevisionFromId, $newRevisionToId );
	}

	private function showSuccess( ItemId $fromId, ItemId $toId, int $newRevisionFromId, int $newRevisionToId ): void {
		$linkRenderer = $this->getLinkRenderer();
		$fromTitle = $this->titleLookup->getTitleForId( $fromId );
		$toTitle = $this->titleLookup->getTitleForId( $toId );

		$this->getOutput()->addWikiMsg(
			'wikibase-mergeitems-success',
			Message::rawParam(
				$linkRenderer->makePreloadedLink(
					$fromTitle,
					$fromId->getSerialization(),
					'mw-redirect',
					[],
					[ 'redirect' => 'no' ]
				)
			),
			$newRevisionFromId,
			Message::rawParam(
				$linkRenderer->makeKnownLink(
					$toTitle,
					$toId->getSerialization()
				)
			),
			$newRevisionToId
		);
	}

	/**
	 * Creates the HTML form for merging two items.
	 */
	protected function createForm( ?string $errorHtml ): void {
		// T324991
		if ( !$this->isMobileView ) {
			$this->getOutput()->addModules( 'wikibase.special.mergeItems' );
		}
		$this->getOutput()->addModuleStyles( 'wikibase.special.mergeItems.styles' );

		$pre = '';
		if ( !$this->getUser()->isRegistered() ) {
			$this->getOutput()->addModuleStyles( 'mediawiki.codex.messagebox.styles' );
			$pre = Html::warningBox(
				$this->msg( $this->anonymousEditWarningBuilder->buildAnonymousEditWarningMessage( $this->getFullTitle() ) )
					->parse()
			);
		}

		$formElements = $this->getFormElements();
		$this->addCaptchaIfRequired( $formElements );

		$form = HTMLForm::factory( 'ooui', $formElements, $this->getContext() )
			->setId( 'wb-mergeitems-form1' )
			->setPreHtml( $pre )
			->setHeaderHtml( $this->msg( 'wikibase-mergeitems-intro' )->parse() )
			->setSubmitID( 'wb-mergeitems-submit' )
			->setSubmitName( 'wikibase-mergeitems-submit' )
			->setSubmitTextMsg( 'wikibase-mergeitems-submit' )
			->setWrapperLegendMsg( 'special-mergeitems' )
			->setSubmitCallback( function () {// no-op
			} );

		if ( $errorHtml ) {
			$this->getOutput()->addModuleStyles( 'mediawiki.codex.messagebox.styles' );
			$form->addHeaderHtml( Html::errorBox( $errorHtml ) );
		}

		$form->addFooterHtml(
			$this->captchaFormFieldsService->getCaptchaPrivacyNoticeHtml( $this->captcha, $this->getConfig(), $this, true )
		);
		$form->show();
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
				'id' => 'wb-mergeitems-fromid',
				'label-message' => 'wikibase-mergeitems-fromid',
			],
			'toid' => [
				'name' => 'toid',
				'default' => $this->getRequest()->getVal( 'toid' ),
				'type' => 'text',
				'id' => 'wb-mergeitems-toid',
				'label-message' => 'wikibase-mergeitems-toid',
			],
		];
		// TODO: Selector for ignoreconflicts
	}

	private function addCaptchaIfRequired( array &$formElements ) {
		if ( !$this->captchaFormFieldsService->hasCaptchaFactory() ) {
			return;
		}
		$this->captcha = $captcha = $this->getCaptchaForPage();
		if ( $captcha === null ) {
			return;
		}
		$formElements['captcha'] = [
			'type' => 'info',
			// Rendered after submit so the widget can show a failed attempt.
			'nodata' => true,
			// Drop ConfirmEdit's invisible-mode privacy notice; execute() adds it below the button.
			'default' => fn (): string => preg_replace( '~<div class="h-captcha-privacy-policy">.*?</div>~s', '',
				$this->captchaFormFieldsService->renderCaptcha( $captcha, CaptchaTriggers::EDIT, 'merge items', $this->getOutput() ) ),
			'raw' => true,
		];
	}

}
