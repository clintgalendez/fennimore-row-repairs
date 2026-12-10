// Validates themes/fennimore/theme.json against the official WordPress schema
// it declares, and checks that style.css uses no raw colour values.
import { readFileSync } from 'node:fs';
import Ajv from 'ajv';
import addFormats from 'ajv-formats';

const themeDir = 'themes/fennimore';
const theme = JSON.parse( readFileSync( `${ themeDir }/theme.json`, 'utf8' ) );
const schemaUrl = theme.$schema;
const schema = await ( await fetch( schemaUrl ) ).json();

const ajv = new Ajv( { allErrors: true, strict: false, allowUnionTypes: true } );
addFormats( ajv );
const validate = ajv.compile( schema );
let failed = false;

if ( ! validate( theme ) ) {
	failed = true;
	console.error( `theme.json does not match ${ schemaUrl }:` );
	for ( const e of validate.errors.slice( 0, 20 ) ) {
		console.error( `  ${ e.instancePath || '/' } ${ e.message }` );
	}
}

// All colours must come from theme.json tokens, not literals in CSS.
const css = readFileSync( `${ themeDir }/style.css`, 'utf8' ).replace( /\/\*[\s\S]*?\*\//g, '' );
const literals = css.match( /#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(/gi );
if ( literals ) {
	failed = true;
	console.error( `style.css contains raw colour values: ${ [ ...new Set( literals ) ].join( ', ' ) }` );
}

if ( failed ) {
	process.exit( 1 );
}
console.log( `theme.json valid against ${ schemaUrl }; style.css uses tokens only.` );
