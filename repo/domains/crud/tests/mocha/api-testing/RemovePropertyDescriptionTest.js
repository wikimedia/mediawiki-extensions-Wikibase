'use strict';

const { assert, action, utils } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const entityHelper = require( '../helpers/entityHelper' );
const {
	newRemovePropertyDescriptionRequestBuilder,
	newSetPropertyDescriptionRequestBuilder,
	newGetPropertyDescriptionRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { formatTermEditSummary } = require( '../helpers/formatEditSummaries' );
const { assertValidError } = require( '../helpers/responseValidator' );
const { getOrCreateBotUser } = require( '../helpers/testUsers' );

describe( newRemovePropertyDescriptionRequestBuilder().getRouteDescription(), () => {

	let testPropertyId;

	before( async () => {
		testPropertyId = ( await newCreatePropertyRequestBuilder( { data_type: 'string' } ).makeRequest() ).body.id;
	} );

	describe( '200 success response', () => {
		it( 'can remove a description without edit metadata', async () => {
			const languageCode = 'en';
			const description = `english description ${ utils.uniq() }`;
			await newSetPropertyDescriptionRequestBuilder( testPropertyId, languageCode, description ).makeRequest();

			const requestBuilder = newRemovePropertyDescriptionRequestBuilder( testPropertyId, languageCode );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 200 );
			assert.strictEqual( response.body, 'Description deleted' );
			assert.header( response, 'Content-Language', languageCode );

			const verifyDeleted = await newGetPropertyDescriptionRequestBuilder( testPropertyId, languageCode )
				.makeRequest();
			expect( verifyDeleted ).to.have.status( 404 );
		} );

		it( 'can remove a description with metadata', async () => {
			const languageCode = 'en';
			const description = `english description ${ utils.uniq() }`;
			await newSetPropertyDescriptionRequestBuilder( testPropertyId, languageCode, description ).makeRequest();

			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const comment = 'remove english description';

			const requestBuilder = newRemovePropertyDescriptionRequestBuilder( testPropertyId, languageCode )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'comment', comment )
				.withUser( user );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 200 );
			assert.strictEqual( response.body, 'Description deleted' );
			assert.header( response, 'Content-Language', languageCode );

			const verifyDeleted = await newGetPropertyDescriptionRequestBuilder( testPropertyId, languageCode )
				.makeRequest();
			expect( verifyDeleted ).to.have.status( 404 );

			const editMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
			assert.include( editMetadata.tags, tag );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				formatTermEditSummary( 'wbsetdescription', 'remove', languageCode, description, comment )
			);
		} );
	} );

	describe( '400 error response', () => {
		it( 'invalid property id', async () => {
			const requestBuilder = newRemovePropertyDescriptionRequestBuilder( testPropertyId.replace( 'P', 'Q' ), 'en' );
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
			const requestBuilder = newRemovePropertyDescriptionRequestBuilder( testPropertyId, 'xyz' );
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

	describe( '404 error response', () => {
		it( 'property not found', async () => {
			const propertyId = 'P999999';
			const requestBuilder = newRemovePropertyDescriptionRequestBuilder( propertyId, 'en' );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'property' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );

		it( 'description in the language specified does not exist', async () => {
			const languageCode = 'ar';
			const requestBuilder = newRemovePropertyDescriptionRequestBuilder( testPropertyId, languageCode );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'description' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );
	} );
} );
