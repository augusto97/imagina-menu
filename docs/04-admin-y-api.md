# 04 — Admin, constructor y API

## Stack del admin

El mismo de Imagina Turbo, para reutilizar componentes y estética:

- React 18 + TypeScript + Vite con `@kucrut/vite-for-wp`.
- shadcn/ui (Radix) con **Tailwind v4 y prefijo `imm`** (`imm:flex`). Sin preflight global: reset limitado a `.imm-root`; utilidades con `important` para ganarle al CSS del admin de WordPress (mismo `index.css` que Turbo, cambiando el prefijo).
- TanStack Query (datos del servidor), Zustand (copias de trabajo enlazadas a los campos, autoguardado de borradores a los 800 ms, con reintentos y deshacer/rehacer), Lucide (iconos), Inter (`@fontsource-variable/inter`). La validación vive en el servidor (`Model\\Normalizer`).
- Nuevos para este plugin: `@dnd-kit/core` + `@dnd-kit/sortable` (árbol arrastrable con teclado accesible), `react-colorful` (selector de color, ~2 KB).
- Estética tipo Linear/Vercel: fondo zinc claro, tarjetas con borde fino, tipografía Inter, mucho aire, modo oscuro del admin opcional.
- Solo se carga en la pantalla del plugin (`admin.php?page=imagina-menu`); cero impacto en el resto del admin.

## Disposición general

```
┌───────────────┬─────────────────────────────────────────────┬──────────────────────┐
│ Navegación    │ Contenido de la pantalla                    │ Vista previa         │
│ lateral       │                                             │ ┌──────────────────┐ │
│               │                                             │ │  marco de celular│ │
│ ◉ Panel       │                                             │ │  (iframe real)   │ │
│ ☰ Menús       │                                             │ │                  │ │
│ ◧ Perfiles    │                                             │ └──────────────────┘ │
│ ▭ Barra inf.  │                                             │ iPhone · Android ·   │
│ 🎨 Diseño     │                                             │ tablet · claro/oscuro│
│ 📈 Analítica  │                                             │                      │
│ 🔌 Integrac.  │                                             │                      │
│ ⚙ Ajustes     │                                             │                      │
└───────────────┴─────────────────────────────────────────────┴──────────────────────┘
  Barra superior: perfil activo ▾ · estado «Cambios sin publicar» · Deshacer/Rehacer · [Publicar]
```

**Borrador y publicar**: los cambios se guardan como borrador automáticamente (cada 2 s de inactividad) y se ven en la vista previa; solo «Publicar» compila y llega a los visitantes. Así el usuario puede experimentar sin miedo.

**Guardado (v0.9)**: `lib/store.ts` lleva una cola por documento (`pending`). Si falla, reintenta con espera creciente y muestra «Reintentar»; si la sesión venció, pide un nonce nuevo y repite. Cada `PUT` envía la huella (`rev`) con la que se cargó el documento: si otra persona lo cambió, la API responde 409 `imm_conflict` con `data.doc` y `data.rev`, y el usuario elige qué versión queda. Nada se publica con cambios sin guardar o conflictos abiertos.

**Piezas comunes (v0.9)** en `components/common.tsx`: `Section` (plegable, con resumen e `id` para enlazar: `#/barra-superior/cabecera`), `More`, `Gallery` (todas las galerías de plantillas) y `StartWith` (módulo apagado: elegir un diseño lo activa). Las pantallas se cargan con `import()` desde `App.tsx`; `main.tsx` solo arranca `boot.tsx`.

## Pantallas

| Pantalla | Contenido |
|---|---|
| **Panel** | Estado: perfiles activos, última compilación, peso real del frontend (CSS/JS en KB, nodos DOM estimados) con semáforo contra el presupuesto, avisos (plugin de optimización sin exclusiones, `wp-content` no escribible, menú del tema sin ocultar, enlaces rotos). Resumen de analítica de 7 días. Accesos rápidos y asistente de primera configuración. |
| **Asistente inicial** | 4 pasos: 1) elegir preset (tarjetas con vista previa animada), 2) elegir qué menú usar (menú de WordPress existente, categorías de WooCommerce o empezar vacío), 3) cómo se abre (detecta el tema y sugiere el selector del botón), 4) barra inferior sí/no con ítems sugeridos. Publica y muestra la vista previa. |
| **Menús** | Lista de menús (tarjetas con número de ítems, perfiles que lo usan, última edición). Crear, duplicar, importar desde un menú de WordPress, eliminar. |
| **Constructor de menú** | Ver detalle abajo. |
| **Perfiles** | Lista ordenable (arrastrar = prioridad). Cada perfil: reglas (constructor de condiciones «Mostrar cuando… y/o…»), disparador, panel (menú, lado, modo de submenú, cabecera/pie), barra inferior (activar y elegir), barra superior, diseño (preset + sobrescrituras). Indicador «Este perfil se muestra en: …» con ejemplos de URLs. |
| **Barra superior** (v0.5) | Activar la barra tipo app, qué muestra (buscador, logo, cuenta, carrito) y qué se oculta al bajar. |
| **Ficha de producto** (v0.6) | Barra de compra (cuándo se ve, 6 plantillas, botones, iconos, colores) y cabecera sobre las fotos. La vista previa abre un producto de la tienda (`sample_product`). |
| **Listado de categorías** (v0.7) | Activar, tienda, automático o shortcode `[imagina_menu_subcats]`, 6 plantillas, subcategorías (diseño, tamaño, «Todo», hermanas, vacías, número, escritorio) y barra de Ordenar / Filtrar (diseño, filtros de la tienda con selector opcional, resultados, fija, ocultar los del tema). La vista previa abre una categoría con subcategorías (`sample_category`) y se actualiza en vivo. |
| **Página de categorías** (v0.8) | Activar, crear la página «Categorías» (o usar el shortcode), «Usar en la barra inferior», 5 diseños con miniaturas, agrupar, «Ver todo», fotos y vacías. v0.13: buscador y banners. La vista previa abre la página creada. |
| **Barra de acción** · **Secciones a un toque** · **Directorios** (v0.14) | Grupo «Páginas y contenido». Cada una empieza con sus diseños en miniatura; al tocar uno se activa con el contenido del sitio. La vista previa abre una página a la que le toque y baja hasta la barra o las secciones. Directorios crea su página y la pone en la barra inferior. Detalle en `docs/02` (M19). |
| **Escritorio** (v0.4) | Usar el menú en escritorio, estilo Panel (Amazon) o Cascada (Falabella) con bocetos, anchos, abrir al pasar el mouse, cómo poner el botón (bloque, shortcode con `only`/`style`, selector del tema, flotante) y barra inferior en escritorio. v0.13: sección «Barra horizontal» con un boceto en vivo. La vista previa cambia sola al marco de escritorio. |
| **Barra inferior** | Editor visual: la barra se dibuja grande arriba; los ítems se arrastran; cada ítem tiene acción, icono, etiqueta, insignia; opciones de estilo/indicador/comportamiento con vista previa en vivo (incluido el ocultar-al-scroll simulado). |
| **Diseño** | Presets en tarjetas; editor de tokens agrupado (Colores, Tipografía, Espaciado, Forma, Movimiento, Insignias) con controles visuales (selector de color con contraste AA calculado, deslizadores de radio/duración, curvas de animación con previsualización). Claro/oscuro. CSS personalizado (editor con resaltado ligero). **Tus estilos** (v0.13): guardar el diseño con un nombre, aplicarlo, actualizarlo o eliminarlo. |
| **Analítica** | Ítems más tocados, ítems sin clics, aperturas, uso de barra inferior y buscador, embudo, filtro por perfil y rango. Exportar CSV. Configuración: activar, destino (servidor/GA4/ambos), muestreo, retención. |
| **Integraciones** | Detectadas (WooCommerce, Imagina Turbo, Imagina Search, WPML/Polylang, Elementor, plugins de caché/optimización) con su estado y acciones: «Añadir exclusiones automáticamente», instrucciones paso a paso cuando no se puede. |
| **Ajustes** | Carga de assets (JS al interactuar, inline vs archivo), profundidad en el HTML (completo/híbrido/diferido), cookies de hidratación (carrito, nombre), prefetch, «solo móvil» por defecto y punto de corte, eliminar datos al desinstalar, exportar/importar todo, recompilar, kill switch, licencia (Imagina Updater), modo depuración. |

## Constructor de menú (pantalla estrella)

```
┌─ Ítems ─────────────────────────────┬─ Propiedades del ítem ─────────┬─ Vista previa ─┐
│ [+ Añadir ▾] [Buscar ítem…]          │ Celulares                      │  ┌──────────┐  │
│ ⋮⋮ 🔥 Ofertas            [Oferta]   │ ───────────────────────────    │  │ ← Menú   │  │
│ ⋮⋮ 📱 Celulares          ›  (12)    │ Etiqueta  [Celulares      ]    │  │ Celulares│  │
│    ⋮⋮ Ver todo (auto)               │ Enlace    [🔎 Categoría ▾ ]    │  │ Ver todo │  │
│    ⋮⋮ Samsung                       │ Icono     [📱 smartphone ▾]    │  │ Samsung  │  │
│    ⋮⋮ Apple                         │ Imagen    [Elegir…]            │  │ Apple    │  │
│ ⋮⋮ ⚡ Categorías Woo (dinámico) ↻   │ Insignia  [-30 %] [Oferta ▾]   │  │ …        │  │
│ ── Ayuda ──────── (encabezado)       │ Descripción [            ]    │  └──────────┘  │
│ ⋮⋮ Mis pedidos                      │ ☑ Ver todo  ☐ Destacado        │                │
└──────────────────────────────────────┴ Visibilidad ▸  Avanzado ▸ ─────┴────────────────┘
```

- **Árbol arrastrable** con aviso por encima de 4 niveles, arrastrar para anidar, y un menú «⋯» en cada ítem con las mismas acciones (funciona con el dedo). Teclado: Enter edita, Alt + flechas mueve, mete y saca de un submenú, Ctrl+Z / Ctrl+Shift+Z deshace y rehace. Tope de 6 niveles.
- **Añadir**: enlace personalizado, página/entrada/producto/categoría (buscador con autocompletado vía REST), encabezado, divisor, bloque, **fuente dinámica** (menú de WordPress, categorías de Woo, taxonomía, páginas hijas) con su configuración (profundidad, excluir, orden, límite, con imágenes) y botón «Convertir en ítems manuales» para personalizar.
- **Edición en lote**: seleccionar varios ítems → aplicar icono/insignia/visibilidad.
- **Sincronización con la vista previa**: seleccionar un ítem en el árbol navega la vista previa hasta su nivel y lo resalta; tocar un ítem en la vista previa lo selecciona en el árbol.
- **Validación en vivo**: textos genéricos, enlaces vacíos, 404 (se comprueba al publicar con peticiones HEAD en lote), imágenes faltantes, niveles demasiado profundos, contraste.
- **Importar** desde un menú de WordPress (una vez o sincronizado) o desde JSON.

## Vista previa

- **Iframe con el sitio real** (la portada u otra URL elegida) cargado con un parámetro firmado `?imm_preview={token}` que hace que el frontend use el **borrador** en lugar de la compilación publicada. Así se ve con el tema real, sus fuentes y colores: lo que se ve es exactamente lo que se publica.
- Marcos: iPhone (390 × 844), Android (412 × 915) y escritorio (1280 × 800, o más ancho que el corte de Ajustes).
- **En vivo, sin recargar** (v0.4): la página del iframe se carga una vez. Al guardar el borrador, el admin llama a `immPreview.refresh()` (script `assets/dist/preview.js`, que solo se carga con un token de vista previa): se pide de nuevo la misma página con `fetch` y se cambian **solo** las partes del menú cuya huella (`data-imm-h`, solo en la vista previa) cambió, además del CSS. El panel sigue abierto en el mismo nivel o pestaña y con el mismo desplazamiento; un cambio de solo diseño no toca el HTML. Nada roba el foco del campo que se edita en el admin (los diálogos se abren inertes y como popover, y el admin devuelve el foco si algo se lo llevara). Se recarga entera solo al cambiar de ruta, con «Recargar» o si el script no responde. Antes, cada cambio recargaba el iframe: parpadeo, espera y el foco saltaba al iframe mientras el usuario escribía, lo que parecía un error.
- Con Imagina Search, un cambio que toque el buscador deja su widget sin iniciar en la vista previa hasta recargar (su JS no se puede reiniciar desde fuera); en el sitio no afecta.
- Controles: abrir/cerrar panel, ir a un nivel, simular usuario conectado, simular carrito con N productos, modo claro/oscuro, `prefers-reduced-motion`.
- Botón «Ver en mi celular»: muestra un QR con la URL de vista previa firmada (válida 1 h).

## Página de ofertas (v0.5.4)

`POST /imagina-menu/v1/catalog-page` (`imm_manage` + `publish_pages`): crea o reutiliza la página «Categorías» con `[imagina_menu_categories]` (opción `imm_catalog_page`) y devuelve `{id, url, path, title, edit_url, created}`. `GET /env` la incluye como `catalog_page` (o `null`).

`POST /imagina-menu/v1/offers-page` (`imm_manage` + `publish_pages`): crea o reutiliza la página «Ofertas» (`[products on_sale="true" limit="24" columns="4" paginate="true"]`, guardada en la opción `imm_offers_page`) y devuelve `{id, url, title, edit_url, created}`. La usa el botón «Crear página de ofertas» del editor de ítems.

## WP-CLI (v0.5)

```bash
wp imagina-menu status [--format=json]       # compilación, perfiles, borradores y próximo cambio programado
wp imagina-menu publish                       # publica todos los borradores, compila y vacía la caché
wp imagina-menu recompile [--no-purge]        # compila lo publicado
wp imagina-menu export [--file=menu.json]     # ajustes, menús y perfiles (JSON del botón «Exportar» del admin)
wp imagina-menu import menu.json [--settings] [--enable] [--publish]
```

La importación crea menús y perfiles nuevos (los perfiles llegan desactivados salvo `--enable`); desde la terminal se importan también el CSS propio y los selectores (quien usa WP-CLI ya administra el servidor). La API REST y WP-CLI comparten `Core\Transfer`.

## Endpoints REST

Namespace `imagina-menu/v1`. Todos requieren la capacidad `imm_manage` (asignada a administradores; se puede dar a editores de tienda) y nonce `wp_rest`, salvo `/hit`. Validación con `Model\\Normalizer`.

| Método | Ruta | Uso |
|---|---|---|
| GET | `/status` | Estado general, compilación, peso del frontend, avisos, integraciones detectadas |
| GET / POST | `/menus` | Listar · crear (desde cero, preset o importando un menú de WP) |
| GET / PUT / DELETE | `/menus/{id}` | Leer · guardar borrador (`{data, publish?: bool}`) · eliminar (409 si lo usa un perfil) |
| POST | `/menus/{id}/duplicate` | Duplicar |
| GET | `/menus/{id}/revisions` · POST `/menus/{id}/revisions/{rev}/restore` | Historial · restaurar |
| GET / POST | `/profiles` | Listar (ordenados) · crear |
| GET / PUT / DELETE | `/profiles/{id}` | Leer · guardar · eliminar (no se puede eliminar el perfil por defecto) |
| POST | `/profiles/{id}/duplicate` | Duplicar (la copia queda apagada) |
| PUT | `/profiles/order` | Nuevo orden de prioridad |
| GET / PUT | `/settings` | Ajustes globales |
| GET / PUT | `/design` | Tokens globales y presets |
| GET | `/presets` | Presets disponibles con su JSON |
| POST | `/compile` | Compilar y publicar ahora (devuelve tamaños, avisos y si purgó la caché) |
| POST | `/preview/token` | Token firmado para la vista previa (iframe/QR) |
| POST | `/preview/render` | Renderizar el fragmento de un borrador (para la vista previa) |
| GET | `/search/objects` | Autocompletado de páginas, entradas, productos y términos para enlazar |
| GET | `/sources/preview` | Vista de cómo se expandirá una fuente dinámica |
| POST | `/links/check` | Comprobar enlaces del menú (HEAD en lote, en pasos de ~8 s) |
| GET | `/integrations` · POST `/integrations/{id}/apply` | Estado de integraciones · aplicar exclusiones automáticas |
| GET | `/stats` | Analítica (`days` = 7/30/90, `profile`): serie diaria, totales por evento, totales del periodo anterior, % de aperturas con toque, ítems más tocados y sin clics, búsquedas y búsquedas sin resultados |
| POST | `/hit` | **Público**, para la analítica: `{p, e, i}` (perfil, evento `open`/`click`/`search`/`bbar`/`tap`, ítem) o `{p, e: 'term', i: '0'/'1', t}` (lo que se buscó y si apareció algo). Sin cookies. Valida evento, formato del id y que el perfil exista en la config compilada; siempre responde 204. |
| POST · DELETE | `/icons` · `/icons/{slug}` | Subir un SVG propio (`{name, svg}`; se reescribe con lista blanca) · eliminarlo |
| POST · DELETE | `/styles` · `/styles/{id}` | Guardar o actualizar un estilo propio · eliminarlo (la lista llega en `/env` como `own_styles`) |
| POST | `/directory-page` | Crear la página de un directorio (`{id, title}`); si ya existe y sigue publicada, la devuelve. Pide también `publish_pages` |
| GET | `/site-types` | Cambios que haría cada tipo de sitio en el perfil, con lo que ya tiene el sitio (solo lee; el admin los aplica al borrador) |
| GET / POST | `/export` · `/import` | Exportar/importar todo (menús, perfiles, diseño, ajustes) en JSON; la importación valida y muestra un resumen antes de aplicar |

## Capacidades y seguridad

- Capacidad propia `imm_manage` (se añade a `administrator` al activar).
- Sanitización: textos con `sanitize_text_field`, URLs con `esc_url_raw` (+ lista de protocolos: http, https, mailto, tel, whatsapp), HTML de bloques con `wp_kses` y lista propia, SVG subidos con un sanitizador (lista blanca de elementos/atributos, sin `script`, sin `on*`, sin `href` externos).
- CSS personalizado: se bloquean `</style`, `@import` externos y `expression(`.
- La vista previa con borrador solo se activa con un token firmado (HMAC con salts de WP), de vida corta y ligado al usuario.
- El endpoint `/hit` nunca escribe en la base de datos por petición: añade una línea a `wp-content/imagina-menu/hits.log` (máximo 2 MB; si se llena, descarta) y WP-Cron la agrega cada 5 minutos en `imm_stats` (`Analytics\\Stats`). La retención se aplica en el mismo paso.
- GA4: `imm_menu_open`, `imm_menu_click` y `imm_bbar_click` (`imm_id`, `imm_label`), `imm_search`. Con `gtag` se envían como eventos; sin él, se empujan a `dataLayer` (Google Tag Manager). El código vive en `track.js` (0,3 KB) y solo se descarga en sitios con la analítica activa.

## Datos

| Dónde | Qué |
|---|---|
| CPT `imm_menu` | Menús (JSON en `post_content`), con revisiones |
| CPT `imm_profile` | Perfiles (JSON en `post_content`), `menu_order` = prioridad |
| `imm_settings` (no autoload) | Ajustes globales, diseño global |
| `imm_compile_state` (no autoload) | Hash, fecha, tamaños, avisos de la última compilación, bandera de «sucio» |
| `imm_icons` · `imm_styles` (no autoload) | Iconos SVG propios (hasta 100) · estilos propios (hasta 30) |
| `imm_db_version` | Versión del esquema para migraciones |
| Tabla `imm_stats` | Agregados diarios de analítica (solo si se activa) |
| Tabla `imm_terms` | Búsquedas por día: texto, veces y veces sin resultados |
| `wp-content/imagina-menu/` | `config.php`, `fragments/`, `.lock` |
| `wp-content/uploads/imagina-menu/` | CSS compilado, JSON de niveles diferidos |
