'use strict';

const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const { getLatestEditMetadata } = require( '../helpers/entityHelper' );
const {
	newGetPropertyAliasesRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { assertValidError } = require( '../helpers/responseValidator' );

describe( newGetPropertyAliasesRequestBuilder().getRouteDescription(), () => {

	let propertyId;

	before( async () => {
		const testProperty = await newCreatePropertyRequestBuilder(
			{ data_type: 'string', aliases: { en: [ 'en-alias1', 'en-alias2' ] } }
		).makeRequest();
		propertyId = testProperty.body.id;
	} );

	it( 'can get the aliases of a property', async () => {
		const testPropertyCreationMetadata = await getLatestEditMetadata( propertyId );

		const requestBuilder = newGetPropertyAliasesRequestBuilder( propertyId );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, { en: [ 'en-alias1', 'en-alias2' ] } );
		assert.strictEqual( response.header.etag, `"${ testPropertyCreationMetadata.revid }"` );
		assert.strictEqual( response.header[ 'last-modified' ], testPropertyCreationMetadata.timestamp );
	} );

	it( 'responds 404 in case the property does not exist', async () => {
		const nonExistentProperty = 'P99999999';
		const requestBuilder = newGetPropertyAliasesRequestBuilder( nonExistentProperty );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'property' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

	it( '400 error - bad request, invalid property ID', async () => {
		const requestBuilder = newGetPropertyAliasesRequestBuilder( 'X123' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError(
			response,
			400,
			'invalid-path-parameter',
			{ parameter: 'property_id' }
		);
	} );

} );
