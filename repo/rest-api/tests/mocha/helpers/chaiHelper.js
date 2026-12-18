'use strict';

const { Assertion, expect, util: utils } = require( 'chai' );
const util = require( 'util' );
const Ajv = require( 'ajv' );
const { default: OpenAPIRequestCoercer } = require( 'openapi-request-coercer' );
const { default: OpenAPIRequestValidator } = require( 'openapi-request-validator' );
const { readFileSync } = require( 'fs' );

function compileSchemaAndValidator() {
	const openApiSchema = JSON.parse(
		readFileSync( `${ __dirname }/../../../src/openapi.json` )
	);

	const schemaValidator = new Ajv( { strictTypes: false } );

	Object.entries( openApiSchema.paths ).forEach( ( [ path, pathData ] ) => {
		Object.entries( pathData ).forEach( ( [ method, methodData ] ) => {
			Object.entries( methodData.responses ).forEach( ( [ status, responseData ] ) => {
				if ( responseData.content ) {
					Object.entries( responseData.content ).forEach( ( [ contentType, content ] ) => {
						schemaValidator.addSchema( content.schema, `${ path }|${ method }|${ status }|${ contentType }` );
					} );
				}
				if ( responseData.headers ) {
					Object.entries( responseData.headers ).forEach( ( [ header, headerData ] ) => {
						schemaValidator.addSchema(
							headerData.schema,
							`${ path }|${ method }|${ status }|header|${ header.toLowerCase() }`
						);
					} );
				}
			} );
		} );
	} );

	return { openApiSchema, schemaValidator };
}

function purple( str ) {
	return `\x1b[38;5;99m${ str }`;
}

function normal( str ) {
	return `\x1b[0m${ str }`;
}

function saveAndRestoreColor( str ) {
	return `\x1b7${ str }\x1b8`;
}

function format( obj ) {
	const options = { depth: 4, colors: true };
	const formattedObj = util.inspect( obj, options );
	return normal( formattedObj );
}

/**
 * @param {string} url
 * @param {Array} paths
 * @return {string|undefined}
 */
function getMatchingSchemaPath( url, paths ) {
	const urlParts = url.split( '/' );

	pathLoop: for ( const path of paths ) {
		const pathParts = path.split( '/' );
		if ( urlParts.length !== pathParts.length ) {
			continue;
		}

		for ( const [ index, pathPart ] of pathParts.entries() ) {
			// skip comparison if pathPart is a path variable (e.g. {item_id})
			const regex = new RegExp( /^{.*}$/ );
			if ( regex.test( pathPart ) ) {
				continue;
			}

			// continue to next path if parts don't match
			if ( pathPart !== urlParts[ index ] ) {
				continue pathLoop;
			}
		}

		// return the path as all non-variable parts match
		return path;
	}
}

Assertion.addChainableMethod(
	'status',
	function ( code ) {
		this.equals( code );
	},
	function () {
		const response = utils.flag( this, 'object' );
		utils.flag( this, 'object', response.status );
		utils.flag( this, 'response', response );
		const formattedResponseBody = saveAndRestoreColor(
			`${ purple( 'Response body:' ) } ${ format( response.body ) }`
		);
		utils.flag( this, 'message', `\n${ formattedResponseBody }\nInvalid status` );
	}
);

function buildSatisfyApiSchema( { openApiSchema, schemaValidator } ) {
	return function () {
		const response = utils.flag( this, 'response' ) || utils.flag( this, 'object' );
		utils.flag( this, 'response', response );
		const request = response.request;

		const requestPath = new URL( request.url ).pathname.split( 'rest.php' )[ 1 ];
		const pathInSchema = getMatchingSchemaPath( requestPath, Object.keys( openApiSchema.paths ) );
		const requestMethod = request.method.toLowerCase();
		const responseStatus = response.status;
		const openApiResponse = openApiSchema.paths[ pathInSchema ][ requestMethod ].responses[ responseStatus ];

		if ( Object.keys( response.body ).length > 0 ) {
			const contentType = response.headers[ 'content-type' ];
			const schemaKey = `${ pathInSchema }|${ requestMethod }|${ responseStatus }|${ contentType }`;

			const validateBody = schemaValidator.getSchema( schemaKey );
			if ( !validateBody ) {
				throw new Error( `Schema not found for ${ schemaKey } in OpenAPI document.` );
			}

			if ( !validateBody( response.body ) ) {
				const error = validateBody.errors[ 0 ];
				const formattedResponseBody = saveAndRestoreColor(
					`${ purple( 'Response body:' ) } ${ format( response.body ) }`
				);
				const schemaPath = `${ schemaKey }${ error.schemaPath }`;
				this.assert(
					false,
					`${ schemaPath } ${ error.message } at '${ error.instancePath }'\n${ formattedResponseBody }`
				);
			}
		}

		if ( 'headers' in openApiResponse ) {
			for ( const [ header, openApiHeader ] of Object.entries( openApiResponse.headers ) ) {
				const headerKey = `${ pathInSchema }|${ requestMethod }|${ responseStatus }|header|${ header.toLowerCase() }`;

				const validateHeader = schemaValidator.getSchema( headerKey );
				if ( !validateHeader ) {
					throw new Error( `Schema not found for ${ headerKey } in OpenAPI document.` );
				}

				if ( header.toLowerCase() in response.headers ) {
					if ( !validateHeader( response.headers[ header.toLowerCase() ] ) ) {
						const error = validateHeader.errors[ 0 ];
						this.assert(
							false,
							`'${ header.toLowerCase() }' header doesn't match schema: ${ error.message }`
						);
					}
				} else if ( openApiHeader.required ) {
					this.assert( false, `response does not contain required header '${ header }'` );
				}
			}
		}
	};
}

const schemaAndValidator = compileSchemaAndValidator();

Assertion.addMethod( 'satisfyApiSchema', buildSatisfyApiSchema( schemaAndValidator ) );

Assertion.addMethod( 'validRequest', function () {
	const { openApiSchema } = schemaAndValidator;
	const { method, route, pathParams, queryParams, body, headers } = utils.flag( this, 'object' )
		.getRequestData();
	const lowerCaseMethod = method.toLowerCase();

	if ( !openApiSchema.paths[ route ] ) {
		throw new Error( `The route "${ route }" does not exist in the spec.` );
	}
	if ( !openApiSchema.paths[ route ][ lowerCaseMethod ] ) {
		throw new Error( `The route "${ route }" does not allow method "${ method }".` );
	}

	const requestSpec = openApiSchema.paths[ route ][ lowerCaseMethod ];
	// copy, since the coercer modifies the request in place
	const coercedRequest = JSON.parse( JSON.stringify( {
		endpoint: route,
		params: pathParams,
		query: queryParams,
		body,
		headers,
	} ) );
	new OpenAPIRequestCoercer( { parameters: requestSpec.parameters } ).coerce( coercedRequest );

	const errors = new OpenAPIRequestValidator( requestSpec ).validateRequest( coercedRequest );

	let errorMessage = '';
	if ( errors !== undefined ) {
		const error = errors.errors[ 0 ];
		errorMessage = `[${ error.errorCode }] ${ error.path } ${ error.message } in '${ error.location }'`;
	}

	this.assert(
		errors === undefined,
		errorMessage,
		'expected the request to be invalid, but it is not',
	);
} );

module.exports = { expect };
