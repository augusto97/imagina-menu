import './index.css';

// La entrada solo arranca: WordPress le añade «?ver=» a su dirección y, si las demás partes la
// importaran, el navegador la cargaría dos veces. Lo compartido vive en ./boot.
void import( './boot' );
