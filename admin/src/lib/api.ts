import { config } from './config';
import { __ } from './i18n';

export class ApiError extends Error {
	constructor(
		message: string,
		public readonly code: string,
		public readonly status: number,
		public readonly data: Record<string, unknown> = {}
	) {
		super( message );
		this.name = 'ApiError';
	}

	/** Fallo pasajero (conexión, servidor ocupado): vale la pena volver a intentarlo solo. */
	get temporary(): boolean {
		return this.status === 0 || this.status === 408 || this.status === 429 || this.status >= 500;
	}
}

export const errorText = ( e: unknown ): string => ( e instanceof Error ? e.message : String( e ) );

type Method = 'GET' | 'POST' | 'PUT' | 'DELETE';

/** Publicar, recompilar e importar pueden tardar en catálogos grandes. */
const SLOW = /^(publish|recompile|import)$/;

// El nonce puede renovarse (WordPress lo devuelve en X-WP-Nonce); se guarda el último.
let nonce = config.nonce;

/**
 * El nonce caduca (12–24 h con la pestaña abierta, o al volver a iniciar sesión en otra). WordPress
 * da uno nuevo a quien sigue conectado; si la sesión se cerró, no.
 */
async function renewNonce(): Promise<boolean> {
	try {
		const response = await fetch( config.adminUrl + 'admin-ajax.php?action=rest-nonce', { credentials: 'same-origin', cache: 'no-store' } );
		const text = ( await response.text() ).trim();
		if ( response.ok && /^[a-f0-9]{10}$/.test( text ) ) {
			nonce = text;
			return true;
		}
	} catch {
		// Sin conexión: se informa el error original.
	}
	return false;
}

/** JSON de la respuesta, también si un aviso de PHP se coló antes (display_errors activo). */
function parse( text: string ): unknown {
	try {
		return text ? JSON.parse( text ) : null;
	} catch {
		for ( let at = text.indexOf( '{"' ); at > 0; at = text.indexOf( '{"', at + 1 ) ) {
			try {
				return JSON.parse( text.slice( at ) );
			} catch {
				// Sigue buscando: el aviso también puede traer llaves.
			}
		}
		return undefined;
	}
}

function httpMessage( status: number ): string {
	if ( status === 413 ) {
		return __( 'El servidor rechazó el envío por su tamaño. Aumenta post_max_size en PHP.' );
	}
	if ( status === 403 || status === 406 ) {
		return __( 'Un firewall bloqueó la petición (Wordfence, Cloudflare o el del hosting). Agrega /wp-json/imagina-menu/ a sus excepciones.' );
	}
	if ( status === 404 ) {
		return __( 'La API de WordPress no responde. Guarda de nuevo los enlaces permanentes en Ajustes → Enlaces permanentes.' );
	}
	return __( 'El servidor falló al responder.' ) + ` (${ __( 'error' ) } ${ status }) ` + __( 'Si sigue pasando, revisa el registro de errores de PHP.' );
}

export async function api<T>( path: string, method: Method = 'GET', body?: unknown, query?: Record<string, string | number | undefined>, signal?: AbortSignal ): Promise<T> {
	const url = new URL( config.restUrl + path.replace( /^\//, '' ), window.location.origin );
	if ( query ) {
		for ( const [ key, value ] of Object.entries( query ) ) {
			if ( value !== undefined && value !== '' ) {
				url.searchParams.set( key, String( value ) );
			}
		}
	}

	for ( let attempt = 0; ; attempt++ ) {
		const abort = new AbortController();
		const timer = window.setTimeout( () => abort.abort(), SLOW.test( path ) ? 180_000 : 45_000 );
		const cancel = () => abort.abort();
		signal?.addEventListener( 'abort', cancel );
		let response: Response;
		let text: string;
		try {
			response = await fetch( url.toString(), {
				method,
				credentials: 'same-origin',
				signal: abort.signal,
				headers: {
					'X-WP-Nonce': nonce,
					Accept: 'application/json',
					...( body !== undefined ? { 'Content-Type': 'application/json' } : {} ),
				},
				body: body !== undefined ? JSON.stringify( body ) : undefined,
			} );
			text = await response.text();
		} catch ( e ) {
			if ( signal?.aborted ) {
				throw e;
			}
			throw abort.signal.aborted
				? new ApiError( __( 'El sitio tardó demasiado en responder.' ), 'timeout', 408 )
				: new ApiError( __( 'No se pudo conectar con el sitio. Revisa tu conexión.' ), 'network', 0 );
		} finally {
			window.clearTimeout( timer );
			signal?.removeEventListener( 'abort', cancel );
		}

		const renewed = response.headers.get( 'X-WP-Nonce' );
		if ( renewed ) {
			nonce = renewed;
		}

		const json = parse( text );
		if ( response.ok && json !== undefined ) {
			return json as T;
		}

		const error = ( json && typeof json === 'object' ? json : {} ) as { code?: string; message?: string; data?: Record<string, unknown> };
		if ( error.code === 'rest_cookie_invalid_nonce' || response.status === 401 ) {
			if ( attempt === 0 && ( await renewNonce() ) ) {
				continue;
			}
			throw new ApiError( __( 'Tu sesión de WordPress se cerró. Inicia sesión en otra pestaña y pulsa «Reintentar»: tus cambios siguen aquí.' ), 'session', 401 );
		}
		if ( error.code === 'rest_forbidden' ) {
			throw new ApiError( __( 'Tu usuario no tiene permiso para hacer esto.' ), error.code, 403 );
		}
		if ( response.ok ) {
			throw new ApiError( __( 'Respuesta no válida del servidor. Revisa el registro de errores de PHP.' ), 'invalid_json', 500 );
		}
		// El mensaje de un error fatal de WordPress trae HTML.
		const message = ( error.message ?? '' ).replace( /<[^>]*>/g, '' ).trim();
		throw new ApiError( error.code === 'internal_server_error' || ! message ? httpMessage( response.status ) : message, error.code ?? 'error', response.status, error.data ?? {} );
	}
}
