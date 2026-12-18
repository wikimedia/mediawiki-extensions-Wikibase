'use strict';

const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const { getLatestEditMetadata, createRedirectForItem } = require( '../helpers/entityHelper' );
const {
	newGetItemDescriptionRequestBuilder,
	newCreateItemRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { assertValidError } = require( '../helpers/responseValidator' );

describe( newGetItemDescriptionRequestBuilder().getRouteDescription(), () => {
	let itemId;

	before( async () => {
		const createItemResponse = await newCreateItemRequestBuilder(
			{ descriptions: { en: 'English science fiction writer and humourist' } }
		).makeRequest();
		itemId = createItemResponse.body.id;
	} );

	it( 'can get a language specific description of an item', async () => {
		const testItemCreationMetadata = await getLatestEditMetadata( itemId );

		const requestBuilder = newGetItemDescriptionRequestBuilder( itemId, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, 'English science fiction writer and humourist' );
		assert.strictEqual( response.header.etag, `"${ testItemCreationMetadata.revid }"` );
		assert.strictEqual( response.header[ 'last-modified' ], testItemCreationMetadata.timestamp );
	} );

	it( '400 error - bad request, invalid item ID', async () => {
		const invalidItemId = 'X123';
		const requestBuilder = newGetItemDescriptionRequestBuilder( invalidItemId, 'en' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError(
			response,
			400,
			'invalid-path-parameter',
			{ parameter: 'item_id' }
		);
	} );

	it( '400 error - bad request, invalid language code', async () => {
		const requestBuilder = newGetItemDescriptionRequestBuilder( 'Q123', '1e' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError(
			response,
			400,
			'invalid-path-parameter',
			{ parameter: 'language_code' }
		);
	} );

	it( 'responds 404 in case the item does not exist', async () => {
		const nonExistentItem = 'Q99999999';
		const requestBuilder = newGetItemDescriptionRequestBuilder( nonExistentItem, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'item' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

	it( 'responds 404 in case the item has no description in the requested language', async () => {
		const languageCode = 'ko';
		const requestBuilder = newGetItemDescriptionRequestBuilder( itemId, languageCode );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'description' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

	it( '308 - item redirected', async () => {
		const redirectTarget = itemId;
		const redirectSource = await createRedirectForItem( redirectTarget );
		const requestBuilder = newGetItemDescriptionRequestBuilder( redirectSource, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 308 );
		assert.isTrue(
			new URL( response.headers.location ).pathname
				.endsWith( `rest.php/wikibase/v1/entities/items/${ redirectTarget }/descriptions/en` )
		);
	} );
} );
