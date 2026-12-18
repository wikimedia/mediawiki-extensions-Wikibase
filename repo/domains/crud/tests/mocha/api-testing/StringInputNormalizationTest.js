'use strict';

const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const { newCreateItemRequestBuilder } = require( '../helpers/RequestBuilderFactory' );

describe( 'String input normalization', () => {

	it( 'should normalize string inputs to NFC', async () => {
		const requestBuilder = newCreateItemRequestBuilder(
			{ labels: { de: 'K\u0061\u0308se' } }
		);
		expect( requestBuilder ).to.be.validRequest();
		const response = await requestBuilder.makeRequest();

		expect( response ).to.have.status( 201 );
		assert.deepEqual( response.body.labels.de, 'Käse' );

	} );
} );
