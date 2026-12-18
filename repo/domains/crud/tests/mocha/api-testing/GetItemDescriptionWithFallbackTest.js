'use strict';

const { assert, utils } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const { getLatestEditMetadata, createRedirectForItem } = require( '../helpers/entityHelper' );
const {
	newGetItemDescriptionWithFallbackRequestBuilder,
	newCreateItemRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { assertValidError } = require( '../helpers/responseValidator' );

describe( newGetItemDescriptionWithFallbackRequestBuilder().getRouteDescription(), () => {
	let itemId;
	const languageWithDescription = 'de';
	const itemDeDescription = `item-description-${ utils.uniq() }`;

	before( async () => {
		const requestBuilder = newCreateItemRequestBuilder( {
			descriptions: { [ languageWithDescription ]: itemDeDescription }
		} );
		expect( requestBuilder ).to.be.validRequest();
		const createItemResponse = await requestBuilder.makeRequest();
		expect( createItemResponse ).to.have.status( 201 );
		itemId = createItemResponse.body.id;
	} );

	it( '200 - can get a language specific description of an item', async () => {
		const testItemCreationMetadata = await getLatestEditMetadata( itemId );

		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( itemId, languageWithDescription );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, itemDeDescription );
		assert.strictEqual( response.header.etag, `"${ testItemCreationMetadata.revid }"` );
		assert.strictEqual( response.header[ 'last-modified' ], testItemCreationMetadata.timestamp );
	} );

	it( '307 - language fallback redirect', async () => {
		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( itemId, 'bar' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 307 );
		assert.isTrue(
			new URL( response.headers.location ).pathname
				.endsWith( `entities/items/${ itemId }/descriptions/${ languageWithDescription }` )
		);
	} );

	it( '308 - item redirected', async () => {
		const redirectTarget = itemId;
		const redirectSource = await createRedirectForItem( redirectTarget );
		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( redirectSource, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 308 );
		assert.isTrue(
			new URL( response.headers.location ).pathname
				.endsWith( `entities/items/${ redirectTarget }/descriptions_with_language_fallback/en` )
		);
	} );

	it( '400 - bad request, invalid item ID', async () => {
		const invalidItemId = 'X123';
		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( invalidItemId, languageWithDescription );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 400, 'invalid-path-parameter', { parameter: 'item_id' } );
	} );

	it( '400 - bad request, invalid language code', async () => {
		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( 'Q123', '1e' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 400, 'invalid-path-parameter', { parameter: 'language_code' } );
	} );

	it( '404 - item does not exist', async () => {
		const nonExistentItem = 'Q99999999';
		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( nonExistentItem, languageWithDescription );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'item' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

	it( '404 - item has no description in the requested language, or any language in its fallback chain', async () => {
		const languageCode = 'ko';
		const requestBuilder = newGetItemDescriptionWithFallbackRequestBuilder( itemId, languageCode );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'description' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );
} );
