/** CSS que viaja dentro de un módulo bajo demanda, como texto (bin/build-frontend.mjs, «inline-css»). */
declare module '*.css' {
	const css: string;
	export default css;
}
