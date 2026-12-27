<?php
/**
 * Ausgabe auf der Website: Shortcodes, Hinweisleiste, Anruf-Knopf, strukturierte Daten.
 *
 * Alles Zeitabhängige („jetzt geöffnet“, Hinweis sichtbar, Knopf nur während der Öffnungszeiten)
 * entscheidet das Skript im Browser. Die Seite kann deshalb zwischengespeichert werden.
 *
 * Erweiterungspunkte:
 *  - Filter chili_lokal_button_actions   (Einträge des Anruf-Knopfs)
 *  - Filter chili_lokal_schema           (strukturierte Daten eines Standorts)
 *  - Filter chili_lokal_schema_locations (Standorte, für die strukturierte Daten ausgegeben werden)
 *  - Filter chili_lokal_bar_enabled      (Leiste an/aus)
 */

namespace Chili\Lokal;

defined( 'ABSPATH' ) || exit;

class Front {

	/** Standorte, deren Daten das Skript auf dieser Seite braucht. */
	private static $used = array();

	private static $data_printed = false;

	public static function boot() {
		add_shortcode( 'chili_lokal_zeiten', array( __CLASS__, 'sc_zeiten' ) );
		add_shortcode( 'chili_lokal_status', array( __CLASS__, 'sc_status' ) );
		add_shortcode( 'chili_lokal_abwesenheit', array( __CLASS__, 'sc_abwesenheit' ) );
		add_shortcode( 'chili_lokal_kontakt', array( __CLASS__, 'sc_kontakt' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_schema' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
	}

	/* ------------------------------------------------------------------ Dateien */

	public static function register_assets() {
		if ( ! wp_script_is( 'chili-lokal', 'registered' ) ) {
			wp_register_script( 'chili-lokal', CHILI_LOKAL_URL . 'assets/lokal.js', array( 'wp-i18n' ), CHILI_LOKAL_VERSION, true );
			wp_set_script_translations( 'chili-lokal', 'chili-lokal' );
			wp_register_style( 'chili-lokal', CHILI_LOKAL_URL . 'assets/lokal.css', array(), CHILI_LOKAL_VERSION );
			$s   = Store::settings();
			$d   = Store::setting_defaults();
			$bar = Store::color( $s['bar_bg'], $d['bar_bg'] );
			$btn = Store::color( $s['btn_color'], $d['btn_color'] );
			wp_add_inline_style(
				'chili-lokal',
				'.chili-lokal-bar{--clbar:' . sanitize_hex_color( $bar ) . ';--clbarf:' . sanitize_hex_color( Store::contrast( $bar ) ) . '}'
				. '.chili-lokal-btn{--clb:' . sanitize_hex_color( $btn ) . ';--clf:' . sanitize_hex_color( Store::contrast( $btn ) ) . '}'
			);
		}
	}

	public static function enqueue() {
		self::register_assets();
		$s = Store::settings();
		if ( $s['bar_on'] || $s['btn_on'] ) {
			wp_enqueue_style( 'chili-lokal' );
			return;
		}
		$post = get_post();
		if ( is_singular() && $post && false !== strpos( (string) $post->post_content, '[chili_lokal_' ) ) {
			wp_enqueue_style( 'chili-lokal' );
		}
	}

	/** Skript und Stil anfordern und den Standort für die Datenausgabe vormerken. */
	private static function need( $loc_id = '' ) {
		self::register_assets();
		wp_enqueue_script( 'chili-lokal' );
		wp_enqueue_style( 'chili-lokal' );
		if ( '' !== $loc_id ) {
			self::$used[ $loc_id ] = true;
		}
	}

	/** Daten für das Skript. */
	public static function script_data() {
		$locs = array();
		foreach ( array_keys( self::$used ) as $id ) {
			$loc = Store::location( $id );
			if ( $loc ) {
				$locs[ $id ] = Store::public_location( $loc );
			}
		}
		return array(
			'zone' => Store::zone(),
			'locs' => (object) $locs,
		);
	}

	/* --------------------------------------------------------------- Shortcodes */

	private static function loc_from_atts( $atts ) {
		$id = isset( $atts['standort'] ) && '' !== $atts['standort'] ? sanitize_key( $atts['standort'] ) : 'main';
		return Store::location( $id );
	}

	private static function yes( $value ) {
		return in_array( strtolower( (string) $value ), array( 'ja', '1', 'yes', 'true', 'an' ), true );
	}

	public static function status_html( $loc_id, $tag = 'p' ) {
		$tag = 'span' === $tag ? 'span' : 'p';
		return '<' . $tag . ' class="chili-lokal-status" data-chili-lokal-status="' . esc_attr( $loc_id ) . '" role="status"></' . $tag . '>';
	}

	/** [chili_lokal_status] – „Jetzt geöffnet · schließt um 18:00 Uhr“ */
	public static function sc_status( $atts ) {
		$atts = shortcode_atts( array( 'standort' => 'main' ), $atts, 'chili_lokal_status' );
		$loc  = self::loc_from_atts( $atts );
		if ( ! $loc ) {
			return '';
		}
		self::need( $loc['id'] );
		return '<span class="chili-lokal chili-lokal-inline">' . self::status_html( $loc['id'], 'span' ) . '</span>';
	}

	/** [chili_lokal_zeiten] – Tabelle der Öffnungszeiten */
	public static function sc_zeiten( $atts ) {
		$atts = shortcode_atts(
			array(
				'standort'   => 'main',
				'titel'      => '',
				'status'     => 'ja',
				'sondertage' => 'ja',
			),
			$atts,
			'chili_lokal_zeiten'
		);
		$loc  = self::loc_from_atts( $atts );
		if ( ! $loc ) {
			return '';
		}
		self::need( $loc['id'] );

		$h = '<div class="chili-lokal chili-lokal-zeiten">';
		if ( '' !== $atts['titel'] ) {
			$h .= '<p class="chili-lokal-title">' . esc_html( $atts['titel'] ) . '</p>';
		}
		if ( self::yes( $atts['status'] ) ) {
			$h .= self::status_html( $loc['id'] );
		}
		$h .= '<table class="chili-lokal-table"><caption class="chili-lokal-sr">' . esc_html( '' !== $loc['name'] ? sprintf( /* translators: %s: name of the business */ __( 'Opening hours %s', 'chili-lokal' ), $loc['name'] ) : __( 'Opening hours', 'chili-lokal' ) ) . '</caption><tbody>';
		foreach ( Store::days() as $d => $name ) {
			$h .= '<tr data-chili-lokal-day="' . (int) $d . '"><th scope="row">' . esc_html( $name ) . '</th><td>' . nl2br( esc_html( Store::slots_text( $loc['hours'][ $d ], "\n" ) ) ) . '</td></tr>';
		}
		$h .= '</tbody></table>';

		if ( self::yes( $atts['sondertage'] ) ) {
			$special = Store::upcoming_special( $loc, 60 );
			if ( $special ) {
				$h    .= '<div class="chili-lokal-special" data-chili-lokal-group><p class="chili-lokal-subtitle">' . esc_html__( 'Special days', 'chili-lokal' ) . '</p><ul>';
				foreach ( $special as $s ) {
					$label = Store::fmt_date( $s['date'], true ) . ( '' !== $s['label'] ? ' (' . $s['label'] . ')' : '' );
					$h    .= '<li data-chili-lokal-bis="' . esc_attr( $s['date'] . 'T23:59' ) . '"><span>' . esc_html( $label ) . ':</span> ' . esc_html( Store::slots_text( $s['slots'] ) ) . '</li>';
				}
				$h .= '</ul></div>';
			}
		}
		return $h . '</div>';
	}

	/** Ein Hinweis als HTML (für Shortcode und Leiste). */
	private static function notice_html( array $item, $tag, $all = false ) {
		$h = '<' . $tag . ' class="chili-lokal-notice chili-lokal-notice--' . esc_attr( sanitize_key( $item['art'] ) ) . '" data-chili-lokal-von="' . esc_attr( $all ? '' : $item['von'] ) . '" data-chili-lokal-bis="' . esc_attr( $item['bis'] ) . '">';
		$h .= '<strong class="chili-lokal-notice__title">' . esc_html( $item['titel'] ) . '</strong>';
		if ( '' !== $item['text'] ) {
			$h .= ' <span class="chili-lokal-notice__text">' . nl2br( esc_html( $item['text'] ) ) . '</span>';
		}
		if ( '' !== $item['vertretung_html'] ) {
			$h .= ' <span class="chili-lokal-notice__sub">' . wp_kses(
				$item['vertretung_html'],
				array(
					'a'      => array(
						'href' => true,
						'rel'  => true,
					),
					'strong' => array(),
					'br'     => array(),
				)
			) . '</span>';
		}
		if ( ! empty( $item['link'] ) ) {
			$h .= ' <a class="chili-lokal-notice__link" href="' . esc_url( $item['link'] ) . '">' . esc_html__( 'Learn more', 'chili-lokal' ) . '</a>';
		}
		return $h . '</' . $tag . '>';
	}

	/** [chili_lokal_abwesenheit] – aktuelle und angekündigte Abwesenheiten */
	public static function sc_abwesenheit( $atts ) {
		$atts  = shortcode_atts(
			array(
				'standort' => '',
				'alle'     => 'nein',
				'leer'     => '',
			),
			$atts,
			'chili_lokal_abwesenheit'
		);
		$only  = '' !== $atts['standort'] ? sanitize_key( $atts['standort'] ) : '';
		$items = Store::notice_items( $only );
		if ( ! $items && '' === $atts['leer'] ) {
			return '';
		}
		self::need( 'main' );
		$h = '<div class="chili-lokal chili-lokal-notices" data-chili-lokal-group>';
		foreach ( $items as $item ) {
			$h .= self::notice_html( $item, 'div', self::yes( $atts['alle'] ) );
		}
		if ( '' !== $atts['leer'] ) {
			$h .= '<p class="chili-lokal-leer" data-chili-lokal-leer' . ( $items ? ' hidden' : '' ) . '>' . esc_html( $atts['leer'] ) . '</p>';
		}
		return $h . '</div>';
	}

	/** [chili_lokal_kontakt] – Stammdaten mit Links */
	public static function sc_kontakt( $atts ) {
		$atts = shortcode_atts(
			array(
				'standort' => 'main',
				'status'   => 'nein',
				'route'    => 'ja',
			),
			$atts,
			'chili_lokal_kontakt'
		);
		$loc  = self::loc_from_atts( $atts );
		if ( ! $loc ) {
			return '';
		}
		self::need( self::yes( $atts['status'] ) ? $loc['id'] : '' );
		return self::contact_html( $loc, self::yes( $atts['status'] ), self::yes( $atts['route'] ) );
	}

	public static function contact_html( array $loc, $status = false, $route = true ) {
		$h = '<div class="chili-lokal chili-lokal-kontakt">';
		if ( '' !== $loc['name'] ) {
			$h .= '<p class="chili-lokal-title">' . esc_html( $loc['name'] ) . '</p>';
		}
		if ( $status ) {
			$h .= self::status_html( $loc['id'] );
		}
		$h   .= '<address>';
		$rows = array();
		if ( '' !== $loc['street'] ) {
			$rows[] = esc_html( $loc['street'] );
		}
		if ( '' !== trim( $loc['zip'] . $loc['city'] ) ) {
			$rows[] = esc_html( trim( $loc['zip'] . ' ' . $loc['city'] ) );
		}
		if ( '' !== $loc['phone'] ) {
			$rows[] = esc_html__( 'Phone:', 'chili-lokal' ) . ' <a href="' . esc_url( Store::tel_link( $loc['phone'] ) ) . '">' . esc_html( $loc['phone'] ) . '</a>';
		}
		if ( '' !== $loc['email'] ) {
			$rows[] = esc_html__( 'Email:', 'chili-lokal' ) . ' <a href="' . esc_url( 'mailto:' . $loc['email'] ) . '">' . esc_html( $loc['email'] ) . '</a>';
		}
		$link = $route ? Store::route_link( $loc ) : '';
		if ( '' !== $link ) {
			$rows[] = '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plan route', 'chili-lokal' ) . '<span class="chili-lokal-sr"> ' . esc_html__( '(opens a map service in a new window)', 'chili-lokal' ) . '</span></a>';
		}
		return $h . implode( '<br>', $rows ) . '</address></div>';
	}

	/* ------------------------------------------------------------- Hinweisleiste */

	public static function bar_html() {
		$s = Store::settings();
		/**
		 * Hinweisleiste ein- oder ausschalten.
		 *
		 * @param bool $on Leiste anzeigen?
		 */
		if ( ! apply_filters( 'chili_lokal_bar_enabled', (bool) $s['bar_on'] ) ) {
			return '';
		}
		$items = Store::notice_items();
		if ( ! $items ) {
			return '';
		}
		$h  = '<div class="chili-lokal chili-lokal-bar" role="region" aria-label="' . esc_attr__( 'Current notice', 'chili-lokal' ) . '" data-chili-lokal-group hidden><div class="chili-lokal-bar__in">';
		foreach ( $items as $item ) {
			$h .= self::notice_html( $item, 'p' );
		}
		$h .= '</div>';
		if ( $s['bar_close'] ) {
			$h .= '<button type="button" class="chili-lokal-bar__close" data-chili-lokal-close aria-label="' . esc_attr__( 'Close notice', 'chili-lokal' ) . '"><span aria-hidden="true">×</span></button>';
		}
		return $h . '</div>';
	}

	/* --------------------------------------------------------------- Anruf-Knopf */

	public static function icon( $name ) {
		$paths = array(
			'tel'      => '<path d="M6.6 2.5h3l1.6 4.3-2.1 1.5a12.5 12.5 0 0 0 6.6 6.6l1.5-2.1 4.3 1.6v3a2.1 2.1 0 0 1-2.3 2.1C10.6 19 5 13.4 4.5 4.8A2.1 2.1 0 0 1 6.6 2.5z"/>',
			'mail'     => '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="m3.5 7 8.5 6.5L20.5 7"/>',
			'route'    => '<path d="M12 21.5s7-6.3 7-12a7 7 0 1 0-14 0c0 5.7 7 12 7 12z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'whatsapp' => '<path d="M4 20.5 5.3 16A8.5 8.5 0 1 1 8.5 19.2L4 20.5z"/><path d="M9 9.5h6M9 13h4"/>',
			'kontakt'  => '<path d="M4 20.5 5.3 16A8.5 8.5 0 1 1 8.5 19.2L4 20.5z"/>',
			'link'     => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		);
		$p     = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['kontakt'];
		return '<svg class="chili-lokal-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
	}

	/**
	 * Einträge des Knopfs.
	 *
	 * Jeder Eintrag: kind (Kennung), icon, label, sub (kleine Zeile), href, ext (neues Fenster),
	 * open_loc (nur zeigen, wenn dieser Standort geöffnet ist; leer = immer).
	 */
	public static function button_actions() {
		$s       = Store::settings();
		$loc     = Store::location( 'main' );
		$actions = array();
		if ( $s['btn_tel'] && '' !== $loc['phone'] ) {
			$actions[] = array(
				'kind'  => 'tel',
				'icon'  => 'tel',
				'label' => __( 'Call', 'chili-lokal' ),
				'sub'   => $loc['phone'],
				'href'  => Store::tel_link( $loc['phone'] ),
			);
		}
		if ( $s['btn_wa'] && '' !== $loc['whatsapp'] ) {
			$actions[] = array(
				'kind'  => 'whatsapp',
				'icon'  => 'whatsapp',
				'label' => __( 'WhatsApp', 'chili-lokal' ),
				'sub'   => __( 'Send a message', 'chili-lokal' ),
				'href'  => Store::whatsapp_link( $loc['whatsapp'], $loc['country'] ),
				'ext'   => 1,
			);
		}
		if ( $s['btn_mail'] && '' !== $loc['email'] ) {
			$actions[] = array(
				'kind'  => 'mail',
				'icon'  => 'mail',
				'label' => __( 'Email', 'chili-lokal' ),
				'sub'   => $loc['email'],
				'href'  => 'mailto:' . $loc['email'],
			);
		}
		if ( $s['btn_route'] && '' !== Store::route_link( $loc ) ) {
			$actions[] = array(
				'kind'  => 'route',
				'icon'  => 'route',
				'label' => __( 'Route', 'chili-lokal' ),
				'sub'   => Store::address_line( $loc ),
				'href'  => Store::route_link( $loc ),
				'ext'   => 1,
			);
		}
		/**
		 * Einträge des Anruf-Knopfs ändern (Pro-Add-on: mehrere Kontakte).
		 *
		 * @param array $actions  Einträge.
		 * @param array $settings Einstellungen.
		 */
		$actions = (array) apply_filters( 'chili_lokal_button_actions', $actions, $s );
		$clean   = array();
		foreach ( $actions as $a ) {
			if ( ! is_array( $a ) || empty( $a['href'] ) || empty( $a['label'] ) ) {
				continue;
			}
			$clean[] = array(
				'kind'     => sanitize_key( isset( $a['kind'] ) ? $a['kind'] : 'link' ),
				'icon'     => sanitize_key( isset( $a['icon'] ) ? $a['icon'] : 'link' ),
				'label'    => (string) $a['label'],
				'sub'      => isset( $a['sub'] ) ? (string) $a['sub'] : '',
				'href'     => (string) $a['href'],
				'ext'      => ! empty( $a['ext'] ),
				'open_loc' => isset( $a['open_loc'] ) ? sanitize_key( $a['open_loc'] ) : '',
			);
		}
		return $clean;
	}

	private static function action_link( array $a, $class, $with_sub ) {
		$attr = '';
		if ( $a['ext'] ) {
			$attr .= ' target="_blank" rel="noopener noreferrer"';
		}
		if ( '' !== $a['open_loc'] ) {
			$attr .= ' data-chili-lokal-open="' . esc_attr( $a['open_loc'] ) . '" hidden';
			self::$used[ $a['open_loc'] ] = true;
		}
		$aria = $a['label'] . ( '' !== $a['sub'] ? ': ' . $a['sub'] : '' );
		$h    = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $a['href'], array( 'tel', 'mailto', 'http', 'https', 'sms' ) ) . '" data-kind="' . esc_attr( $a['kind'] ) . '" aria-label="' . esc_attr( $aria ) . '"' . $attr . '>' . self::icon( $a['icon'] );
		$h   .= '<span class="chili-lokal-btn__text"><span class="chili-lokal-btn__label">' . esc_html( $a['label'] ) . '</span>';
		if ( $with_sub && '' !== $a['sub'] ) {
			$h .= '<small>' . esc_html( $a['sub'] ) . '</small>';
		}
		return $h . '</span></a>';
	}

	public static function button_html() {
		$s = Store::settings();
		if ( ! $s['btn_on'] ) {
			return '';
		}
		$actions = self::button_actions();
		if ( ! $actions ) {
			return '';
		}
		$class = 'chili-lokal chili-lokal-btn chili-lokal-btn--' . $s['btn_style'] . ' chili-lokal-btn--' . $s['btn_pos'] . ' chili-lokal-btn--' . $s['btn_show'];
		$attr  = '';
		if ( $s['btn_open_only'] ) {
			$attr                 = ' data-chili-lokal-open="main" hidden';
			self::$used['main'] = true;
		}
		$h  = '<div class="' . esc_attr( $class ) . '"' . $attr . '>';
		if ( 'leiste' === $s['btn_style'] ) {
			$h .= '<nav class="chili-lokal-btn__bar" aria-label="' . esc_attr( $s['btn_label'] ) . '">';
			foreach ( array_slice( $actions, 0, 5 ) as $a ) {
				$h .= self::action_link( $a, 'chili-lokal-btn__item', false );
			}
			$h .= '</nav>';
		} elseif ( 1 === count( $actions ) ) {
			$h .= self::action_link( $actions[0], 'chili-lokal-btn__main', false );
		} else {
			$h .= '<details class="chili-lokal-btn__menu"><summary class="chili-lokal-btn__main">' . self::icon( $actions[0]['icon'] ) . '<span class="chili-lokal-btn__text"><span class="chili-lokal-btn__label">' . esc_html( $s['btn_label'] ) . '</span></span></summary><ul>';
			foreach ( $actions as $a ) {
				$h .= '<li>' . self::action_link( $a, 'chili-lokal-btn__entry', true ) . '</li>';
			}
			$h .= '</ul></details>';
		}
		return $h . '</div>';
	}

	/* -------------------------------------------------------------------- Fußbereich */

	public static function footer() {
		if ( is_admin() ) {
			return;
		}
		$bar = self::bar_html();
		$btn = self::button_html();
		if ( '' !== $bar || '' !== $btn ) {
			self::need( '' );
			echo wp_kses( $bar . $btn, self::footer_tags() );
		}
		self::print_data();
	}

	/** HTML allowed in the notice bar and the call button. */
	private static function footer_tags() {
		$common = array(
			'class'      => true,
			'hidden'     => true,
			'role'       => true,
			'aria-label' => true,
			'data-*'     => true,
		);
		return array(
			'div'     => $common,
			'p'       => $common,
			'span'    => $common + array( 'aria-hidden' => true ),
			'nav'     => $common,
			'details' => $common,
			'summary' => $common,
			'ul'      => $common,
			'li'      => $common,
			'strong'  => $common,
			'small'   => $common,
			'br'      => array(),
			'button'  => $common + array( 'type' => true ),
			'a'       => $common + array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'svg'     => array(
				'class'           => true,
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'    => array( 'd' => true ),
			'rect'    => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
			'circle'  => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
		);
	}

	/** Daten an das Skript hängen (einmal je Seite). */
	public static function print_data() {
		if ( self::$data_printed || ! wp_script_is( 'chili-lokal', 'enqueued' ) ) {
			return;
		}
		self::$data_printed = true;
		if ( ! self::$used ) {
			self::$used['main'] = true;
		}
		wp_add_inline_script( 'chili-lokal', 'window.chiliLokalData=' . wp_json_encode( self::script_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/* ----------------------------------------------------------- Strukturierte Daten */

	public static function schema( array $loc ) {
		$map  = array(
			1 => 'Monday',
			2 => 'Tuesday',
			3 => 'Wednesday',
			4 => 'Thursday',
			5 => 'Friday',
			6 => 'Saturday',
			7 => 'Sunday',
		);
		$abbr = array(
			1 => 'Mo',
			2 => 'Tu',
			3 => 'We',
			4 => 'Th',
			5 => 'Fr',
			6 => 'Sa',
			7 => 'Su',
		);
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => $loc['type'],
			'name'     => $loc['name'],
			'url'      => home_url( '/' ),
		);
		if ( '' !== $loc['phone'] ) {
			$data['telephone'] = $loc['phone'];
		}
		if ( '' !== $loc['email'] ) {
			$data['email'] = $loc['email'];
		}
		if ( '' !== Store::address_line( $loc ) ) {
			$data['address'] = array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $loc['street'],
					'postalCode'      => $loc['zip'],
					'addressLocality' => $loc['city'],
					'addressCountry'  => $loc['country'],
				)
			);
		}
		$spec  = array();
		$plain = array();
		foreach ( $loc['hours'] as $d => $slots ) {
			foreach ( $slots as $slot ) {
				$closes  = '00:00' === $slot[1] ? '23:59' : $slot[1];
				$spec[]  = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => 'https://schema.org/' . $map[ $d ],
					'opens'     => $slot[0],
					'closes'    => $closes,
				);
				$plain[] = $abbr[ $d ] . ' ' . $slot[0] . '-' . $closes;
			}
		}
		if ( $spec ) {
			$data['openingHoursSpecification'] = $spec;
			$data['openingHours']              = $plain;
		}
		$extra = array();
		foreach ( Store::upcoming_special( $loc, 365 ) as $s ) {
			if ( ! $s['slots'] ) {
				$extra[] = array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => $s['date'],
					'validThrough' => $s['date'],
					'opens'        => '00:00',
					'closes'       => '00:00',
				);
				continue;
			}
			foreach ( $s['slots'] as $slot ) {
				$extra[] = array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => $s['date'],
					'validThrough' => $s['date'],
					'opens'        => $slot[0],
					'closes'       => '00:00' === $slot[1] ? '23:59' : $slot[1],
				);
			}
		}
		$today = Store::today();
		foreach ( $loc['absences'] as $a ) {
			if ( empty( $a['closed'] ) || $a['to'] < $today ) {
				continue;
			}
			$extra[] = array(
				'@type'        => 'OpeningHoursSpecification',
				'validFrom'    => $a['from'],
				'validThrough' => $a['to'],
				'opens'        => '00:00',
				'closes'       => '00:00',
			);
		}
		if ( $extra ) {
			$data['specialOpeningHoursSpecification'] = $extra;
		}
		/**
		 * Strukturierte Daten eines Standorts ändern.
		 *
		 * @param array $data Daten (schema.org).
		 * @param array $loc  Standort.
		 */
		return (array) apply_filters( 'chili_lokal_schema', $data, $loc );
	}

	public static function print_schema() {
		$s = Store::settings();
		if ( 'aus' === $s['schema'] || ( 'front' === $s['schema'] && ! is_front_page() ) ) {
			return;
		}
		/**
		 * Standorte, für die strukturierte Daten ausgegeben werden.
		 *
		 * @param array $ids Standort-Kennungen.
		 */
		$ids = (array) apply_filters( 'chili_lokal_schema_locations', array( 'main' ) );
		foreach ( $ids as $id ) {
			$loc = Store::location( $id );
			if ( ! $loc || '' === $loc['name'] ) {
				continue;
			}
			wp_print_inline_script_tag(
				(string) wp_json_encode( self::schema( $loc ), JSON_HEX_TAG | JSON_HEX_AMP ),
				array( 'type' => 'application/ld+json' )
			);
		}
	}
}
