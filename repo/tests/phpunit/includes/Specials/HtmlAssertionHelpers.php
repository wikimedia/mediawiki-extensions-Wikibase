<?php

namespace Wikibase\Repo\Tests\Specials;

/**
 * @license GPL-2.0-or-later
 */
trait HtmlAssertionHelpers {
	/**
	 * @param string $html
	 * @param string $name
	 */
	protected function assertHtmlContainsInputWithName( $html, $name ) {
		$this->assertMatchesRegularExpression(
			"/<input [^>]+\bname='" . preg_quote( $name, '/' ) . "'[^>]+>/",
			$html
		);
	}

	/**
	 * @param string $html
	 * @param string $name
	 * @param string $value
	 */
	protected function assertHtmlContainsInputWithNameAndValue( $html, $name, $value ) {
		$this->assertMatchesRegularExpression(
			'/<input [^>]*\bname=["\']' . preg_quote( $name, '/' ) . '["\'] [^>]*\bvalue=["\']' .
				preg_quote( $value, '/' ) . '["\'][^>]*>/',
			$html
		);
	}

	/**
	 * @param string $html
	 * @param string $name
	 */
	protected function assertHtmlContainsSelectWithName( $html, $name ) {
		$this->assertMatchesRegularExpression(
			"/<select [^>]+\bname='" . preg_quote( $name, '/' ) . "'[^>]+>/",
			$html
		);
	}

	/**
	 * @param string $html
	 * @param string $name
	 * @param string $value
	 */
	protected function assertHtmlContainsSelectWithNameAndSelectedValue( $html, $name, $value ) {
		$this->assertMatchesRegularExpression(
			"/<select [^>]+\bname='" . preg_quote( $name, '/' ) . "[^>]+'>.*<option value='" .
				preg_quote( $value, '/' ) . "' selected='selected'>/",
			$html
		);
	}

	/**
	 * @param string $html
	 */
	protected function assertHtmlContainsSubmitControl( $html ) {
		$this->assertMatchesRegularExpression(
			"/<button type='submit'[^>]+>/",
			$html
		);
	}

	protected function assertHtmlContainsErrorMessage( string $html, string $messageText ) {
		$this->assertMatchesRegularExpression(
			'/<div [^>]*\bclass=["\'][^"\']*\b(error|oo-ui-flaggedElement-error|cdx-message--error)\b[^"\']*["\'][^>]*>.*' .
				preg_quote( $messageText, '/' ) . '.*<\/div>/',
			$html
		);
	}

}
