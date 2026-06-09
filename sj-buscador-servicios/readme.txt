=== SJ Buscador de Servicios ===
Contributors: webcafeina
Tags: buscador, servicios, popup, modal, bricks, woocommerce
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Buscador interno por texto de las landings de servicios de santosjorna.es. Icono de lupa en el
header que abre un popup centrado con búsqueda en vivo. Autocontenido, sin dependencias externas.

== Description ==

Plugin autocontenido (solo PHP + JS vanilla + CSS, sin frameworks ni librerías) que añade un
buscador interno por texto (título + descripción) de las páginas marcadas como "servicios".

Cómo funciona:

* Habilita la taxonomía de categorías en las páginas, para poder marcar cuáles son servicios.
* Indexa las páginas (post_type = page) que tengan asignada una categoría configurable
  (por defecto el slug "servicios").
* Expone un endpoint REST público: /wp-json/sj-buscador/v1/servicios que devuelve
  únicamente { title, excerpt, url } de cada servicio, en orden alfabético.
* Muestra un icono de lupa (SVG inline, hereda el color del header) que abre un popup modal
  centrado con un campo de búsqueda y resultados en vivo, filtrados conforme se teclea.
* La búsqueda es insensible a tildes y mayúsculas.
* Soporta navegación por teclado (flechas ↑/↓ y Enter), cierre con Escape, clic fuera o botón ✕,
  y atrapa el foco dentro del modal (focus trap) por accesibilidad.

Está pensado para no interferir con Bricks Builder, WooCommerce, Tutor LMS, Amelia, RankMath ni
WP Rocket.

== Installation ==

1. Copia la carpeta "sj-buscador-servicios" en wp-content/plugins/ (o sube el ZIP desde
   Plugins → Añadir nuevo → Subir plugin).
2. Activa el plugin "SJ Buscador de Servicios" desde el menú Plugins.
3. Ve a Ajustes → SJ Buscador y revisa la configuración:
   - Slug de la categoría a indexar (por defecto "servicios").
   - Texto del campo de búsqueda (placeholder).
   - Inyección automática del icono (recomendado: desactivado; usa el shortcode).
   - Color de acento (por defecto el rojo de marca #E2241B).

== Asignar la categoría a las landings ==

Para que una página aparezca en el buscador, debe tener asignada la categoría configurada
(por defecto "servicios"):

1. Edita la página de servicio.
2. En la caja "Categorías" (que el plugin hace visible también en páginas), marca o crea la
   categoría con slug "servicios" (o el que hayas configurado en los ajustes).
3. Repite para las 8 landings de servicios.
4. Guarda/actualiza cada página.

Solo las páginas con esa categoría se mostrarán en el buscador.

== Insertar el icono de lupa ==

Hay dos vías. La RECOMENDADA es el shortcode, porque permite colocar la lupa exactamente donde
quieras dentro del header de Bricks.

= Vía 1 (recomendada): Shortcode =

En Bricks, edita el header y añade un elemento Code / Shortcode junto a los iconos de cuenta y
carrito, con este contenido:

    [sj_buscador_lupa]

El icono hereda el color del header (currentColor) y, al hacer hover, vira al rojo de acento.

= Vía 2 (opcional): Inyección automática =

En Ajustes → SJ Buscador, activa "Inyección automática del icono". El plugin intentará colocar la
lupa junto al contenedor de iconos del header. Si no lo encuentra, dejará la lupa fija arriba a la
derecha como fallback. Esta vía es menos precisa que el shortcode.

== Compatibilidad ==

= WP Rocket =

Si añades servicios nuevos y tardan en aparecer en el buscador, excluye la ruta del endpoint de la
caché de WP Rocket:

    /wp-json/sj-buscador/

(En WP Rocket → Avanzado → Nunca cachear las siguientes URLs, o exclusiones de caché REST.)

= RankMath =

Al habilitar las categorías en páginas, WordPress genera archivos de categoría. Si no los usas
públicamente, ponlos en noindex desde RankMath (Apariencia en buscadores → Taxonomías → Categorías
→ noindex) para evitar contenido indexado no deseado.

== Frequently Asked Questions ==

= ¿Hardcodea los servicios? =

No. El plugin se autoalimenta: indexa automáticamente las páginas que tengan la categoría
configurada. Añadir o quitar un servicio es tan simple como marcar/desmarcar la categoría en la
página correspondiente.

= ¿Carga datos en cada tecla? =

No. Los servicios se cargan una sola vez (en el primer foco del campo de búsqueda) y se cachean en
memoria; el filtrado posterior es instantáneo en el navegador.

= ¿Qué pasa si el endpoint falla o no hay servicios? =

El JS está protegido con try/catch y usa un array vacío como fallback, así que el modal nunca se
rompe: simplemente mostrará "No se ha encontrado ningún servicio.".

== Changelog ==

= 1.2.2 =
* Corregido: el botón de cierre (✕) ya no se solapa con el campo de búsqueda.

= 1.2.1 =
* La descripción de cada resultado ya no muestra el texto extraído en bruto: ahora se muestra un fragmento de contexto alrededor de la palabra buscada, con elipsis y el término resaltado (o nada si la coincidencia es solo en el título).
* Corregido el ruido de Bricks: se dejan de indexar los nombres internos de los elementos del panel de estructura (etiquetas como "Hero", "Textos", etc.).

= 1.2.0 =
* Soporte de Bricks Builder: el buscador extrae automáticamente el texto del contenido maquetado con Bricks (meta _bricks_page_content_2), porque Bricks no usa post_content.
* La búsqueda ahora encuentra cualquier palabra del contenido de la página (campo "search"), no solo del extracto.
* El extracto manual sigue teniendo prioridad sobre el texto extraído.

= 1.1.1 =
* Corregido: los títulos y descripciones ya no muestran entidades HTML (p. ej. &#8211;) ni etiquetas (<br>); se devuelven como texto plano legible.

= 1.1.0 =
* Añadido enlace directo a "Ajustes" en la lista de plugins.
* Actualizada la URL del autor y del plugin a https://webcafeina.com.

= 1.0.0 =
* Versión inicial: taxonomía de categorías en páginas, endpoint REST público, shortcode de lupa,
  modal accesible con búsqueda en vivo insensible a tildes, página de ajustes y color de acento
  configurable.
