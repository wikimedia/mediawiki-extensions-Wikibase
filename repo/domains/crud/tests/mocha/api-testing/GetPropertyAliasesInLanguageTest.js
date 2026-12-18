'use strict';

const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const { getLatestEditMetadata } = require( '../helpers/entityHelper' );
const {
	newGetPropertyAliasesInLanguageRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { assertValidError } = require( '../helpers/responseValidator' );

describe( newGetPropertyAliasesInLanguageRequestBuilder().getRouteDescription(), () => {
	let propertyId;

	before( async () => {
		const createPropertyResponse = await newCreatePropertyRequestBuilder(
			{ data_type: 'string', aliases: { en: [ 'example of', 'is a' ] } }
		).makeRequest();
		propertyId = createPropertyResponse.body.id;
	} );

	it( 'can get language specific aliases of a property', async () => {
		const testPropertyCreationMetadata = await getLatestEditMetadata( propertyId );

		const requestBuilder = newGetPropertyAliasesInLanguageRequestBuilder( propertyId, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, [ 'example of', 'is a' ] );
		assert.strictEqual( response.header.etag, `"${ testPropertyCreationMetadata.revid }"` );
		assert.strictEqual( response.header[ 'last-modified' ], testPropertyCreationMetadata.timestamp );
	} );

	it( '400 - invalid property ID', async () => {
		const requestBuilder = newGetPropertyAliasesInLanguageRequestBuilder( 'X123', 'en' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError(
			response,
			400,
			'invalid-path-parameter',
			{ parameter: 'property_id' }
		);
	} );

	it( '400 - invalid language code', async () => {
		const requestBuilder = newGetPropertyAliasesInLanguageRequestBuilder( propertyId, '1e' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError(
			response,
			400,
			'invalid-path-parameter',
			{ parameter: 'language_code' }
		);
	} );

	it( 'responds 404 in case the property does not exist', async () => {
		const nonExistentProperty = 'P99999999';
		const requestBuilder = newGetPropertyAliasesInLanguageRequestBuilder( nonExistentProperty, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'property' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

	it( 'responds 404 in case the property has no aliases in the requested language', async () => {
		const languageCode = 'ar';
		const requestBuilder = newGetPropertyAliasesInLanguageRequestBuilder( propertyId, languageCode );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'aliases' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );
} );
