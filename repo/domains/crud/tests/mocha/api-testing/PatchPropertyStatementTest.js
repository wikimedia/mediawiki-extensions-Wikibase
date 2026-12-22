'use strict';

const { assert, action } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const entityHelper = require( '../helpers/entityHelper' );
const testValidatesPatch = require( '../helpers/testValidatesPatch' );
const { formatStatementEditSummary } = require( '../helpers/formatEditSummaries' );
const {
	newPatchStatementRequestBuilder,
	newPatchPropertyStatementRequestBuilder,
	newReplaceStatementRequestBuilder,
	newAddPropertyStatementRequestBuilder,
	newCreatePropertyRequestBuilder
} = require( '../helpers/RequestBuilderFactory' );
const { assertValidError } = require( '../helpers/responseValidator' );
const { getOrCreateBotUser } = require( '../helpers/testUsers' );

describe( 'PATCH property statement', () => {
	let testPropertyId;
	let testStatement;
	let testStatementId;
	let previousLastModified;
	let previousEtag;

	before( async function () {
		const testStatementPropertyId = await entityHelper.getStringPropertyId();
		testPropertyId = ( await entityHelper.createUniqueStringProperty() ).body.id;
		const requestBuilder = newAddPropertyStatementRequestBuilder(
			testPropertyId,
			entityHelper.newStatementWithRandomStringValue( testStatementPropertyId )
		);
		expect( requestBuilder ).to.be.validRequest();
		const addStatementResponse = await requestBuilder.makeRequest();

		expect( addStatementResponse ).to.have.status( 201 );
		testStatement = addStatementResponse.body;
		testStatementId = testStatement.id;

		const testPropertyCreationMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
		previousLastModified = new Date( testPropertyCreationMetadata.timestamp );
		previousEtag = testPropertyCreationMetadata.revid;

		// wait 1s before next test to ensure the last-modified timestamps are different
		await new Promise( ( resolve ) => {
			setTimeout( resolve, 1000 );
		} );
	} );

	[
		newPatchStatementRequestBuilder,
		( statementId, patch ) => newPatchPropertyStatementRequestBuilder( testPropertyId, statementId, patch )
	].forEach( ( newPatchRequestBuilder ) => {
		describe( newPatchRequestBuilder().getRouteDescription(), () => {

			function assertValid200Response( response ) {
				expect( response ).to.have.status( 200 );
				assert.strictEqual( response.body.id, testStatementId );
				assert.strictEqual( response.header[ 'content-type' ], 'application/json' );
				assert.isAbove( new Date( response.header[ 'last-modified' ] ), previousLastModified );
				assert.notStrictEqual( response.header.etag, previousEtag );
				previousLastModified = new Date( response.header[ 'last-modified' ] );
				previousEtag = response.header.etag;
			}

			describe( '200 success response', () => {

				afterEach( async () => {
					// reset after each successful edit
					const response = await newReplaceStatementRequestBuilder(
						testStatementId, testStatement
					).makeRequest();
					const errMsg = `Cleanup failed with error code: '${ response.body.code }'`;
					expect( response ).to.have.status( 200, errMsg );
					assert.deepStrictEqual( response.body, testStatement );

					// wait 1s before next test to ensure the last-modified timestamps are different
					await new Promise( ( resolve ) => {
						setTimeout( resolve, 1000 );
					} );
				} );

				it( 'can patch a statement', async () => {
					const expectedValue = 'i been patched!!';
					const requestBuilder = newPatchRequestBuilder( testStatementId, [
						{
							op: 'replace',
							path: '/value/content',
							value: expectedValue
						}
					] );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValid200Response( response );
					assert.strictEqual( response.body.value.content, expectedValue );
				} );

				it( 'can patch a statement with edit metadata', async () => {
					const user = await getOrCreateBotUser();
					const tag = await action.makeTag( 'e2e test tag', 'Created during e2e test', true );
					const editSummary = 'i made a patch';
					const expectedValue = `${ user.username } was here`;
					const requestBuilder = newPatchRequestBuilder( testStatementId, [
						{
							op: 'replace',
							path: '/value/content',
							value: expectedValue
						}
					] ).withJsonBodyParam( 'tags', [ tag ] )
						.withJsonBodyParam( 'bot', true )
						.withJsonBodyParam( 'comment', editSummary )
						.withUser( user );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValid200Response( response );
					assert.strictEqual( response.body.value.content, expectedValue );

					const editMetadata = await entityHelper.getLatestEditMetadata( testPropertyId );
					assert.include( editMetadata.tags, tag );
					assert.property( editMetadata, 'bot' );
					assert.strictEqual(
						editMetadata.comment,
						formatStatementEditSummary(
							'wbsetclaim',
							'update',
							response.body.property.id,
							response.body.value.content,
							editSummary
						)
					);
					assert.strictEqual( editMetadata.user, user.username );
				} );

			} );

			describe( '400 error response', () => {
				it( 'statement ID contains invalid entity ID', async () => {
					const requestBuilder = newPatchRequestBuilder( testStatementId.replace( 'P', 'X' ), [] );
					expect( requestBuilder ).not.to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError(
						response,
						400,
						'invalid-path-parameter',
						{ parameter: 'statement_id' }
					);
				} );

				it( 'statement ID is invalid format', async () => {
					const requestBuilder = newPatchRequestBuilder( 'not-a-valid-format', [] );
					expect( requestBuilder ).not.to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError(
						response,
						400,
						'invalid-path-parameter',
						{ parameter: 'statement_id' }
					);
				} );

				testValidatesPatch( ( patch ) => newPatchRequestBuilder( testStatementId, patch ) );
			} );

			describe( '404 statement not found', () => {
				it( 'responds 404 statement not found for nonexistent statement', async () => {
					const statementId = `${ testPropertyId }$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE`;
					const requestBuilder = newPatchRequestBuilder( statementId, [] );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError( response, 404, 'resource-not-found', { resource_type: 'statement' } );
					assert.strictEqual( response.body.message, 'The requested resource does not exist' );
				} );
			} );

			describe( '409 conflict', () => {
				it( '"path" field target does not exist', async () => {
					const operation = {
						op: 'remove',
						path: '/this/path/does/not/exist'
					};
					const requestBuilder = newPatchRequestBuilder( testStatementId, [ operation ] );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					const context = { path: '/patch/0/path' };
					assertValidError( response, 409, 'patch-target-not-found', context );
					assert.strictEqual( response.body.message, 'Target not found on resource' );
				} );

				it( '"from" field target does not exist', async () => {
					const operation = {
						op: 'move',
						from: '/this/path/does/not/exist',
						path: '/somewhere'
					};
					const requestBuilder = newPatchRequestBuilder( testStatementId, [ operation ] );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					const context = { path: '/patch/0/from' };
					assertValidError( response, 409, 'patch-target-not-found', context );
					assert.strictEqual( response.body.message, 'Target not found on resource' );
				} );

				it( 'patch test condition failed', async () => {
					const operation = {
						op: 'test',
						path: '/value/content',
						value: { vegetable: 'potato' }
					};
					const requestBuilder = newPatchRequestBuilder( testStatementId, [ operation ] );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					const context = { path: '/patch/0', actual_value: testStatement.value.content };
					assertValidError( response, 409, 'patch-test-failed', context );
					assert.strictEqual( response.body.message, 'Test operation in the provided patch failed' );
				} );
			} );

			describe( '422 Unprocessable Entity', () => {
				it( 'invalid statement - string', async () => {
					const patch = [
						{ op: 'replace', path: '', value: '' }
					];

					const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError( response, 422, 'patch-result-invalid-value', { path: '', value: '' } );
				} );

				it( 'invalid statement - array', async () => {
					const value = [ 'not', 'an', 'associative', 'array' ];
					const patch = [
						{ op: 'replace', path: '', value }
					];

					const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError( response, 422, 'patch-result-invalid-value', { path: '', value } );
				} );

				it( 'malformed statement serialization', async () => {
					const patch = [ {
						op: 'remove',
						path: '/value'
					} ];
					const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					const context = { path: '', field: 'value' };
					assertValidError( response, 422, 'patch-result-missing-field', context );
				} );

				it( 'incorrect value type', async () => {
					const value = {
						content: {
							amount: '+10.38',
							upperBound: '+10.385',
							lowerBound: '+10.375',
							unit: 'http://www.wikidata.org/entity/Q712226'
						},
						type: 'value'
					};
					const patch = [
						{ op: 'replace', path: '/value/content', value }
					];

					const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError( response, 422, 'patch-result-invalid-value', { path: '/value/content', value } );
				} );

				it( 'rejects Property ID change', async () => {
					const otherStringPropertyId = ( await newCreatePropertyRequestBuilder(
						{ data_type: 'string' }
					).makeRequest() ).body.id;
					const patch = [ {
						op: 'replace',
						path: '/property/id',
						value: otherStringPropertyId
					} ];

					const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError( response, 422, 'patch-result-modified-read-only-value', { path: '/property/id' } );
					assert.strictEqual( response.body.message, 'Read only value in patch result cannot be modified' );
				} );

				it( 'rejects Statement ID change', async () => {
					const patch = [ {
						op: 'replace',
						path: '/id',
						value: `${ testPropertyId }$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE`
					} ];
					const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
					expect( requestBuilder ).to.be.validRequest();
					const response = await requestBuilder.makeRequest();

					assertValidError( response, 422, 'patch-result-modified-read-only-value', { path: '/id' } );
					assert.strictEqual( response.body.message, 'Read only value in patch result cannot be modified' );
				} );
			} );

			it( 'rejects qualifier with non-existent property', async () => {
				const nonExistentProperty = 'P9999999';
				const patch = [ {
					op: 'add',
					path: '/qualifiers',
					value: [ { property: { id: nonExistentProperty }, value: { type: 'novalue' } } ]
				} ];
				const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
				expect( requestBuilder ).to.be.validRequest();
				const response = await requestBuilder.makeRequest();

				assertValidError(
					response,
					422,
					'patch-result-referenced-resource-not-found',
					{ path: '/qualifiers/0/property/id', value: nonExistentProperty }
				);
				assert.strictEqual( response.body.message, 'The referenced resource does not exist' );
			} );

			it( 'rejects reference with non-existent property', async () => {
				const nonExistentProperty = 'P9999999';
				const patch = [ {
					op: 'add',
					path: '/references/0',
					value: { parts: [ { property: { id: nonExistentProperty }, value: { type: 'novalue' } } ] }
				} ];
				const requestBuilder = newPatchRequestBuilder( testStatementId, patch );
				expect( requestBuilder ).to.be.validRequest();
				const response = await requestBuilder.makeRequest();

				assertValidError(
					response,
					422,
					'patch-result-referenced-resource-not-found',
					{ path: '/references/0/parts/0/property/id', value: nonExistentProperty }
				);
				assert.strictEqual( response.body.message, 'The referenced resource does not exist' );
			} );

		} );

	} );

	describe( 'long route specific errors', () => {

		it( 'responds 400 for invalid property ID', async () => {
			const requestBuilder = newPatchPropertyStatementRequestBuilder( 'X123', testStatementId, [] );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'property_id' }
			);
		} );

		it( 'responds 400 if property and statement do not match', async () => {
			const requestedPropertyId = ( await entityHelper.createUniqueStringProperty() ).body.id;
			const requestBuilder = newPatchPropertyStatementRequestBuilder( requestedPropertyId, testStatementId, [] );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			const context = { property_id: requestedPropertyId, statement_id: testStatementId };
			assertValidError( response, 400, 'property-statement-id-mismatch', context );
		} );

		it( 'responds 404 property-not-found for nonexistent property', async () => {
			const propertyId = 'P999999999';
			const statementId = 'P999999999$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE';
			const requestBuilder = newPatchPropertyStatementRequestBuilder( propertyId, statementId, [] );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'property' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );

	} );

	describe( 'short route specific errors', () => {
		it( 'responds 400 invalid-statement-id if statement is not on a supported entity type', async () => {
			const requestBuilder = newPatchStatementRequestBuilder( testStatementId.replace( 'P', 'L' ), [] );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError(
				response,
				400,
				'invalid-path-parameter',
				{ parameter: 'statement_id' }
			);
		} );

		it( 'responds 404 statement not found for nonexistent property', async () => {
			const statementId = 'P999999999$AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE';
			const requestBuilder = newPatchStatementRequestBuilder( statementId, [] );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 404, 'resource-not-found', { resource_type: 'statement' } );
			assert.strictEqual( response.body.message, 'The requested resource does not exist' );
		} );
	} );

} );
