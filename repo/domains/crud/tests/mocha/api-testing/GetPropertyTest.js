'use strict';

const { assert, utils } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const {
	getLatestEditMetadata,
	newStatementWithRandomStringValue,
	getStringPropertyId
} = require( '../helpers/entityHelper' );
const {
	newGetPropertyRequestBuilder,
	newAddPropertyStatementRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { makeEtag } = require( '../helpers/httpHelper' );
const { assertValidError } = require( '../helpers/responseValidator' );

describe( newGetPropertyRequestBuilder().getRouteDescription(), () => {
	const germanLabel = 'a-German-label-' + utils.uniq();
	const englishLabel = 'an-English-label-' + utils.uniq();
	const englishDescription = 'an-English-description-' + utils.uniq();
	const testPropertyDataType = 'wikibase-item';

	let testPropertyId;
	let testStatementPropertyId;
	let testModified;
	let testRevisionId;
	let testStatement;

	before( async () => {
		testStatementPropertyId = await getStringPropertyId();
		const createPropertyResponse = await newCreatePropertyRequestBuilder( {
			data_type: testPropertyDataType,
			labels: { de: germanLabel, en: englishLabel },
			descriptions: { en: englishDescription }
		} ).makeRequest();
		testPropertyId = createPropertyResponse.body.id;
		testStatement = newStatementWithRandomStringValue( testStatementPropertyId );
		await newAddPropertyStatementRequestBuilder( testPropertyId, testStatement ).makeRequest();

		const testPropertyCreationMetadata = await getLatestEditMetadata( testPropertyId );
		testModified = testPropertyCreationMetadata.timestamp;
		testRevisionId = testPropertyCreationMetadata.revid;
	} );

	it( 'can GET all property data including metadata', async () => {
		const requestBuilder = newGetPropertyRequestBuilder( testPropertyId );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );

		assert.strictEqual( response.body.id, testPropertyId );
		assert.strictEqual( response.body.data_type, testPropertyDataType );
		assert.deepEqual( response.body.aliases, {} ); // expect {}, not []
		assert.deepEqual( response.body.labels, {
			de: germanLabel,
			en: englishLabel
		} );
		assert.deepEqual( response.body.descriptions, { en: englishDescription } );

		assert.deepEqual(
			response.body.statements[ testStatementPropertyId ][ 0 ].value,
			testStatement.value
		);

		assert.equal( response.header[ 'last-modified' ], testModified );
		assert.equal( response.header.etag, makeEtag( testRevisionId ) );
	} );

	it( 'can GET a partial property with single _fields param', async () => {
		const requestBuilder = newGetPropertyRequestBuilder( testPropertyId )
			.withQueryParam( '_fields', 'labels' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, {
			id: testPropertyId,
			labels: {
				de: germanLabel,
				en: englishLabel
			}
		} );
		assert.equal( response.header[ 'last-modified' ], testModified );
		assert.equal( response.header.etag, makeEtag( testRevisionId ) );
	} );

	it( 'can GET a partial property with multiple _fields params', async () => {
		const requestBuilder = newGetPropertyRequestBuilder( testPropertyId )
			.withQueryParam( '_fields', 'labels,descriptions,aliases' );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepEqual( response.body, {
			id: testPropertyId,
			labels: {
				de: germanLabel,
				en: englishLabel
			},
			descriptions: {
				en: englishDescription
			},
			aliases: {} // expect {}, not []
		} );
		assert.equal( response.header[ 'last-modified' ], testModified );
		assert.equal( response.header.etag, makeEtag( testRevisionId ) );
	} );

	it( '400 error - invalid property id', async () => {
		const requestBuilder = newGetPropertyRequestBuilder( 'X123' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError(
			response,
			400,
			'invalid-path-parameter',
			{ parameter: 'property_id' }
		);
	} );

	it( '400 error - bad request, invalid field', async () => {
		const queryParamName = '_fields';
		const requestBuilder = newGetPropertyRequestBuilder( 'P123' )
			.withQueryParam( queryParamName, 'unknown_field' );
		expect( requestBuilder ).not.to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 400, 'invalid-query-parameter', { parameter: queryParamName } );
		assert.include( response.body.message, queryParamName );
	} );

	it( '404 error - property not found', async () => {
		const propertyId = 'P999999';
		const requestBuilder = newGetPropertyRequestBuilder( propertyId );
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		assertValidError( response, 404, 'resource-not-found', { resource_type: 'property' } );
		assert.strictEqual( response.body.message, 'The requested resource does not exist' );
	} );

} );
