'use strict';

const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const { getLatestEditMetadata, createRedirectForItem } = require( '../helpers/entityHelper' );
const {
	newGetItemAliasesInLanguageRequestBuilder,
	newCreateItemRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { assertValidError } = require( '../helpers/responseValidator' );

describe( newGetItemAliasesInLanguageRequestBuilder().getRouteDescription(), () => {
	let itemId;

	before( async () => {
		const createItemResponse = await newCreateItemRequestBuilder( { aliases: { en: [ 'Douglas Noël Adams', 'DNA' ] } } )
			.makeRequest();
		itemId = createItemResponse.body.id;
	} );

	it( 'can get language specific aliases of an item', async () => {
		const testItemCreationMetadata = await getLatestEditMetadata( itemId );

		const requestBuilder = newGetItemAliasesInLanguageRequestBuilder( itemId, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, [ 'Douglas Noël Adams', 'DNA' ] );
		assert.strictEqual( response.header.etag, `"${ testItemCreationMetadata.revid }"` );
		assert.strictEqual( response.header[ 'last-modified' ], testItemCreationMetadata.timestamp );
	} );

	it( '308 - item redirected', async () => {
		const redirectTarget = itemId;
		const redirectSource = await createRedirectForItem( redirectTarget );

		const requestBuilder = newGetItemAliasesInLanguageRequestBuilder( redirectSource, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 308 );
		assert.isTrue(
			new URL( response.headers.location ).pathname
				.endsWith( `rest.php/wikibase/v1/entities/items/${ redirectTarget }/aliases/en` )
		);
	} );

	it( '400 error - bad request, invalid item ID', async () => {
		const invalidItemId = 'X123';
		const requestBuilder = newGetItemAliasesInLanguageRequestBuilder( invalidItemId, 'en' );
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
		const requestBuilder = newGetItemAliasesInLanguageRequestBuilder( 'Q123', '1e' );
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
		const requestBuilder = newGetItemAliasesInLanguageRequestBuilder( nonExistentItem, 'en' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'item' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

	it( 'responds 404 in case the item has no aliases in the requested language', async () => {
		const languageCode = 'de';
		const requestBuilder = newGetItemAliasesInLanguageRequestBuilder( itemId, languageCode );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'aliases' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );
} );
