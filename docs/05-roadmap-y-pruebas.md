# 05 — Roadmap y pruebas

## Principio

Primero el núcleo que más se usa y más se nota (panel deslizante rápido y accesible), con el presupuesto de rendimiento vigilado en CI desde el primer día. Después la barra inferior, luego WooCommerce y los modos visuales (dos columnas), y al final la analítica y el pulido.

Antes de la fase 1: elegir 3 sitios de clientes representativos (WooCommerce con muchas categorías, corporativo con Elementor, blog) y medir su Lighthouse móvil y su RUM (Imagina Turbo) con su menú actual. Es la línea base.

## Fases

### Fase 0 — Fundaciones
- Archivo principal compatible con Imagina Updater, Composer (PSR-4), contenedor, `ModuleInterface`, registro de módulos, migraciones.
- `schema/*.json` + validador PHP + generación de Zod para el admin.
- CPT `imm_menu` e `imm_profile`, repositorios, ajustes.
- `Compiler` (sin fuentes dinámicas todavía): `config.php` atómico, CSS con tokens, fragmentos, bloqueo, invalidación básica.
- `Frontend\Bootstrap` y `RuleMatcher` (perfil por defecto únicamente).
- Toolchain del frontend (TypeScript + esbuild, `size-limit`) y del admin (Vite + shadcn/ui con prefijo `imm`, mismo `index.css` base que Turbo).
- Esqueleto del admin: layout, navegación, Panel, Ajustes, `/status`, `/settings`, `/compile`.
- CI en GitHub Actions: PHPUnit, PHPStan, PHPCS, `tsc`, `size-limit`.
- **Aceptación**: con el plugin activo y sin perfiles, 0 hooks de frontend registrados y < 0,1 ms; compilar dos veces en paralelo no corrompe `config.php`; si se borra `config.php` el sitio no da error y el admin ofrece recompilar.

### Fase 1 — Panel deslizante (MVP usable)
- M1 Disparador: botón flotante, shortcode, función PHP, bloque de Gutenberg, vincular al botón del tema por selector, ocultar menú del tema.
- M2 Panel: lados izquierda/derecha, overlay, botón cerrar (3 posiciones), Popover API + respaldo, foco, `inert`, bloqueo de scroll, cierre por gesto.
- M3.1 Modo deslizante con barra de regreso, título, «Ver todo» y gestos; M3.2 acordeón (con `<details>` como respaldo sin JS).
- M4 parcial: etiqueta, enlace, icono (Lucide), insignia, «Ver todo», destino.
- M5 parcial: bloques Cuenta, Buscador (formulario simple a `/?s=`), Sección, Enlaces de servicio.
- Fuente «Menú de WordPress» (sincronizada).
- `aria-current` en el servidor, abrir en el nivel activo, RTL, `prefers-reduced-motion`.
- Admin: Menús (lista) + constructor básico (árbol arrastrable y propiedades), Diseño (tokens básicos y 2 presets: Marketplace y Minimal), vista previa en iframe con borrador.
- **Aceptación**: presupuesto de `docs/03` cumplido (Lighthouse CI en verde); funciona sin JS; pasa axe sin errores; probado en Safari iOS 17+, Chrome Android, Firefox Android; probado con Astra, GeneratePress, Kadence, Blocksy, Hello Elementor, WoodMart y Flatsome.

### Fase 2 — Constructor completo y diseño
- Constructor: añadir objetos con autocompletado, edición en lote, deshacer/rehacer, atajos, validación en vivo, revisiones.
- M4 completo (imagen, descripción, destacado, visibilidad por sesión/rol/fechas, `rel`, clases).
- M5: WhatsApp/llamar, redes, botón CTA.
- M9: editor de tokens completo, claro/oscuro, CSS personalizado, exportar/importar diseño, más presets.
- Vista previa: marcos de dispositivo, simulaciones (conectado, carrito), QR.
- Asistente inicial.
- **Aceptación**: un usuario no técnico configura un menú completo desde cero en < 10 min (prueba con 2 personas del equipo); la vista previa coincide píxel a píxel con el frontend publicado.

### Fase 3 — Barra inferior
- M6 completo: ítems, acciones (enlace, panel, buscar, carrito, cuenta, WhatsApp, llamar, arriba, compartir), estilos, indicador, botón central, insignias, ocultar al scroll, isla flotante, área segura, reserva de espacio, ocultar con teclado y en checkout.
- Hidratación: cookie de contador del carrito y eventos de WooCommerce clásico, bloques e Imagina Turbo.
- M5: bloque Banner/Promo con fechas y cuenta regresiva bajo demanda; bloque HTML/shortcode.
- Admin: editor visual de la barra.
- **Aceptación**: CLS = 0 con la barra; contador correcto sin peticiones extra (verificado en la pestaña de red); INP sin cambios con hide-on-scroll activo.

### Fase 4 — WooCommerce y modo dos columnas
- Fuentes «Categorías de WooCommerce» (con imágenes, profundidad, exclusiones, límite) y «Taxonomía».
- M3.3 Dos columnas (rail + rejilla de imágenes con carga al seleccionar).
- M5: rejilla de categorías.
- M7 Buscador overlay (recientes, populares, sugerencias por Store API) + integración con Imagina Search.
- Profundidad en el HTML: completo / híbrido (`<template>`) / diferido (JSON estático).
- Preset «App de compras».
- **Aceptación**: tienda con 300 categorías en modo híbrido: ≤ 600 nodos DOM añadidos y Lighthouse sin aviso de DOM excesivo atribuible al menú; las imágenes de categorías no se descargan hasta abrir.

### Fase 5 — Perfiles, reglas, i18n y modos extra
- Perfiles múltiples con reglas (M11) y prioridad.
- WPML / Polylang / TranslatePress: compilación por idioma, registro de textos, selector de idioma; selector de moneda.
- M3.4 Pestañas y M3.5 Rejilla de iconos.
- M8 Barra superior móvil (opcional).
- Presets restantes (Moda, Corporativo, Restaurante, Oscuro premium).
- **Aceptación**: un sitio bilingüe muestra cada idioma sin consultas extra; tres perfiles con reglas se resuelven en < 0,05 ms.

### Fase 6 — Analítica e integraciones
- M10 analítica (servidor y/o GA4), pantalla de Analítica, endpoint `/hit` con cola y límite de tasa.
- Integraciones: Imagina Turbo (purga, speculation, eventos), Elementor (widget), exclusiones automáticas en LSCache/WP Rocket/Perfmatters, prefetch propio cuando no hay Turbo.
- Bloque «Vistos recientemente».
- **Aceptación**: `/hit` soporta 50 peticiones/s en el servidor de pruebas sin escribir en la base de datos por petición; con Turbo activo no hay reglas de speculation duplicadas.

### Fase 7 — Pulido y lanzamiento
- Auditoría de accesibilidad manual (VoiceOver, TalkBack), revisión de rendimiento en los 3 sitios de la línea base, documentación de usuario, capturas, `readme.txt`, empaquetado para Imagina Updater, plan de migración desde WP Mobile Menu / Responsive Menu (importador de sus menús y colores si es viable).
- Favoritos (YITH, TI Wishlist) en la barra inferior.
- **Aceptación**: los 3 sitios reales no empeoran ninguna métrica de Core Web Vitals p75 (RUM, 14 días) y mejoran el uso del menú (clics por sesión) frente al menú anterior.

### Después del lanzamiento (backlog)
- Pruebas A/B de ítems destacados y modos.
- Menú contextual por categoría en páginas de producto («Más en Celulares»).
- Notificaciones dentro del menú (punto en «Ofertas» cuando hay campaña nueva).
- Plantillas compartidas entre sitios de la agencia (exportar/importar desde un hub).
- Mega menú de escritorio ligero reutilizando el mismo árbol (si se pide).

## Estrategia de pruebas

| Tipo | Herramienta | Qué cubre |
|---|---|---|
| Unitarias PHP | PHPUnit + Brain Monkey | Validador de esquema, compilador, fuentes, `RuleMatcher`, sanitizadores (SVG, CSS, HTML), migraciones |
| Integración PHP | PHPUnit con wp-env | CPT, REST (permisos, validación, códigos de error), invalidación, WPML/Polylang |
| Rendimiento PHP | Bench propio (`tests/Performance`) | Tiempo y memoria del frontend con 1, 3 y 10 perfiles |
| Tipos y lint | `tsc`, ESLint, PHPStan 6+, PHPCS (WPCS) | Todo |
| Tamaño | `size-limit` | CSS y JS contra el presupuesto |
| E2E móvil | Playwright (Moto G Power, iPhone 13; CPU 4×; 4G lenta) | Abrir/cerrar con y sin JS, drill-down, gestos, foco, teclado, barra inferior, carrito, buscador, RTL, reduced-motion |
| Accesibilidad | `@axe-core/playwright` + revisión manual | WCAG 2.2 AA |
| Web vitals | Lighthouse en CI (con y sin el menú) + `PerformanceObserver` en Playwright | CLS, INP, TBT, DOM |
| Visual | Capturas de Playwright por preset | Regresiones de diseño |
| Compatibilidad | Matriz de temas (7) y plugins de optimización (4) | Selector del tema, exclusiones |

## Decisiones tomadas (planeación cerrada el 17-11-2026)

El dueño aprobó todas las recomendaciones:

1. **Nombre y prefijo**: «Imagina Menu», slug `imagina-menu`, prefijo `imm`.
2. **Fuente del menú**: constructor propio (CPT `imm_menu`) que puede sincronizarse con un menú de WordPress o con las categorías de WooCommerce.
3. **Versiones mínimas**: PHP 8.1+ y WordPress 6.5+.
4. **Navegadores**: objetivo Popover API (Safari 17+, Chrome 114+, Firefox 125+); en navegadores anteriores el JS hace de respaldo.
5. **Licencia**: premium con **Imagina Updater** desde el inicio (sin versión en wordpress.org por ahora).
6. **Cookie con el nombre del usuario**: apagada por defecto (`name_cookie`).
7. **Analítica**: servidor y GA4 configurables; servidor apagado por defecto (fase 6).
8. **Mini-carrito**: integración primero (tema o Imagina Turbo); mini-carrito propio solo si no existe ninguno.

## Estado de la implementación (v0.1.0)

Hecho en la primera iteración (rama `claude/wordpress-mobile-menu-plugin-1txjk9`; el entorno exige esa rama en lugar de `fase-N-…`):

- **Fase 0 completa**: archivo principal compatible con Imagina Updater, autoload PSR-4, CPT `imm_menu`/`imm_profile` con borrador en meta y publicado con revisiones, `Normalizer` (lista blanca), `Compiler` (config PHP atómica en OPcache, CSS con hash, invalidación por dependencias + WP-Cron), purga de cachés al publicar.
- **Fase 1 completa**: disparador (flotante, shortcode `[imagina_menu_toggle]`, bloque, selector del tema), panel modal con Popover API como respaldo sin JS, modo deslizante con barra de regreso, título del nivel, «Ver todo», gestos y teclado; modo acordeón; cuenta, buscador, enlaces de servicio; fuente «menú de WordPress»; `aria-current` en el servidor; RTL y `prefers-reduced-motion`.
- **De la fase 2**: opciones por ítem completas (icono, imagen, insignia, descripción, destacado, visibilidad, `rel`), WhatsApp, CTA, redes, presets (6), modo claro/oscuro/automático, CSS propio.
- **Fase 3 completa** (barra inferior): acciones, estilos, indicadores, botón central, isla flotante, ocultar al bajar y con teclado, reserva de espacio, contador del carrito por cookie sin peticiones.
- **De la fase 4**: fuentes «categorías de WooCommerce» y «taxonomía» con imágenes cargadas al mostrar el nivel; buscador a pantalla completa con recientes y populares.
- **Admin** React (constructor, barra inferior, diseño, ajustes, vista previa en un celular).
- **Pruebas**: unitarias (Normalizer, Renderer) y e2e móviles (`npm run test:e2e`).

- **Modo dos columnas** (adelantado de la fase 4), con y sin JS.

Medido en el sitio de pruebas (WordPress + WooCommerce, 40 categorías en 3 niveles, Pixel 7 emulado): JS 3,2 KB gzip, CSS 4,1 KB gzip con todos los modos (1,45 KB inline), PHP 0,034 ms por visita, CLS 0, 319–372 nodos DOM, axe sin violaciones, 0 peticiones para el contador del carrito.

## Estado de la implementación (v0.2.0)

- **Modos pestañas y rejilla** (M3.4, M3.5): pestañas reutiliza el marcado de dos columnas (radios + CSS, sin JS funciona); rejilla es el modo deslizante con el primer nivel como tarjetas. Cada modo solo añade su CSS si un perfil lo usa.
- **Catálogos grandes**: `html_depth` (auto/full/hybrid) con `<template>` para los niveles profundos.
- **Perfiles con reglas** (M11): portada, blog, páginas concretas, tipo de contenido, término (incluye descendientes y productos de esa categoría), páginas de WooCommerce, URL, sesión, rol e idioma; «todas» o «cualquiera» y negación. Los perfiles con condiciones se evalúan primero, en su orden; los generales al final. Evaluación en < 0,01 ms con condicionales de WordPress ya resueltos.
- **Multi-idioma**: WPML y Polylang (compilación por idioma, cadenas registradas en su pantalla de traducción, contenidos y categorías traducidos, menú distinto por idioma, selector de idioma en el pie del panel); TranslatePress traduce el HTML final por su cuenta.
- **Analítica** (M10): servidor (cola en archivo + agregados diarios) y/o GA4, muestreo y retención; pantalla en el admin.
- **Prefetch** al tocar un enlace del menú (Speculation Rules con respaldo `<link rel=prefetch>`). Solo se activa si no lo hace ya otro: con Imagina Turbo o con WordPress 6.8+ (que trae Speculation Rules «conservative» en todo el sitio, menú incluido) queda apagado.
- **Admin**: pantalla de perfiles con reglas y orden, menú por idioma, analítica, deshacer/rehacer, QR de la vista previa.

Probado en el sitio de pruebas (WordPress 7.1 + WooCommerce + Polylang es/en): e2e móvil en verde en los dos idiomas (menú, textos propios, categorías, portada y buscador por idioma; selector de idioma), perfiles por reglas (archivo de categoría, subcategorías y productos de esas subcategorías), analítica de punta a punta (beacon → cola → cron → /stats; evento GA4 en dataLayer) y 7 temas (ver `docs/02`, M1). PHP por visita: 0,031 ms + 0,009 ms de reglas.

## Estado de la implementación (v0.3.0) — diseño premium

- Sistema de estilos del panel (16 opciones) y 12 estilos prediseñados con capturas reales (ver `docs/02`, M9).
- Herramientas: `bin/presets/render.php` (páginas de demostración por preset) y `bin/presets/shoot.cjs` (capturas y miniaturas).
- Probado: e2e completo en el sitio real con Aurora, Ajustes, Medianoche y Editorial; axe sin violaciones en los 12 presets.

Pendiente: barra superior móvil (M8), bloques Banner/Promo, Moneda y Vistos recientemente, favoritos en la barra inferior, Lighthouse CI en GitHub Actions y pruebas en Safari/iPhone reales (aquí solo hay Chromium).

## Estado de la implementación (v0.4.0) — Imagina Search, escritorio y vista previa en vivo

- **Imagina Search** (Woo Smart Search 6.36): su widget dentro del buscador del menú (M7), elegido en cada visita; opción por perfil «Imagina Search / buscador propio».
- **«Ver todo {categoría}» al final** de cada submenú (también en dos columnas y en catálogos grandes con niveles diferidos); el bloque de cuenta y «Ver todo» ya no llevan flecha.
- **Escritorio** (M14): panel tipo Amazon o cascada tipo Falabella/Mercado Libre, botón por bloque/shortcode (`only`, `style`), selector del tema o flotante.
- **Vista previa en vivo** sin recargar ni robar el foco; marco de escritorio.
- Probado en el sitio de pruebas con Imagina Search real (motor local, 33 productos): e2e móvil y de escritorio en verde (28 comprobaciones, incluidas resultados bajo la cabecera, una sola flecha, scroll liberado al cerrar y cascada con mouse), 46 pruebas unitarias, prueba de la vista previa escribiendo en el admin (0 recargas del iframe, foco siempre en el campo).

**v0.9.1**: catálogos muy grandes más livianos. Sin analítica, los enlaces ya no llevan el identificador que solo servía para contar clics: con 1.779 categorías el HTML compilado del menú baja de 42,9 a 32,3 KB comprimidos. Si la página que se ve no está en el menú, el JS ya no la busca entre todos los enlaces al abrir. Medido con esas 1.779 categorías y la CPU a 4×: abrir el panel, 88 ms de mediana (72 a 88 en 8 aperturas). Se mantiene la decisión de no descargar niveles aparte (ver docs/03). Corregido: con el selector de idioma en el panel, no se abría en el nivel de la página actual si estaba en un nivel profundo; y la analítica cuenta los días con la hora del sitio (antes, con la hora UTC).

**v0.9.2**: revisión visual del menú en una tienda y en un sitio de servicios sin tienda (unas 150 capturas: los 12 estilos, los modos de submenú, las barras, la ficha, los listados, escritorio, 320 px, tablet y horizontal). Corregido:
- Panel: doble línea sobre «Ver todo»; modo rejilla con líneas sueltas y tarjetas deformadas en varios estilos; palabras largas encimadas en «Dos columnas» y «Pestañas» (las columnas dependen ahora del ancho del panel, no de la pantalla); esquinas que dejaban ver la página con el panel a pantalla completa; botón de cerrar al lado equivocado cuando no hay logo.
- Barras: con un tema que trae su propia barra inferior (Storefront, WoodMart) se veían dos; el contador del carrito era ovalado.
- Ficha: barra de compra apretada con varios precios en celulares angostos; el aviso de «se añadió al carrito» quedaba debajo de la cabecera transparente.
- Sitios sin tienda: al instalar no se activan cuenta ni carrito, el menú inicial usa el menú de WordPress o las páginas con sus subpáginas, y los enlaces de contacto solo aparecen si la página existe. «Ingresar o registrarse» dice «Ingresar» si no se permite el registro.
- Logo: otra imagen solo para la cabecera del panel y, al instalar, cabecera clara si el logo no se lee sobre la oscura.

## Estado de la implementación (v0.14.1) — auditoría de seguridad

Segunda auditoría, con siete revisores en paralelo (`docs/06`, hallazgos del 24-12-2026). Ninguno crítico ni alto. Cambia el comportamiento en tres cosas:

- Un ítem que enlaza a algo en borrador, privado o borrado ya no se muestra; vuelve solo al publicarlo. El Panel avisa cuáles son.
- Los vaciados de caché que provoca el contenido tienen tope (cuatro cada 20 minutos); «Publicar» vacía siempre.
- Los enlaces de «Ordenar» y de filtros activos ya no arrastran `utm_*`, `gclid` ni similares.

- **Presupuesto**: no se subió ningún límite; `core.js` queda en 3,97 de 4 KB.
- **Pruebas**: once nuevas en `SecurityTest` y `SellMoreTest`; `tests/ci/security.php` comprueba en WordPress real lo que necesita base de datos y corre en los dos sitios del CI; `run.mjs` abre el menú con una copia puesta en el contenido. El CI comprueba también que `admin/dist` corresponda al código.

## Estado de la implementación (v0.14.0) — sitios sin tienda

Los seis puntos de `docs/07`, sección «Sitios sin e-commerce»: barra de acción, directorios, secciones a un toque, inicio por tipo de sitio, sedes y horario, y sección actual marcada. Detalle en `docs/02` (M19).

- **Corregido**: un botón de llamar sin número no usaba el del panel (el de WhatsApp sí), y la barra superior decía «Falta el número» aunque el panel lo tuviera. En los temas de bloques, las secciones quedaban pegadas al borde.
- **Presupuesto**: no se subió ningún límite existente; ver `docs/03`.
- **Pruebas**: `ContentSitesTest` y `SiteTypesTest`; en el sitio de empresa del CI, `run.mjs` recorre un servicio, un subservicio, una categoría del blog, un proyecto, dos sedes y el directorio, y `admin.mjs` aplica un tipo de sitio, edita las pantallas nuevas y crea la página de un directorio. Los seis tipos se aplicaron desde cero y se miraron en el celular.

## Estado de la implementación (v0.13.0) — más flexible

Tercer grupo de `docs/07`. Panel: botón «Llamar», texto libre con shortcodes, moneda, «Mis pedidos / Salir», acordeón con uno abierto. Constructor: SVG propio y emoji, ítems por rol, buscar, iconos de otros plugins de menú. Barra inferior: compartir, abrir una categoría, mini-carrito. Estilos propios, buscador y banners en la página de categorías, barra horizontal en escritorio y patrones. Detalle en `docs/02` (M3 a M6, M9, M12, M14 y M18).

- **Corregido**: el contador del carrito no cambiaba con el carrito de bloques de WooCommerce.
- **Presupuesto**: no se subió ningún límite; ver `docs/03`.
- **Sitios sin tienda**: revisión con una empresa de prueba, arreglos y propuesta en `docs/07`.
- **Pruebas**: el CI instala un WordPress con WooCommerce en cada push y corre ahí `test:e2e`, `test:admin` y `test:lighthouse` (antes el navegador solo se probaba a mano). También instala un sitio de empresa sin WooCommerce (`tests/ci/company.php`) y corre ahí las de navegador y administrador. Nuevas: categoría desde la barra, mini-carrito, barra horizontal y buscador de la página de categorías en `run.mjs`; estilos propios en `admin.mjs`; `tests/Unit/HeaderBarTest.php`. La barra horizontal se comprobó en ocho temas.

## Estado de la implementación (v0.12.0) — decidir mejor

Segundo grupo de `docs/07`: qué se busca y qué no aparece, aperturas que terminan en un toque, comparación con el periodo anterior, CSV; duplicar perfiles y condiciones de listados, resultados de búsqueda y error 404. Detalle en `docs/02` (M10 y M11).

- `core.js` no creció: el conteo vive en `track.js`, y en la página de resultados lo inicia una línea que solo se imprime con la analítica activa.
- **Pruebas**: `tests/Unit/AnalyticsTest.php`; siete visitas simuladas (buscar sin éxito, con Enter, elegir un resultado, escribir un correo, llegar desde fuera, abrir y tocar, abrir y cerrar) y las cifras guardadas una por una; las tres condiciones en páginas reales.

## Estado de la implementación (v0.11.0) — vender más

Primer grupo de `docs/07`: hoja de talla, color y cantidad; «Quedan 3»; franja de anuncio con fechas y cuenta regresiva; «En oferta» y «Disponibles»; filtros activos con «×»; una o dos columnas; búsqueda por código y categorías con foto en el buscador. Detalle en `docs/02` (M7, M8, M16 y M17).

- **Corregido**: un producto agrupado salía como «Agotado» en la barra de compra.
- **Presupuesto**: no se subió ningún límite. El peor caso de CSS incluye ahora la franja (6,00 de 6 KB): lo próximo que se vea en todas las páginas tiene que reemplazar algo o ir bajo demanda. Los estilos del panel de filtros y de la hoja de opciones viajan con su módulo.
- **Pruebas**: `tests/Unit/SellMoreTest.php`, y en `tests/e2e/run.mjs` el bloque «Vender más» con los productos de `seed-demo.php` (variable, agrupado, rebajado, agotado y con pocas unidades), en un tema de bloques y en Storefront.

## Estado de la implementación (v0.10.1) — revisión por módulo

El botón flotante ya no tapa la barra de compra ni la cápsula «Ordenar»; «Botón central» cuenta solo los accesos que se ven; aviso cuando el logo casi no se lee sobre la cabecera. Detalle, carencias y propuestas en `docs/07-revision-de-modulos.md`.

## Estado de la implementación (v0.10.0) — buscador en vivo y revisión de todos los módulos

- **Buscador propio con resultados mientras se escribe** (M7): enlaces del menú al instante; productos o páginas, después. Activo por defecto; se apaga en Buscador → Campo de búsqueda.
- **Idiomas**: enlaces escritos a mano y títulos de página pasan a su traducción; los archivos ya no reciben el prefijo del idioma; una traducción nueva en Polylang recompila el menú.
- **Exportar e importar entre sitios**: páginas, categorías, menús y reglas se reencuentran por su ruta (antes viajaba el número interno, que en otro sitio es otra cosa). Avisos de lo que falta en el admin y en WP-CLI.
- **WP-CLI** `import --enable`: avisa si otro perfil general tapa al importado.
- **Caché**: nueve plugins más se vacían al publicar; si uno falla, no detiene la publicación.
- **Escritorio**: aviso y botón de un clic cuando nada abre el menú en computadores.
- **Ficha**: al faltar talla o color, el foco va a la opción pendiente y se resalta con una banda (el borde salía cortado en algunos temas).
- **Listado**: en Storefront ya no queda la paginación repetida entre «Ordenar» y los productos.
- **Desinstalar con «borrar todo»**: ya no quedan opciones ni vistas previas temporales; la página de categorías va a la papelera.

Revisado en sitios de prueba reales, sin fallas: 14 reglas de perfil, campañas (ítems, banners y perfiles, con su cambio automático), analítica (clics reales, datos inventados, GA4 y GTM), horario de WhatsApp desde otra zona horaria, favoritos con YITH 4.22 y TI Wishlist, exclusiones, widget de Elementor, bloque y shortcode, visibilidad por usuario, saludo con nombre, fuentes automáticas, JavaScript al interactuar, reparación de archivos, convivencia con Imagina Turbo e Imagina Search. WPML no se pudo probar (es de pago).

## Estado de la implementación (v0.9.0) — estabilidad y facilidad de uso

Resultado de la auditoría completa de la 0.8.0 (56 observaciones): reúne lo planeado para la 0.8.1 («que nada falle») y la 0.9.0 («más fácil de usar»).

**No se pierde trabajo**
- El guardado reintenta solo, renueva la sesión vencida, avisa si algo falla y conserva lo escrito. Seguir escribiendo mientras se publica ya no pierde nada.
- Dos personas (o dos pestañas) a la vez: el segundo recibe un aviso y elige «Cargar la otra» o «Conservar la mía». Cada documento lleva una huella (`rev`); si no coincide, la API responde 409 `imm_conflict` con la versión guardada.
- Eliminar un ítem se puede deshacer.

**El sitio no se queda sin menú** (`Core\Health`, `Core\Lock`)
- Archivos compilados que faltan: se rehacen en la siguiente visita. Copias de seguridad, limpiezas del hosting y discos llenos conservan el menú anterior y se reintenta cada 10 minutos.
- Mudanza de dominio: los enlaces compilados pasan al dominio actual al vuelo hasta volver a publicar.
- Un solo proceso compila a la vez; lo que cambie mientras tanto queda para la siguiente. El Panel avisa y ofrece «Recompilar el menú».

**Menú del comprador**: abre siempre (aunque el JS tarde o falle), resiste los estilos globales de Elementor y de los temas, mejor foco y teclado, gestos que no chocan con el desplazamiento, y colores por defecto que cumplen AA (texto oscuro sobre el naranja de acento). Los perfiles ya guardados conservan sus colores: en Diseño se ve cuáles cuestan de leer y se corrigen con un clic.

**Admin más fácil**
- Módulos apagados: una galería para empezar con un diseño; al tocarlo se activa. Lo avanzado va plegado, con un resumen de lo que hay dentro.
- Constructor: menú de acciones «⋯» en cada ítem (también con el dedo), Alt + flechas, Enter para editar, tope de 6 niveles y anuncios en español para lectores de pantalla.
- Al activar la barra superior se oculta sola la cabecera de los temas conocidos y de cualquier tema de bloques.
- Colores: «Se lee bien / Cuesta leerlo / No se lee» y «Corregir».
- Peso real del menú, comprimido y en palabras sencillas.
- Vista previa al lado desde 1100 px (y como ventana en pantallas menores), del perfil que se edita y sin la franja de la barra de WordPress.
- Las 15 pantallas sin desplazamiento lateral a 390, 1024 y 1440 px, y sin hallazgos de axe fuera de las miniaturas decorativas (que usan los colores de la tienda).
- Las pantallas se descargan por partes: la primera carga del panel pasa de unos 200 a 142 KB comprimidos.

**Pruebas**: 113 unitarias, PHPStan, ESLint, presupuestos, e2e del menú en dos sitios (configuración base y todos los módulos) y la prueba nueva del panel, `npm run test:admin` (guardar con el servidor caído, dos pestañas, teclado, deshacer, todas las pantallas en computador y celular).

## Estado de la implementación (v0.8.0) — página de categorías

- Módulo nuevo **M18 Página de categorías** (docs/02): la pestaña «Categorías» de AliExpress y Temu como página, con 5 diseños (columna y rejilla, chips arriba, círculos, lista desplegable, mosaico), sin JS (radios y CSS, `<details>`), desde el mapa de categorías compilado.
- Admin: pantalla «Página de categorías» con botón para crear la página y para usarla en la barra inferior (acción nueva «Página de categorías» del editor de la barra), vista previa en la página.
- Corregido en el listado (0.7.0): en temas sin `box-sizing: border-box` global (Twenty Twenty-Five) el relleno se sumaba a los tamaños (tarjetas 12 px más anchas); ahora el bloque lo fija. Para entrar en el presupuesto se quitó la transición de la cápsula flotante.
- Pruebas: 105 unitarias (4 nuevas: modelo, plantilla y CSS; columna sin JS con grupos, «Ver todo» y vacías; `?cat=`, lista y círculos; botón de la barra inferior con y sin página); e2e con bloque de página de categorías sin JS. A mano: los 5 diseños a 390 px, cambio de categoría sin JS, «Usar en la barra inferior» y vista previa en el admin.

## Estado de la implementación (v0.7.0) — listado de categoría

- Módulo nuevo **M17 Listado de categoría** (docs/02), opcional y por perfil, a partir de AliExpress, Temu, Mercado Libre, Amazon y Shein (docs/00): subcategorías con 6 diseños y barra de Ordenar / Filtrar con 4, fija al bajar; 6 plantillas de un clic en el admin con vista previa en vivo en una categoría de la tienda.
- «Ordenar» con los órdenes de WooCommerce como enlaces reales; «Filtrar» lleva al panel los filtros que ya tiene la tienda (widgets o bloques de WooCommerce, o un selector propio) y los devuelve al cerrar. Los filtros de Imagina Search quedan para cuando Imagina Search pueda mostrar una categoría sin texto de búsqueda (decisión del 02-12-2026).
- Sin consultas por visita: mapa de categorías compilado al publicar (por idioma con Polylang/WPML).
- Presupuesto: `listing.js` 1,02 KB; CSS del módulo 1,46 KB en el peor caso (solo en listados); `core.js` 3,75 KB.
- Corregido de paso: los botones con `hidden` (compartir de la ficha) se veían porque el CSS les ponía `display`; ahora se respetan.
- Pruebas: 101 unitarias (8 nuevas del listado: modelo, plantilla, CSS, hijas, hermanas, tienda, enlaces de orden con filtros y sin productos); e2e con bloque de listado (enlaces reales, CLS 0, Ordenar abre, barra fija al bajar, sin errores). A mano: las 6 plantillas de subcategorías y las 4 de la barra a 360 px, Twenty Twenty-Five (de bloques) y Storefront (clásico) con el filtro de precio en el panel, vista previa en vivo.

## Estado de la implementación (v0.6.0) — ficha de producto

- Módulo nuevo **M16 Ficha de producto** (docs/02), opcional y por perfil, a partir de lo que hacen Amazon, Mercado Libre, AliExpress y Temu (docs/00): barra de compra con cuatro comportamientos (al bajar reemplaza la barra inferior y la devuelve al subir, cuando el botón del tema no se ve, siempre, nunca), 6 plantillas con miniaturas, segundo botón «Comprar ahora» o WhatsApp, hasta 2 iconos, forma de barra o isla, colores propios con contraste; y cabecera transparente sobre las fotos que se vuelve sólida con el título al bajar.
- Enlaces reales: producto simple `?add-to-cart=ID` y «Comprar ahora» al pago sin JS; variables a `#product-ID` (con JS resalta el formulario del tema y lo envía); agotado muestra «Agotado»; externo lleva a su tienda. Se rellena por visita con el producto que WooCommerce ya cargó (cero consultas propias); el HTML compilado no cambia por producto.
- Presupuesto: `product.js` 1,02 KB; CSS del módulo 1,17 KB (solo en fichas); `core.js` 3,74 KB.
- Pruebas: 91 unitarias (4 nuevas del módulo); e2e con bloque de ficha (enlaces reales, barra al bajar en lugar de la inferior, la inferior vuelve al subir, cabecera sólida, sin errores JS). La prueba de «sin peticiones de carrito» ahora descuenta las del tema (su mini carrito de bloques consulta la Store API por su cuenta). Probado a mano: simple, variable (añade al elegir talla), agotado, externo, modo «cuando el botón no se ve» y vista previa en el admin.

**v0.6.1**: con la cabecera transparente, las migas de pan de WooCommerce se ocultan en el celular (opción, activada por defecto; en escritorio se ven) y la etiqueta «¡Oferta!» y la lupa de la galería bajan para no quedar bajo los botones. La plantilla «Completa» se compacta (precio y dos botones cabían a 360 px partiendo «Agregar al carrito» en tres líneas; ahora en dos). Corregido: dentro de un iframe de otro sitio se veían la barra de compra y la cabecera de la ficha (la exclusión de la 0.5.6 no las cubría). Probado: iframe de otro origen (ni barra ni cabecera ni espacio reservado; migas visibles), migas en celular y escritorio, las 6 plantillas a 360 px; 93 pruebas unitarias.

Pendiente: probar en iPhone real la cabecera transparente con la barra de Safari; temas con galería propia de un constructor (Elementor Pro) pueden necesitar ocultar sus migas de pan.

## Estado de la implementación (v0.5.0) — conversión, campañas y herramientas

- Barra superior móvil con buscador fijo (M8), campañas programadas (M15), banners en el panel, WhatsApp con contexto y horario, favoritos en la barra inferior (YITH/TI), WP-CLI y widget de Elementor.
- `core.js` 3,69 KB (gestos, recientes y horario bajo demanda).
- Accesibilidad: el botón de WhatsApp no cumplía AA (blanco sobre #25d366 = 1,98:1); ahora #0e7a55 (5,3:1).
- Calidad: PHPStan nivel 6 sin errores, ESLint, CI en GitHub Actions (PHP 8.1 y 8.3, presupuesto, build); 53 pruebas unitarias; e2e en verde con barra superior, banners, Imagina Search y contadores.
- Fuera del propósito de un menú (decisión de producto): PWA, analítica de búsquedas, A/B tests y «vistos recientemente».

Pendiente: selector de moneda nativo (hoy con enlaces), pruebas en Safari/iPhone reales (aquí solo hay Chromium).

**v0.5.13**: constructor con más fuentes: cualquier taxonomía pública elegida de una lista (antes había que escribir su nombre interno) y la fuente nueva «Entradas, páginas o contenido» (blog, páginas con sus hijas, tipos de contenido propios), con recompilación automática al publicar o despublicar. Corregido en la cascada de escritorio: en las categorías sin grupos el título se montaba sobre «Ver todo»; y en los estilos con líneas divisorias, la línea de un ítem sin icono empezaba corrida (donde iría el icono) en vez de en el texto. Probado: fuentes de entradas, páginas hijas, un tipo de contenido «Servicios» y su taxonomía, invalidación al publicar y al borrar, editor del constructor, la cascada con y sin grupos; e2e en verde.

**v0.5.12**: rediseño del menú de escritorio en cascada (mega menú con cabecera, grupos en negrita y enlaces suaves; sin las líneas del estilo del celular) con 6 plantillas y ajustes de columnas, títulos, tarjetas, categoría abierta, «Ver todo» e imágenes. Plantillas del buscador (6): cabecera de color, campo redondeado o subrayado, sugerencias en lista y tarjeta centrada en escritorio (que contiene los resultados de Imagina Search). Probado: la cascada con estilos de ítems con líneas y en píldora, las 6 variantes, el buscador en el celular con el propio y con Imagina Search, la tarjeta en escritorio con ambos, e2e en verde también con la cascada activa.

**v0.5.11**: plantillas de estructura del panel lateral (8, con miniaturas) en la pantalla Panel lateral, con acceso directo a los 12 estilos visuales de Diseño. Solo admin: usan opciones que ya existían, sin cambios en el frontend ni en el presupuesto.

**v0.5.10**: plantillas del botón flotante (8, con miniaturas; forma, estilo, tamaño y distancia al borde, que antes no se aplicaban) y colores de un clic. Las miniaturas de las galerías usan una página neutra en gris (antes, un degradado de colores que distraía). Con la barra superior activa, el botón flotante ya no se duplica en celulares. El CSS del botón flotante y el del botón del shortcode solo se cargan si se usan (CSS crítico base 0,49 KB). Corregido: el relleno del botón flotante con texto no se aplicaba. Probado: las 8 plantillas en 390 px (tamaños, radios y distancia exactos), apertura del panel con el botón, el CSS del shortcode una sola vez por página con dos botones, galerías del admin; e2e en verde.

**v0.5.9**: plantillas de la barra inferior (8, con miniaturas; nueva forma «Redondeada») y paletas de color de un clic. Barra superior: tamaño del campo de búsqueda (pequeño, mediano, grande) y, en una fila, el logo conserva su ancho (antes quedaba limitado al 26 % de la pantalla). Presupuesto con el peor caso de todas las variantes: 2,08 KB (tope 2,10). Probado: las 8 plantillas de la barra inferior, el campo en sus tamaños con el alto reservado correcto (96, 102 y 108 px), el logo en una fila con 150 y 100 px y el logo centrado; e2e en verde.

**v0.5.8**: diseños de la barra superior (8 plantillas con miniaturas, distribución en una fila, forma curva/isla/minimal, campo píldora/redondeado/suave, efecto vidrio) y paletas de color de un clic. Corregido: al bajar, el buscador quedaba pegado al borde de la pantalla (ahora con 8 px de margen) y la fila de arriba podía asomar bajo la barra de estado. CSS crítico por variantes: la barra inferior (también apagada), la superior y la posición del botón flotante cargan solo lo que el perfil usa (sin barras: 1,53 → 0,87 KB gzip). Probado: las 8 plantillas en 390 px arriba y al bajar, sin desbordes y con el alto reservado correcto (52, 68, 102 y 118 px), galería del admin, unitarias, e2e en verde.

**v0.5.7**: botones de la derecha de la barra superior configurables (hasta 3: enlace, WhatsApp, llamar, buscar, cuenta, carrito o favoritos; como icono o botón con texto), para sitios que no son tiendas. Los perfiles anteriores conservan cuenta y carrito. El CSS crítico de la barra baja de 2,04 a 1,96 KB gzip (sin valores de respaldo innecesarios; el logo centrado solo si se usa). Probado: migración del perfil existente, editor del admin, barra en 390 y 360 px sin desbordes, e2e en verde.

**v0.5.6**: «Dónde no se muestra» (Ajustes): nada del menú en páginas o URL concretas, en plantillas en blanco (Elementor Canvas y similares), dentro de un iframe de otro sitio ni en los editores visuales (ver docs/02, M11). Probado: Canvas, id, patrón de URL y editor sin menú; iframe de otro origen sin barras ni espacio reservado y con la cabecera del tema visible; iframe del mismo sitio y página directa sin cambios; e2e en verde.

**v0.5.5**: ocultar categorías concretas de una fuente dinámica sin dejar de agregar las demás automáticamente (ojo en la vista previa de la fuente; ver docs/02).

**v0.5.4**: botón «Crear página de ofertas» en el Constructor (con WooCommerce). Crea, o reutiliza si ya existe, una página «Ofertas» con `[products on_sale="true" …]` (los productos con precio rebajado; se actualiza sola) y la vincula al ítem. Si la etiqueta del ítem parece de ofertas (oferta, descuento, promo, rebaja, outlet…), el botón se sugiere destacado. Exige además `publish_pages`. Al desinstalar se olvida la página pero no se borra (es contenido del sitio). Corregido: el evento de las campañas programadas no se limpiaba al desactivar ni al desinstalar.

**v0.5.3**: al entrar a un submenú con el dedo o el ratón el primer ítem aparecía marcado (el JS le daba el foco y el tema pintaba `a:focus` con su color). Ahora, con el dedo o el ratón, el foco va a la lista (el lector de pantalla la anuncia) y, con teclado, al primer ítem con su estilo de foco; además los estados `:focus`, `:hover`, `:active` y `:visited` de los ítems ya no toman el color ni el subrayado de los enlaces del tema.

**v0.5.2**: colores propios para el contador de la barra inferior (carrito, favoritos e insignias de texto), independientes de las insignias del panel y de la barra superior.

**v0.5.1**: colores propios de la barra superior (con degradado y contraste), controles del logo (imagen propia, alto, ancho, centrado) con tamaño blindado contra el CSS de temas y plugins (en un sitio real el logo se desbordaba de la barra), y opción para reemplazar la cabecera del tema en celulares (selector con sugerencias por tema; ver SEO en docs/03).

### Cambios respecto a la planeación (justificados)

- **Sin JSON Schema**: el modelo se valida con `Model\Normalizer` (lista blanca guiada por `Model\Defaults`); el admin usa tipos TypeScript equivalentes. Menos piezas y la misma garantía: nada entra sin pasar por la lista blanca.
- **Fragmentos dentro de `config.php`** en lugar de archivos `.html` sueltos: un solo `include` servido por OPcache, sin lecturas de disco por request.
- **Sin `@layer` en el CSS del frontend**: las reglas sin capa del tema (`button{…}`) ganarían a las nuestras; se usan selectores con elemento + clase y resets mínimos.
- **CSS crítico**: ~4,5 KB sin comprimir / 1,4 KB gzip (la planeación decía 1,5 KB sin comprimir); incluye la barra inferior completa para no tener saltos. Presupuesto ajustado a ≤ 1,7 KB gzip.
- **Plantillas sobrescribibles desde el tema**: pospuestas (el render vive en `Compiler\Renderer`); llegan con los filtros de la fase 6.
- **Sin `ModuleInterface` ni registro de módulos en tiempo de ejecución**: cada módulo (panel, barra inferior, barra superior, buscador, escritorio, analítica) es una parte del compilador. Desactivado, no genera HTML ni CSS y su JS (bajo demanda) nunca se pide; en cada visita solo corre el `Frontend` con la configuración compilada. Un registro de módulos añadiría clases cargadas en cada request sin beneficio.
