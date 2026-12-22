'use strict';

const { assert, action, utils } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const entityHelper = require( '../helpers/entityHelper' );
const {
	newSetPropertyLabelRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { formatTermEditSummary } = require( '../helpers/formatEditSummaries' );
const { makeEtag } = require( '../helpers/httpHelper' );
const { assertValidError } = require( '../helpers/responseValidator' );
const { getOrCreateBotUser } = require( '../helpers/testUsers' );

describe( newSetPropertyLabelRequestBuilder().getRouteDescription(), () => {
	let testPropertyId;
	let originalLastModified;
	let originalRevisionId;

	function assertValidResponse( response, labelText ) {
		assert.strictEqual( response.header[ 'content-type' ], 'application/json' );
		assert.isAbove( new Date( response.header[ 'last-modified' ] ), originalLastModified );
		assert.notStrictEqual( response.header.etag, makeEtag( originalRevisionId ) );
		assert.strictEqual( response.body, labelText );
	}

	function assertValid200Response( response, labelText ) {
		expect( response ).to.have.status( 200 );
		assertValidResponse( response, labelText );
	}

	function assertValid201Response( response, labelText ) {
		expect( response ).to.have.status( 201 );
		assertValidResponse( response, labelText );
	}

	before( async () => {
		const createEntityResponse = await newCreatePropertyRequestBuilder( {
			data_type: 'string', labels: { en: `english label ${ utils.uniq() }` } }
		).makeRequest();
		testPropertyId = createEntityResponse.body.id;

		const testPropertyCreationMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
		originalLastModified = new Date( testPropertyCreationMetadata.timestamp );
		originalRevisionId = testPropertyCreationMetadata.revid;

		// wait 1s before next test to ensure the last-modified timestamps are different
		await new Promise( ( resolve ) => {
			setTimeout( resolve, 1000 );
		} );
	} );

	describe( '20x success response ', () => {
		it( 'can add a label with edit metadata omitted', async () => {
			const languageCode = 'de';
			const newLabel = `neues deutsches Label ${ utils.uniq() }`;
			const comment = 'omg look, i added a new label';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, newLabel )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, newLabel );

			const editMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary(
					'wbsetlabel',
					'add',
					languageCode,
					newLabel,
					comment
				)
			);
		} );

		it( 'can add a label with edit metadata provided', async () => {
			const languageCode = 'en-us';
			const newLabel = `new us-english label ${ utils.uniq() }`;
			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const comment = 'omg look, an edit i made';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, newLabel )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'comment', comment )
				.withUser( user );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, newLabel );

			const editMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
			assert.deepEqual( editMetadata.tags, [ tag ] );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary(
					'wbsetlabel',
					'add',
					languageCode,
					newLabel,
					comment
				)
			);
			assert.strictEqual( editMetadata.user, user.username );
		} );

		it( 'can replace a label with edit metadata omitted', async () => {
			const languageCode = 'en';
			const newLabel = `new label ${ utils.uniq() }`;
			const comment = 'omg look, i replaced a new label';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, newLabel )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid200Response( response, newLabel );

			const editMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary(
					'wbsetlabel',
					'set',
					languageCode,
					newLabel,
					comment
				)
			);
		} );

		it( 'can replace a label with edit metadata provided', async () => {
			const languageCode = 'en';
			const newLabel = `new english label ${ utils.uniq() }`;
			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const comment = 'omg look, an edit i made';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, newLabel )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'comment', comment )
				.withUser( user );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid200Response( response, newLabel );

			const editMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
			assert.deepEqual( editMetadata.tags, [ tag ] );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary(
					'wbsetlabel',
					'set',
					languageCode,
					newLabel,
					comment
				)
			);
			assert.strictEqual( editMetadata.user, user.username );
		} );

		it( 'idempotency check: can set the same label twice', async () => {
			const languageCode = 'en';
			const newLabel = `new English Label ${ utils.uniq() }`;
			const comment = 'omg look, i can set a new label';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, newLabel )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			let response = await requestBuilder.makeRequest();

			assertValid200Response( response, newLabel );

			const requestBuilder2 = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, newLabel )
				.withJsonBodyParam( 'comment', 'omg look, i can set the same label again' );
			expect( requestBuilder2 ).to.be.validRequest();
			response = await requestBuilder2.makeRequest();

			assertValid200Response( response, newLabel );
		} );
	} );

	describe( '400 error response', () => {
		it( 'invalid property id', async () => {
			const requestBuilder = newSetPropertyLabelRequestBuilder( 'X123', 'en', 'test label' );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'property_id' }
			);
		} );

		it( 'invalid language code', async () => {
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, '1e', 'new label' );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'language_code' }
			);
		} );

		it( 'missing top-level field', async () => {
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, 'en', 'new label' )
				.withEmptyJsonBody();
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'missing-field' );
			assert.deepEqual( response.body.context, { path: '', field: 'label' } );
			assert.strictEqual( response.body.message, 'Required field missing' );
		} );

		it( 'invalid label', async () => {
			const invalidLabel = 'tab characters \t not allowed';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, 'en', invalidLabel );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/label' } );
			assert.strictEqual( response.body.message, "Invalid value at '/label'" );
		} );

		it( 'label empty', async () => {
			const comment = 'Empty label';
			const emptyLabel = '';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, 'en', emptyLabel )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/label' } );
			assert.strictEqual( response.body.message, "Invalid value at '/label'" );
		} );

		it( 'label too long', async () => {
			// this assumes the default value of 250 from Wikibase.default.php is in place and
			// may fail if $wgWBRepoSettings['string-limits']['multilang']['length'] is overwritten
			const limit = 250;
			const labelTooLong = 'x'.repeat( limit + 1 );
			const comment = 'Label too long';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, 'en', labelTooLong )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'value-too-long', { path: '/label', limit: limit } );
			assert.strictEqual( response.body.message, 'The input value is too long' );
		} );

		it( 'property with same label already exists', async () => {
			const languageCode = 'en';
			const label = `test-label-${ utils.uniq() }`;
			const existingEntityResponse = await newCreatePropertyRequestBuilder(
				{ data_type: 'string', labels: { [ languageCode ]: label } }
			).makeRequest();
			const existingPropertyId = existingEntityResponse.body.id;
			const createEntityResponse = await newCreatePropertyRequestBuilder(
				{ data_type: 'string', labels: { [ languageCode ]: `label-to-be-replaced-${ utils.uniq() }` } }
			).makeRequest();
			testPropertyId = createEntityResponse.body.id;

			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, languageCode, label );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			const context = {
				violation: 'property-label-duplicate',
				violation_context: {
					language: languageCode,
					conflicting_property_id: existingPropertyId
				}
			};
			assertValidError( response, 422, 'data-policy-violation', context );
			assert.strictEqual( response.body.message, 'Edit violates data policy' );
		} );

		it( 'label equals description', async () => {
			const language = 'en';
			const description = `some-description-${ utils.uniq() }`;
			const createEntityResponse = await newCreatePropertyRequestBuilder( {
				data_type: 'string',
				labels: { [ language ]: `some-label-${ utils.uniq() }` },
				descriptions: { [ language ]: description }
			} ).makeRequest();
			testPropertyId = createEntityResponse.body.id;

			const comment = 'Label equals description';
			const requestBuilder = newSetPropertyLabelRequestBuilder( testPropertyId, language, description )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				422,
				'data-policy-violation',
				{ violation: 'label-description-same-value', violation_context: { language } }
			);
			assert.strictEqual( response.body.message, 'Edit violates data policy' );
		} );
	} );

	describe( '404 error response', () => {
		it( 'property not found', async () => {
			const propertyId = 'P999999';
			const requestBuilder = newSetPropertyLabelRequestBuilder( propertyId, 'en', 'test label' );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'property' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );
	} );
} );
