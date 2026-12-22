'use strict';

const { assert, utils, action } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const entityHelper = require( '../helpers/entityHelper' );
const {
	newSetItemDescriptionRequestBuilder,
	newCreateItemRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { makeEtag } = require( '../helpers/httpHelper' );
const { formatTermEditSummary } = require( '../helpers/formatEditSummaries' );
const { assertValidError } = require( '../helpers/responseValidator' );
const { getOrCreateBotUser } = require( '../helpers/testUsers' );

describe( newSetItemDescriptionRequestBuilder().getRouteDescription(), () => {
	let testItemId;
	let testEnLabel;
	let originalLastModified;
	let originalRevisionId;

	before( async () => {
		testEnLabel = `some-label-${ utils.uniq() }`;
		const createEntityResponse = await newCreateItemRequestBuilder( {
			labels: { en: testEnLabel },
			descriptions: { en: `some-description-${ utils.uniq() }` }
		} ).makeRequest();
		testItemId = createEntityResponse.body.id;

		const testItemCreationMetadata = await entityHelper.getLatestEditMetadata( testItemId );
		originalLastModified = new Date( testItemCreationMetadata.timestamp );
		originalRevisionId = testItemCreationMetadata.revid;

		// wait 1s before next test to ensure the last-modified timestamps are different
		await new Promise( ( resolve ) => {
			setTimeout( resolve, 1000 );
		} );
	} );

	function assertValidResponse( response, description ) {
		assert.strictEqual( response.body, description );
		assert.isAbove( new Date( response.header[ 'last-modified' ] ), originalLastModified );
		assert.notStrictEqual( response.header.etag, makeEtag( originalRevisionId ) );
	}

	function assertValid200Response( response, description ) {
		expect( response ).to.have.status( 200 );
		assertValidResponse( response, description );
	}

	function assertValid201Response( response, description ) {
		expect( response ).to.have.status( 201 );
		assertValidResponse( response, description );
	}

	describe( '20x success', () => {
		it( 'can add a description with edit metadata omitted', async () => {
			const description = `neue Beschreibung ${ utils.uniq() }`;
			const languageCode = 'de';
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, languageCode, description );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, description );
		} );

		it( 'can add a description with edit metadata provided', async () => {
			const description = `new US English description ${ utils.uniq() }`;
			const languageCode = 'en-us';
			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const comment = 'omg i added a description!!1';

			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, languageCode, description )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'comment', comment )
				.withUser( user );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, description );

			const editMetadata = await entityHelper.getLatestEditMetadata( testItemId );
			assert.deepEqual( editMetadata.tags, [ tag ] );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary(
					'wbsetdescription',
					'add',
					languageCode,
					description,
					comment
				)
			);
		} );

		it( 'can replace a description with edit metadata omitted', async () => {
			const description = `new description ${ utils.uniq() }`;
			const languageCode = 'en';
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, languageCode, description );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid200Response( response, description );
		} );

		it( 'can replace a description with edit metadata provided', async () => {
			const description = `new description ${ utils.uniq() }`;
			const languageCode = 'en';
			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const comment = 'omg i replaced a description!!1';

			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, languageCode, description )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'comment', comment )
				.withUser( user );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid200Response( response, description );

			const editMetadata = await entityHelper.getLatestEditMetadata( testItemId );
			assert.deepEqual( editMetadata.tags, [ tag ] );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary(
					'wbsetdescription',
					'set',
					languageCode,
					description,
					comment
				)
			);
		} );

		it( 'idempotency check: can set the same description twice', async () => {
			const languageCode = 'en';
			const newDescription = `new English description ${ utils.uniq() }`;
			const comment = 'omg look, i can set a new description';
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, languageCode, newDescription )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			let response = await requestBuilder.makeRequest();

			assertValid200Response( response, newDescription );

			const requestBuilder2 = newSetItemDescriptionRequestBuilder( testItemId, languageCode, newDescription )
				.withJsonBodyParam( 'comment', 'omg look, i can set the same description again' );
			expect( requestBuilder2 ).to.be.validRequest();
			response = await requestBuilder2.makeRequest();

			assertValid200Response( response, newDescription );
		} );

	} );

	describe( '400 error response', () => {
		it( 'invalid item ID', async () => {
			const invalidItemId = 'X11';
			const requestBuilder = newSetItemDescriptionRequestBuilder(
				invalidItemId, 'en', 'item description' );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'item_id' }
			);
		} );

		[ 'xyz', 'mul' ].forEach( ( invalidLanguage ) => {
			it( `invalid language code: "${ invalidLanguage }"`, async () => {
				const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, invalidLanguage, 'description' )
					.withConfigOverride( 'wgWBRepoSettings', { enableMulLanguageCode: true } );
				expect( requestBuilder ).to.be.validRequest();
				const response = await requestBuilder.makeRequest();

				assertValidError(
					response,
					400,
					'invalid-path-parameter',
					{ parameter: 'language_code' }
				);
			} );
		} );

		it( 'missing top-level field', async () => {
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, 'en', 'description' )
				.withEmptyJsonBody();
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'missing-field' );
			assert.deepEqual( response.body.context, { path: '', field: 'description' } );
			assert.strictEqual( response.body.message, 'Required field missing' );
		} );

		it( 'invalid description', async () => {
			const invalidDescription = 'tab characters \t not allowed';
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, 'en', invalidDescription );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/description' } );
			assert.strictEqual( response.body.message, "Invalid value at '/description'" );
		} );

		it( 'description empty', async () => {
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, 'en', '' );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/description' } );
			assert.strictEqual( response.body.message, "Invalid value at '/description'" );
		} );

		it( 'description too long', async () => {
			// this assumes the default value of 250 from Wikibase.default.php is in place and
			// may fail if $wgWBRepoSettings['string-limits']['multilang']['length'] is overwritten
			const limit = 250;
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, 'en', 'a'.repeat( limit + 1 ) );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'value-too-long', { path: '/description', limit: limit } );
			assert.strictEqual( response.body.message, 'The input value is too long' );
		} );

		it( 'description is the same as the label', async () => {
			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, 'en', testEnLabel );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				422,
				'data-policy-violation',
				{ violation: 'label-description-same-value', violation_context: { language: 'en' } }
			);
			assert.strictEqual( response.body.message, 'Edit violates data policy' );
		} );

		it( 'item with same label and description already exists', async () => {
			const language = 'en';
			const description = `some-description-${ utils.uniq() }`;
			const createEntityResponse = await newCreateItemRequestBuilder( {
				labels: { [ language ]: testEnLabel },
				descriptions: { [ language ]: description }
			} ).makeRequest();
			const conflictingItemId = createEntityResponse.body.id;

			const requestBuilder = newSetItemDescriptionRequestBuilder( testItemId, language, description );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			const context = {
				violation: 'item-label-description-duplicate',
				violation_context: {
					language: language,
					conflicting_item_id: conflictingItemId
				}
			};

			assertValidError( response, 422, 'data-policy-violation', context );
			assert.strictEqual( response.body.message, 'Edit violates data policy' );
		} );
	} );

	describe( '404 error response', () => {
		it( 'item not found', async () => {
			const itemId = 'Q999999';
			const requestBuilder = newSetItemDescriptionRequestBuilder( itemId, 'en', 'test description' );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'item' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );
	} );

	describe( '409 error response', () => {
		it( 'item is a redirect', async () => {
			const redirectTarget = testItemId;
			const redirectSource = await entityHelper.createRedirectForItem( redirectTarget );

			const requestBuilder = newSetItemDescriptionRequestBuilder( redirectSource, 'en', 'test description' );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 409, 'resource-redirected', { redirect_target: redirectTarget } );
			assert.include( response.body.message, redirectSource );
			assert.include( response.body.message, redirectTarget );
		} );

		it( 'item is a redirect and item label+description collision', async () => {
			const redirectTarget = testItemId;
			const redirectSource = await entityHelper.createRedirectForItem( redirectTarget );
			const description = `some-description-${ utils.uniq() }`;
			await newCreateItemRequestBuilder(
				{ labels: { en: testEnLabel }, descriptions: { en: description } }
			).makeRequest();

			const requestBuilder = newSetItemDescriptionRequestBuilder( redirectSource, 'en', description );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 409, 'resource-redirected', { redirect_target: redirectTarget } );
			assert.include( response.body.message, redirectSource );
			assert.include( response.body.message, redirectTarget );
		} );
	} );
} );
