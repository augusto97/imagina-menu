# 02 — Funcionalidades

Cada módulo se activa por separado. Un módulo apagado no carga PHP, CSS ni JS. Entre paréntesis, la fase del roadmap en la que llega (ver `docs/05`).

> Lo que este documento describe y todavía no existe está en la columna «Falta» de `docs/07-revision-de-modulos.md`.

## M1. Disparador (botón del menú) — fase 1

Cómo se abre el panel.

| Opción | Valores | Por defecto |
|---|---|---|
| Modo | `theme_selector` (vincular al botón del tema), `block` (bloque de Gutenberg), `shortcode` (`[imagina_menu_toggle]`), `elementor` (widget), `floating` (botón flotante), `php` (`imagina_menu_toggle()`) | `floating` hasta que se configure otro |
| Selector del botón del tema | Selector CSS. El JS intercepta su clic y abre el panel. Sin JS, el tema mantiene su comportamiento (respaldo seguro). | — |
| Ocultar menú móvil del tema | Selector CSS que se oculta dentro de la media query móvil | apagado |
| Icono | Hamburguesa clásica, hamburguesa con 2 líneas, 4 puntos (rejilla), icono propio | clásica |
| Animación del icono | Ninguna, a «X», a flecha | a «X» |
| Etiqueta | Texto opcional junto al icono («Menú», «Categorías») | sin etiqueta |
| Botón flotante | Posición (esquina), tamaño, sombra, color, distancia del borde, ocultar al hacer scroll | inferior izquierda |

El botón es un `<button popovertarget="imm-drawer" aria-controls aria-expanded>`: abre el panel sin JS.

Implementado (v0.1): si la barra inferior ya tiene un ítem que abre el panel, el botón flotante no se imprime. Desde la v0.5.10, tampoco en celulares si la barra superior está activa (ya tiene el botón del menú): ahí sale solo en escritorio, donde la barra no se ve.

**Diseño del botón flotante** (v0.5.10): galería de 8 plantillas con miniaturas (con la posición, el icono y los colores actuales): Clásico, Con texto, Cuadrado suave, Extendido, Pequeño, Claro, Claro con texto y Vidrio. Ajustes sueltos: **forma** (redonda o cuadrado suave), **estilo** (sólido con los colores del botón; claro con el fondo del panel y borde fino; vidrio translúcido con desenfoque), **tamaño** (36–80 px) y **distancia al borde** (0–80 px). Estos dos últimos existían en el admin pero no se aplicaban: ahora sí, con variables de CSS que el compilador fija solo si cambian. Colores de un clic: oscuro, como la cabecera y con el acento. Sin texto el botón es un círculo exacto; con texto, una píldora con su relleno (antes el relleno del texto no se aplicaba).

**CSS solo si se usa** (v0.5.10): el CSS del botón flotante va en el crítico solo si el perfil lo muestra (`fab.css` y sus variantes en `fab/`), y el del botón del shortcode, bloque o Elementor (`toggle.css`, 0,32 KB gzip) se imprime una vez junto al primer botón, solo en las páginas que lo tienen. El CSS crítico base queda en 0,49 KB gzip.

Compatibilidad verificada (v0.2, Playwright en móvil, `tests/e2e/themes.cjs`): el botón del tema abre el panel de Imagina Menu (y no el menú del tema) en **Twenty Twenty-Five, Astra, Kadence, Blocksy, GeneratePress, Storefront y OceanWP**. **Hello Elementor** no imprime botón de menú sin el constructor de cabeceras de Elementor: no se sugiere su selector y, como red de seguridad en el modo «botón del tema», si el selector no encuentra ningún botón visible el JS muestra el botón flotante de respaldo. WoodMart y Flatsome (de pago) no se pudieron probar. En una instalación nueva con un tema conocido, el botón del menú móvil del tema abre el panel (modo `theme_selector`, sugerido automáticamente).

**Aceptación**: abrir/cerrar funciona con JS desactivado (Chrome, Safari ≥ 17, Firefox ≥ 125); el botón tiene nombre accesible; el selector del tema funciona con Astra, GeneratePress, Kadence, Blocksy, Hello Elementor, WoodMart y Flatsome (lista de selectores sugeridos en el admin).

## M2. Panel lateral (drawer) — fase 1

**Plantillas** (v0.5.11, en la pantalla Panel lateral): 8 estructuras con miniaturas que usan los colores del diseño: Deslizante, Acordeón, Dos columnas, Pestañas, Rejilla de iconos, Desde la derecha, Hoja inferior y Pantalla completa. Cada una fija el modo de submenú, el lado, el ancho y el botón cerrar; los menús, colores y estilo no cambian. Debajo, el estilo visual actual (de los 12 estilos con capturas reales de Diseño, M9) con un acceso directo para cambiarlo.

| Opción | Valores | Por defecto |
|---|---|---|
| Lado | izquierda, derecha, abajo (bottom sheet con arrastre), arriba, pantalla completa | izquierda |
| Ancho | `vw` y máximo en px | 86 vw / 420 px |
| Fondo (overlay) | color, opacidad, desenfoque (`backdrop-filter`, apagado por defecto por costo en gama baja) | negro 50 % |
| Botón cerrar | dentro arriba, fuera del panel (estilo Amazon), abajo (zona del pulgar), ninguno | fuera del panel |
| Cerrar | toque en el fondo, Esc, deslizar hacia el borde, botón atrás del navegador (opcional, con `history.pushState`) | todos menos el botón atrás |
| Animación de entrada | deslizar, deslizar + escala del contenido (efecto «push»), fundido | deslizar |
| Recordar nivel | al reabrir vuelve al último submenú visitado en la sesión | apagado |
| Abrir en el ítem activo | al abrir, mostrar el nivel donde está la página actual | encendido |
| Cabecera | Logo, bloque Cuenta, Buscador, título libre | Cuenta + Buscador |
| Pie | Enlaces de servicio, WhatsApp, redes sociales, idioma, moneda, modo oscuro | Enlaces de servicio |

Estructura HTML (simplificada):

```html
<nav id="imm-drawer" class="imm-drawer imm-drawer--left" popover aria-label="Menú principal">
  <header class="imm-drawer__head">…cuenta, buscador…</header>
  <div class="imm-levels" data-mode="slide">
    <ul class="imm-level" id="imm-l-root" role="list">
      <li><a href="/ofertas/">Ofertas</a></li>
      <li>
        <a href="/celulares/">Celulares</a>
        <button class="imm-next" aria-controls="imm-l-i_7f3a" aria-expanded="false">
          <span class="imm-sr">Ver subcategorías de Celulares</span>›</button>
        <ul class="imm-level" id="imm-l-i_7f3a" role="list" hidden>…</ul>
      </li>
    </ul>
  </div>
  <footer class="imm-drawer__foot">…</footer>
</nav>
```

**Decisión de UX importante**: toda la fila del padre abre el submenú (más fácil de tocar) y, como el padre ya no se puede tocar como enlace, cada submenú lleva **«Ver todo {padre}»** con el enlace a su página. Desde v0.4 va **al final** del submenú (opción `drawer.view_all_position`: al final o al inicio; el texto admite `%s`: «Todo en %s»). Se puede quitar por ítem (`view_all`). No se genera si el padre no tiene página (vacío o `#`). Sin flecha: es un enlace, no un submenú (igual que el bloque de cuenta, que tampoco lleva flecha).

**Aceptación**: foco atrapado y devuelto al disparador al cerrar; scroll del `body` bloqueado sin salto; `inert` en el resto de la página; funciona en RTL; 60 fps en la animación en un Moto G (perfil de CPU 4× en DevTools).

## M3. Modos de submenú — fases 1, 4 y 5

### 3.1 Deslizante (drill-down) — fase 1, por defecto

- El nivel actual se desplaza a la izquierda (`translateX(-30%)` con leve oscurecimiento, efecto paralaje tipo iOS) y el submenú entra desde la derecha (`translateX(100%) → 0`).
- **Barra de regreso** arriba: flecha `←` + título del padre (o «Menú principal» en el primer nivel). Opción de mostrar migas de pan cortas («Inicio › Tecnología › Celulares»).
- **Título del nivel** grande opcional y enlace «Ver todo {categoría}».
- Gestos: deslizar a la derecha = volver.
- Duración configurable (150–400 ms, por defecto 260 ms) y curva (`cubic-bezier(.2,.8,.2,1)` por defecto). Con `prefers-reduced-motion`: fundido de 120 ms.
- Altura: cada nivel tiene su propio scroll; el scroll del nivel anterior se conserva al volver.

### 3.2 Acordeón — fase 1

- Submenús que se expanden en el sitio con animación de altura (`grid-template-rows: 0fr → 1fr`, sin medir con JS).
- Sin JS funciona con `<details>/<summary>` (mejora progresiva).
- Opción «solo uno abierto a la vez» (v0.13): `<details name>`, así que también funciona sin JS.

### 3.3 Dos columnas (estilo AliExpress/Temu) — implementado en v0.1 (adelantado de la fase 4)

Sin JS funciona con radios + CSS (`:checked + .imm-tp-pane`); el JS marca la pestaña activa, carga las imágenes del panel visible y abre la categoría de la página actual. Los ítems sin hijos del primer nivel quedan como enlaces directos en el rail; los encabezados de sección se aplanan. Su CSS solo se incluye si algún perfil usa este modo. Con ancho ≥ 92 % el botón de cerrar pasa dentro del panel.

- Rail izquierdo (25–35 % del ancho) con las categorías de primer nivel: icono o imagen pequeña + texto, la activa resaltada con barra de acento y fondo.
- Derecha: subcategorías como **rejilla de imágenes** (2, 3 o 4 columnas) agrupadas por título (segundo nivel = título, tercer nivel = tarjetas). Banner opcional arriba de cada categoría.
- Las imágenes de la columna derecha se cargan **solo cuando se selecciona la categoría** (`data-src` → `src` + `decoding="async"`), con el contenedor de tamaño fijo para no saltar.
- Funciona mejor como pantalla completa o como destino del botón «Categorías» de la barra inferior.

### 3.4 Pestañas (estilo Shein) — fase 5

- Pestañas horizontales con scroll arriba (primer nivel) y debajo lista o rejilla del árbol de esa pestaña. Útil para «Mujer / Hombre / Niños» o «Productos / Servicios».

### 3.5 Rejilla de iconos — fase 5

- Primer nivel como rejilla de tarjetas con icono/imagen (3 o 4 columnas), los niveles siguientes en modo deslizante. Ideal para sitios de servicios, restaurantes o apps de contenidos.

## M4. Opciones por ítem — fases 1–2

| Opción | Detalle |
|---|---|
| Tipo | enlace, encabezado de sección (sin enlace), divisor, bloque, fuente dinámica |
| Icono | Lucide y marcas con buscador, **emoji** o **SVG propio** (v0.13: se sube en el selector, pestaña «Propios»; hasta 100 por sitio; con un color toma el del menú, con varios conserva los suyos), imagen |
| Imagen | para dos columnas/rejilla; se genera `imm-thumb` |
| Insignia | «Nuevo», «Oferta», «Hot», «-X %», texto libre; colores por estilo; opción de pulso animado (desactivable) |
| Descripción | segunda línea de texto pequeña |
| Destacado | color de acento / fondo suave para resaltar (p. ej. «Ofertas del día») |
| «Ver todo» | añade el enlace al padre como primer ítem del submenú |
| Enlace a contenido | Si la página, el producto o la categoría se borra o deja de estar publicada, el ítem no se muestra (con submenú, queda sin enlace) y vuelve al publicarla. El Panel avisa cuáles son (v0.14.1) |
| Destino | `_self` / `_blank` (con `rel="noopener"`), `rel` opcional (`nofollow`, `sponsored`) |
| Visibilidad | conectado / no conectado, **roles** (v0.13: a los demás el ítem no les llega en el HTML), programación (desde/hasta fecha), dispositivo |
| Clases CSS | extra, para personalizar |
| Atributos de seguimiento | etiqueta de evento para GA4 (ver M10) |

### Buscar e importar (v0.13)

- **Buscar en el menú**: campo sobre el árbol del Constructor; muestra los ítems que coinciden con sus padres.
- **Importar un menú de WordPress** trae también los iconos que guardaron WP Mobile Menu, Max Mega Menu, Responsive Menu, ShiftNav, Menu Icons y Menu Image, aunque el plugin ya esté desactivado. Dashicons y Font Awesome se cambian por su equivalente de Lucide; los que no lo tienen quedan sin icono.

### Fuentes dinámicas: taxonomías y contenido (v0.5.13)

Además de las categorías de WooCommerce y los menús de WordPress:

- **Categorías o etiquetas**: cualquier taxonomía pública (categorías y etiquetas del blog, marcas, taxonomías de tipos de contenido propios), elegida de una lista con su nombre y a qué contenido pertenece («Áreas — Servicios»). Niveles, máximo, orden, término padre, ocultar vacías y ocultar términos con el ojo.
- **Entradas, páginas o contenido**: los elementos publicados de cualquier tipo de contenido público (entradas del blog, páginas, servicios, proyectos…). Orden manual (atributo «Orden»), alfabético o los más recientes; cuántos; imagen destacada; en los jerárquicos (páginas), la página padre y sus hijas como submenú. Se ocultan con el ojo. Nunca adjuntos, borradores, privados ni protegidos con contraseña.
- Solo lo publicado y sin contraseña; los productos ocultos del catálogo tampoco salen (v0.14.1).
- Se recompila solo: publicar, despublicar o borrar algo de un tipo de contenido usado, o cambiar su título, enlace, orden o página padre, programa una recompilación (`Core\Invalidator`). Editar un borrador no.
- En el constructor, «Añadir» tiene accesos directos para las dos («Categorías o etiquetas» y «Entradas, páginas o contenido»), y el árbol muestra el nombre interno de cada fuente («Contenido · servicio»).

### Fuentes dinámicas: ocultar categorías (v0.5.5)

En la fuente «Categorías de WooCommerce» o «Taxonomía», la vista «Así se verá» del Constructor tiene un ojo en cada categoría: ocultarla la quita del menú (con sus subcategorías) y las demás se siguen agregando solas. Caso típico: una categoría «Ofertas» que solo se usa en una página. Se guarda como `source.exclude` (ids de término; con WPML/Polylang se excluye también su traducción). Las ocultas se ven tachadas en la vista previa para poder volver a mostrarlas, y no se copian al «Convertir en ítems editables».

## M5. Bloques del panel — fases 1–4

Piezas que se colocan en la cabecera, entre ítems o en el pie del panel.

| Bloque | Qué hace | Fase |
|---|---|---|
| **Cuenta** | «Hola, inicia sesión» + botón «Ingresar/Registrarse» (o «Hola, {nombre}» + accesos «Mis pedidos», «Favoritos», «Salir»). Con WooCommerce usa los endpoints de Mi cuenta. Si el sitio no permite registrarse, dice solo «Ingresar» (v0.9.2). | 1 |
| **Buscador** | Campo que abre el overlay de búsqueda (M7). | 1 |
| **Sección** | Título + lista de ítems + «Ver todo». | 1 |
| **Enlaces de servicio** | Ayuda, pedidos, contacto, devoluciones. | 1 |
| **WhatsApp / Llamar** | Botón con número y mensaje (`wa.me`). **v0.5**: el mensaje admite `{titulo}` y `{url}` de la página o producto que se está viendo (se reemplazan en el servidor en cada página, compatible con la caché) y **horario de atención** (días y horas en la hora del sitio): fuera de horario el botón muestra otro texto; lo decide el navegador (`hours.js`, bajo demanda) porque las páginas están en caché. Verde oscurecido (#0e7a55) para cumplir AA con texto blanco. | 2 |
| **Redes sociales** | Iconos (SVG del sprite). | 2 |
| **Banner / Promo** | **v0.5**: hasta 6 imágenes con enlace (proporción 2:1), arriba o antes del pie del panel; con varias, carrusel con `scroll-snap` sin JS (se asoma la siguiente). Carga perezosa (se descargan al abrir el panel). Cada una con fechas de campaña (M15). La cuenta regresiva queda fuera (necesitaría JS en cada página). | 3 |
| **Rejilla de categorías** | Tarjetas con imagen (Woo o manual), 2–4 columnas. | 4 |
| **Botón CTA** | Botón grande («Vende con nosotros», «Agenda tu cita»). | 2 |
| **Idioma** | WPML / Polylang / TranslatePress. | 5 |
| **Moneda** | **v0.13** (`drawer.currency`): una pastilla por moneda en el pie, con FOX (WOOCS) o CURCY. Son enlaces a la misma página con la moneda en la URL. Con caché de página, el plugin de moneda tiene que tener su modo compatible activado. Aelia y WCML no están. | 5 |
| **Modo oscuro** | Interruptor (solo si el tema lo soporta o se usa el modo oscuro del menú). | 5 |
| **Vistos recientemente** | Descartado: es recomendación de productos, no navegación (lo hace Imagina Turbo). | — |
| **Texto libre** | **v0.13** (`drawer.block`): HTML sencillo (el de una entrada) y shortcodes, bajo el buscador o en el pie: horario, sellos de pago, un formulario. | 3 |
| **Llamar** | **v0.13** (`drawer.call`): botón que abre el teléfono con el número marcado. | 2 |
| **«Mis pedidos» y «Salir»** | **v0.13** (`drawer.account_links`): bajo el saludo, solo con la sesión iniciada. | 1 |

## M6. Barra de navegación inferior — fase 3

La «app» dentro de la web.

| Opción | Valores | Por defecto |
|---|---|---|
| Ítems | 2–5 (aviso por encima de 5) | Inicio, Categorías, Buscar, Carrito, Cuenta |
| Acción por ítem | enlace, abrir panel (con modo y nivel inicial), abrir buscador, carrito (página o mini-carrito en hoja inferior), cuenta, **favoritos** (v0.5: página de YITH o TI Wishlist; sin plugin, el ítem no se muestra), WhatsApp, llamar, volver arriba, compartir (Web Share API), abrir un perfil distinto | — |
| Estilo | iconos + etiquetas, solo iconos, etiqueta solo en el activo | iconos + etiquetas |
| Indicador del activo | color, píldora detrás del icono (Material 3), línea superior, punto | píldora |
| Botón central destacado | círculo elevado con color de acento (estilo «vender» / «buscar») | apagado |
| Insignias | colores propios opcionales para los contadores de la barra (v0.5.2; apagado: los de las insignias del panel); contador del carrito (cookie `imm_cc`), **favoritos** (v0.5, cookie `imm_wl` que se actualiza al añadir o quitar en YITH o TI Wishlist; el JS escucha sus eventos `added_to_wishlist`, `removed_from_wishlist`, `tinvwl_wishlist_ajax_response`), número libre, punto | carrito |
| Comportamiento | fijo, ocultar al bajar y mostrar al subir, ocultar en páginas concretas (checkout) | ocultar al bajar |
| Barra del tema (v0.9.2) | selector CSS de la barra inferior propia del tema; se oculta en celulares solo donde se ve esta. Se rellena sola en Storefront y WoodMart, y se puede vaciar | vacío |
| Forma | barra completa, redondeada (esquinas de arriba redondeadas y sombra suave, v0.5.9), flotante con bordes redondeados y margen («isla») | barra completa |
| Fondo | color, transparencia con desenfoque, borde superior, sombra | sólido |
| Área segura | `env(safe-area-inset-bottom)` siempre | — |
| Reserva de espacio | `padding-bottom` en `body` (o selector) para no tapar el pie de página | encendido |
| Háptica | `navigator.vibrate(10)` opcional en Android | apagado |

**Plantillas** (v0.5.9): galería con miniaturas que usan los accesos y colores actuales: Clásica, Línea superior, Minimal, Solo iconos, Redondeada, Isla flotante, Botón central y Vidrio. Cada una fija forma, etiquetas, indicador, translúcida y botón central (que se pone en el acceso del medio entre los que se ven; con un número par de accesos el admin avisa que no queda centrado); los accesos no cambian. **Paletas de color** de un clic (clara, gris, oscura y con el acento) que cambian los colores de la barra en el diseño del perfil. El CSS de cada opción va en su archivo (`assets/dist/bbar/`) y solo se incluye el elegido.

**Acciones nuevas** (v0.13):

- **Compartir**: abre el menú de compartir del celular con la página que se ve; donde no existe, copia el enlace y lo dice.
- **Abrir una categoría**: el panel sale directo en esa categoría. Sin JS es un enlace a su página. Con WPML/Polylang lleva a su traducción.
- **Mini-carrito** (`cart.mini`, vale para la barra inferior y la superior): el carrito se ve en una hoja desde abajo, con cantidades, quitar, subtotal y «Finalizar compra», sin salir de la página. Usa la Store API de WooCommerce y solo se descarga al tocar el carrito (`cart.js`); con el carrito vacío no hace ninguna petición. Sin JS, el enlace lleva a la página del carrito.

Reglas: se oculta automáticamente en checkout y cuando el teclado virtual está abierto (`visualViewport`), y en escritorio salvo que se pida.

**Aceptación**: CLS = 0 con la barra activa (el espacio se reserva en el CSS crítico); el ítem activo se marca sin JS (vía `aria-current` del servidor); contador del carrito correcto tras añadir un producto con AJAX sin recargar; el ocultar-al-scroll no aumenta el INP (listener pasivo + `requestAnimationFrame`).

## M7. Buscador (overlay) — fase 4

- Overlay a pantalla completa con campo enfocado y teclado abierto al instante (el input existe en el HTML; el foco se da en el mismo gesto del usuario para que iOS abra el teclado).
- Búsquedas recientes (localStorage), búsquedas populares (configurables) y categorías sugeridas.
- **Con Imagina Search activo** (implementado en v0.4, `search.provider = auto`): el diálogo del menú muestra el widget de Imagina Search en lugar del campo propio: resultados instantáneos con foto, precio y categorías mientras se escribe, y su página de resultados con Enter. La flecha del menú queda a la izquierda del campo y los resultados ocupan el resto de la pantalla (se anula la barra fija y la segunda flecha que Imagina Search pone en celulares). Las búsquedas populares del menú se ven antes de escribir. Se decide **en cada visita** (dos marcadores en el HTML compilado): activar o desactivar Imagina Search no exige volver a publicar. Se usa un diseño de desplegable (standard/compact/amazon; los de capa propia no caben dentro de otro diálogo) y una sola versión del widget. Al cerrar el diálogo se cierra su desplegable (libera el scroll). Con `search.provider = native` se usa siempre el buscador propio.
- Sin Imagina Search: formulario normal a `/?s=` (y `post_type=product` si hay WooCommerce) y, desde la v0.10, **resultados mientras se escribe** (`search.live`, activo por defecto):
  - Al instante y sin red, «En el menú»: hasta 4 categorías o páginas del menú que coinciden (sin tildes, singular o plural, con su foto).
  - Después, «Productos» con foto y precio (Store API pública de WooCommerce) o «Resultados» con páginas y entradas (`/wp/v2/search`), y «Ver todos los resultados de «…»». Espera 250 ms desde la última tecla (650 ms con menos de 3 letras), cancela la petición anterior y recuerda las respuestas.
  - Cada palabra se busca por separado («celulares samsung», «vestidos lino»); primero lo que las tiene todas. Solo en el idioma de la página (Polylang, WPML).
  - Flechas del teclado, anuncio del número de resultados para lectores de pantalla. Si la API falla o está bloqueada, quedan los del menú y Enter lleva a la página de resultados de siempre.
  - Sin búsquedas populares, antes de escribir se ven los enlaces principales del menú («Explora»).
- **En tiendas** (v0.11):
  - **Buscar por código** (`search.sku`, activo por defecto): la página de resultados también encuentra productos por su referencia o parte de ella (3 letras o más); el código de una variación lleva a su producto. La búsqueda mientras se escribe ya lo hacía. Con Imagina Search no interviene.
  - **Categorías con foto** (`search.cats`, apagado): las categorías principales con productos (hasta 12) antes de escribir.
- **Diseño** (v0.5.12): 6 plantillas con miniaturas (Clásico, App de compras, Lista, Minimal, Color con lista y Tarjeta en escritorio) y cuatro ajustes: **cabecera** (clara o del color de la cabecera del panel, con el campo claro), **campo** (píldora, redondeado o subrayado), **recientes y populares** (etiquetas o lista, una por fila) y **en escritorio** (pantalla completa o tarjeta centrada sobre la página, 680 × 640 px como máximo; en el celular siempre ocupa toda la pantalla). La tarjeta contiene también la lista de resultados de Imagina Search, y con la cabecera de color su campo queda claro. El CSS de cada opción va en `search/` y solo se incluye el elegido.

## M8. Barra superior móvil (app bar) — implementada en v0.5

Barra fija tipo app con hamburguesa (abre el panel), logo (o el nombre del sitio), botones a la derecha (por defecto cuenta y carrito con contador) y, debajo, el **buscador siempre visible** (patrón Amazon/Mercado Libre; abre el buscador a pantalla completa, con Imagina Search si está activo). Pantalla **Barra superior** del admin.

| Opción | Valores | Por defecto |
|---|---|---|
| Activar | sí / no | no |
| Buscador visible | sí / no | sí |
| Logo | sí / no | sí |
| Botones de la derecha | hasta 3 (ver abajo) | cuenta y carrito |
| Al bajar | ocultar solo la fila de arriba (queda el buscador), toda la barra, nada | solo la fila de arriba |

- Se imprime en `wp_body_open` (al inicio del `<body>`, visible en el primer pintado) con los iconos dibujados en línea (el sprite llega al final). Temas sin `wp_body_open`: se imprime en el pie, igual fija arriba.
- **Diseño** (v0.5.8): galería de 8 plantillas con miniaturas que usan los colores y botones actuales (elegir una no cambia los colores): Clásica, Compacta, Curva, Isla flotante, Minimal, Vidrio, Isla compacta y Compacta minimal. Cada plantilla combina cuatro ajustes que también se cambian sueltos: **distribución** (buscador debajo, o todo en una fila: 52 px en vez de 102), **forma** (recta, curva con las esquinas de abajo redondeadas, isla flotante separada 8 px de los bordes, minimal sin sombra con una línea fina), **campo de búsqueda** (píldora, redondeado, o suave: translúcido del color de la barra) y **efecto vidrio** (fondo translúcido con desenfoque; con un degradado usa el primer color). En una fila el logo no se puede centrar y al bajar se oculta toda la barra. **Paletas de color** de un clic en «Colores»: como el panel, clara, oscura, con el acento y degradado.
- **Tamaño del campo** (v0.5.9): pequeño, mediano o grande (debajo: 36, 42 o 48 px; en una fila: 32, 38 o 44 px); el alto reservado en la página se ajusta solo.
- **Logo en una fila** (corregido en v0.5.9): el logo conserva su «Ancho máximo» y el campo ocupa el resto (mínimo 112 px; si no cabe, el logo se reduce). Antes el logo quedaba limitado al 26 % del ancho de la pantalla. Para un campo más ancho, se baja el ancho del logo.
- **Al bajar** (corregido en v0.5.8): con «Solo la fila de arriba», el buscador queda con un margen de 8 px arriba (antes quedaba pegado al borde de la pantalla) y la fila de arriba se esconde al terminar de subir, así no asoma bajo la barra de estado en celulares con muesca.
- **Botones de la derecha** (v0.5.7): hasta 3, en el orden que se elija. Cada uno tiene una **acción** (enlace, WhatsApp, llamar, buscar, mi cuenta, carrito con contador, favoritos con contador), un **aspecto** (icono, o botón con texto como «Cotizar», «Agendar cita» o «Reservar», con icono opcional), un nombre o texto (en los iconos no se ve: lo leen los lectores de pantalla; vacío = el nombre de la acción) y su enlace o número. Atajos en el admin: «Tienda: cuenta y carrito», «Contacto: WhatsApp y llamar», «Botón Cotizar» y «Ninguno». Un botón sin destino no se imprime (el carrito sin WooCommerce, WhatsApp o llamar sin número, un enlace vacío). El botón con texto lleva por defecto los colores de la barra invertidos (el mismo contraste que los iconos); con «Colores propios» tiene fondo y texto propios con comprobación de contraste. Buscar como botón abre el mismo buscador aunque el campo de búsqueda esté apagado. Los perfiles anteriores conservan lo que tenían (los interruptores de cuenta y carrito se convierten en los botones equivalentes) y, si ya tenían colores propios, el botón con texto parte de la barra invertida.
- Su CSS va en el crítico solo si se usa, con solo las variantes elegidas (`assets/dist/appbar/`: forma, campo, vidrio, una fila, logo centrado, botón con texto). Presupuesto: el crítico con las dos barras y la variante más pesada de cada opción ≤ 2,1 KB gzip (2,08 KB en v0.5.8), comprobado en `npm run size` y su alto (52 px, 102 px con el buscador) queda reservado en el `<body>`: **CLS = 0**. Solo hasta el breakpoint (en escritorio no se muestra).
- **Colores** (v0.5.1): por defecto los de la cabecera del panel (`head_bg`, `head_fg`); con «Colores propios», fondo (sólido o degradado), iconos y texto, fondo y texto del buscador y el contador del carrito, con comprobación de contraste AA en el admin. Son los mismos en modo claro y oscuro. Se respeta la barra de administración de WordPress.
- **Logo** (v0.5.1): mostrar u ocultar (sin logo: el nombre del sitio), otra imagen solo para la barra (por ejemplo, el logo en blanco para un fondo oscuro), alto (16–44 px), ancho máximo (60–240 px) y posición (junto al menú o centrado). El tamaño se fija con `!important` dentro de una caja que recorta: un tema o un plugin de imágenes (WebP en `<picture>`, «height: auto» en todo `<img>`) no lo puede agrandar ni hacer que se salga de la barra. El logo del panel lateral tiene la misma protección.
- **Reemplazar la cabecera del tema** (v0.5.1): selector de la cabecera del tema (con sugerencias por tema: `#masthead`, `.site-header`, `header.wp-block-template-part`, `.elementor-location-header`…) que se oculta **solo en celulares y solo mientras la barra esté activa**; en escritorio la del tema sigue igual. Requiere `edit_css`.
- **SEO al reemplazar la cabecera**: la cabecera del tema sigue en el HTML (solo se oculta con CSS en celulares), así que Google, que indexa la versión móvil, encuentra sus enlaces igual que antes; no es *cloaking* porque todos reciben el mismo HTML. La barra y el panel también son enlaces reales renderizados en el servidor (logo → portada, cuenta, carrito y todo el menú), y el CSS reservado evita saltos (CLS 0). Recomendación: que el H1 de cada página esté en el contenido (WooCommerce ya pone el nombre del producto como H1) y no solo en la cabecera, porque el texto oculto con `display:none` pesa menos.

### Franja de anuncio (v0.11)

Una línea al inicio de cada página («Envío gratis desde $150.000», una campaña con cuenta regresiva, un aviso). Pantalla **Franja de anuncio**. Apagada por defecto.

- Hasta 10 mensajes con texto, enlace, icono, fechas y cuenta regresiva. Se ve **uno**: el primero que esté en sus fechas. Sin rotación: un texto que cambia solo obliga a poner un botón de pausa (WCAG 2.2.2) y distrae.
- **Dónde**: debajo de la barra superior (se va al bajar) o encima, siempre a la vista. «Encima» necesita la barra superior y no aplica con la isla flotante. Con la barra apagada va al inicio de la página.
- **En escritorio**: opcional. **Cerrar**: opcional; el navegador recuerda el mensaje cerrado (clave por contenido) y otro mensaje vuelve a salir. Un script de una línea en el `<head>` evita que aparezca un instante en las visitas siguientes: CLS 0 con la página en caché.
- La cuenta regresiva se calcula en el celular con la fecha final del sitio; al terminar, la franja desaparece aunque la página siga en caché. Las fechas recompilan el menú y vacían la caché como las demás campañas (M15).
- No se muestra en la ficha con cabecera transparente (la foto llega hasta arriba).

## M9. Diseño, estilos y presets — implementado en v0.3

Tres capas, todas editables en **Diseño** con vista previa en el celular:

1. **Estilos prediseñados** (galería con capturas reales en `assets/presets/*.webp`). Cada uno copia al perfil sus colores, su estilo visual y una estructura sugerida; después todo se ajusta y el admin muestra «Basado en «X» · personalizado» con «Restablecer estilo».

| Preset | Idea |
|---|---|
| Marketplace | Cabecera oscura con la cuenta, iconos en círculo suave, barra lateral en el ítem activo. |
| Aurora | Panel flotante, cabecera en degradado violeta → rosa, ítems en píldora, fondo desenfocado, rebote y entrada escalonada. |
| Ajustes | Grupos en tarjetas sobre gris e iconos multicolor (estilo app de Ajustes). |
| Editorial | Serif grande, líneas finas, sin iconos, flecha larga, insignias de contorno. |
| Material | Tarjeta de cuenta tonal, píldoras, tipografía redondeada. |
| Medianoche | Cristal oscuro translúcido con degradado índigo → cian. |
| Pop | Tarjetas, iconos multicolor, tipografía redondeada y rebote. |
| App de compras | Iconos en cuadros de acento, cuenta en tarjeta. |
| Minimal | Blanco y negro, sin iconos. |
| Corporativo | Separadores finos, iconos suaves, cuenta en tarjeta. |
| Fresco | Verde, tarjetas, degradado. |
| Oscuro premium | Negro y dorado, serif, líneas finas. |

2. **Estilo visual** (`design.style`): forma del panel (plano, redondeado, flotante, cristal), cabecera (sólida, degradado, minimal, tarjeta, imagen), ítems (lista, separadores, tarjetas, píldoras, agrupados), iconos (simples, círculo suave, cuadro de acento, multicolor, sin iconos), tipografía (del tema, sistema, redondeada, serif — siempre fuentes del sistema, nunca fuentes web), peso, títulos de sección (mayúsculas, negrita, acento), ítem activo (texto, barra, píldora), flecha (corta, larga, ninguna), insignias (sólida, suave, contorno), buscador (relleno, contorno, subrayado), fondo (oscurecer, desenfocar), sombra, movimiento (suave, ágil, con rebote) y entrada escalonada de los ítems.

3. **Tokens** de color y medidas (fondo, texto, acento, cabecera y su segundo color `head_bg2` para degradados, insignias, barra inferior, radio, alto de ítem, tamaño de letra, duración, intensidad del fondo), modo claro/oscuro/automático y CSS propio.

**Tus estilos** (v0.13): guarda el diseño actual (colores, estilo visual y estructura del panel y de la barra) con un nombre, y aplícalo en otro perfil con un clic; se puede actualizar o eliminar. Hasta 30. Viajan en exportar/importar, así que sirven en otros sitios. No incluyen el CSS propio.

**Cómo se mantiene ligero**: cada opción no predeterminada es un archivo CSS pequeño (`frontend/css/styles/{opción}-{valor}.css`) y el compilador incluye **solo** los que usa el perfil. El peor caso (modo pestañas + la variante más pesada de cada opción) pesa 5,2 KB gzip; un preset típico, ~4 KB. El rebote solo se aplica a submenús e ítems (el panel nunca rebota para no dejar un hueco en el borde) y usa `linear()` con respaldo a `cubic-bezier`. Los efectos de :hover solo existen con ratón (`@media (hover: hover)`) para que no se queden pegados en táctiles; al tocar hay respuesta con `:active`. Los 12 presets pasan axe (WCAG 2 AA) con el panel abierto y en un submenú.

## M10. Analítica y conversión — fase 6

- **Clics por ítem** (agregados diarios en `imm_stats`, sin cookies ni datos personales): qué ítems se tocan, desde qué perfil y modo, profundidad media de navegación, aperturas del panel, uso de la barra inferior y del buscador.
- Pantalla con ranking de ítems, ítems nunca tocados (candidatos a quitar) y, desde la v0.12, **aperturas que sirven** (de cada 100 veces que se abre el panel, cuántas terminan en un toque) y el cambio frente al periodo anterior.
- **Qué se busca y qué no aparece** (v0.12, `analytics.terms`, activo con la analítica): dos listas, «Se busca y no aparece» y «Lo más buscado», con un enlace para comprobar cada búsqueda en el sitio y un botón para añadirla a las populares. Se cuenta en la página de resultados (también la de otros buscadores del tema), al elegir un resultado mientras se escribe y cuando no aparece nada y la persona se detiene. Correos, teléfonos, documentos y enlaces se descartan en el celular y otra vez en el servidor; no se guarda quién buscó. Una visita que llega a la página de resultados desde otro sitio no cuenta (enlaces basura). Con Imagina Search instalado se usa la analítica de ese plugin.
- **CSV** (v0.12): por día, por ítem y por búsqueda, con «;» y tildes correctas para Excel en español; las celdas que empiezan como fórmula se neutralizan.
- Envío de `navigator.sendBeacon` a un endpoint ligero propio (`/wp-json/imagina-menu/v1/hit`, con límite de tasa) o **solo** a GA4/`dataLayer` (`imm_menu_click`, `imm_menu_open`) si se prefiere no guardar nada en el servidor.
- Muestreo configurable (por defecto 100 %; bajar en sitios grandes).
- **Pruebas A/B** sencillas de ítems destacados o de modo de submenú: en una fase posterior a la 7 (requiere asignación en el cliente para no romper la caché).

## M11. Reglas de visualización — fase 5

**Duplicar un perfil** (v0.12): copia todo el diseño y queda apagada hasta que se active.

Condiciones por perfil y por ítem: tipo de página (portada, entrada, página; desde la v0.12 también listados y archivos, resultados de búsqueda y error 404), post type, taxonomía/término, páginas de WooCommerce (tienda, producto, carrito, checkout, cuenta), URL que contiene/coincide (patrón), usuario conectado/rol, idioma, fecha/hora (promos), ancho de pantalla (por CSS, no por PHP, para no fragmentar la caché por dispositivo).

**Importante**: nunca se detecta el dispositivo en PHP (user agent): rompería la caché de página. El «solo móvil» se resuelve con media queries.

### Dónde no se muestra (v0.5.6)

Ajustes → «Dónde no se muestra». En esas páginas no se carga **nada** del menú (ni HTML, ni CSS, ni JS, ni el botón del shortcode o del widget de Elementor). Es una lista global que se revisa antes que los perfiles:

| Opción | Por defecto | Cómo se decide |
|---|---|---|
| Plantillas en blanco | Sí | En el servidor: la página usa una plantilla cuyo nombre contiene `blank` o `canvas` (Elementor Canvas, «Blank Page» de Divi, plantillas «Blank» de temas de bloques). Las landings sin cabecera del tema. |
| Dentro de un iframe de otro sitio | Sí | En el navegador (la página en caché es la misma): un script mínimo en el `<head>` comprueba si la página está dentro de un marco de **otro origen** y marca `<html class="imm-framed">`; el CSS crítico oculta el botón flotante, las barras y los botones del menú, no reserva su espacio y no oculta la cabecera ni el menú del tema. En el propio sitio (incluida la vista previa del admin y el Personalizador, que son del mismo origen) se ve normal. |
| Páginas | — | En el servidor: páginas, entradas o productos concretos (por id; la tienda de WooCommerce también cuenta). |
| Direcciones (URL) | — | En el servidor: una ruta por línea, sin dominio ni parámetros (si se pega la URL completa se toma la ruta). La ruta contiene el texto (`/landing/` excluye esa página y lo de debajo), `*` es comodín (`/promo-*/gracias`) y `/` sola es la portada. Sin distinguir mayúsculas; hasta 50. Los demás caracteres se toman literalmente (no son expresiones regulares). |

Siempre, sin opción: dentro de los editores visuales (Elementor, Beaver Builder, Divi, Oxygen, Bricks, Brizy, Thrive, Breakdance), donde el menú taparía lo que se edita. Filtro para casos propios: `imm/excluded` (bool).

**Al revés** («que solo cargue donde yo decida»): dale condiciones al perfil general en Perfiles (por ejemplo «Página es…» o «La URL contiene…»); donde ningún perfil coincide, no se carga nada.

Todo se decide por URL, no por visitante: compatible con la caché de página (cada URL tiene un solo HTML) y sin consultas propias (la plantilla sale de la caché de metadatos de la consulta principal). Los cambios se aplican al publicar.

## M12. Integraciones — fases 4–6

| Integración | Qué hace |
|---|---|
| WooCommerce | Fuente de categorías con imágenes, cuenta, carrito (contador por cookie, mini-carrito opcional), ocultar en checkout. |
| Imagina Turbo | Si está activo: no emitir prefetch propio, usar su purga, respetar su navegación (View Transitions), evento de carrito de su Store API. |
| Imagina Search (Woo Smart Search) | Su widget dentro del buscador del menú (v0.4, ver M7). |
| WPML / Polylang / TranslatePress | Compilar por idioma, registrar textos, selector de idioma. **v0.10**: un enlace escrito a mano («/contacto/») lleva a la página o categoría traducida (a la original si no tiene traducción) y, si su texto es el título de esa página, se muestra el de la traducción. Lo traducido a mano manda. |
| Plugins de caché | Al publicar se vacían LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, FlyingPress y, desde la v0.10, WP Fastest Cache, Cache Enabler, Breeze, SiteGround Optimizer, WP-Optimize, Nginx Helper, Hummingbird, Super Page Cache y el plugin de Cloudflare. Otros: acción `imm/purge_all`. |
| Elementor | **v0.5**: widget nativo «Botón de Imagina Menu» (texto, estilo, color, solo escritorio/celular). |
| YITH / TI WooCommerce Wishlist | **v0.5**: acción «Favoritos» e insignia con contador en la barra inferior (probado con YITH 4.21). |
| WP-CLI | **v0.5**: `wp imagina-menu status | publish | recompile [--no-purge] | export [--file=] | import <archivo> [--settings] [--enable] [--publish]` para replicar la configuración entre sitios. **v0.10**: la exportación anota la ruta de cada página, categoría y menú de WordPress; al importar en otro sitio se reencuentran por esa ruta (las de WooCommerce, por su función), los enlaces pasan al dominio nuevo y se avisa de lo que no existe allá (queda sin enlace) y de las imágenes que siguen en el sitio de origen. Un perfil que pierde sus reglas llega apagado. |
| Gutenberg | Bloque «Botón de menú» (sin JS en el front) y, desde la v0.13, dos patrones: «Cabecera con el botón del menú» y «Todas las categorías» (con WooCommerce). |
| LiteSpeed Cache / WP Rocket / Perfmatters / FlyingPress | Detección y recomendaciones: el script module de `core` puede retrasarse sin problema (la apertura no depende de él), pero no debe combinarse con otros archivos. Purga al recompilar. |
| Plugins de moneda | **v0.13**: selector en el pie del panel con FOX (WOOCS) y CURCY. |

## M13. Accesibilidad e i18n — transversal

- Roles y atributos: `nav` con `aria-label`, `aria-expanded`, `aria-controls`, `aria-current="page"`, anuncios en vivo al cambiar de nivel («Celulares, 12 elementos»).
- Teclado: Tab/Shift+Tab dentro del panel, Esc cierra o vuelve un nivel (configurable), flecha derecha entra al submenú y flecha izquierda vuelve.
- Contraste: el admin avisa si la combinación de colores no cumple AA.
- RTL completo (los lados y las animaciones se invierten con propiedades lógicas: `inset-inline-start`, `translate` con `--imm-dir`).
- Todos los textos traducibles; los textos del usuario, registrables en WPML/Polylang.

## M14. Escritorio — implementado en v0.4

**Rediseño de la cascada** (v0.5.12): la columna de subcategorías es un mega menú propio. Cabecera con el nombre de la categoría y «Ver todo →» debajo, separados del contenido por una sola línea; grupos (segundo nivel) con el título en negrita y sus enlaces (tercer nivel) debajo, más pequeños y en gris, que se subrayan al pasar el mouse. Si ninguna subcategoría tiene hijas, se ven como una lista de enlaces normales en columnas. Ya no hereda el estilo de ítems del celular (líneas divisorias, píldoras, tarjetas, iconos), que en escritorio dejaba líneas cortadas y dobles. **Plantillas** (6, con miniaturas): Clásico, Departamentos, Tarjetas, Compacto, Con imágenes y Destacado; y ajustes sueltos: columnas (automáticas, 2, 3 o 4), títulos de grupo (negrita, de color o mayúsculas), grupos (simples o en tarjetas), categoría abierta en la lista (fondo suave, barra de acento o rellena), «Ver todo» (debajo del título o al final) e imágenes de las subcategorías. Cada variante en `desktop/`, solo si se usa.

Cómo lo hacen las tiendas grandes en computador (y por qué hay clientes que lo quieren igual):

| Tienda | Botón | Qué abre |
|---|---|---|
| Amazon, Walmart | «☰ Todo» / «Departamentos» a la izquierda de la cabecera | El **mismo panel** del celular (~365 px), con submenús que se deslizan y flecha de regreso. |
| Falabella (y Linio, que se integró a Falabella) | «☰ Menú» junto al logo | La lista de categorías a la izquierda y, **al pasar el mouse**, una columna ancha a la derecha con las subcategorías agrupadas («Ver todo …»). |
| Mercado Libre, AliExpress, Temu, Shein | «Categorías» | Lista a la izquierda y subcategorías a la derecha al pasar el mouse (con fotos en Temu/Shein). |

Opciones por perfil (`desktop`, pantalla **Escritorio** del admin):

| Opción | Valores | Por defecto |
|---|---|---|
| Usar el menú en escritorio | sí / no (sin activarlo, el panel se abre en escritorio solo con el bloque o el shortcode, con el ancho del celular) | no |
| Estilo | **Panel** (Amazon) o **Cascada** (Falabella, Mercado Libre; necesita el modo deslizante o rejilla) | panel |
| Ancho del panel | 280–640 px | 380 px |
| Ancho de la columna de subcategorías | 320–1000 px (con ≥ 600 px se reparten en varias columnas) | 640 px |
| Abrir al pasar el mouse | cascada y dos columnas/pestañas (con 90 ms de intención para cruzar en diagonal) | sí |
| Botón | bloque «Botón de Imagina Menu» o `[imagina_menu_toggle label="Todo" only="desktop" style="solid"]` en la cabecera; un **elemento del tema** (selector, p. ej. `.imm-open > a`, solo con `edit_css`); o el botón flotante también en escritorio | — |
| Barra inferior en escritorio | sí / no | no |

Notas:

- El ancho de corte es el `breakpoint` de Ajustes (escritorio = más ancho). Todo se decide con CSS: nada depende del dispositivo en PHP (compatible con la caché de página).
- La cascada usa el mismo HTML del celular: el compilador añade `cascade.css` dentro de `@media (min-width: …)` y `desktop.js` (0,9 KB gzip) se descarga **solo en pantallas anchas** y solo si el perfil la usa. Mueve los niveles con la API pública del menú (`immMenu.goTo`): el estado sigue en `core.js`.
- Teclado: flecha derecha abre la columna y enfoca su primer enlace; flecha izquierda vuelve; Esc cierra. Los títulos de grupo llevan a la página del grupo.
- Desde la v0.13 el CSS de la cascada viaja dentro de `desktop.js`: los celulares ya no lo descargan.
- Si la barra inferior es la que abre el panel en el celular, el botón flotante de escritorio se genera solo para escritorio (`imm-only-desktop`).

### Barra horizontal (v0.13)

«☰ Todo» y las secciones del menú en una fila bajo la cabecera del tema, como Amazon o Falabella. Opcional y por perfil (`desktop.bar`); en celulares no se ve ni se descarga su JS.

| Opción | Valores | Por defecto |
|---|---|---|
| Activar | sí / no | no |
| Botón que abre el panel, y su texto | sí / no · hasta 30 caracteres | sí · «Todo» |
| Desplegar subcategorías | sí / no | sí |
| Estilo | simple · como la cabecera del panel · con el acento | simple |
| Alineación y ancho del contenido | inicio / centro · 0 (todo el ancho) a 2.400 px | inicio · 0 |
| Dónde | automático o el shortcode `[imagina_menu_bar]` | automático |
| Ocultar del tema en escritorio | selector CSS (solo con `edit_css`), p. ej. el menú propio del tema | vacío |

- Son enlaces reales del menú publicado (hasta 20 del primer nivel; en pantallas más angostas la fila se desplaza).
- El desplegable copia las subcategorías que ya están en el panel: no añade HTML a la página. Se abre al pasar el mouse o con la flecha (ratón, táctil y teclado); Esc lo cierra. Sin JS, la flecha abre el panel.
- **Automático**: después de la cabecera en temas de bloques, Storefront, Astra, GeneratePress, Kadence, Blocksy, OceanWP y Neve (probados), y en Flatsome y Elementor Pro (incluidos, sin probar por ser de pago). En otros temas, el shortcode.

## M15. Campañas programadas — implementado en v0.5

Hot Sale, CyberLunes, Black Friday, Navidad: lo que se enciende y se apaga solo.

- **Perfiles**: condición «Fechas (campaña)» (desde / hasta, cualquiera opcional) en el editor de reglas. Ejemplo: un perfil «Black Friday» con otro menú, otros colores y banners, del 27 al 30 de noviembre.
- **Ítems**: campo «Campaña» en el constructor; fuera de sus fechas el ítem no se compila.
- **Banners**: fechas por banner.

Cómo funciona sin romper la caché: las fechas se escriben en la hora del sitio (`datetime-local`). Al publicar, el compilador reúne los inicios y fines futuros y agenda **un** evento de WP-Cron (`imm_schedule_tick`) en el próximo. Ese evento recompila (los ítems y banners entran o salen del HTML) y vacía la caché del sitio (los perfiles por fecha cambian de página sin que cambie el HTML), y agenda el siguiente. Las reglas por fecha comparan marcas de tiempo precalculadas: cero consultas por visita. Con WP-Cron por visitas (sin cron del sistema), el cambio ocurre con la primera visita después de la hora; en ServerAvatar/Plesk conviene el cron del sistema (como ya recomienda WordPress).


## M16. Ficha de producto — implementado en v0.6.0

Lo que hacen Amazon, Mercado Libre, AliExpress y Temu en la ficha (análisis en `docs/00-investigacion.md`): una barra de compra abajo y, en las tres últimas, la cabecera transparente sobre las fotos. Opcional y por perfil (`product`, pantalla **Ficha de producto** del admin). Solo funciona con WooCommerce y solo en `is_product()`.

### Barra de compra

| Opción | Valores | Por defecto |
|---|---|---|
| Activar el módulo | sí / no (apagado no genera HTML, CSS ni JS) | no |
| Cuándo se ve | **Al bajar** (Amazon: reemplaza la barra inferior al bajar y la devuelve al subir; sin barra inferior se ve siempre) · **Cuando el botón del tema no se ve** (IntersectionObserver sobre `.single_add_to_cart_button`) · **Siempre** · **Nunca** (solo la cabecera) | al bajar |
| Plantillas | Precio y botón · Dos botones · Iconos y botón · WhatsApp y carrito · Completa · Isla flotante | precio y botón |
| Precio | sí / no (el `get_price_html()` del producto, con la oferta tachada) | sí |
| Texto del botón | hasta 30 caracteres, traducible | «Agregar al carrito» |
| Segundo botón | ninguno · **Comprar ahora** (añade y lleva al pago) · **WhatsApp** (mensaje con `{titulo}` y `{url}`) | ninguno |
| Iconos a la izquierda | hasta 2: WhatsApp, carrito, favoritos, compartir, inicio | — |
| Número de WhatsApp | solo dígitos; vacío usa el del panel | — |
| Forma | barra de borde a borde · isla flotante | barra |
| (automático) | con precio y dos botones, versión compacta (letra de 14 px, menos relleno) para que quepa en 360 px | — |
| Colores propios | fondo y texto de cada botón, con aviso de contraste | no (acento del perfil) |

Comportamiento por tipo de producto (se decide en cada visita, con el producto ya cargado por WooCommerce: cero consultas propias):

- **Simple con stock**: «Agregar» es `?add-to-cart=ID` (funciona sin JS; con JS pulsa el botón del tema para conservar su AJAX y sus avisos). «Comprar ahora» es `/checkout/?add-to-cart=ID&imm_buy_now=1`; el filtro `woocommerce_add_to_cart_redirect` lleva al pago.
- **Variable, agrupado o con opciones**: los botones llevan a `#product-ID`. Con JS, si falta elegir la variación, hace scroll al formulario y lo resalta; ya elegida, envía el formulario del tema (con `imm_buy_now` para «Comprar ahora»).
- **Varios precios** (v0.9.2): con variaciones de distinto precio, la barra dice «Desde $149.900» en lugar del rango completo, que no dejaba sitio a los botones. Si otro plugin cambia u oculta el precio, se muestra lo que ese plugin decida.
- **Pantallas angostas** (v0.9.2): con precio y dos botones, por debajo de 380 px queda un icono y por debajo de 360 px, ninguno.
- **Agotado o no comprable**: la barra muestra «Agotado» en lugar de los botones (el precio y los iconos se mantienen).
- **Externo/afiliado**: el botón lleva a la tienda externa con el texto que puso el dueño (`target="_blank" rel="nofollow noopener"`); sin «Comprar ahora».

### Hoja de opciones (v0.11)

`product.sheet`, activa por defecto. En un producto con tallas, colores u otras opciones, o en un grupo, tocar «Agregar» o «Comprar ahora» abre una hoja desde abajo (Temu, AliExpress) en lugar de llevar al formulario.

- Foto, precio y opciones elegidas arriba; cada opción como botones (si otro plugin ya pone muestras de color, se usan esas); cantidad con − y +; botón fijo abajo. La foto y el precio cambian con la combinación.
- **Es el formulario del tema**, que se mueve a un `<dialog>` y vuelve a su sitio al cerrar: los campos de otros plugins, la validación, las existencias y el modo AJAX de WooCommerce (más de 30 variaciones) siguen funcionando. Las combinaciones que no existen se ven tachadas.
- Si falta algo, dice qué: «Elige una opción: Talla». Si la combinación no se puede comprar, repite lo que dice WooCommerce («Sin existencias»).
- No se usa con formularios que tengan un `<iframe>` (al moverlos se recargan): ahí lleva al formulario, como antes. Sin JavaScript, el enlace lleva a la ficha.

### «Quedan 3» (v0.11)

`product.low_stock`, apagado. Bajo el precio, cuando el producto lleva inventario y quedan tantas unidades como el umbral de WooCommerce (Ajustes → Productos → Inventario) o menos.

### Cabecera sobre las fotos

| Opción | Valores | Por defecto |
|---|---|---|
| Cabecera | **Normal** (la barra superior de siempre) · **Transparente sobre las fotos** | normal |
| Título al bajar | sí / no | sí |
| Botón compartir | sí / no (Web Share API; sin ella copia el enlace; oculto si el navegador no tiene ninguna) | sí |
| Ocultar las migas de pan en el celular | sí / no: las de WooCommerce (clásicas y de bloques) quedarían debajo de los botones; «volver» ya lleva a la categoría. En escritorio se ven | sí |

- Requiere la **barra superior** del perfil (usa sus colores al volverse sólida). Sin ella el admin avisa y lleva a la pantalla.
- Reemplaza la barra superior solo en la ficha y en celular: volver (a la categoría principal del producto; con JS, `history.back()` si se llegó desde el mismo sitio), buscar, compartir, carrito y menú. Al pasar la galería se vuelve sólida y muestra el título.
- Quita el espacio reservado arriba (`padding-top: 0`) para que la foto quede debajo de los botones. La etiqueta «¡Oferta!» y la lupa de la galería de WooCommerce bajan 48 px para no quedar tapadas. Si el tema pone otra cosa encima de la galería (sus propias migas de pan o el título), queda debajo de los botones: se oculta en la ficha con CSS propio (`.single-product …`).

Criterios de aceptación:

- Con el módulo apagado no se emite ni un byte en la ficha.
- Todos los botones son `<a href>` reales; la compra de un producto simple funciona sin JS.
- La barra no tapa el contenido: el CSS reserva su alto en `body.single-product` (sin CLS).
- En escritorio (más ancho que el `breakpoint`) no se ve nada de este módulo; tampoco dentro de un iframe de otro sitio (Ajustes → Dónde no se muestra), donde además no reserva espacio.
- `product.js` ≤ 3 KB gzip; el CSS del módulo ≤ 1,5 KB gzip y solo se imprime en fichas.

## M17. Listado de categoría — implementado en v0.7.0

Lo que hacen AliExpress, Temu, Mercado Libre, Amazon y Shein en la página de una categoría (análisis en `docs/00-investigacion.md`). Opcional y por perfil (`listing`, pantalla **Listado de categorías** del admin). Solo con WooCommerce, en `is_product_category()` y, si se pide, en `is_shop()`.

| Opción | Valores | Por defecto |
|---|---|---|
| Activar | sí / no (apagado no genera HTML, CSS ni JS) | no |
| También en la tienda | sí / no (con las categorías principales del idioma) | sí |
| Dónde se muestra | **Automático** (acción `woocommerce_before_shop_loop`, prioridad 15: después de los avisos y antes de los productos; WooCommerce la dispara también en los temas de bloques) · **Con shortcode** `[imagina_menu_subcats]` (plantillas de Elementor u otros constructores) | automático |
| Plantillas | Círculos · Tarjetas · Chips · Cápsula flotante · Mosaico · Dos filas | círculos |
| Subcategorías | sí / no; diseño (círculos, tarjetas, chips, chips con foto, dos filas, mosaico); tamaño (pequeño, mediano, grande) | sí, círculos, mediano |
| «Todo» al principio | la categoría que se ve (marcada) o, con hermanas, la de arriba | sí |
| Sin subcategorías, las de su mismo nivel | la actual marcada (Temu) | sí |
| Ocultar las vacías · Número de productos | | sí · no |
| También en escritorio | solo las subcategorías (la barra es del celular) | no |
| Barra | píldoras · partida · flotante · solo iconos · no usar | píldoras |
| Ordenar | los órdenes de WooCommerce (con su filtro `woocommerce_catalog_orderby` y sus textos) como enlaces reales `?orderby=`; el orden por defecto sin parámetro; conservan los filtros de la URL y vuelven a la página 1 | sí |
| Filtrar | **Los de la tienda** (widgets o bloques de filtros de WooCommerce, o un selector propio, p. ej. la barra lateral; solo con `edit_css`) · no usar | los de la tienda |
| Número de resultados · Fija arriba al bajar · Ocultar el orden y el contador del tema en el celular | | sí · sí · sí |

Comportamiento:

- Las categorías salen de un mapa compilado al publicar (nombre, enlace, miniatura de 150 px y la de WooCommerce de 300 px para `srcset`, número de productos e inicial para las que no tienen foto), con las principales por idioma (Polylang/WPML). Cero consultas por visita. Editar, crear o borrar una categoría recompila (Invalidator). Tope: 1.500 categorías.
- Las fotos tienen ancho y alto fijos por CSS (sin saltos); las 5 primeras se cargan enseguida y las demás con `loading="lazy"`.
- Sin productos (categoría vacía o con solo subcategorías) no hay barra; las subcategorías sí (acción `woocommerce_no_products_found`).
- «Ordenar» abre un panel desde abajo con la Popover API (sin JS). «Filtrar» necesita JS (`listing.js`, 1 KB, bajo demanda): busca los filtros, muestra el botón solo si los encuentra y los **mueve** al panel mientras está abierto (siguen funcionando: deslizador de precio, enlaces de atributos, plugins de filtros); al cerrar vuelven a su sitio. El botón muestra cuántos filtros hay activos en la URL (`filter_*`, `rating_filter`, precio).
- Fija arriba al bajar: el envoltorio guarda el alto y la barra pasa a `fixed` debajo de la barra superior mientras se ve (no usa `position: sticky`, que muchos temas anulan con `overflow: hidden`).
- Cápsula flotante: sobre la barra inferior; baja cuando la barra inferior se oculta al hacer scroll.
- Dentro de un iframe de otro sitio no se ve (y el orden del tema vuelve).

Fuera de esta versión: los filtros de Imagina Search. Su página de resultados solo busca con texto (con el motor local o sin Meilisearch directo, una búsqueda vacía devuelve 0 productos), así que todavía no puede mostrar «todos los productos de esta categoría» con sus filtros. Queda para cuando Imagina Search tenga ese modo.

Criterios de aceptación:

- Con el módulo apagado no se emite ni un byte en el listado.
- Subcategorías y «Ordenar» son enlaces reales y funcionan sin JS.
- CLS = 0 al cargar y al quedar fija la barra.
- `listing.js` ≤ 3 KB gzip; CSS del módulo ≤ 1,5 KB gzip (peor caso de sus plantillas) y solo en listados.

### Accesos rápidos, filtros activos y columnas (v0.11)

- **Accesos rápidos** (`listing.quick`, ninguno por defecto): «En oferta» y «Disponibles» en una fila de botones. Son enlaces (`?imm_sale=1`, `?imm_stock=1`): funcionan sin JavaScript, se combinan entre sí y con los filtros del sitio, y conservan el orden. «En oferta» incluye los productos con una sola variación rebajada. La consulta usa la tabla de búsqueda de WooCommerce y solo corre cuando el filtro está puesto.
- **Filtros activos** (`listing.chips`, activo): cada filtro puesto (precio, atributos, estrellas) aparece con una «×» que lo quita, y «Quitar todo» si hay más de uno. También con 0 productos, que es cuando más falta hace.
- **Una o dos columnas** (`listing.columns`, apagado): un botón en la barra; el celular recuerda la elección y se aplica antes de pintar los productos. No está en la cápsula flotante.
- Una lista con «En oferta» o «Disponibles» lleva `noindex, follow`: para los buscadores no es otra página.

## M18. Página de categorías — implementado en v0.8.0

La pestaña «Categorías» de AliExpress y Temu como una página de WordPress (análisis en `docs/00-investigacion.md`). Opcional y por perfil (`catalog`, pantalla **Página de categorías** del admin). Solo con WooCommerce.

| Opción | Valores | Por defecto |
|---|---|---|
| Activar | sí / no | no |
| La página | botón «Crear la página «Categorías»» (`/categorias/`, con `[imagina_menu_categories]`; si ya existe, se reutiliza) o el shortcode en cualquier página | — |
| Usar en la barra inferior | el botón «Categorías» (o el que abre el panel con el icono de rejilla) pasa a la acción nueva **Página de categorías**; si no hay, se agrega | — |
| Diseño | **Columna y rejilla** (AliExpress, Temu) · **Chips arriba** (Shein) · **Círculos** · **Lista desplegable** · **Mosaico** | columna y rejilla |
| Agrupar por subcategoría | las de tercer nivel bajo el título de la suya (Temu) | sí |
| «Ver todo» arriba · Fotos · Ocultar las vacías | | sí · sí · sí |

Comportamiento:

- Sale del mismo mapa de categorías compilado que el listado (M17): cero consultas por visita, principales por idioma.
- **Sin JS**: en «columna y rejilla» y «chips» cada categoría principal es un radio con su etiqueta y su panel; el CSS muestra el del radio marcado (se cambia con el dedo o con las flechas del teclado). En «lista desplegable», `<details>`. `?cat=ID` abre esa categoría.
- Las fotos de los paneles que no se ven llevan `loading="lazy"`: no se descargan hasta abrirlos (con JS desactivado los navegadores no aplican la carga diferida).
- Una categoría principal sin subcategorías muestra su propia tarjeta (el panel no queda vacío).
- **Buscador y banners** (v0.13): un campo arriba que abre el buscador del menú (M7), y hasta 30 banners, arriba de todo o dentro de una categoría, con fechas de campaña y el alto reservado (CLS 0).
- El botón de la barra inferior con la acción «Página de categorías» no se muestra si la página no existe o se despublica (recompila al cambiar su estado).
- CSS del módulo ≤ 1,5 KB gzip (hoy 0,76 KB en el peor caso), dentro del bloque y solo en esa página. Sin JS propio.

## M19. Sitios sin tienda — implementado en v0.14.0

Lo que las tiendas tienen con la ficha, las subcategorías y la página de categorías, para empresas de servicios, consultorios, restaurantes, inmobiliarias y blogs. Todo es opcional y por perfil; también se puede usar en una tienda (por ejemplo, en su blog). Sin WooCommerce, el panel del admin empieza por **Empieza por tu tipo de sitio**.

### Barra de acción (`action_bar`, pantalla «Barra de acción»)

La barra de compra de lo que no se compra: en cada servicio, proyecto, sede o página elegida, solo en celulares.

| Opción | Valores | Por defecto |
|---|---|---|
| Barras | hasta 5, cada una con su contenido: tipos enteros (Servicios, Proyectos…) o páginas elegidas **con lo que tengan dentro**. En cada página sale la primera que le toque | — |
| Botones | hasta 2 grandes y 2 iconos: enlace, WhatsApp, llamar, correo, cómo llegar, compartir | — |
| Datos de cada página | `{titulo}` y `{url}` en enlaces y mensajes; `{campo:telefono}` lee un campo personalizado (el teléfono de cada sede). Sin ese dato, el botón no sale | — |
| Nombre de lo que se ve | a la izquierda de los botones | sí |
| Cuándo se ve | al bajar (cambia por la barra inferior) · siempre | al bajar |
| Forma y colores | barra · isla flotante; colores propios del botón principal y del segundo | barra |
| Cabecera | la de siempre · con volver, nombre y compartir · sobre la foto. Necesita la barra superior | la de siempre |

Un botón de WhatsApp o de llamar sin número usa el del panel (vale también para la barra superior y la inferior). No sale en la portada, en páginas con contraseña ni en el carrito, el pago o la cuenta. Sin JS se queda la barra inferior, con sus enlaces de WhatsApp y llamar.

### Secciones a un toque (`sections`, pantalla «Secciones a un toque»)

Una fila que se desliza con las categorías del blog, los sectores de los proyectos o los subservicios, con la actual marcada.

- **Dónde**: en los listados (blog, archivos, categorías) antes del primero; dentro de una página o un servicio, al final o antes del contenido; o donde esté `[imagina_menu_sections]`.
- **Qué muestra**: las categorías del tipo de contenido, o lo que cada uno tiene dentro. Uno sin nada dentro muestra lo de su mismo grupo.
- **Diseño**: chips, chips con foto, círculos, tarjetas, mosaico o dos filas (las plantillas de M17). «Todo» al principio, ocultar vacías, número y también en escritorio.
- En los temas de bloques toma el margen lateral del tema aunque la lista ocupe todo el ancho.

### Directorios (`directory`, pantalla «Directorios»)

La página de categorías (M18) para cualquier contenido: todos los servicios, proyectos por sector, sedes o temas del blog. Hasta 6 por perfil, cada uno con su página (un botón la crea) o con `[imagina_menu_directory id="…"]`. Diseños: tarjetas con texto, columna y rejilla, chips, círculos, lista desplegable y mosaico; fotos, texto corto, títulos de grupo, buscador y orden (el del sitio, alfabético o lo más nuevo). Se actualiza solo al publicar contenido. «Poner en la barra inferior» agrega un botón que lleva a la página.

### Sedes y horario (`drawer.places`, en «Panel lateral»)

Hasta 12 sedes con nombre, dirección, «Cómo llegar» (abre el mapa al tocarlo; no se carga nada de terceros), llamar, WhatsApp y hasta 4 tramos de horario. «Abierto ahora · cierra a las 6:00 p. m.» o «Cerrado · abre mañana a las 8:00 a. m.» se calcula en el celular con la hora del sitio, así que sirve con caché de página. Arriba o antes del pie del panel.

### Sección actual marcada (`drawer.mark_section`)

Si la página que se ve no está en el menú, se marca la sección a la que pertenece: «Blog» en un artículo, «Proyectos» en un proyecto, la categoría en un producto. Sale del servidor con `aria-current="true"` (la página exacta lleva `aria-current="page"`). En páginas únicas con enlaces a sus secciones (`/#servicios`), `spy.js` marca la que está en pantalla; solo se descarga en esas páginas.

### Inicio por tipo de sitio (en «Panel»)

Seis tipos: empresa de servicios, consultorio o citas, restaurante o café, inmobiliaria o proyectos, blog o revista y página única. Un toque deja listos el panel, las dos barras, los botones, la barra de acción y las secciones **con lo que ya tiene el sitio** (páginas de contacto, citas o servicios, y tipos de contenido): ningún botón lleva a una página que no existe. Cambia el borrador, se ve en la vista previa y se deshace. El diseño solo cambia si nadie lo había tocado, y los directorios que ya había se conservan. Después lista lo que falta: número, página, sedes y colores.

Al instalar sin tienda y sin un menú de WordPress, el menú inicial trae iconos y se llena con los servicios, proyectos o sedes que sean un tipo de contenido. Las miniaturas de los estilos muestran un menú de empresa.
