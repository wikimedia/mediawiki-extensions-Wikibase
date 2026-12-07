const captcha = require( './resolveCaptcha.js' );

/**
 * Submit classic entity edits using the shared CAPTCHA helper.
 *
 * @license GPL-2.0-or-later
 * @param {mw.Api} api
 * @param {string} tokenType
 * @param {Object} params
 * @param {Object} options See withCaptcha()
 * @return {jQuery.Promise}
 */
function postWithCaptcha( api, tokenType, params, options ) {
	const deferred = $.Deferred();

	Promise.resolve()
		.then( () => options.checkUpFront === false ? null : captcha.getCaptchaIfRequired( {
			interfaceName: options.interfaceName || 'wikibase',
			captchaParent: options.captchaParent
		} ) )
		.then( ( captchaParams ) => {
			const submissionParams = Object.assign( {}, params, captchaParams );

			return api.postWithToken( tokenType, submissionParams ).then(
				( response ) => {
					deferred.resolve( response );
				},
				( code, response ) => {
					const captchaData = captcha.extractCaptchaData( response );

					if ( !captchaData ) {
						deferred.reject( code, response );
						return;
					}

					return captcha.resolveCaptchaAndResubmit(
						submissionParams,
						{
							interfaceName: options.interfaceName || 'wikibase',
							captchaData: captchaData,
							api: api,
							captchaParent: options.captchaParent
						}
					).then( ( result ) => {
						deferred.resolve( result );
					} );
				}
			);
		} )
		.catch( ( error ) => {
			const apiError = error && ( error.error || ( error.errors && error.errors[ 0 ] ) );

			if ( apiError && apiError.code ) {
				deferred.reject( apiError.code, error );
			} else {
				deferred.reject( 'captcha-failed', {
					textStatus: 'captcha-failed',
					exception: error
				} );
			}
		} );

	return deferred.promise();
}

module.exports = {
	/**
	 * Wrap an mw.Api so that RepoApi's writes resolve CAPTCHAs with the shared helper.
	 *
	 * @param {mw.Api} api
	 * @param {Object} [options]
	 * @param {boolean} [options.checkUpFront=true] Pass false when `api` is another wiki's API:
	 *   this wiki's config does not say whether that wiki needs a CAPTCHA.
	 * @param {string} [options.interfaceName='wikibase'] Interface name for the hCaptcha metrics
	 * @param {HTMLElement} [options.captchaParent] Element to render the CAPTCHA in, instead of
	 *   the document body
	 * @return {{get: Function, postWithToken: Function}}
	 */
	withCaptcha: ( api, options ) => ( {
		get: ( ...args ) => api.get( ...args ),
		postWithToken: ( tokenType, params ) => postWithCaptcha( api, tokenType, params, options || {} )
	} )
};
