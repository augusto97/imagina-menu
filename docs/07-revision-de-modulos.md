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

## Sitios sin e-commerce (revisado sobre la 0.13.0)

Se montó una empresa de prueba sin WooCommerce (servicios con subservicios, proyectos por sector, sedes, páginas y blog) y se configuró como lo haría un cliente.

**Funciona igual que en una tienda**: panel en todos sus modos (la rejilla con iconos es la que mejor le queda), barra superior con «Cotizar», barra inferior con «Llamar» y WhatsApp, botones de contacto y de cita en el panel, buscador (encuentra servicios, proyectos, sedes y artículos), barra horizontal con desplegables, estilos, perfiles, campañas y analítica. El menú se llena solo desde cualquier tipo de contenido o taxonomía pública. Sin tienda no se activan cuenta ni carrito.

**Corregido**:

- El constructor se salía de la pantalla en el celular con nombres largos (también en tiendas).
- Un acceso de la barra inferior que abre una sección sin página propia no hacía nada si el JavaScript no había cargado.
- Las flechas de la barra horizontal quedaban a distinta distancia según el ítem.
- «Ficha de producto», «Listado de categorías» y «Página de categorías» salían en el administrador solo para decir «Necesita WooCommerce». Ahora van en un grupo «Tienda» que solo aparece con WooCommerce, y los textos cambian según el sitio.
- En «Dos columnas» y «Pestañas», las palabras de 11 y 12 letras («Consultoría», «Capacitación», «Smartphones») se partían en un iPhone (también en tiendas).
- El campo de fecha de las campañas se salía de su panel en el constructor.
- Un enlace a una sección (`#contacto`) avisa que solo sirve en esa página y ofrece `/#contacto`.

**Hecho en la 0.14.0** (era lo que solo tenían las tiendas; cómo quedó, en `docs/02`, M19):

1. **Barra de acción en cada servicio, proyecto o sede**, como la barra de compra: «Cotizar», «Agendar», WhatsApp con el nombre de lo que se está viendo y «Llamar», con volver y compartir arriba. Hoy solo se logra con un perfil aparte por tipo de contenido.
2. **Página directorio**, como la página de categorías: todos los servicios, los proyectos por sector, las sedes o los temas del blog, con las mismas plantillas, foto y buscador.
3. **Secciones a un toque en los listados**, como las subcategorías con foto: temas en el blog, sectores en proyectos, subservicios y servicios hermanos dentro de un servicio.
4. **Inicio por tipo de sitio**: empresa de servicios, consultorio o citas, restaurante, inmobiliaria o proyectos, blog y página única. Un clic deja listos panel, barras y botones. Las miniaturas de los estilos muestran hoy un menú de tienda.
5. **Sedes y horario** en el panel: dirección, «Cómo llegar», llamar, WhatsApp y «Abierto ahora», sin pedir nada a terceros.
6. **Sección actual marcada**: al leer un artículo o ver un proyecto que no está en el menú, resaltar «Blog» o «Proyectos»; en páginas únicas, la sección que se está viendo.
