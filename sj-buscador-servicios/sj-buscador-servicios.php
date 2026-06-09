<?php
/**
 * Plugin Name:       SJ Buscador de Servicios
 * Plugin URI:        https://webcafeina.com
 * Description:        Buscador interno por texto (título + descripción) de las landings de servicios. Icono de lupa en el header que abre un popup centrado con búsqueda en vivo. Autocontenido, sin dependencias externas.
 * Version:           1.2.2
 * Author:            Webcafeína
 * Author URI:        https://webcafeina.com
 * License:           GPL-2.0-or-later
 * Text Domain:       sj-buscador-servicios
 *
 * Compatible con Bricks Builder, WooCommerce, Tutor LMS, Amelia, RankMath y WP Rocket.
 * No carga frameworks ni librerías externas: solo PHP, JS vanilla y CSS.
 */

// Seguridad: impedir el acceso directo al archivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Constantes del plugin
 * ---------------------------------------------------------------------- */

// Versión usada para cache-busting de CSS/JS.
define( 'SJ_BUSCADOR_VER', '1.2.2' );

// URL y ruta base del plugin.
define( 'SJ_BUSCADOR_URL', plugin_dir_url( __FILE__ ) );
define( 'SJ_BUSCADOR_PATH', plugin_dir_path( __FILE__ ) );

// Nombre de la opción única donde se guarda toda la configuración.
define( 'SJ_BUSCADOR_OPCION', 'sj_buscador_opciones' );


/* -------------------------------------------------------------------------
 * Opciones / configuración
 * ---------------------------------------------------------------------- */

/**
 * Devuelve los valores por defecto de la configuración.
 *
 * @return array
 */
function sj_buscador_defaults() {
	return array(
		'categoria_slug' => 'servicios',
		'placeholder'    => 'Buscar servicios…',
		'inyeccion_auto' => 0,
		'color_acento'   => '#E2241B',
	);
}

/**
 * Obtiene la configuración guardada mezclada con los valores por defecto.
 *
 * @return array
 */
function sj_buscador_get_opciones() {
	$guardadas = get_option( SJ_BUSCADOR_OPCION, array() );

	if ( ! is_array( $guardadas ) ) {
		$guardadas = array();
	}

	return wp_parse_args( $guardadas, sj_buscador_defaults() );
}


/* -------------------------------------------------------------------------
 * Taxonomía: habilitar categorías en páginas
 * ---------------------------------------------------------------------- */

/**
 * Permite asignar la taxonomía `category` al tipo de contenido `page`,
 * para poder marcar qué páginas son "servicios".
 */
function sj_buscador_init_taxonomia() {
	register_taxonomy_for_object_type( 'category', 'page' );
}
add_action( 'init', 'sj_buscador_init_taxonomia' );


/* -------------------------------------------------------------------------
 * Endpoint REST público
 * ---------------------------------------------------------------------- */

/**
 * Registra la ruta REST: GET /wp-json/sj-buscador/v1/servicios
 */
function sj_buscador_registrar_rest() {
	register_rest_route(
		'sj-buscador/v1',
		'/servicios',
		array(
			'methods'             => 'GET',
			'callback'            => 'sj_buscador_rest_servicios',
			// Contenido público: no se requiere autenticación ni nonce.
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'sj_buscador_registrar_rest' );

/**
 * Limpia un texto para enviarlo como JSON al buscador:
 * - elimina etiquetas HTML (<br>, <p>, <strong>…),
 * - decodifica las entidades HTML (&#8211; → –, &amp; → &, &laquo; → «…),
 * - normaliza los espacios en blanco.
 *
 * @param string $texto Texto de origen (título, extracto o contenido).
 * @return string Texto plano legible.
 */
function sj_buscador_limpiar_texto( $texto ) {
	// 1) Decodifica primero (incluye <br> escritos como &lt;br&gt; en algunos casos).
	$texto = html_entity_decode( (string) $texto, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	// 2) Quita cualquier etiqueta HTML real (<br>, <p>, etc.).
	$texto = wp_strip_all_tags( $texto );
	// 3) Vuelve a decodificar por si quedaban entidades tras quitar etiquetas.
	$texto = html_entity_decode( $texto, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	// 4) Normaliza espacios, saltos de línea y tabuladores a un solo espacio.
	$texto = preg_replace( '/\s+/u', ' ', $texto );

	return trim( $texto );
}

/**
 * Recorre recursivamente una estructura de datos de Bricks y acumula el texto
 * que encuentre en las claves de contenido habituales.
 *
 * @param mixed $datos  Array de elementos/ajustes de Bricks.
 * @param array $piezas Acumulador de fragmentos de texto (por referencia).
 */
function sj_buscador_recolectar_texto_bricks( $datos, &$piezas ) {
	if ( ! is_array( $datos ) ) {
		return;
	}

	// Claves de los ajustes de Bricks que contienen texto VISIBLE de la página.
	// Se excluyen a propósito "label" y "name" (nombres internos que el usuario
	// da a los elementos en el panel de estructura: "Hero", "Textos", etc.).
	$claves_texto = array( 'text', 'heading', 'content', 'title', 'subtitle', 'caption' );

	foreach ( $datos as $clave => $valor ) {
		if ( is_array( $valor ) ) {
			// Baja un nivel (elementos, repetidores, listas, etc.).
			sj_buscador_recolectar_texto_bricks( $valor, $piezas );
		} elseif ( is_string( $valor ) && in_array( $clave, $claves_texto, true ) ) {
			$valor = trim( $valor );
			if ( '' !== $valor ) {
				$piezas[] = $valor;
			}
		}
	}
}

/**
 * Extrae el texto plano del contenido maquetado con Bricks Builder.
 * Bricks guarda la página en el meta `_bricks_page_content_2` (estructura de
 * elementos), por lo que `post_content` suele estar vacío.
 *
 * @param int $post_id ID de la página.
 * @return string Texto plano del contenido de Bricks (cadena vacía si no hay).
 */
function sj_buscador_texto_bricks( $post_id ) {
	$elementos = get_post_meta( $post_id, '_bricks_page_content_2', true );

	if ( empty( $elementos ) || ! is_array( $elementos ) ) {
		return '';
	}

	$piezas = array();
	sj_buscador_recolectar_texto_bricks( $elementos, $piezas );

	return implode( ' ', $piezas );
}

/**
 * Devuelve un array de servicios con SOLO los campos necesarios.
 * No expone la entidad completa del post.
 *
 * @return WP_REST_Response
 */
function sj_buscador_rest_servicios() {
	$opciones = sj_buscador_get_opciones();

	$query = new WP_Query(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'no_found_rows'  => true,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'tax_query'      => array(
				array(
					'taxonomy' => 'category',
					'field'    => 'slug',
					'terms'    => $opciones['categoria_slug'],
				),
			),
		)
	);

	$servicios = array();

	if ( $query->have_posts() ) {
		while ( $query->have_posts() ) {
			$query->the_post();

			$id = get_the_ID();

			// Texto del contenido. Bricks no usa post_content (guarda la página
			// en su propio meta), así que si post_content está vacío usamos el
			// texto extraído de los bloques de Bricks.
			$contenido = sj_buscador_limpiar_texto( get_post_field( 'post_content', $id ) );
			if ( '' === $contenido ) {
				$contenido = sj_buscador_limpiar_texto( sj_buscador_texto_bricks( $id ) );
			}

			// Descripción visible: el extracto manual tiene prioridad; si no hay,
			// se recorta el contenido (de post_content o de Bricks) a 20 palabras.
			if ( has_excerpt() ) {
				$excerpt = sj_buscador_limpiar_texto( get_the_excerpt() );
			} else {
				$excerpt = wp_trim_words( $contenido, 20, '…' );
			}

			$title = sj_buscador_limpiar_texto( get_the_title() );

			// Campo de búsqueda: texto completo (título + descripción + contenido)
			// para que el filtrado encuentre cualquier palabra de la página, no
			// solo la del extracto. Se limita para no inflar la respuesta.
			$search = wp_trim_words( $title . ' ' . $excerpt . ' ' . $contenido, 120, '' );

			$servicios[] = array(
				'title'   => $title,
				'excerpt' => $excerpt,
				'url'     => get_permalink(),
				'search'  => $search,
			);
		}
	}

	wp_reset_postdata();

	return rest_ensure_response( $servicios );
}


/* -------------------------------------------------------------------------
 * Icono de lupa (SVG inline) y shortcode
 * ---------------------------------------------------------------------- */

/**
 * Devuelve el marcado del botón de lupa con el SVG inline.
 * El color hereda de `currentColor` para tomar el blanco del header.
 *
 * @return string HTML del botón.
 */
function sj_buscador_markup_lupa() {
	$svg = '<svg class="sj-buscador-lupa-svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>';

	return '<button type="button" class="sj-buscador-lupa" aria-label="' . esc_attr__( 'Buscar servicios', 'sj-buscador-servicios' ) . '" aria-haspopup="dialog">' . $svg . '</button>';
}

/**
 * Shortcode [sj_buscador_lupa]: renderiza solo el icono de lupa.
 *
 * @return string
 */
function sj_buscador_shortcode_lupa() {
	return sj_buscador_markup_lupa();
}
add_shortcode( 'sj_buscador_lupa', 'sj_buscador_shortcode_lupa' );


/* -------------------------------------------------------------------------
 * Encolado de CSS/JS (solo frontend)
 * ---------------------------------------------------------------------- */

/**
 * Encola los assets del buscador y pasa la configuración al JS.
 */
function sj_buscador_enqueue() {
	// Nunca cargar en el área de administración.
	if ( is_admin() ) {
		return;
	}

	$opciones = sj_buscador_get_opciones();

	// Estilos.
	wp_enqueue_style(
		'sj-buscador',
		SJ_BUSCADOR_URL . 'assets/buscador.css',
		array(),
		SJ_BUSCADOR_VER
	);

	// Inyecta el color de acento configurable como variable CSS.
	$color = $opciones['color_acento'] ? $opciones['color_acento'] : '#E2241B';
	wp_add_inline_style(
		'sj-buscador',
		':root{--sj-rojo:' . esc_attr( $color ) . ';}'
	);

	// Script (en el footer).
	wp_enqueue_script(
		'sj-buscador',
		SJ_BUSCADOR_URL . 'assets/buscador.js',
		array(),
		SJ_BUSCADOR_VER,
		true
	);

	// Configuración disponible en window.sjBuscador.
	wp_localize_script(
		'sj-buscador',
		'sjBuscador',
		array(
			'endpoint'      => esc_url_raw( rest_url( 'sj-buscador/v1/servicios' ) ),
			'placeholder'   => $opciones['placeholder'],
			'inyeccionAuto' => (int) $opciones['inyeccion_auto'] ? 1 : 0,
			'textos'        => array(
				'vacio'       => __( 'Empieza a escribir para buscar servicios…', 'sj-buscador-servicios' ),
				'sinResultados' => __( 'No se ha encontrado ningún servicio.', 'sj-buscador-servicios' ),
				'cerrar'      => __( 'Cerrar', 'sj-buscador-servicios' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'sj_buscador_enqueue' );


/* -------------------------------------------------------------------------
 * Render del modal (y lupa de inyección automática) en el footer
 * ---------------------------------------------------------------------- */

/**
 * Imprime una sola vez el HTML del modal en el footer del sitio.
 * Si la inyección automática está activa, también imprime una lupa
 * que el JS reubicará junto a los iconos del header.
 */
function sj_buscador_footer() {
	if ( is_admin() ) {
		return;
	}

	$opciones    = sj_buscador_get_opciones();
	$placeholder = $opciones['placeholder'];

	// Lupa de inyección automática (oculta hasta que el JS la coloca).
	if ( (int) $opciones['inyeccion_auto'] ) {
		echo '<div class="sj-buscador-auto" data-sj-auto="1" hidden>' . sj_buscador_markup_lupa() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup interno controlado y ya escapado.
	}

	?>
	<div class="sj-buscador-overlay" id="sj-buscador-overlay" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Buscador de servicios', 'sj-buscador-servicios' ); ?>" hidden>
		<div class="sj-buscador-card" role="document">
			<button type="button" class="sj-buscador-cerrar" aria-label="<?php esc_attr_e( 'Cerrar', 'sj-buscador-servicios' ); ?>">
				<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
			</button>

			<div class="sj-buscador-campo">
				<svg class="sj-buscador-campo-icono" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
				<input
					type="search"
					class="sj-buscador-input"
					id="sj-buscador-input"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					autocomplete="off"
					aria-controls="sj-buscador-resultados"
					aria-label="<?php echo esc_attr( $placeholder ); ?>"
				/>
			</div>

			<ul class="sj-buscador-resultados" id="sj-buscador-resultados" role="listbox" aria-label="<?php esc_attr_e( 'Resultados', 'sj-buscador-servicios' ); ?>"></ul>

			<p class="sj-buscador-estado" id="sj-buscador-estado"><?php esc_html_e( 'Empieza a escribir para buscar servicios…', 'sj-buscador-servicios' ); ?></p>
		</div>
	</div>
	<?php
}
add_action( 'wp_footer', 'sj_buscador_footer' );


/* -------------------------------------------------------------------------
 * Página de ajustes (Ajustes → SJ Buscador)
 * ---------------------------------------------------------------------- */

/**
 * Añade un enlace directo a la pantalla de ajustes en la lista de plugins.
 *
 * @param array $enlaces Enlaces de acción existentes del plugin.
 * @return array
 */
function sj_buscador_enlace_ajustes( $enlaces ) {
	$url = admin_url( 'options-general.php?page=sj-buscador' );
	$enlace = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Ajustes', 'sj-buscador-servicios' ) . '</a>';

	// Coloca "Ajustes" al principio de la fila de acciones.
	array_unshift( $enlaces, $enlace );

	return $enlaces;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'sj_buscador_enlace_ajustes' );

/**
 * Registra la página de ajustes en el menú de administración.
 */
function sj_buscador_menu_admin() {
	add_options_page(
		__( 'SJ Buscador de Servicios', 'sj-buscador-servicios' ),
		__( 'SJ Buscador', 'sj-buscador-servicios' ),
		'manage_options',
		'sj-buscador',
		'sj_buscador_render_ajustes'
	);
}
add_action( 'admin_menu', 'sj_buscador_menu_admin' );

/**
 * Registra el ajuste y su callback de sanitización (Settings API).
 */
function sj_buscador_registrar_ajustes() {
	register_setting(
		'sj_buscador_grupo',
		SJ_BUSCADOR_OPCION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'sj_buscador_sanitizar_opciones',
			'default'           => sj_buscador_defaults(),
		)
	);
}
add_action( 'admin_init', 'sj_buscador_registrar_ajustes' );

/**
 * Sanitiza todos los campos antes de guardarlos.
 *
 * @param array $input Datos recibidos del formulario.
 * @return array
 */
function sj_buscador_sanitizar_opciones( $input ) {
	$defaults = sj_buscador_defaults();
	$out      = array();

	// Slug de categoría.
	$slug = isset( $input['categoria_slug'] ) ? sanitize_title( $input['categoria_slug'] ) : '';
	$out['categoria_slug'] = $slug ? $slug : $defaults['categoria_slug'];

	// Placeholder.
	$ph = isset( $input['placeholder'] ) ? sanitize_text_field( $input['placeholder'] ) : '';
	$out['placeholder'] = '' !== $ph ? $ph : $defaults['placeholder'];

	// Toggle de inyección automática.
	$out['inyeccion_auto'] = ( isset( $input['inyeccion_auto'] ) && $input['inyeccion_auto'] ) ? 1 : 0;

	// Color de acento (hex válido).
	$color = isset( $input['color_acento'] ) ? sanitize_hex_color( $input['color_acento'] ) : '';
	$out['color_acento'] = $color ? $color : $defaults['color_acento'];

	return $out;
}

/**
 * Renderiza la página de ajustes.
 */
function sj_buscador_render_ajustes() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$opciones = sj_buscador_get_opciones();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'SJ Buscador de Servicios', 'sj-buscador-servicios' ); ?></h1>

		<form method="post" action="options.php">
			<?php
			// Nonce + campos ocultos de la Settings API.
			settings_fields( 'sj_buscador_grupo' );
			?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="sj_categoria_slug"><?php esc_html_e( 'Slug de la categoría a indexar', 'sj-buscador-servicios' ); ?></label>
					</th>
					<td>
						<input
							type="text"
							id="sj_categoria_slug"
							name="<?php echo esc_attr( SJ_BUSCADOR_OPCION ); ?>[categoria_slug]"
							value="<?php echo esc_attr( $opciones['categoria_slug'] ); ?>"
							class="regular-text"
						/>
						<p class="description"><?php esc_html_e( 'Las páginas con esta categoría se mostrarán en el buscador. Por defecto: servicios', 'sj-buscador-servicios' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="sj_placeholder"><?php esc_html_e( 'Texto del campo de búsqueda', 'sj-buscador-servicios' ); ?></label>
					</th>
					<td>
						<input
							type="text"
							id="sj_placeholder"
							name="<?php echo esc_attr( SJ_BUSCADOR_OPCION ); ?>[placeholder]"
							value="<?php echo esc_attr( $opciones['placeholder'] ); ?>"
							class="regular-text"
						/>
						<p class="description"><?php esc_html_e( 'Placeholder del input. Por defecto: Buscar servicios…', 'sj-buscador-servicios' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Inyección automática del icono', 'sj-buscador-servicios' ); ?></th>
					<td>
						<label>
							<input
								type="checkbox"
								name="<?php echo esc_attr( SJ_BUSCADOR_OPCION ); ?>[inyeccion_auto]"
								value="1"
								<?php checked( 1, (int) $opciones['inyeccion_auto'] ); ?>
							/>
							<?php esc_html_e( 'Insertar la lupa automáticamente junto a los iconos del header', 'sj-buscador-servicios' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Recomendado: déjalo desactivado y usa el shortcode [sj_buscador_lupa] en Bricks para un posicionamiento exacto. Si lo activas y no se encuentra el contenedor del header, la lupa quedará fija arriba a la derecha.', 'sj-buscador-servicios' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="sj_color_acento"><?php esc_html_e( 'Color de acento', 'sj-buscador-servicios' ); ?></label>
					</th>
					<td>
						<input
							type="color"
							id="sj_color_acento"
							name="<?php echo esc_attr( SJ_BUSCADOR_OPCION ); ?>[color_acento]"
							value="<?php echo esc_attr( $opciones['color_acento'] ); ?>"
						/>
						<p class="description"><?php esc_html_e( 'Color principal (rojo de la marca). Por defecto: #E2241B', 'sj-buscador-servicios' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

		<hr />

		<h2><?php esc_html_e( 'Ayuda', 'sj-buscador-servicios' ); ?></h2>

		<h3><?php esc_html_e( '1. Asignar la categoría a las landings', 'sj-buscador-servicios' ); ?></h3>
		<p>
			<?php
			printf(
				/* translators: %s: slug de la categoría */
				esc_html__( 'Edita cada página de servicio y, en la caja "Categorías" (ahora visible también en páginas), marca o crea la categoría con slug "%s". Solo esas páginas aparecerán en el buscador.', 'sj-buscador-servicios' ),
				esc_html( $opciones['categoria_slug'] )
			);
			?>
		</p>

		<h3><?php esc_html_e( '2. Insertar el icono de lupa (shortcode recomendado)', 'sj-buscador-servicios' ); ?></h3>
		<p><?php esc_html_e( 'Añade un elemento Code / Shortcode en el header de Bricks, al lado de los iconos de cuenta y carrito, con este shortcode:', 'sj-buscador-servicios' ); ?></p>
		<p><code>[sj_buscador_lupa]</code></p>

		<h3><?php esc_html_e( '3. Compatibilidad', 'sj-buscador-servicios' ); ?></h3>
		<ul style="list-style:disc;padding-left:20px;">
			<li><strong>WP Rocket:</strong> <?php esc_html_e( 'Si los servicios nuevos tardan en aparecer, excluye /wp-json/sj-buscador/ de la caché.', 'sj-buscador-servicios' ); ?></li>
			<li><strong>RankMath:</strong> <?php esc_html_e( 'Al habilitar categorías en páginas, pon el archivo de categoría en noindex si no se usa públicamente.', 'sj-buscador-servicios' ); ?></li>
		</ul>
	</div>
	<?php
}
