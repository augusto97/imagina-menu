// HTTP/2 delante del servidor de PHP, solo para medir con Lighthouse: php -S habla HTTP/1.1 (seis
// descargas a la vez y una conexión por archivo), y ahí cualquier archivo de más retrasa la página
// más de lo que la retrasa en un sitio real, que va con HTTP/2 o 3.
//   node tests/ci/h2.mjs [puerto https] [puerto de php]   (certificado de prueba: el navegador debe ignorarlo)
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { request } from 'node:http';
import { createSecureServer } from 'node:http2';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const [ port = '8443', php = '8890' ] = process.argv.slice( 2 );
const dir = mkdtempSync( join( tmpdir(), 'imm-h2-' ) );
const [ key, cert ] = [ join( dir, 'key.pem' ), join( dir, 'cert.pem' ) ];
execFileSync( 'openssl', [ 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '2', '-subj', '/CN=localhost', '-keyout', key, '-out', cert ], { stdio: 'ignore' } );

createSecureServer( { key: readFileSync( key ), cert: readFileSync( cert ), allowHTTP1: true }, ( req, res ) => {
	const headers = Object.fromEntries( Object.entries( req.headers ).filter( ( [ name ] ) => ! name.startsWith( ':' ) ) );
	const up = request( { host: 'localhost', port: php, path: req.url, method: req.method, headers: { ...headers, host: `localhost:${ port }`, 'x-forwarded-proto': 'https' } }, ( r ) => {
		// Lo que es de la conexión con PHP no existe en HTTP/2.
		const { connection, 'transfer-encoding': chunked, 'keep-alive': alive, ...rest } = r.headers; // eslint-disable-line no-unused-vars
		res.writeHead( r.statusCode, rest );
		r.pipe( res );
	} );
	up.on( 'error', () => {
		if ( ! res.headersSent ) res.writeHead( 502 );
		res.end();
	} );
	req.pipe( up );
} ).listen( Number( port ), () => rmSync( dir, { recursive: true, force: true } ) );
