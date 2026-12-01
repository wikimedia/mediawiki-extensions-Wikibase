const $ = require( '../../../../lib/resources/packages/wikibase-api/node_modules/jquery/dist/jquery.js' );
const captcha = require( '../../../../lib/resources/captcha/lib.js' );

describe( 'classic CAPTCHA save handling', () => {
	let api, widget;
	let previousDollar;

	const descriptor = { type: 'hcaptcha' };
	const blockedResponse = {
		errors: [
			{
				code: 'captcha-required',
				data: { captcha: descriptor }
			}
		]
	};
	const submission = {
		captchaid: '',
		captchaword: 'test-token'
	};
	const params = {
		action: 'wbsetclaim',
		claim: '{"id":"Q2$test","value":"Blue"}',
		baserevid: 123
	};

	function success( response ) {
		return $.Deferred().resolve( response ).promise();
	}

	function failure( code, response ) {
		return $.Deferred().reject( code, response ).promise();
	}

	beforeEach( () => {
		previousDollar = global.$;
		// eslint-disable-next-line no-jquery/variable-pattern
		global.$ = $;

		widget = {
			updateForFailure: jest.fn().mockResolvedValue( false ),
			renderCaptcha: jest.fn().mockResolvedValue( undefined ),
			getCaptchaDataForSubmission: jest.fn().mockResolvedValue( submission )
		};

		mw.libs = {
			confirmEdit: {
				CaptchaWidget: jest.fn().mockImplementation( () => widget )
			}
		};

		mw.loader.getState.mockReturnValue( 'ready' );
		mw.loader.using.mockResolvedValue( () => captcha );

		api = new mw.Api();
		api.assertCurrentUser.mockImplementation( ( request ) => request );
	} );

	afterEach( () => {
		global.$ = previousDollar;
	} );

	describe( 'when captcha is needed for edits', () => {
		beforeEach( () => {
			// simulates 'wgConfirmEditCaptchaNeededForGenericEdit' being enabled
			mw.config.get.mockReturnValue( 'hcaptcha' );
		} );

		it( 'resubmits a blocked edit with the CAPTCHA token and original data', async () => {
			const saved = {
				success: 1,
				claim: { id: 'Q2$test' }
			};

			api.postWithToken.mockReturnValue(
				failure( 'captcha-required', blockedResponse )
			);
			api.postWithEditToken.mockReturnValue( success( saved ) );

			const result = await captcha.withCaptcha( api ).postWithToken( 'csrf', params );

			const originalAndCaptchaParams = Object.assign( {}, params, submission );

			expect( api.postWithToken ).toHaveBeenCalledWith( 'csrf', originalAndCaptchaParams );
			expect( mw.libs.confirmEdit.CaptchaWidget ).toHaveBeenCalledTimes( 2 );
			expect( widget.updateForFailure ).toHaveBeenCalledWith( descriptor );
			expect( api.postWithEditToken ).toHaveBeenCalledWith( originalAndCaptchaParams );
			expect( result ).toBe( saved );
			expect( params ).not.toHaveProperty( 'captchaword' );
		} );

		it( 'passes the interface name and element to the up-front CAPTCHA', async () => {
			const parent = document.body.appendChild( document.createElement( 'div' ) );
			try {
				let renderedIn = null;
				mw.libs.confirmEdit.CaptchaWidget.mockImplementation( ( config ) => {
					renderedIn = config.container.parentNode;
					return widget;
				} );
				api.postWithToken.mockReturnValue( success( { success: 1 } ) );

				await captcha.withCaptcha( api, { interfaceName: 'test-interface', captchaParent: parent } )
					.postWithToken( 'csrf', params );

				expect( mw.libs.confirmEdit.CaptchaWidget ).toHaveBeenCalledWith(
					expect.objectContaining( { interfaceName: 'test-interface' } )
				);
				expect( renderedIn ).toBe( parent );
				expect( api.postWithToken ).toHaveBeenCalledWith( 'csrf', Object.assign( {}, params, submission ) );
			} finally {
				parent.remove();
			}
		} );

		it( 'preserves both rejection arguments when the retry fails', async () => {
			const response = {
				errors: [ { code: 'assertanonfailed' } ]
			};

			api.postWithToken.mockReturnValue(
				failure( 'captcha-required', blockedResponse )
			);
			api.postWithEditToken.mockReturnValue(
				failure( 'assertanonfailed', response )
			);

			const rejection = await new Promise( ( resolve, reject ) => {
				captcha.withCaptcha( api ).postWithToken( 'csrf', params ).then(
					() => reject( new Error( 'Expected the save to fail' ) ),
					( code, details ) => resolve( { code, details } )
				);
			} );

			expect( rejection ).toEqual( {
				code: 'assertanonfailed',
				details: response
			} );
		} );
	} );

	describe( 'when the API is another wiki\'s (checkUpFront: false)', () => {
		beforeEach( () => {
			// This wiki's config says edits need a CAPTCHA; the other wiki decides on its own
			mw.config.get.mockReturnValue( 'hcaptcha' );
		} );

		it( 'sends no CAPTCHA up front and saves when the other wiki does not ask for one', async () => {
			const saved = { success: 1 };
			api.postWithToken.mockReturnValue( success( saved ) );

			const result = await captcha.withCaptcha( api, { checkUpFront: false } )
				.postWithToken( 'csrf', params );

			expect( api.postWithToken ).toHaveBeenCalledWith( 'csrf', params );
			expect( mw.libs.confirmEdit.CaptchaWidget ).not.toHaveBeenCalled();
			expect( result ).toBe( saved );
		} );

		it( 'shows the CAPTCHA and resubmits through the same API when the other wiki asks', async () => {
			const saved = { success: 1 };
			api.postWithToken.mockReturnValue( failure( 'captcha-required', blockedResponse ) );
			api.postWithEditToken.mockReturnValue( success( saved ) );

			const result = await captcha.withCaptcha( api, { checkUpFront: false } )
				.postWithToken( 'csrf', params );

			expect( api.postWithToken ).toHaveBeenCalledWith( 'csrf', params );
			expect( mw.libs.confirmEdit.CaptchaWidget ).toHaveBeenCalledTimes( 1 );
			expect( widget.updateForFailure ).toHaveBeenCalledWith( descriptor );
			expect( api.postWithEditToken ).toHaveBeenCalledWith( Object.assign( {}, params, submission ) );
			// postWithEditToken is shared by every mw.Api mock, so check that it ran on this one
			expect( api.postWithEditToken.mock.contexts[ 0 ] ).toBe( api );
			expect( result ).toBe( saved );
		} );

		it( 'renders the CAPTCHA in the given element and removes it afterwards', async () => {
			const parent = document.body.appendChild( document.createElement( 'div' ) );
			try {
				let renderedIn = null;
				mw.libs.confirmEdit.CaptchaWidget.mockImplementation( ( config ) => {
					renderedIn = config.container.parentNode;
					return widget;
				} );
				api.postWithToken.mockReturnValue( failure( 'captcha-required', blockedResponse ) );
				api.postWithEditToken.mockReturnValue( success( { success: 1 } ) );

				await captcha.withCaptcha( api, { checkUpFront: false, captchaParent: parent } )
					.postWithToken( 'csrf', params );

				expect( renderedIn ).toBe( parent );
				expect( parent.children ).toHaveLength( 0 );
			} finally {
				parent.remove();
			}
		} );

		it( 'passes the interface name to the CAPTCHA widget', async () => {
			api.postWithToken.mockReturnValue( failure( 'captcha-required', blockedResponse ) );
			api.postWithEditToken.mockReturnValue( success( { success: 1 } ) );

			await captcha.withCaptcha( api, { checkUpFront: false, interfaceName: 'wikibase-linkitem' } )
				.postWithToken( 'csrf', params );

			expect( mw.libs.confirmEdit.CaptchaWidget ).toHaveBeenCalledWith(
				expect.objectContaining( { interfaceName: 'wikibase-linkitem' } )
			);
		} );
	} );

	describe( 'when captcha is NOT needed for edits', () => {
		beforeEach( () => {
			// simulates 'wgConfirmEditCaptchaNeededForGenericEdit' being false
			mw.config.get.mockReturnValue( false );
		} );

		// The server can still require a CAPTCHA, like for an AbuseFilter match.
		it( 'sends no CAPTCHA up front but resubmits with one when the server asks', async () => {
			const saved = {
				success: 1,
				claim: { id: 'Q2$test' }
			};

			api.postWithToken.mockReturnValue(
				failure( 'captcha-required', blockedResponse )
			);
			api.postWithEditToken.mockReturnValue( success( saved ) );

			const result = await captcha.withCaptcha( api ).postWithToken( 'csrf', params );

			expect( api.postWithToken ).toHaveBeenCalledWith( 'csrf', params );
			expect( mw.libs.confirmEdit.CaptchaWidget ).toHaveBeenCalledTimes( 1 );
			expect( widget.updateForFailure ).toHaveBeenCalledWith( descriptor );
			expect( api.postWithEditToken ).toHaveBeenCalledWith(
				Object.assign( {}, params, submission )
			);
			expect( result ).toBe( saved );
		} );

		it( 'rejects without resubmitting when the failure is not a CAPTCHA error', async () => {
			const response = {
				errors: [ { code: 'editconflict' } ]
			};

			api.postWithToken.mockReturnValue( failure( 'editconflict', response ) );

			const rejection = await new Promise( ( resolve, reject ) => {
				captcha.withCaptcha( api ).postWithToken( 'csrf', params ).then(
					() => reject( new Error( 'Expected the save to fail' ) ),
					( code, details ) => resolve( { code, details } )
				);
			} );

			expect( rejection ).toEqual( {
				code: 'editconflict',
				details: response
			} );
			expect( api.postWithToken ).toHaveBeenCalledTimes( 1 );
			expect( mw.libs.confirmEdit.CaptchaWidget ).not.toHaveBeenCalled();
			expect( api.postWithEditToken ).not.toHaveBeenCalled();
		} );
	} );
} );
