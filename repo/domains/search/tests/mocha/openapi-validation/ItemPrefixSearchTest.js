'use strict';

const { assert, utils, wiki } = require( 'api-testing' );
const { RequestBuilder } = require( '../../../../../rest-api/tests/mocha/helpers/RequestBuilder' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );

async function createItem( item ) {
	return ( await new RequestBuilder()
		.withRoute( 'POST', '/wikibase/v1/entities/items' )
		.withJsonBodyParam( 'item', item )
		.makeRequest() ).body;
}

function newSearchRequest( language, searchTerm ) {
	return new RequestBuilder()
		.withRoute( 'GET', '/wikibase/v1/suggest/items' )
		.withQueryParam( 'language', language )
		.withQueryParam( 'q', searchTerm );
}

describe( 'Item prefix search', () => {
	const itemEnLabel = utils.title( 'english-label' );
	let item;

	before( async () => {
		item = await createItem( { labels: { en: itemEnLabel } } );

		await wiki.runAllJobs();
		await new Promise( ( resolve ) => {
			setTimeout( resolve, 1000 ); // apparently the index update still needs a bit after runAllJobs()
		} );
	} );

	it( '200 - non-empty search response', async () => {
		// Remove the last 3 characters to ensure only a prefix match
		const requestBuilder = newSearchRequest( 'en', itemEnLabel.slice( 0, -3 ) );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.lengthOf( response.body.results, 1 );
		expect( response ).to.satisfyApiSchema();
	} );

	it( '200 - empty search response', async () => {
		const requestBuilder = newSearchRequest( 'en', utils.uniq( 40 ) );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.lengthOf( response.body.results, 0 );
		expect( response ).to.satisfyApiSchema();
	} );

	it( '200 - search response by ID (without language match)', async () => {
		const requestBuilder = newSearchRequest( 'en', item.id );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.lengthOf( response.body.results, 1 );
		expect( response ).to.satisfyApiSchema();
	} );

	it( '400 - invalid language code', async () => {
		const requestBuilder = newSearchRequest( 'not_a_valid_language', utils.uniq( 40 ) );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 400 );
		expect( response ).to.satisfyApiSchema();
	} );
} );
