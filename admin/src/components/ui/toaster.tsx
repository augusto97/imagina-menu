import { AlertTriangle, CheckCircle2, X, XCircle } from 'lucide-react';
import { __ } from '@/lib/i18n';
import { dismiss, useToasts } from '@/lib/toast';
import { cn } from '@/lib/utils';

const icons = { green: CheckCircle2, amber: AlertTriangle, red: XCircle };

/** Región viva permanente: los avisos que entran aquí se anuncian sin mover el foco. */
export function Toaster() {
	const list = useToasts( ( s ) => s.list );
	return (
		<div role="log" aria-live="polite" aria-label={ __( 'Avisos' ) } className="imm-root imm:pointer-events-none imm:fixed imm:inset-x-0 imm:bottom-5 imm:z-[100010] imm:flex imm:flex-col imm:items-center imm:gap-2 imm:px-4">
			{ list.map( ( t ) => {
				const Icon = icons[ t.tone ];
				return (
					<div key={ t.id } className="imm:pointer-events-auto imm:flex imm:max-w-[min(100%,560px)] imm:items-start imm:gap-2.5 imm:rounded-lg imm:bg-zinc-900 imm:py-2.5 imm:pr-2 imm:pl-3.5 imm:text-[13px] imm:text-white imm:shadow-xl">
						<Icon className={ cn( 'imm:mt-0.5 imm:size-4 imm:shrink-0', t.tone === 'green' ? 'imm:text-emerald-400' : t.tone === 'amber' ? 'imm:text-amber-400' : 'imm:text-red-400' ) } aria-hidden />
						<span className="imm:min-w-0 imm:flex-1">{ t.text }</span>
						{ t.action && (
							<button
								type="button"
								onClick={ () => {
									t.action?.run();
									dismiss( t.id );
								} }
								className="imm:shrink-0 imm:rounded imm:px-1.5 imm:font-semibold imm:underline imm:underline-offset-2 imm:focus-visible:outline-white"
							>
								{ t.action.label }
							</button>
						) }
						<button type="button" onClick={ () => dismiss( t.id ) } aria-label={ __( 'Cerrar aviso' ) } className="imm:-my-0.5 imm:flex imm:size-6 imm:shrink-0 imm:items-center imm:justify-center imm:rounded imm:text-zinc-300 imm:hover:text-white imm:focus-visible:outline-white">
							<X className="imm:size-3.5" aria-hidden />
						</button>
					</div>
				);
			} ) }
		</div>
	);
}
