# 07 — Revisión por módulo (diciembre de 2026, sobre la 0.10.0)

Qué se probó en cada módulo, qué se corrigió, qué le falta y qué se propone. «Falta» incluye lo que `docs/02` describía y nunca se construyó.

## Cómo se probó

- Las 75 plantillas del admin, pulsadas una por una: queda marcada, se publica, la página cambia, sin errores de JS ni desbordes.
- Actualizar desde 0.3.1, 0.5.0, 0.7.0 y 0.9.1 con un menú configurado: el menú está completo desde la primera visita y la configuración no cambia (en la 0.5.0, los botones de cuenta y carrito de la barra superior pasan al formato nuevo).
- Catálogo de 876 categorías en 3 niveles: los cuatro modos de submenú, con el HTML completo y por partes, llegan al tercer nivel. Panel: 9 KB gzip.
- Lo probado para la 0.10.0 (reglas, campañas, analítica, WhatsApp, favoritos, idiomas, caché, exportar/importar): ver `docs/05`.

Sin probar: iPhone/Safari y Android reales, lectores de pantalla en celular, WPML, licencia con Imagina Updater, y el vaciado de LiteSpeed Cache, WP Rocket y SiteGround con los plugins reales.

## Corregido en esta revisión (publicado en la 0.10.1)

- **Ficha**: sin barra inferior, el botón flotante del menú tapaba el precio y «Comprar ahora». Ahora sube.
- **Listado**: con la cápsula flotante, el botón flotante podía tapar «Ordenar». Ahora sube.
- **Barra inferior**: la plantilla «Botón central» contaba accesos que no se ven (WhatsApp o Llamar sin número) y destacaba el equivocado.
- **Diseño, Panel lateral y Barra superior**: aviso cuando el logo casi no se lee sobre la cabecera (contraste menor de 3:1).

## Por módulo

| Módulo | Falta | Propuesta |
|---|---|---|
| Botón del menú | — | — |
| Panel lateral | Bloque de texto libre o shortcode, botón «Llamar», moneda, accesos «Mis pedidos / Salir» con la sesión iniciada, acordeón con un solo grupo abierto | Bloque libre y botón «Llamar» |
| Constructor | Icono propio (SVG o emoji), visibilidad por rol, buscar dentro del menú | Icono propio; importar de otros plugins de menú móvil |
| Barra superior | — | Franja de anuncio encima (envío gratis, cuotas, cupón) con fechas |
| Barra inferior | Compartir, mini-carrito, abrir una categoría concreta del panel | Compartir y abrir una categoría |
| Buscador | Buscar por código (SKU) en el buscador propio | SKU; categorías con foto antes de escribir también cuando hay búsquedas populares |
| Diseño | — | Guardar un estilo propio y usarlo en otros perfiles o sitios |
| Perfiles | Duplicar un perfil; condiciones búsqueda, error 404 y archivos | Las dos |
| Analítica | Porcentaje que abre y toca (los ítems que nadie toca ya se veían) | Eso, más qué se busca y qué no da resultados, y exportar a CSV |
| Ficha de producto | — | Elegir talla, color y cantidad en una hoja desde abajo (Temu, AliExpress); «Quedan 3» |
| Listado | Filtros de Imagina Search (espera cambios de ese plugin) | Accesos rápidos «En oferta» y «Disponibles», filtros activos con «×», una o dos columnas |
| Página de categorías | — | Buscador arriba y banner por categoría |
| Escritorio | — | Barra horizontal de categorías bajo la cabecera |
| Integraciones | Patrón de Gutenberg, selector de moneda, abrir el mini-carrito del tema | Mini-carrito |
| Calidad | Lighthouse en GitHub Actions | Agregarlo |

## Orden sugerido

1. **Vender más** (hecho en la 0.11.0): hoja de talla y color, franja de anuncio, accesos rápidos del listado, búsqueda por código.
2. **Decidir mejor** (hecho en la 0.12.0): analítica con ítems sin uso, qué se busca y qué no aparece; duplicar perfiles y condiciones que faltan.
3. **Más flexible** (hecho en la 0.13.0): bloque libre, botón «Llamar», moneda, «Mis pedidos / Salir», icono propio, ítems por rol, buscar en el menú, importar de otros plugins, compartir, abrir una categoría, mini-carrito, estilos propios, buscador y banners en la página de categorías, barra horizontal en escritorio, patrones de Gutenberg y Lighthouse en GitHub Actions.

Queda de la tabla: los filtros de Imagina Search en el listado (esperan cambios de ese plugin). Sigue sin probarse lo de «Sin probar», y además: selector de moneda con caché de página, y la barra horizontal en Flatsome, WoodMart y Elementor Pro.
