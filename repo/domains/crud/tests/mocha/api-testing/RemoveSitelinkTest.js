'use strict';

const {
	newRemoveSitelinkRequestBuilder,
	newGetSitelinksRequestBuilder,
	newCreateItemRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { action, utils, assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const entityHelper = require( '../helpers/entityHelper' );
const { assertValidError } = require( '../helpers/responseValidator' );
const { getOrCreateBotUser } = require( '../helpers/testUsers' );

describe( newRemoveSitelinkRequestBuilder().getRouteDescription(), () => {

	let testItemId;
	let siteId;
	const linkedArticle = utils.title( 'Article-linked-to-test-item' );

	before( async () => {
		siteId = await entityHelper.getLocalSiteId();

		const createItemResponse = await newCreateItemRequestBuilder( {} ).makeRequest();
		testItemId = createItemResponse.body.id;

		await entityHelper.createLocalSitelink( testItemId, linkedArticle );
	} );

	describe( '200', () => {
		afterEach( async () => {
			await entityHelper.createLocalSitelink( testItemId, linkedArticle );
		} );

		it( 'can DELETE a single sitelink of an item', async () => {
			const requestBuilder = newRemoveSitelinkRequestBuilder( testItemId, siteId );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 200 );
			assert.equal( response.body, 'Sitelink deleted' );
			assert.header( response, 'Content-Language', 'en' );

			const sitelinks = ( await newGetSitelinksRequestBuilder( testItemId ).makeRequest() ).body;
			assert.notProperty( sitelinks, siteId );
		} );

		it( 'can DELETE a sitelink with edit metadata provided', async () => {
			const user = await getOrCreateBotUser();
			const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
			const comment = 'removed a bad sitelink!';

			const requestBuilder = newRemoveSitelinkRequestBuilder( testItemId, siteId )
				.withUser( user )
				.withJsonBodyParam( 'bot', true )
				.withJsonBodyParam( 'tags', [ tag ] )
				.withJsonBodyParam( 'comment', comment );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 200 );
			assert.equal( response.body, 'Sitelink deleted' );
			assert.header( response, 'Content-Language', 'en' );

			const editMetadata = await entityHelper.getLatestEditMetadata( testItemId );
			assert.include( editMetadata.tags, tag );
			assert.property( editMetadata, 'bot' );
			assert.strictEqual(
				editMetadata.comment,
				`/* wbsetsitelink-remove:1|${ siteId } */ ${ linkedArticle }, ${ comment }`
			);
		} );
	} );

	describe( '404', () => {
		it( 'responds 404 if there is no sitelink for the requested site', async () => {
			const itemWithNoSitelink = ( await newCreateItemRequestBuilder( {} ).makeRequest() ).body.id;
			const requestBuilder = newRemoveSitelinkRequestBuilder( itemWithNoSitelink, siteId );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'sitelink' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );

		it( 'responds with 404 if the item does not exist', async () => {
			const itemDoesNotExist = 'Q999999';
			const requestBuilder = newRemoveSitelinkRequestBuilder( itemDoesNotExist, siteId );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'item' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );
	} );

	it( 'responds 409 if the item is a redirect', async () => {
		const redirectTarget = testItemId;
		const redirectSource = await entityHelper.createRedirectForItem( redirectTarget );
		const requestBuilder = newRemoveSitelinkRequestBuilder( redirectSource, siteId );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 409, 'resource-redirected', { redirect_target: redirectTarget } );
		assert.include( response.body.message, redirectSource );
		assert.include( response.body.message, redirectTarget );
	} );

	describe( '400', () => {
		it( 'invalid item ID', async () => {
			const invalidItemId = 'X123';
			const requestBuilder = newRemoveSitelinkRequestBuilder( invalidItemId, siteId );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'item_id' }
			);
		} );

		it( 'invalid site ID', async () => {
			const response = await newRemoveSitelinkRequestBuilder( testItemId, 'not-a-valid-site-id' )
				// not asserting an invalid request - valid per OAS because it only checks whether it is a string
				.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'site_id' }
			);
		} );
	} );
} );
