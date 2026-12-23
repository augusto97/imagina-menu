import { forwardRef, useEffect, useState, type InputHTMLAttributes, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { useLabel } from '@/lib/label';
import { cn } from '@/lib/utils';

const field = 'imm:w-full imm:rounded-md imm:border imm:border-zinc-200 imm:bg-white imm:px-3 imm:text-sm imm:shadow-xs imm:placeholder:text-zinc-500 imm:focus:border-zinc-400 imm:focus:outline-none imm:disabled:opacity-50';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>( ( { className, ...props }, ref ) => (
	<input ref={ ref } className={ cn( field, 'imm:h-9', className ) } { ...useLabel( props ) } { ...props } />
) );
Input.displayName = 'Input';

/** Número con límites: se puede borrar y escribir con calma; al salir del campo queda dentro del rango. */
export function NumberInput( { value, onChange, min, max, ...props }: { value: number; onChange: ( value: number ) => void; min: number; max: number } & Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'min' | 'max'> ) {
	const [ text, setText ] = useState( String( value ) );
	useEffect( () => setText( String( value ) ), [ value ] );
	const valid = ( n: number ) => Number.isFinite( n ) && n >= min && n <= max;
	return (
		<Input
			type="number"
			inputMode="numeric"
			min={ min }
			max={ max }
			value={ text }
			onChange={ ( e ) => {
				setText( e.target.value );
				const n = Math.round( Number( e.target.value ) );
				if ( e.target.value && valid( n ) ) {
					onChange( n );
				}
			} }
			onBlur={ () => {
				const n = Math.min( max, Math.max( min, Math.round( Number( text ) ) || value ) );
				setText( String( n ) );
				if ( n !== value ) {
					onChange( n );
				}
			} }
			{ ...props }
		/>
	);
}

export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>( ( { className, ...props }, ref ) => (
	<select ref={ ref } className={ cn( field, 'imm:h-9 imm:pr-8', className ) } { ...useLabel( props ) } { ...props } />
) );
Select.displayName = 'Select';

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement>>( ( { className, ...props }, ref ) => (
	<textarea ref={ ref } className={ cn( field, 'imm:min-h-24 imm:py-2 imm:font-mono imm:text-xs', className ) } { ...useLabel( props ) } { ...props } />
) );
Textarea.displayName = 'Textarea';
