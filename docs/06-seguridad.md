# 06 — Seguridad

Auditoría completa el 18-11-2026 (v0.3.1): revisión propia + dos revisores independientes (PHP y JavaScript del sitio y del admin), con cada hallazgo confirmado en un WordPress real y corregido con su prueba de regresión. Ningún hallazgo crítico ni alto; se corrigieron todos los medios y bajos (detalle al final).

## Modelo de amenazas

| Quién | Qué puede tocar | Qué no debe poder hacer |
|---|---|---|
| Visitante anónimo | Páginas públicas, `POST /hit` (analítica), cookies y localStorage de su navegador | Ejecutar código, leer archivos privados, inflar las estadísticas, tumbar el sitio |
| Autor o colaborador | Contenido de entradas (sin `unfiltered_html`) | Desviar o romper el menú metiendo atributos o ids en una entrada |
| Usuario con `imm_manage` sin `edit_css` (p. ej. gestor de tienda) | Menús, perfiles, diseño, analítica por la API del plugin | CSS global, selectores que ocultan o capturan partes del tema, borrar datos al desinstalar, cookie con nombres, leer contenido privado |
| Editor o gestor **sin** `imm_manage` | Lo que su rol permite en WordPress | Escribir o borrar los datos del menú por cualquier vía (XML-RPC, edición rápida…) |
| Quien tenga un enlace de vista previa | Ver los borradores del menú durante 30 min | Usarlo para forzar compilaciones costosas o para nada más |
| Paquete de terceros comprometido (iconos, dependencias del admin) | El build | Inyectar código en el sitio |

## Defensas por capa

**Entrada de datos**
- `Model\Normalizer`: lista blanca guiada por los valores por defecto. Enumerados cerrados (también los nombres de archivos de estilo: sin rutas), números con rango, colores hexadecimales, ids `[a-z0-9_]`, iconos por expresión regular contra una biblioteca fija, URLs solo `http(s)`, `mailto`, `tel`, relativas o anclas (`//x` → `https://x`), selectores CSS sin `{ } ; < /* */ @`, sin barra final y con paréntesis, corchetes y comillas equilibrados, CSS propio sin `<`, `@import` ni `expression(`.
- Límites: 1.500 ítems, profundidad 6, 20 condiciones × 200 ids, 30 menús/perfiles por importación, cuerpo de `/hit` ≤ 600 bytes.

**Permisos**
- API REST: `imm_manage` + nonce `wp_rest` en todo salvo `/hit`. Los ids se comprueban contra el tipo de contenido.
- Los CPT `imm_menu` e `imm_profile` usan permisos propios mapeados a `imm_manage` (no los de páginas) y solo se escriben desde `JsonPostRepository`: cualquier otra vía (XML-RPC, edición rápida, otros plugins) se aborta (`wp_insert_post_empty_content`, `pre_delete_post`, `pre_trash_post`); además, en WordPress 7.1.1+, `xmlrpc_allow_post_type_writes` los excluye.
- CSS propio y selectores del tema: solo con `edit_css` (como el «CSS adicional» de WordPress); a los demás se les conserva el valor (el admin los muestra bloqueados).
- «Borrar al desinstalar», «cookie con el nombre» e importar ajustes globales: solo con `manage_options`.
- La búsqueda de contenidos, los nombres de las reglas, las URLs del constructor y las fuentes dinámicas solo muestran contenido publicado, sin contraseña, de tipos y taxonomías públicos.

**Salida**
- Todo el HTML se escapa al compilar (`esc_html`, `esc_attr`, `esc_url`); el nombre del usuario y el selector de idioma se insertan escapados en tiempo de ejecución.
- `config-{hash}.php` se escribe con `var_export` de arrays y escalares (sin objetos ni código del usuario) y empieza con la comprobación de `ABSPATH`.
- El cargador inline usa `wp_get_inline_script_tag` (compatible con nonces de CSP).
- El JS no usa `innerHTML`, `eval` ni nada equivalente: todo texto va con `textContent`.

**Archivos**
- Todos los PHP cortan si se piden directo por URL (`defined( 'ABSPATH' ) || exit`). Las carpetas llevan `index.php`.
- La cola de analítica y los temporales de la carpeta privada son `.php` (con `exit`) de nombre impredecible: no se pueden descargar aunque el servidor ignore `.htaccess` (OpenLiteSpeed, nginx).
- Escritura atómica (temporal aleatorio + `rename`). La configuración cambia de nombre en cada compilación y una opción con autocarga apunta a la vigente: OPcache nunca sirve una versión vieja (compilaciones por WP-CLI o cron del sistema, `validate_timestamps=0`).
- `bin/build-zip.sh` empaqueta por lista blanca: ni tests, ni herramientas, ni documentación, ni `composer.*`/`package*`, ni mapas de fuentes. Falla si algún PHP no tiene la protección de acceso directo.

**Endpoint público `/hit`**
- Solo existe con la analítica en el servidor activa; responde siempre 204.
- Solo acepta eventos conocidos y ítems que existen en el menú publicado; rechaza envíos de otros sitios (`Sec-Fetch-Site`, `Origin`).
- Lo que se busca es el único texto libre: se limpia al recibirlo y al guardarlo (letras, números y pocos signos, 60 como máximo; sin correos, teléfonos, documentos ni enlaces), se guarda aparte y con un máximo de 1.000 búsquedas distintas por día. En el admin se pinta como texto y en el CSV no puede ser una fórmula.
- Nada de base de datos por petición: una línea en la cola (con cerrojo y cabecera garantizada); se agrega cada 5 min.
- Antirrelleno al agregar: por visitante anónimo (hash diario de IP + navegador; sin guardar la IP) 60 eventos/día y 3 por ítem; por IP 400/día y 50 por ítem (aunque se cambie de navegador). `CF-Connecting-IP` solo se cree si la conexión viene de los rangos de Cloudflare. Con APCu, además, freno de 120 peticiones/min por IP. Con la cola casi llena se muestrea en vez de perderlo todo.
- Medido: 300 clics falsos → 0 (ids inventados); 150 clics de un mismo origen → 3; 120 cambiando de navegador → 50.

**Resultados mientras se escribe (v0.10)**
- El plugin no abre ningún endpoint: usa las API públicas de WooCommerce y WordPress, que solo devuelven contenido publicado y visible. `Rest\LiveSearch` se engancha solo a las peticiones con `imm=1` y solo cambia el texto buscado, el orden y el idioma; nunca quita condiciones de estado o visibilidad.
- Las palabras (máximo 5) pasan por `$wpdb->esc_like` y `prepare`. La respuesta se lee como texto (`DOMParser` inerte, sin `innerHTML`); enlaces e imágenes que no sean `http(s)` se descartan.

**Importar (v0.10)**
- El archivo se trata como no confiable: menús, perfiles y ajustes pasan por `Normalizer`. Los identificadores de otro sitio nunca se conservan. Las imágenes del sitio de origen no se descargan desde el servidor (evita peticiones a direcciones elegidas por el archivo).

**Frontend (JS)**
- Configuración leída solo de los nodos propios (`dialog#imm-drawer.imm-drawer`…) y validada; la analítica solo se envía al mismo origen. Un `data-imm-cfg` o un `id="imm-drawer"` en una entrada no desvía ni rompe nada.
- Cookies y localStorage se validan; cada parte del JS arranca aislada (un fallo no deja al resto sin funcionar) y el popover solo se intercepta cuando su JS está listo.
- Precarga (solo si ni WordPress 6.8+ ni Imagina Turbo la hacen): nunca URLs con parámetros (`?add-to-cart=`), `wp-login`/`wp-admin`/`wp-content`, descargas, `nofollow`/`sponsored`/`ugc`, `.no-prefetch` ni con ahorro de datos; con el dedo espera intención y se cancela si es un desplazamiento.
- Iconos: lista blanca de elementos y atributos geométricos al compilar `icons.json`.

**Escritorio e Imagina Search (v0.4)**
- El selector de escritorio (`desktop.selector`) pasa por el mismo saneador y el mismo permiso (`edit_css`) que el del botón del tema.
- Los atributos del shortcode `style` y `only` son listas cerradas.
- El widget de Imagina Search lo genera Imagina Search; el menú solo cambia dos marcadores por él y añade CSS fijo (sin datos del usuario). Si Imagina Search falla, queda el buscador propio.

**v0.5**
- Mensaje de WhatsApp con `{titulo}`/`{url}`: el título sale del contenido publicado y la URL se arma con el dominio del sitio (nunca con la cabecera `Host`, que la pone el cliente); ambos van codificados con `rawurlencode`.
- Horario de WhatsApp, banners y fechas de campaña pasan por listas blancas (días 0–6, `HH:MM`, fechas `datetime-local` válidas, imágenes y enlaces `http(s)`); `hours.js` valida el atributo y no cambia nada si está malformado.
- Favoritos: la cookie `imm_wl` solo lleva un número (como `imm_cc`).
- WP-CLI: la importación desde la terminal acepta CSS propio y selectores porque quien la usa administra el servidor; desde el admin siguen exigiendo `edit_css`.
- Botones de la barra superior (v0.5.7): acción y aspecto son listas cerradas, hasta 3; los enlaces pasan por el mismo saneador de URLs (`http(s)`, `mailto`, `tel`, relativas), los números de WhatsApp y teléfono quedan en dígitos y «+», los textos en 24 caracteres y todo se escapa al imprimir. WhatsApp abre con `rel="noopener"`.
- Fuentes de contenido (v0.5.13): solo tipos de contenido públicos y visibles (nunca adjuntos), solo publicados y sin contraseña; el tipo y la taxonomía pasan por `sanitize_key` y se comprueban al compilar. Se consultan al compilar, nunca por visita.
- Exclusiones (v0.5.6): los patrones de URL son texto literal (`preg_quote`; solo `*` es comodín), hasta 50 de 200 caracteres, compilados al publicar: el usuario no escribe expresiones regulares (sin ReDoS ni errores de patrón). Los ids son enteros positivos (hasta 500). El script del iframe es fijo (sin datos), se imprime con `wp_print_inline_script_tag` (respeta el nonce de CSP) y solo lee `top.location`. Añadir `?elementor-preview` u otro parámetro de editor a una URL solo quita el menú de esa respuesta (como `?imm_off`, pero para cualquiera): no expone nada.

**Ficha de producto (v0.6.0)**
- Opciones por listas cerradas (`bar`, `second`, `shape`, `header` y hasta 2 iconos de una lista); textos recortados (30 caracteres los botones, 300 el mensaje), número de WhatsApp solo dígitos y colores hexadecimales con respaldo a los de fábrica.
- Los datos del producto se insertan por visita ya escapados: precio con `wp_kses_post( get_price_html() )`, enlaces con `esc_url`, nombre con `esc_html`. El HTML compilado solo lleva marcadores fijos; la barra y la cabecera solo se imprimen en `is_product()` y si WooCommerce entrega el producto (si no, nada: nunca quedan marcadores a la vista).
- `imm_buy_now` solo cambia el destino de `woocommerce_add_to_cart_redirect` a `wc_get_checkout_url()` (la URL del pago de la propia tienda): no acepta un destino del cliente, así que no es una redirección abierta. Agregar al carrito lo valida WooCommerce como siempre (stock, variación, compra permitida); los enlaces llevan `rel="nofollow"` para que los rastreadores no los sigan.
- El producto externo enlaza a la URL que guardó el dueño en WooCommerce, con `target="_blank" rel="nofollow noopener"`.
- `product.js` no usa `innerHTML`: los campos ocultos de «Comprar ahora» se crean con `createElement`; «Volver» usa `history.back()` solo si `document.referrer` es del mismo origen; compartir usa la URL actual (`location.href`), no atributos del HTML.

**Listado de categoría (v0.7.0)**
- Opciones por listas cerradas; el selector de los filtros pasa por el mismo saneador que los demás selectores y solo lo cambia quien tiene `edit_css` (`guard_css`): el JS mueve esas partes del tema.
- Los datos de las categorías se escapan al compilar (`esc_html`, `esc_url`); en cada visita solo se juntan.
- La URL pedida se lee solo para los enlaces de «Ordenar» y el contador: `orderby` por `sanitize_key` y contra la lista de WooCommerce; se conservan como mucho 20 parámetros con nombre simple (`[A-Za-z0-9_-]`, valores de texto de hasta 200 caracteres, `sanitize_text_field` y codificados); nunca `paged`, `add-to-cart` ni `imm_off`. Todo sale por `esc_url`. Las etiquetas de orden de otros plugins se imprimen sin HTML.
- `listing.js` no usa `innerHTML`: mueve nodos existentes (con un comentario como marca para devolverlos) y nunca algo del propio menú ni el `<body>`. Un selector inválido no rompe la página (try/catch).

**Página de categorías (v0.8.0)**
- Crear la página pide `imm_manage` y `publish_pages` (como la de ofertas); el contenido es solo el shortcode.
- `?cat=` se lee con `absint` y solo elige qué categoría se ve, entre las del mapa.
- Sin JS propio; los datos vienen del mapa compilado (ya escapados).

**Más flexible (v0.13)**
- **SVG propio** (`Model\SvgIcon`): no se guarda el archivo. Se leen sus formas y se escriben de nuevo con una lista corta de elementos y atributos geométricos, cada valor con su patrón; nada de scripts, enlaces, imágenes, estilos ni referencias. Entrada ≤ 60 KB, salida ≤ 16 KB, 100 iconos. Al importar de otro sitio se vuelve a limpiar.
- **Texto libre del panel**: `wp_kses_post` al guardar y 5.000 caracteres; los shortcodes corren como en una entrada, con los mismos permisos de quien ya administra el menú.
- **Ítems por rol**: a quien no le tocan no le llegan en el HTML. Es para ordenar el menú, no para proteger una página: quien tenga la URL entra si la página se lo permite.
- **Mini-carrito**: usa la Store API de WooCommerce con su nonce; precios y nombres se pintan como texto (`textContent`) y los enlaces e imágenes solo si son `http(s)`.
- **Barra horizontal**: `desktop.bar.hide` pasa por el saneador de selectores y solo lo cambia quien tiene `edit_css`. `hbar.js` copia nodos del propio panel (`cloneNode`), sin `innerHTML`.
- **Estilos propios**: pasan por `Normalizer` como un perfil y no llevan CSS propio.
- **Importar iconos de otros plugins de menú**: solo se leen metadatos de los ítems; el nombre del icono se busca en una lista fija.

**Sitios sin tienda (v0.14)**
- **`{campo:nombre}`** en la barra de acción lee un campo personalizado de la página que se ve. Los que empiezan por «_» o están protegidos (`is_protected_meta`) nunca salen; el valor va sin HTML y el enlace solo puede ser `http(s)`, `tel` o `mailto`. Quien administra el menú (`imm_manage`) puede hacer público un campo no protegido: no guardar datos privados en campos sin «_».
- La barra no sale en páginas con contraseña. El título se escapa en cada visita.
- **Páginas de directorio**: crearlas pide `imm_manage` y `publish_pages`; el contenido es solo el shortcode y el id se limpia a `[a-z0-9_]`. Los directorios y las secciones solo listan contenido publicado y sin contraseña de tipos públicos.
- **Inicio por tipo de sitio**: `/site-types` solo lee títulos y direcciones de páginas publicadas; lo que se aplica pasa por `Normalizer` como cualquier perfil.
- `spy.js` solo busca en la página los `id` de los enlaces del propio menú, con `getElementById`.

**Vista previa**
- Token HMAC-SHA256 (sales de WordPress), formato y caducidad estrictos (30 min), comparado con `hash_equals`, inválido si el usuario pierde `imm_manage`.
- Respuestas `no-store`, `DONOTCACHEPAGE`, sin caché de LiteSpeed, `X-Robots-Tag: noindex` y `Referrer-Policy: no-referrer`. Sin analítica.
- La compilación del borrador se guarda 10 min por revisión: un enlace filtrado no fuerza compilaciones.
- `preview.js` (vista previa en vivo) solo se imprime con un token válido; pide la misma página del mismo origen, valida el formato del token y usa `DOMParser` + `importNode` sobre HTML propio ya escapado en el servidor (los scripts del documento analizado no se ejecutan).

**Rendimiento como seguridad (DoS)**
- Cero consultas propias por visita (las reglas por categoría llevan las subcategorías precalculadas). `admin_init` no hace trabajo en `admin-ajax.php` ni para visitantes; la actualización tras cambiar de versión se agenda en WP-Cron con cerrojo atómico.
- Compilación con cerrojo atómico; si el resultado no cambió, no se reescribe ni se vacía la caché del sitio.

## Riesgos aceptados (documentados)

- **Dependencias de compilación del admin**: `picomatch` (vía Vite) tiene un aviso de ReDoS que afecta a todas sus versiones publicadas. Solo corre al compilar el admin en la máquina de desarrollo; nunca en el sitio. Las dependencias que llegan al navegador: 0 avisos.
- **Vista previa dentro del admin**: el iframe es del mismo origen y sin `sandbox` (hace falta para abrir el panel desde el admin). Un script de terceros cargado en el sitio podría leer el nonce del admin desde ahí, lo mismo que ya puede hacer cuando un administrador navega el sitio con su sesión.
- **El token de vista previa va en la URL** (QR, historial, analítica de terceros del sitio): da acceso solo a ver los borradores del menú durante 30 min.
- **CSS propio** (solo administradores) puede usar `url()` a otros dominios; es decisión de quien lo escribe.
- **Analítica**: es imposible distinguir con certeza un clic real de uno falso sin rastrear a la persona; los topes acotan el daño, no lo eliminan. No es un dato de seguridad.

## Recomendaciones de servidor

- OpenLiteSpeed y nginx no leen `.htaccess`: no hace falta configurar nada (los archivos privados son `.php` que no devuelven nada), pero se puede reforzar con una regla que niegue `wp-content/imagina-menu/`.
- Plugins de optimización: no combinar ni retrasar por separado `assets/dist/core.js`, `track.js` y `prefetch.js` (los dos últimos se cargan bajo demanda junto a `core.js`); excluir `.imm-` de «CSS no usado» (ver `docs/03`).

## Antes de cada versión

```bash
composer test && npm run size && (cd admin && npm audit --omit=dev)
IMM_URL=http://sitio-de-pruebas npm run test:e2e
IMM_URL=http://sitio-de-pruebas IMM_USER=… IMM_PASS=… npm run test:admin
IMM_URL=http://sitio-de-pruebas npm run test:lighthouse   # el sitio necesita tests/ci/off.php en mu-plugins
bash bin/release.sh   # empaqueta con bin/build-zip.sh y publica en la rama release
```

## Hallazgos de la auditoría del 18-11-2026 (todos corregidos)

| Gravedad | Hallazgo | Corrección |
|---|---|---|
| Media | Editores y gestores sin `imm_manage` podían escribir los datos del menú por XML-RPC (permisos de páginas) y saltarse el bloqueo de CSS | Permisos propios + escritura solo desde el repositorio + filtro de XML-RPC |
| Media | `/hit` aceptaba ids inventados y relleno ilimitado; la cola era descargable en OpenLiteSpeed/nginx | Ids válidos, topes, origen, cola `.php` |
| Media | Un JSON con comillas o barras se guardaba roto (menú vacío) y kses alteraba el JSON | `wp_slash` y escritura sin kses solo para el JSON validado |
| Media | Precarga de URLs con efectos (`?add-to-cart=`, cerrar sesión, afiliados) al desplazarse | Exclusiones e intención; módulo bajo demanda |
| Media | CSS compilado desde CLI quedaba en `http://` (contenido mixto) y OPcache podía servir config vieja | Esquema en tiempo de ejecución y config con nombre versionado |
| Baja–media | `data-imm-cfg` o ids del contenido podían desviar la analítica o romper el menú | Nodos propios y validación |
| Baja–media | Cada recompilación vaciaba toda la caché aunque nada cambiara | Se compara el hash |
| Baja | Datos privados (borradores, cupones…) visibles para `imm_manage` vía reglas, URLs y fuentes | Solo contenido y taxonomías públicos |
| Baja | Ajustes del dueño (borrar al desinstalar, cookie con nombres) abiertos a `imm_manage`; CSS a usuarios sin `edit_css` | `manage_options` / `edit_css` |
| Baja | Trabajo en `admin_init` para visitantes de `admin-ajax.php` | Solo usuarios del plugin; actualización en cron |
| Baja | Reglas por categoría hacían consultas por visita | Subcategorías precalculadas |
| Baja | Cookie o localStorage malformados detenían el JS; cookie del nombre doblemente codificada | Validación, arranque aislado, `setrawcookie` |
| Baja | Analítica desde la vista previa; pestaña con `opener`; token de 1 h que forzaba compilaciones | Sin analítica, sin opener, 30 min y caché |
| Baja | Saneador de selectores rompía `>` y escapes y no impedía comentarios ni comillas abiertas | Nuevo saneador con equilibrio |
| Baja | Archivos de desarrollo y docs accesibles por URL; PHP con error 500 al pedirlos directo | ZIP por lista blanca y `ABSPATH` en todos |
| Baja | Enlaces de búsquedas populares sin codificar; JSON malformado → 500; `wp_login` con un argumento → fatal | Corregidos |
| Info | Restos al desinstalar, revisiones ilimitadas, temporales legibles, iconos sin validar, bloque sin dependencias, cargador sin nonce CSP | Corregidos |
