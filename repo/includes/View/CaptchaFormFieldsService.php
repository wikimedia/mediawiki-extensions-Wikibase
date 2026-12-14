<?php

declare( strict_types = 1 );

namespace Wikibase\Repo\View;

use MediaWiki\Config\Config;
use MediaWiki\Extension\ConfirmEdit\hCaptcha\HCaptcha;
use MediaWiki\Extension\ConfirmEdit\Services\CaptchaFactory;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\Language\MessageLocalizer;
use MediaWiki\Output\OutputPage;
use MediaWiki\Session\SessionManager;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * A service to make some of the logic around displaying captchas (specifically hCaptcha captchas)
 * available to multiple classes in Wikibase and other extensions (Lexeme, EntitySchema)
 *
 * @license GPL-2.0-or-later
 */
class CaptchaFormFieldsService {

	public function __construct(
		private ?CaptchaFactory $captchaFactory = null
	) {
	}

	/**
	 * This service is initialised with CaptchaFactory as an optional service. If the ConfirmEdit
	 * extension is not loaded, this will be null.
	 *
	 * @return bool
	 */
	public function hasCaptchaFactory(): bool {
		return $this->captchaFactory !== null;
	}

	/**
	 * Return the CaptchaFactory, if we have one
	 *
	 * @return CaptchaFactory|null
	 */
	public function getCaptchaFactory(): ?CaptchaFactory {
		return $this->captchaFactory;
	}

	/**
	 * The logic of whether a captcha will be triggered depends on wiki configuration, capture
	 * configuration, user, and the action being taken. Here we query the captcha factory to get a captcha
	 * and use the captcha object to see if the page / action / user triggers the display of a capture.
	 *
	 * @return SimpleCaptcha|null Null if no captcha is required.
	 */
	public function getTriggeredCaptcha( string $action, Title $title, User $user ): ?SimpleCaptcha {
		if ( $this->captchaFactory === null ) {
			return null;
		}
		$captcha = $this->captchaFactory->getGlobalInstance( $action );
		if ( $captcha->canSkipCaptcha( $user ) ) {
			return null;
		}
		return $captcha->triggersCaptcha( $action, $title ) ? $captcha : null;
	}

	/**
	 * Renders the capture as an HTML div
	 *
	 * @param SimpleCaptcha $captcha
	 * @param string $action
	 * @param string $trigger
	 * @param OutputPage $output
	 * @return string
	 */
	public function renderCaptcha( SimpleCaptcha $captcha, string $action, string $trigger, OutputPage $output ): string {
		// Some captcha implementations rely on session state.
		SessionManager::getGlobalSession()->persist();
		$captcha->setTrigger( $trigger );
		$captcha->setAction( $action );
		$formInformation = $captcha->getFormInformation( 1, $output );
		$formMetainfo = $formInformation;
		unset( $formMetainfo['html'] );
		$captcha->addFormInformationToOutput( $output, $formMetainfo );
		return Html::rawElement( 'div', [ 'class' => 'captcha' ], $formInformation['html'] );
	}

	/**
	 * ConfirmEdit only adds the privacy notice in invisible mode for hCaptcha, and we need
	 * to display the privacy notice whether or not invisible mode is set.
	 *
	 * If the caller expects the captcha to be invisible (`$isInvisble = true`) and the configured
	 * captcha is hCaptcha, add an additional div containing the hCaptcha privacy notice. Otherwise
	 * rely on ConfirmEdit to include whatever privacy notice is required in the captcha HTML
	 * itself (`renderCaptcha`).
	 *
	 * @param SimpleCaptcha|null $captcha
	 * @param Config $config
	 * @param MessageLocalizer $messageLocalizer
	 * @param bool $isInvisible
	 * @return string
	 */
	public function getCaptchaPrivacyNoticeHtml(
		?SimpleCaptcha $captcha,
		Config $config,
		MessageLocalizer $messageLocalizer,
		bool $isInvisible = false
	): string {
		if ( !$captcha instanceof HCaptcha
			|| ( !$isInvisible && $config->get( 'HCaptchaInvisibleMode' ) )
		) {
			return '';
		}
		return Html::rawElement( 'div', [ 'class' => 'h-captcha-privacy-policy' ],
			$messageLocalizer->msg( 'hcaptcha-privacy-policy' )->parse() );
	}
}
