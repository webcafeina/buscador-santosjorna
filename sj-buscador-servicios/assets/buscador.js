/* =========================================================================
 * SJ Buscador de Servicios — lógica del frontend (JS vanilla, sin dependencias)
 *
 * - Carga los servicios desde el endpoint REST en el PRIMER foco del input.
 * - Cachea la respuesta en memoria.
 * - Filtra en vivo (insensible a tildes y mayúsculas).
 * - Modal accesible: autofocus, Escape, clic fuera, focus trap, flechas + Enter.
 * ===================================================================== */

( function () {
	'use strict';

	// Configuración pasada desde PHP (wp_localize_script).
	var cfg = window.sjBuscador || {};
	var textos = cfg.textos || {};

	// Estado en memoria.
	var cache = null;          // array de servicios una vez cargados
	var cargado = false;       // ¿ya se intentó cargar?
	var cargando = false;      // ¿hay una petición en curso?
	var indiceActivo = -1;     // resultado seleccionado por teclado
	var ultimoDisparador = null; // elemento que abrió el modal (para devolver el foco)

	// Referencias del DOM (se resuelven al iniciar).
	var overlay, card, input, lista, estado, btnCerrar;

	/* ---------------------------------------------------------------------
	 * Utilidades
	 * ------------------------------------------------------------------ */

	// Normaliza para comparar: minúsculas + sin tildes.
	function normalizar( str ) {
		return ( str || '' )
			.toString()
			.toLowerCase()
			.normalize( 'NFD' )
			// Elimina los signos diacríticos (rango Unicode combinante U+0300–U+036F).
			.replace( /[\u0300-\u036f]/g, "" );
	}

	// Crea elementos enfocables dentro del modal (para el focus trap).
	function elementosEnfocables() {
		if ( ! card ) {
			return [];
		}
		var sel = 'a[href], button:not([disabled]), input, [tabindex]:not([tabindex="-1"])';
		return Array.prototype.slice.call( card.querySelectorAll( sel ) ).filter( function ( el ) {
			return el.offsetParent !== null || el === document.activeElement;
		} );
	}

	/* ---------------------------------------------------------------------
	 * Carga de datos (en el primer foco)
	 * ------------------------------------------------------------------ */
	function cargarServicios() {
		if ( cargado || cargando || ! cfg.endpoint ) {
			if ( ! cfg.endpoint ) {
				cache = [];
				cargado = true;
			}
			return;
		}

		cargando = true;

		fetch( cfg.endpoint, { credentials: 'same-origin' } )
			.then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( 'Respuesta no OK' );
				}
				return res.json();
			} )
			.then( function ( data ) {
				cache = Array.isArray( data ) ? data : [];
			} )
			.catch( function () {
				// Fallback robusto: nunca rompe la interfaz.
				cache = [];
			} )
			.then( function () {
				cargado = true;
				cargando = false;
				// Si el usuario ya escribió algo mientras cargaba, refrescar.
				if ( overlay && ! overlay.hidden ) {
					filtrar( input.value );
				}
			} );
	}

	/* ---------------------------------------------------------------------
	 * Render y filtrado
	 * ------------------------------------------------------------------ */

	/**
	 * Pinta en "contenedor" un fragmento de contexto alrededor de la primera
	 * aparición de "q" dentro de "texto", con elipsis a los lados y la palabra
	 * resaltada. Devuelve true si encontró la palabra; false si no (en cuyo caso
	 * no se añade nada).
	 *
	 * Nota: el índice se calcula sobre el texto normalizado (sin tildes), que
	 * conserva la misma longitud y posiciones que el original al usar formas
	 * precompuestas, por lo que el recorte sobre el texto original es correcto.
	 */
	function pintarFragmento( contenedor, texto, q ) {
		if ( ! texto || ! q ) {
			return false;
		}

		var norm = normalizar( texto );
		var idx = norm.indexOf( q );
		if ( idx === -1 ) {
			return false;
		}

		var ctxAntes = 45;   // caracteres de contexto antes de la palabra
		var ctxDespues = 95; // caracteres de contexto después
		var ini = Math.max( 0, idx - ctxAntes );
		var fin = Math.min( texto.length, idx + q.length + ctxDespues );

		// Ajusta los cortes a límites de palabra para no partir palabras.
		if ( ini > 0 ) {
			var sp = texto.indexOf( ' ', ini );
			if ( sp !== -1 && sp < idx ) {
				ini = sp + 1;
			}
		}
		if ( fin < texto.length ) {
			var sp2 = texto.lastIndexOf( ' ', fin );
			if ( sp2 !== -1 && sp2 > idx + q.length ) {
				fin = sp2;
			}
		}

		var antes = ( ini > 0 ? '… ' : '' ) + texto.substring( ini, idx );
		var coincidencia = texto.substr( idx, q.length );
		var despues = texto.substring( idx + q.length, fin ) + ( fin < texto.length ? ' …' : '' );

		// Se construye con nodos de texto + <mark> (sin innerHTML) para evitar
		// cualquier inyección de HTML desde el contenido.
		contenedor.appendChild( document.createTextNode( antes ) );

		var marca = document.createElement( 'mark' );
		marca.className = 'sj-buscador-hl';
		marca.textContent = coincidencia;
		contenedor.appendChild( marca );

		contenedor.appendChild( document.createTextNode( despues ) );

		return true;
	}

	function mostrarEstado( texto ) {
		lista.innerHTML = '';
		estado.textContent = texto;
		estado.hidden = false;
		indiceActivo = -1;
	}

	function filtrar( termino ) {
		var q = normalizar( termino ).trim();

		// Sin texto: estado inicial.
		if ( '' === q ) {
			mostrarEstado( textos.vacio || 'Empieza a escribir para buscar servicios…' );
			return;
		}

		// Datos aún no listos: mensaje neutro (la carga refrescará al terminar).
		if ( ! cargado ) {
			mostrarEstado( textos.vacio || 'Empieza a escribir para buscar servicios…' );
			return;
		}

		var fuente = Array.isArray( cache ) ? cache : [];

		var resultados = fuente.filter( function ( item ) {
			// Busca sobre el texto completo (campo "search", que incluye el
			// contenido de Bricks); si no existe, recurre a título + extracto.
			var heno = item.search
				? normalizar( item.search )
				: normalizar( item.title ) + ' ' + normalizar( item.excerpt );
			return heno.indexOf( q ) !== -1;
		} );

		if ( ! resultados.length ) {
			mostrarEstado( textos.sinResultados || 'No se ha encontrado ningún servicio.' );
			return;
		}

		// Pintar resultados.
		estado.hidden = true;
		lista.innerHTML = '';
		indiceActivo = -1;

		resultados.forEach( function ( item, i ) {
			var li = document.createElement( 'li' );
			li.className = 'sj-buscador-item';
			li.setAttribute( 'role', 'option' );
			li.setAttribute( 'data-url', item.url || '' );
			li.id = 'sj-buscador-op-' + i;
			li.tabIndex = -1;

			var titulo = document.createElement( 'span' );
			titulo.className = 'sj-buscador-item-titulo';
			titulo.textContent = item.title || '';
			li.appendChild( titulo );

			// Descripción = fragmento de contexto alrededor de la palabra buscada,
			// con elipsis y el término resaltado. Si la coincidencia es solo en el
			// título (no hay contexto en el texto), no se muestra nada.
			var fuenteTexto = item.search || item.excerpt || '';
			var desc = document.createElement( 'span' );
			desc.className = 'sj-buscador-item-desc';
			if ( pintarFragmento( desc, fuenteTexto, q ) ) {
				li.appendChild( desc );
			}

			li.addEventListener( 'click', function () {
				navegar( li.getAttribute( 'data-url' ) );
			} );

			lista.appendChild( li );
		} );
	}

	// Navega a una URL del propio sitio.
	function navegar( url ) {
		if ( ! url ) {
			return;
		}
		window.location.href = url;
	}

	/* ---------------------------------------------------------------------
	 * Navegación por teclado dentro de la lista
	 * ------------------------------------------------------------------ */
	function moverSeleccion( delta ) {
		var items = lista.querySelectorAll( '.sj-buscador-item' );
		if ( ! items.length ) {
			return;
		}

		if ( indiceActivo >= 0 && items[ indiceActivo ] ) {
			items[ indiceActivo ].classList.remove( 'is-active' );
		}

		indiceActivo += delta;
		if ( indiceActivo < 0 ) {
			indiceActivo = items.length - 1;
		} else if ( indiceActivo >= items.length ) {
			indiceActivo = 0;
		}

		var activo = items[ indiceActivo ];
		activo.classList.add( 'is-active' );
		activo.scrollIntoView( { block: 'nearest' } );
		input.setAttribute( 'aria-activedescendant', activo.id );
	}

	/* ---------------------------------------------------------------------
	 * Abrir / cerrar modal
	 * ------------------------------------------------------------------ */
	function abrir( disparador ) {
		ultimoDisparador = disparador || null;
		overlay.hidden = false;
		// Forzar reflow para que la transición de opacidad se aplique.
		void overlay.offsetWidth;
		overlay.classList.add( 'is-open' );
		document.documentElement.style.overflow = 'hidden';

		input.value = '';
		mostrarEstado( textos.vacio || 'Empieza a escribir para buscar servicios…' );

		// Carga perezosa en el primer foco.
		cargarServicios();

		input.focus();
	}

	function cerrar() {
		overlay.classList.remove( 'is-open' );
		document.documentElement.style.overflow = '';
		// Espera la transición antes de ocultar del todo.
		window.setTimeout( function () {
			overlay.hidden = true;
		}, 180 );

		if ( ultimoDisparador && typeof ultimoDisparador.focus === 'function' ) {
			ultimoDisparador.focus();
		}
		ultimoDisparador = null;
	}

	/* ---------------------------------------------------------------------
	 * Eventos de teclado del modal
	 * ------------------------------------------------------------------ */
	function onKeydown( e ) {
		if ( overlay.hidden ) {
			return;
		}

		switch ( e.key ) {
			case 'Escape':
				e.preventDefault();
				cerrar();
				break;

			case 'ArrowDown':
				e.preventDefault();
				moverSeleccion( 1 );
				break;

			case 'ArrowUp':
				e.preventDefault();
				moverSeleccion( -1 );
				break;

			case 'Enter':
				var items = lista.querySelectorAll( '.sj-buscador-item' );
				if ( indiceActivo >= 0 && items[ indiceActivo ] ) {
					e.preventDefault();
					navegar( items[ indiceActivo ].getAttribute( 'data-url' ) );
				}
				break;

			case 'Tab':
				// Focus trap: mantener el foco dentro del modal.
				var foco = elementosEnfocables();
				if ( ! foco.length ) {
					break;
				}
				var primero = foco[ 0 ];
				var ultimo = foco[ foco.length - 1 ];

				if ( e.shiftKey && document.activeElement === primero ) {
					e.preventDefault();
					ultimo.focus();
				} else if ( ! e.shiftKey && document.activeElement === ultimo ) {
					e.preventDefault();
					primero.focus();
				}
				break;
		}
	}

	/* ---------------------------------------------------------------------
	 * Inyección automática de la lupa en el header (opcional)
	 * ------------------------------------------------------------------ */
	function inyectarLupaAuto() {
		var contenedorAuto = document.querySelector( '[data-sj-auto="1"]' );
		if ( ! contenedorAuto ) {
			return;
		}

		// Selectores habituales del contenedor de iconos en Bricks/WooCommerce.
		var selectores = [
			'.bricks-woocommerce-cart',
			'.header-cart',
			'.wc-block-mini-cart',
			'li.menu-item-cart',
			'header .cart',
			'header [class*="cart"]',
			'header [class*="account"]'
		];

		var destino = null;
		for ( var i = 0; i < selectores.length; i++ ) {
			var hit = document.querySelector( selectores[ i ] );
			if ( hit && hit.parentNode ) {
				destino = hit;
				break;
			}
		}

		contenedorAuto.hidden = false;

		if ( destino && destino.parentNode ) {
			// Colocar la lupa justo antes del icono encontrado.
			destino.parentNode.insertBefore( contenedorAuto, destino );
		} else {
			// Fallback: lupa fija arriba a la derecha.
			contenedorAuto.classList.add( 'sj-buscador-auto--fixed' );
		}
	}

	/* ---------------------------------------------------------------------
	 * Inicialización
	 * ------------------------------------------------------------------ */
	function init() {
		overlay = document.getElementById( 'sj-buscador-overlay' );
		if ( ! overlay ) {
			return;
		}

		card = overlay.querySelector( '.sj-buscador-card' );
		input = document.getElementById( 'sj-buscador-input' );
		lista = document.getElementById( 'sj-buscador-resultados' );
		estado = document.getElementById( 'sj-buscador-estado' );
		btnCerrar = overlay.querySelector( '.sj-buscador-cerrar' );

		if ( ! card || ! input || ! lista || ! estado ) {
			return;
		}

		// Inyección automática (si está activada en ajustes).
		if ( cfg.inyeccionAuto ) {
			inyectarLupaAuto();
		}

		// Abrir el modal al pulsar cualquier lupa (delegación de eventos).
		document.addEventListener( 'click', function ( e ) {
			var lupa = e.target.closest ? e.target.closest( '.sj-buscador-lupa' ) : null;
			if ( lupa ) {
				e.preventDefault();
				abrir( lupa );
			}
		} );

		// Cerrar con el botón ✕.
		if ( btnCerrar ) {
			btnCerrar.addEventListener( 'click', cerrar );
		}

		// Cerrar al hacer clic fuera de la tarjeta.
		overlay.addEventListener( 'mousedown', function ( e ) {
			if ( e.target === overlay ) {
				cerrar();
			}
		} );

		// Filtrar al teclear.
		input.addEventListener( 'input', function () {
			filtrar( input.value );
		} );

		// Asegurar la carga también en el primer focus del input.
		input.addEventListener( 'focus', cargarServicios, { once: false } );

		// Teclado global mientras el modal está abierto.
		document.addEventListener( 'keydown', onKeydown );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
