/** Celda para una hoja de cálculo: entre comillas y sin fórmulas (las etiquetas y las búsquedas las escriben otras personas). */
const cell = ( v: string | number ): string => {
	const s = String( v );
	return '"' + ( /^[=+\-@\t\r]/.test( s ) ? "'" : '' ) + s.replace( /"/g, '""' ) + '"';
};

/** Descarga un CSV que Excel en español y Google Sheets abren con sus columnas y sus tildes («;» y BOM). */
export function downloadCsv( name: string, rows: ( string | number )[][] ): void {
	const url = URL.createObjectURL( new Blob( [ '\ufeff' + rows.map( ( r ) => r.map( cell ).join( ';' ) ).join( '\r\n' ) ], { type: 'text/csv;charset=utf-8' } ) );
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = name + '.csv';
	a.click();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}
