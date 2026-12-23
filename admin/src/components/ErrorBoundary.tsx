import { Component, type ErrorInfo, type ReactNode } from 'react';
import { Button } from './ui/button';
import { Notice } from './ui/feedback';
import { __ } from '@/lib/i18n';
import { useStore } from '@/lib/store';

interface Props {
	children: ReactNode;
}

interface State {
	error: Error | null;
}

/**
 * Un error en una pantalla no deja todo el panel en blanco: se muestra el error y el resto del
 * menú sigue funcionando. La pantalla se monta con key = ruta, así que cambiar de pantalla lo reinicia.
 */
export class ErrorBoundary extends Component<Props, State> {
	state: State = { error: null };

	static getDerivedStateFromError( error: Error ): State {
		return { error };
	}

	componentDidCatch( error: Error, info: ErrorInfo ): void {
		 
		console.error( '[Imagina Menu]', error, info.componentStack );
	}

	render() {
		// Falta una parte del panel: el plugin se actualizó con esta pestaña abierta, o se cortó la conexión.
		if ( this.state.error && /import|module script|chunk/i.test( this.state.error.message ) ) {
			return (
				<Notice level="warning">
					<div className="imm:flex imm:flex-col imm:items-start imm:gap-2">
						<span>{ __( 'No se pudo cargar esta pantalla: puede que el plugin se haya actualizado o que fallara la conexión. Recarga la página para seguir.' ) }</span>
						<Button size="sm" onClick={ () => void useStore.getState().flush().finally( () => window.location.reload() ) }>
							{ __( 'Recargar' ) }
						</Button>
					</div>
				</Notice>
			);
		}
		if ( this.state.error ) {
			return (
				<Notice level="error">
					<div className="imm:flex imm:flex-col imm:gap-2">
						<span className="imm:font-medium">{ __( 'Esta pantalla tuvo un error y no se pudo mostrar. El resto del plugin sigue funcionando.' ) }</span>
						<code className="imm:break-all imm:text-xs">{ this.state.error.message }</code>
						<span>{ __( 'Si se repite, copia este mensaje y envíalo a soporte.' ) }</span>
						<div>
							<Button size="sm" variant="outline" onClick={ () => window.location.reload() }>
								{ __( 'Recargar' ) }
							</Button>
						</div>
					</div>
				</Notice>
			);
		}
		return this.props.children;
	}
}
