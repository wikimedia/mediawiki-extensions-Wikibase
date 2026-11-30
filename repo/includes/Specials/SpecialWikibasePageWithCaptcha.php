<?php

namespace Wikibase\Repo\Specials;

use MediaWiki\Extension\ConfirmEdit\hCaptcha\HCaptcha;
use MediaWiki\Extension\ConfirmEdit\Services\CaptchaFactory;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\Session\SessionManager;
use MediaWiki\Title\Title;

/**
 * Abstract base class for special pages of the Wikibase extension that
 * display a Captcha.
 *
 * @license GPL-2.0-or-later
 */
abstract class SpecialWikibasePageWithCaptcha extends SpecialWikibasePage {

	private ?CaptchaFactory $captchaFactory;

	/**
	 * @param string $title The title of the special page
	 * @param CaptchaFactory|null $captchaFactory Null when ConfirmEdit is not installed.
	 */
	public function __construct(
		$title,
		?CaptchaFactory $captchaFactory = null
	) {
		parent::__construct( $title );
		$this->captchaFactory = $captchaFactory;
	}

	protected function hasCaptchaFactory(): bool {
		return $this->captchaFactory !== null;
	}

	/** @return SimpleCaptcha|null Null if no captcha is required. */
	protected function getTriggeredCaptcha( string $action, Title $title ): ?SimpleCaptcha {
		if ( $this->captchaFactory === null ) {
			return null;
		}
		$captcha = $this->captchaFactory->getGlobalInstance( $action );
		if ( $captcha->canSkipCaptcha( $this->getUser() ) ) {
			return null;
		}
		return $captcha->triggersCaptcha( $action, $title ) ? $captcha : null;
	}

	protected function renderCaptcha( SimpleCaptcha $captcha, string $action, string $trigger ): string {
		// Some captcha implementations rely on session state.
		SessionManager::getGlobalSession()->persist();
		$captcha->setTrigger( $trigger );
		$captcha->setAction( $action );
		$output = $this->getOutput();
		$formInformation = $captcha->getFormInformation( 1, $output );
		$formMetainfo = $formInformation;
		unset( $formMetainfo['html'] );
		$captcha->addFormInformationToOutput( $output, $formMetainfo );
		return Html::rawElement( 'div', [ 'class' => 'captcha' ], $formInformation['html'] );
	}

	// ConfirmEdit only adds the privacy notice in invisible mode, so we force it.
	protected function getCaptchaPrivacyNoticeHtml( ?SimpleCaptcha $captcha, bool $isInvisible = false ): string {
		if ( !$captcha instanceof HCaptcha
			|| ( !$isInvisible && $this->getConfig()->get( 'HCaptchaInvisibleMode' ) )
		) {
			return '';
		}
		return Html::rawElement( 'div', [ 'class' => 'h-captcha-privacy-policy' ],
			$this->msg( 'hcaptcha-privacy-policy' )->parse() );
	}

}
