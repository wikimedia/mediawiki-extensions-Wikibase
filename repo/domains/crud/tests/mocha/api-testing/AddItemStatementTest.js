'use strict';

const { assert, action, utils } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const entityHelper = require( '../helpers/entityHelper' );
const { formatStatementEditSummary } = require( '../helpers/formatEditSummaries' );
const {
	newAddItemStatementRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { makeEtag } = require( '../helpers/httpHelper' );
const { assertValidError } = require( '../helpers/responseValidator' );
const { getOrCreateBotUser } = require( '../helpers/testUsers' );

describe( newAddItemStatementRequestBuilder().getRouteDescription(), () => {
	let testItemId;
	let originalLastModified;
	let originalRevisionId;
	let testStatement;

	function assertValid201Response( response, propertyId = null, content = null ) {
		expect( response ).to.have.status( 201 );
		assert.strictEqual( response.header[ 'content-type' ], 'application/json' );
		assert.isAbove( new Date( response.header[ 'last-modified' ] ), originalLastModified );
		assert.notStrictEqual( response.header.etag, makeEtag( originalRevisionId ) );
		assert.header( response, 'Location', response.request.url + '/' + encodeURIComponent( response.body.id ) );
		assert.strictEqual( response.body.property.id, propertyId || testStatement.property.id );
		assert.deepStrictEqual( response.body.value.content, content || testStatement.value.content );
	}

	before( async () => {
		testItemId = await entityHelper.getItemId();

		const testItemCreationMetadata = await entityHelper.getLatestEditMetadata( testItemId );
		originalLastModified = new Date( testItemCreationMetadata.timestamp );
		originalRevisionId = testItemCreationMetadata.revid;

		testStatement = entityHelper.newStatementWithRandomStringValue(
			await entityHelper.getStringPropertyId()
		);

		// wait 1s before next test to ensure the last-modified timestamps are different
		await new Promise( ( resolve ) => {
			setTimeout( resolve, 1000 );
		} );
	} );

	describe( '201 success response ', () => {
		it( 'can add a statement to an item with edit metadata omitted', async () => {
			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, testStatement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response );

			const { comment } = await entityHelper.getLatestEditMetadata( testItemId );
			assert.strictEqual(
				comment,
				formatStatementEditSummary(
					'wbsetclaim',
					'create',
					testStatement.property.id,
					testStatement.value.content
				)
			);
		} );
		it( 'can add a statement to an item with edit metadata provided', async () => {
			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const editSummary = 'omg look i made an edit';
			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, testStatement )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'comment', editSummary )
				.withUser( user );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response );

			const editMetadata = await entityHelper.getLatestEditMetadata( testItemId );
			assert.deepEqual( editMetadata.tags, [ tag ] );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				formatStatementEditSummary(
					'wbsetclaim',
					'create',
					testStatement.property.id,
					testStatement.value.content,
					editSummary
				)
			);
			assert.strictEqual( editMetadata.user, user.username );
		} );
		it( 'can add a statement with a globecoordinate value in new format', async () => {
			const createPropertyResponse = await newCreatePropertyRequestBuilder( {
				data_type: 'globe-coordinate',
				labels: { en: `globe-coordinate-property-${ utils.uniq() }` }
			} ).makeRequest();
			const propertyId = createPropertyResponse.body.id;
			const globecoordinate = {
				latitude: 100,
				longitude: 100,
				precision: 1,
				globe: 'http://www.wikidata.org/entity/Q2'
			};
			const statement = {
				property: { id: propertyId },
				value: { type: 'value', content: globecoordinate }
			};

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, statement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, propertyId, globecoordinate );
		} );
		it( 'can add a statement with a time value in new format', async () => {
			const createPropertyResponse = await newCreatePropertyRequestBuilder( {
				data_type: 'time',
				labels: { en: `time-property-${ utils.uniq() }` }
			} ).makeRequest();
			const propertyId = createPropertyResponse.body.id;
			const time = {
				time: '+0001-00-00T00:00:00Z',
				precision: 9,
				calendarmodel: 'http://www.wikidata.org/entity/Q1985727'
			};
			const statement = {
				property: { id: propertyId },
				value: { type: 'value', content: time }
			};

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, statement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, propertyId, time );
		} );
		it( 'can add a statement with a wikibase-entityid value in new format', async () => {
			const createPropertyResponse = await newCreatePropertyRequestBuilder( {
				data_type: 'wikibase-item',
				labels: { en: `wikibase-item-property-${ utils.uniq() }` }
			} ).makeRequest();
			const propertyId = createPropertyResponse.body.id;
			const statement = {
				property: { id: propertyId },
				value: { type: 'value', content: testItemId }
			};

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, statement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid201Response( response, propertyId, testItemId );
		} );
	} );

	describe( '400 error response', () => {
		it( 'invalid Item ID', async () => {
			const itemId = 'X123';
			const requestBuilder = newAddItemStatementRequestBuilder( itemId, testStatement );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'item_id' }
			);
		} );

		it( 'invalid statement field', async () => {
			const invalidStatement = { property: { id: [ 'P1' ] }, value: { type: 'novalue' } };
			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, invalidStatement );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/statement/property/id' } );
			assert.include( response.body.message, '/statement/property/id' );
		} );

		it( 'missing top-level field', async () => {
			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, {} )
				.withEmptyJsonBody();
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'missing-field' );
			assert.deepEqual( response.body.context, { path: '', field: 'statement' } );
			assert.strictEqual( response.body.message, 'Required field missing' );
		} );

		it( 'missing statement field', async () => {
			const invalidStatement = structuredClone( testStatement );
			delete invalidStatement.property.id;

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, invalidStatement );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'missing-field', { path: '/statement/property', field: 'id' } );
			assert.strictEqual( response.body.message, 'Required field missing' );
		} );

		it( 'invalid statement type: string', async () => {
			const invalidStatement = 'statement-not-string';
			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, invalidStatement );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'invalid-value' );
			assert.deepEqual( response.body.context, { path: '/statement' } );
		} );

		it( 'invalid statement type: array', async () => {
			const invalidStatement = [ 'statement-not-an-array' ];

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, invalidStatement );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/statement' } );
		} );

		it( 'non-existent statement property id', async () => {
			const nonExistentProperty = 'P9999999';
			const statement = entityHelper.newStatementWithRandomStringValue( nonExistentProperty );

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, statement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'referenced-resource-not-found',
				{ path: '/statement/property/id' }
			);
			assert.strictEqual( response.body.message, 'The referenced resource does not exist' );
		} );

		it( 'qualifier with non-existent property', async () => {
			const nonExistentProperty = 'P9999999';
			const statement = entityHelper.newStatementWithRandomStringValue(
				await entityHelper.getStringPropertyId()
			);
			statement.qualifiers = [
				{ property: { id: nonExistentProperty }, value: { type: 'novalue' } }
			];

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, statement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'referenced-resource-not-found',
				{ path: '/statement/qualifiers/0/property/id' }
			);
			assert.strictEqual( response.body.message, 'The referenced resource does not exist' );
		} );

		it( 'reference with non-existent property', async () => {
			const nonExistentProperty = 'P9999999';
			const statement = entityHelper.newStatementWithRandomStringValue(
				await entityHelper.getStringPropertyId()
			);
			statement.references = [];
			statement.references[ 0 ] = {
				parts: [ { property: { id: nonExistentProperty }, value: { type: 'novalue' } } ]
			};

			const requestBuilder = newAddItemStatementRequestBuilder( testItemId, statement );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'referenced-resource-not-found',
				{ path: '/statement/references/0/parts/0/property/id' }
			);
			assert.strictEqual( response.body.message, 'The referenced resource does not exist' );
		} );
	} );

	describe( '404 error response', () => {
		it( 'item not found', async () => {
			const itemId = 'Q999999';
			const requestBuilder = newAddItemStatementRequestBuilder( itemId, testStatement );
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

			const response = await newAddItemStatementRequestBuilder( redirectSource, testStatement ).makeRequest();

			assertValidError( response, 409, 'resource-redirected', { redirect_target: redirectTarget } );
			assert.include( response.body.message, redirectSource );
			assert.include( response.body.message, redirectTarget );
		} );
	} );
} );
