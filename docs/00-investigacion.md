# 00 — Investigación: cómo navegan las grandes tiendas en el celular

> Análisis de patrones de UX de las webs móviles (no las apps nativas) de los grandes marketplaces, más una revisión de los plugins de menú móvil de WordPress. Los detalles visuales de estas webs cambian a menudo: lo que importa son los patrones, no los píxeles. Antes de la fase 1 conviene capturar pantallazos actuales en un celular real para el tablero de referencia.

## 1. Patrones de las grandes marcas

### Amazon (web móvil)

- **Disparador**: hamburguesa en la barra superior, a la izquierda del logo. Arriba siempre está la búsqueda (es su navegación principal).
- **Panel**: drawer desde la izquierda que ocupa ~85 % del ancho; detrás queda una capa oscura y una "X" fuera del panel.
- **Cabecera del panel**: saludo personalizado ("Hola, inicia sesión" / "Hola, Juan") con icono de cuenta. Es un gancho de conversión: empuja al login.
- **Secciones con títulos** separadas por divisores: "Tendencias", "Contenido digital", "Comprar por categoría", "Programas", "Ayuda y configuración". Cada sección muestra pocos ítems y un "Ver todo".
- **Drill-down horizontal**: al tocar una categoría, el nivel actual se desliza a la izquierda y entra el submenú desde la derecha. Arriba aparece "← MENÚ PRINCIPAL" para volver. Es exactamente el patrón que se quiere.
- **Lección**: jerarquía clara, títulos de sección, "Ver todo" en cada nivel, saludo de cuenta arriba y ayuda/idioma abajo.

### Mercado Libre (web móvil)

- Hamburguesa que abre un **panel a pantalla completa** desde arriba con lista de iconos + texto: Inicio, Ofertas, Historial, Supermercado, Moda, Vender, Ayuda, y luego "Categorías".
- Cabecera amarilla con botón grande "Ingresa / Crea tu cuenta" (bloque de conversión).
- **Lección**: iconos en cada ítem de primer nivel mejoran el escaneo; el CTA de cuenta grande convierte.

### AliExpress (web móvil)

- **Barra inferior** tipo app: Inicio, Categorías, Carrito (con insignia), Cuenta. Es su navegación principal; el drawer casi no existe.
- **Pantalla de categorías en dos columnas**: a la izquierda un rail vertical de categorías de primer nivel (la activa resaltada con color y barra lateral); a la derecha subcategorías como **rejilla de imágenes circulares/cuadradas con texto**, agrupadas por títulos.
- Banners de campañas dentro de la pantalla de categorías.
- **Lección**: el modo "dos columnas" es el mejor para catálogos grandes; las imágenes en las subcategorías venden más que el texto plano.

### Temu (web móvil)

- **Barra inferior** muy visual: Inicio, Categorías, Tú/Cuenta, Carrito, con insignias y colores de marca fuertes.
- Categorías en **dos columnas** con imágenes de producto real como icono de subcategoría; rail izquierdo con fondo gris claro y el activo en blanco.
- Insignias de urgencia ("Ofertas", "-70 %", "Tiempo limitado") y mucho color en los acentos.
- **Lección**: insignias por ítem y colores de acento llamativos aumentan clics; las imágenes deben cargarse solo cuando se ve la categoría (lazy).

### Shein (web móvil)

- Categorías con **pestañas superiores** (Mujer, Hombre, Niños, Hogar…) que cambian todo el árbol, debajo un rail izquierdo y una rejilla de imágenes.
- **Lección**: el modo "pestañas" sirve cuando el catálogo tiene varios públicos o departamentos.

### Linio / Falabella (web móvil)

- Hamburguesa con drawer y **submenús que se deslizan**, cabecera con cuenta y accesos a "Mis pedidos", "Ayuda", "Vende con nosotros".
- **Lección**: los accesos de servicio (pedidos, ayuda, contacto) en el pie del drawer reducen fricción.

### Patrones comunes que adoptamos

| Patrón | Dónde | Módulo en Imagina Menu |
|---|---|---|
| Drill-down horizontal con flecha de regreso y título del padre | Amazon, Linio | Modo de submenú **Deslizante** (por defecto) |
| Rail izquierdo + rejilla de imágenes | AliExpress, Temu, Shein | Modo **Dos columnas** |
| Pestañas de departamento arriba | Shein | Modo **Pestañas** |
| Barra inferior con insignias | AliExpress, Temu, Mercado Libre app | Módulo **Barra inferior** |
| Saludo y CTA de cuenta en la cabecera del panel | Amazon, Mercado Libre | Bloque **Cuenta** |
| Secciones con título y "Ver todo" | Amazon | Bloque **Sección** + opción "Ver todo" por ítem |
| Insignias "Nuevo", "-50 %", "Hot" | Temu, AliExpress | Opción **Insignia** por ítem |
| Iconos en primer nivel | Mercado Libre | Opción **Icono** por ítem (Lucide + SVG propio) |
| Banners de campaña dentro del menú | AliExpress, Temu | Bloque **Banner/Promo** con fechas |
| Búsqueda omnipresente | Todas | Módulo **Buscador** (overlay) integrado con Imagina Search |
| Ayuda, pedidos, contacto al pie | Amazon, Linio | Bloque **Enlaces de servicio** + **WhatsApp** |

### Ficha de producto (v0.6.0)

En la ficha de producto las grandes tiendas cambian la navegación: lo importante deja de ser moverse por el catálogo y pasa a ser comprar.

| Tienda | Cabecera | Barra inferior | Lección |
|---|---|---|---|
| **Amazon** | La normal, con la búsqueda. | Se ve la barra de navegación al llegar; al bajar se reemplaza por «Agregar al carrito» / «Comprar ahora» y al subir vuelve la de navegación. | El usuario conserva la navegación mientras mira y tiene el botón de compra a mano cuando ya bajó a leer. |
| **Mercado Libre** | Transparente sobre las fotos con botones redondos (volver, buscar, compartir, carrito); se vuelve sólida al pasar la galería. | Fija con «Comprar ahora» (principal) y «Agregar al carrito». | Dos botones: el de compra directa en el color fuerte; la cabecera transparente deja ver el producto completo. |
| **AliExpress** | Transparente sobre la galería; al bajar se vuelve sólida y muestra el título. | Fija con iconos pequeños (tienda, chat, carrito) a la izquierda y dos botones grandes. | Los iconos secundarios no compiten con los botones; el título reaparece arriba cuando ya no se ve la foto. |
| **Temu** | Transparente con botones circulares translúcidos. | Fija con un botón grande a todo lo ancho y el precio. | Un solo botón muy visible con el precio al lado convierte mejor en celular. |

Lo que se adopta (módulo **M16 Ficha de producto**, opcional):

- **Barra de compra** con cuatro comportamientos: *Al bajar* (Amazon: reemplaza la barra inferior al bajar y la devuelve al subir), *Cuando el botón del tema no se ve*, *Siempre* (Mercado Libre, Temu) y *Nunca*.
- **Plantillas**: precio y botón (Temu), dos botones (Mercado Libre), iconos y botón (AliExpress), WhatsApp y carrito (tiendas de LATAM que venden por chat), completa e isla flotante.
- **Cabecera transparente** sobre las fotos (Mercado Libre, AliExpress, Temu) que se vuelve sólida y muestra el título al pasar la galería.
- Enlaces reales (`?add-to-cart=ID`), sin JavaScript para comprar; las variaciones llevan al formulario del tema en lugar de inventar un selector propio.

### Listado de una categoría (v0.7.0)

| Tienda | Arriba de los productos | Ordenar y filtrar | Lección |
|---|---|---|---|
| **AliExpress** | Subcategorías en círculos con foto que se desplazan de lado. | Pestañas de orden y un botón «Filtros» que abre un panel; la fila queda fija al bajar. | Las fotos de las subcategorías ayudan a bajar de nivel sin abrir el menú. |
| **Temu** | Tarjetas cuadradas con foto; en la última categoría se ven las de su mismo nivel con la actual marcada. | Botones en píldora a la derecha; panel desde abajo. | Nunca un callejón sin salida: sin hijas, las hermanas. |
| **Mercado Libre** | Chips de texto (filtros rápidos y subcategorías). | Barra partida en dos («Ordenar» / «Filtrar (2)») con el número de filtros activos, fija arriba al bajar. | El contador de filtros activos evita que el usuario no sepa por qué ve pocos resultados. |
| **Amazon** | Chips de filtros rápidos. | «Filtros» abre un panel de pantalla completa. | Los filtros del sitio, no unos nuevos. |
| **Shein** | Círculos pequeños. | Cápsula flotante abajo con «Ordenar | Filtrar». | Lo más cerca del pulgar. |

Lo que se adopta (módulo **M17 Listado de categoría**, opcional): subcategorías con 6 diseños (círculos, tarjetas, chips, chips con foto, dos filas, mosaico), «Todo» al principio, hermanas cuando no hay hijas, y una barra de Ordenar / Filtrar con 4 diseños (píldoras, partida, cápsula flotante, solo iconos) que queda fija al bajar. «Ordenar» usa los órdenes de WooCommerce con enlaces reales; «Filtrar» abre en un panel los filtros que ya tiene la tienda (no se reconstruyen).

### Página «Categorías» (v0.8.0)

AliExpress y Temu tienen en su barra inferior una pestaña «Categorías» que abre una pantalla propia: las categorías principales en una columna a la izquierda (la activa resaltada) y, a la derecha, sus subcategorías con foto agrupadas por título. Shein pone las principales en chips arriba. Es lo mismo que el modo «Dos columnas» del panel, pero como una página: se puede enlazar, compartir y la indexan los buscadores. Se adopta como **M18 Página de categorías** (opcional), con 5 diseños (columna y rejilla, chips arriba, círculos, lista desplegable y mosaico) y el botón «Categorías» de la barra inferior apuntando a ella.

## 2. Principios de UX que se derivan

1. **Zona del pulgar**: en celular el 75 % de las interacciones son con el pulgar. La barra inferior y un drawer que se puede cerrar deslizando son más alcanzables que una "X" arriba a la derecha. Opción de poner el botón de cerrar abajo.
2. **Máximo 5 ítems** en la barra inferior (Material Design y Apple HIG recomiendan 3–5). Con etiquetas siempre visibles: los iconos solos se entienden peor.
3. **Objetivos táctiles ≥ 48 × 48 px** (Lighthouse y WCAG 2.2 piden ≥ 24 px, Google recomienda 48).
4. **Contexto en el drill-down**: el título del nivel actual y "← Volver a {padre}" siempre visibles. El usuario nunca debe preguntarse dónde está.
5. **"Ver todo {categoría}"** como primer ítem de cada submenú: el padre también es un destino (si no, el usuario no puede ir a la página de la categoría padre).
6. **Animación corta**: 200–300 ms con curva de desaceleración; con `prefers-reduced-motion` se reemplaza por un fundido.
7. **Gestos**: deslizar a la derecha = volver un nivel; deslizar el panel hacia su borde = cerrar. Siempre con equivalente por botón.
8. **Recordar el estado**: al reabrir el panel en la misma sesión, volver al último nivel visitado (opcional) y marcar la página actual.
9. **No bloquear el scroll de forma brusca**: bloquear el scroll del `body` mientras el panel está abierto, sin saltos (compensar la barra de scroll en escritorio).
10. **Conversión**: CTA de cuenta arriba, promos con fecha de vencimiento, insignias de urgencia, contacto por WhatsApp a un toque, contador del carrito visible.

## 3. Plugins de WordPress existentes (competencia)

| Plugin | Lo bueno | Lo malo (lo que no repetiremos) |
|---|---|---|
| WP Mobile Menu (Mobmenu) | Popular, barra superior + drawer, WooCommerce | jQuery, CSS grande, muchas opciones guardadas como `autoload`, estilos inline extensos, fuentes de iconos completas |
| Responsive Menu | Muy configurable | jQuery, CSS generado enorme, admin anticuado |
| Max Mega Menu | Excelente en escritorio | Pensado para escritorio; en móvil es un acordeón básico; jQuery |
| ShiftNav | Drawer limpio | jQuery, sin drill-down real en la versión gratuita, sin barra inferior |
| Superfly | Visualmente vistoso | Pesado, carga todo siempre, varias fuentes |
| QuadMenu / UberMenu | Potentes | Escritorio primero, peso alto |
| Plugins de "bottom navigation" sueltos | Barra inferior simple | Sin integración con el drawer, sin insignias reales, a veces con fuentes de iconos completas (Font Awesome entero) |
| Menús de constructores (Elementor, Divi) | Integrados en el tema | Construidos con JS, DOM pesado, a veces enlaces generados en cliente |

**Hueco de mercado**: ningún plugin combina (a) drill-down horizontal de calidad app, (b) modo dos columnas con imágenes estilo AliExpress/Temu, (c) barra inferior integrada con el drawer y el carrito, (d) un presupuesto de rendimiento estricto sin jQuery y (e) un admin moderno con vista previa en un celular. Ese es el posicionamiento de Imagina Menu.

## 4. Errores frecuentes que hunden PageSpeed en los menús

- Cargar jQuery u otra librería solo para abrir un panel.
- Fuentes de iconos completas (Font Awesome: 70–150 KB) para usar 8 iconos.
- Construir el menú con JS después de cargar (los enlaces no existen para el rastreador y aparece CLS).
- Insertar barras fijas sin reservar espacio (el contenido salta → CLS) o insertar el botón en la cabecera con JS después del primer pintado.
- Imágenes de categorías cargadas al inicio aunque el panel esté cerrado.
- DOM enorme: menús de WooCommerce con cientos de categorías renderizadas en todos los niveles (Lighthouse avisa con > 1 400 nodos).
- Escuchar `scroll` sin `passive: true` o con trabajo pesado (afecta INP).
- `setTimeout` de animación con `left`/`width` en lugar de `transform` (provoca layout y jank).
