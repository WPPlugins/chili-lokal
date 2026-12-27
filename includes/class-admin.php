<?php
/**
 * Backend-Oberfläche.
 *
 * Erweiterungspunkte für das Pro-Add-on:
 *  - Filter chili_lokal_tabs            (Reiter ergänzen; Inhalt über Action chili_lokal_tab_{slug})
 *  - Filter chili_lokal_has_pro         (blendet Pro-Hinweise aus)
 *  - Filter chili_lokal_can_edit        (Bearbeiten eines Standorts oder Bildschirms erlauben)
 *  - Action chili_lokal_zeiten_tools    (Werkzeuge im Reiter „Öffnungszeiten“)
 *  - Action chili_lokal_abwesenheit_after, chili_lokal_knopf_after, chili_lokal_bildschirm_after
 *  - Action chili_lokal_slide_fields    (zusätzliche Felder im Folien-Formular)
 *  - Filter chili_lokal_slide_row_info  (Zusatzangabe in der Folienliste)
 */

namespace Chili\Lokal;

defined( 'ABSPATH' ) || exit;

class Admin {

	const SLUG = 'chili-lokal';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'stamm', 'zeiten', 'abs', 'del_abs', 'clean_abs', 'bar', 'knopf', 'screen', 'slide', 'del_slide', 'move_slide', 'token' ) as $action ) {
			add_action( 'admin_post_chili_lokal_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function menu() {
		add_menu_page( 'Chili Lokal', 'Chili Lokal', 'manage_options', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-store', 58 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'chili-lokal-admin', CHILI_LOKAL_URL . 'assets/admin.css', array(), CHILI_LOKAL_VERSION );
		wp_enqueue_script( 'chili-lokal-admin', CHILI_LOKAL_URL . 'assets/admin.js', array( 'wp-i18n' ), CHILI_LOKAL_VERSION, true );
		wp_set_script_translations( 'chili-lokal-admin', 'chili-lokal' );
		if ( isset( $_GET['tab'] ) && 'bildschirm' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection, no data is changed.
			wp_enqueue_media();
		}
	}

	/* ---------------------------------------------------------------- Hilfsfunktionen */

	public static function url( array $args = array() ) {
		foreach ( array( 'standort', 'schirm' ) as $key ) {
			if ( isset( $args[ $key ] ) && 'main' === $args[ $key ] ) {
				unset( $args[ $key ] );
			}
		}
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function flash( $ok, $msg ) {
		set_transient( 'chili_lokal_msg_' . get_current_user_id(), array( 'ok' => (bool) $ok, 'msg' => (string) $msg ), 120 );
	}

	private static function notices() {
		$key = 'chili_lokal_msg_' . get_current_user_id();
		$m   = get_transient( $key );
		if ( is_array( $m ) ) {
			delete_transient( $key );
			echo '<div class="notice ' . ( $m['ok'] ? 'notice-success' : 'notice-error' ) . ' is-dismissible"><p>' . esc_html( $m['msg'] ) . '</p></div>';
		}
	}

	private static function back( array $args ) {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function tabs() {
		$tabs = array(
			'stammdaten'  => __( 'Business details', 'chili-lokal' ),
			'zeiten'      => __( 'Opening hours', 'chili-lokal' ),
			'abwesenheit' => __( 'Vacation and absence', 'chili-lokal' ),
			'knopf'       => __( 'Call button', 'chili-lokal' ),
			'bildschirm'  => __( 'Shop screen', 'chili-lokal' ),
			'einbinden'   => __( 'Embedding', 'chili-lokal' ),
			'info'        => __( 'Notes', 'chili-lokal' ),
		);
		return (array) apply_filters( 'chili_lokal_tabs', $tabs );
	}

	/** Gewählter Standort (aus der Adresse oder dem Formular). */
	public static function loc_id() {
		$id = isset( $_REQUEST['standort'] ) ? sanitize_key( wp_unslash( $_REQUEST['standort'] ) ) : 'main'; // phpcs:ignore WordPress.Security.NonceVerification
		return Store::location( $id ) ? ( '' === $id ? 'main' : $id ) : 'main';
	}

	/** Gewählter Bildschirm. */
	public static function screen_id() {
		$id = isset( $_REQUEST['schirm'] ) ? sanitize_key( wp_unslash( $_REQUEST['schirm'] ) ) : 'main'; // phpcs:ignore WordPress.Security.NonceVerification
		return Store::screen( $id ) ? ( '' === $id ? 'main' : $id ) : 'main';
	}

	/**
	 * Darf dieser Standort oder Bildschirm bearbeitet werden?
	 * Das kostenlose Plugin erlaubt immer alles; das Pro-Add-on sperrt seine eigenen Einträge ohne Lizenz.
	 */
	public static function can_edit( $kind, $id ) {
		return (bool) apply_filters( 'chili_lokal_can_edit', true, $kind, $id );
	}

	private static function switcher( $param, array $list, $tab, $current, $label ) {
		if ( count( $list ) < 2 ) {
			return;
		}
		echo '<p class="chili-switch"><strong>' . esc_html( $label ) . ':</strong>';
		foreach ( $list as $id => $row ) {
			echo ' <a class="' . ( $id === $current ? 'current' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $tab, $param => $id ) ) ) . '"' . ( $id === $current ? ' aria-current="true"' : '' ) . '>' . esc_html( '' !== $row['name'] ? $row['name'] : $id ) . '</a>';
		}
		echo '</p>';
	}

	private static function locked_note( $editable ) {
		if ( ! $editable ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This entry belongs to the Pro add-on. Without a valid license you can view the data but not change it. The data is kept.', 'chili-lokal' ) . '</p></div>';
		}
	}

	private static function form_open( $action, array $hidden = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'chili_lokal_' . $action );
		echo '<input type="hidden" name="action" value="chili_lokal_' . esc_attr( $action ) . '">';
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	private static function submit( $label, $editable = true ) {
		echo '<p><button class="button button-primary" type="submit"' . ( $editable ? '' : ' disabled' ) . '>' . esc_html( $label ) . '</button></p>';
	}

	/**
	 * Sanitized copy of an array field from the POST request (slashes removed, every value cleaned).
	 * Must only be called after the nonce and the capability have been checked in the calling handler.
	 *
	 * @param string $key Field name.
	 * @return array
	 */
	private static function post_array( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by the calling handler before this helper runs.
			return array();
		}
		return self::clean_value( wp_unslash( $_POST[ $key ] ), '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified by the caller; every value is sanitized recursively in clean_value().
	}

	/** Recursive sanitizing: URLs keep their encoding, everything else is plain text with line breaks. */
	private static function clean_value( $value, $name ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ $k ] = self::clean_value( $v, (string) $k );
			}
			return $out;
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		if ( preg_match( '/(^|_)(url|image)$/', $name ) ) {
			return esc_url_raw( $value );
		}
		return sanitize_textarea_field( $value );
	}

	/** Tags and attributes allowed in the table rows and templates built by this class. */
	private static function row_tags() {
		$data = array(
			'data-chili-remove'      => true,
			'data-chili-add'         => true,
			'data-chili-into'        => true,
			'data-chili-copy-monday' => true,
		);
		return array(
			'div'      => array( 'class' => true ),
			'input'    => array(
				'type'        => true,
				'name'        => true,
				'value'       => true,
				'checked'     => true,
				'placeholder' => true,
				'aria-label'  => true,
			),
			'button'   => array_merge( array( 'type' => true, 'class' => true ), $data ),
			'label'    => array(),
			'tr'       => array(),
			'td'       => array(),
			'template' => array( 'id' => true ),
		);
	}

	private static function text_row( $id, $name, $label, $value, $desc = '', $type = 'text', $placeholder = '' ) {
		echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . '>';
		if ( '' !== $desc ) {
			echo '<p class="description">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	/* ------------------------------------------------------------------------ Seite */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'stammdaten'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'stammdaten';
		}

		echo '<div class="wrap chili-admin"><h1>Chili Lokal <span class="chili-ver">' . esc_html( CHILI_LOKAL_VERSION ) . '</span></h1>';
		self::notices();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			$args = array( 'tab' => $slug );
			if ( in_array( $slug, array( 'stammdaten', 'zeiten', 'abwesenheit' ), true ) ) {
				$args['standort'] = self::loc_id();
			}
			echo '<a class="nav-tab' . ( $tab === $slug ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $args ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'stammdaten':
				self::view_stamm();
				break;
			case 'zeiten':
				self::view_zeiten();
				break;
			case 'abwesenheit':
				self::view_abwesenheit();
				break;
			case 'knopf':
				self::view_knopf();
				break;
			case 'bildschirm':
				self::view_bildschirm();
				break;
			case 'einbinden':
				self::view_einbinden();
				break;
			case 'info':
				self::view_info();
				break;
			default:
				/**
				 * Inhalt eines von einer Erweiterung ergänzten Reiters.
				 */
				do_action( 'chili_lokal_tab_' . $tab );
		}
		echo '</div>';
	}

	/* -------------------------------------------------------------------- Stammdaten */

	private static function view_stamm() {
		$id   = self::loc_id();
		$loc  = Store::location( $id );
		$s    = Store::settings();
		$edit = self::can_edit( 'location', $id );
		self::switcher( 'standort', Store::locations(), 'stammdaten', $id, __( 'Location', 'chili-lokal' ) );
		echo '<h2>' . esc_html__( 'Business details', 'chili-lokal' ) . '</h2><p>' . esc_html__( 'These details are used by all four building blocks: opening hours, absences, call button and shop screen.', 'chili-lokal' ) . '</p>';
		self::locked_note( $edit );
		self::form_open( 'stamm', array( 'standort' => $id ) );
		echo '<table class="form-table" role="presentation">';
		self::text_row( 'cl-name', 'loc[name]', __( 'Business name', 'chili-lokal' ), $loc['name'] );
		echo '<tr><th><label for="cl-type">' . esc_html__( 'Type of business', 'chili-lokal' ) . '</label></th><td><select id="cl-type" name="loc[type]">';
		foreach ( Store::business_types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $loc['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Only used for the structured data (search engines).', 'chili-lokal' ) . '</p></td></tr>';
		self::text_row( 'cl-phone', 'loc[phone]', __( 'Phone', 'chili-lokal' ), $loc['phone'], '', 'tel', '0821 123456' );
		self::text_row( 'cl-email', 'loc[email]', __( 'Email', 'chili-lokal' ), $loc['email'], '', 'email' );
		self::text_row( 'cl-street', 'loc[street]', __( 'Street and house number', 'chili-lokal' ), $loc['street'] );
		self::text_row( 'cl-zip', 'loc[zip]', __( 'Postcode', 'chili-lokal' ), $loc['zip'] );
		self::text_row( 'cl-city', 'loc[city]', __( 'City', 'chili-lokal' ), $loc['city'] );
		self::text_row( 'cl-country', 'loc[country]', __( 'Country (code)', 'chili-lokal' ), $loc['country'], __( 'Two letters, for example DE, AT or CH.', 'chili-lokal' ) );
		self::text_row( 'cl-wa', 'loc[whatsapp]', __( 'Number for WhatsApp', 'chili-lokal' ), $loc['whatsapp'], __( 'Optional, with country code (for example +49 170 1234567). This creates a wa.me link. Whether you may offer this way of contact is for you to clarify (data protection).', 'chili-lokal' ), 'tel' );
		echo '<tr><th><label for="cl-map">' . esc_html__( '“Route” link', 'chili-lokal' ) . '</label></th><td><select id="cl-map" name="loc[map]">';
		$maps = array(
			'google' => __( 'Google Maps (link from the address)', 'chili-lokal' ),
			'apple'  => __( 'Apple Maps (link from the address)', 'chili-lokal' ),
			'osm'    => __( 'OpenStreetMap (link from the address)', 'chili-lokal' ),
			'eigen'  => __( 'Custom link', 'chili-lokal' ),
		);
		foreach ( $maps as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $loc['map'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><br><input class="regular-text" type="url" name="loc[route_url]" value="' . esc_attr( $loc['route_url'] ) . '" placeholder="' . esc_attr__( 'https://… (only for “Custom link”)', 'chili-lokal' ) . '" aria-label="' . esc_attr__( 'Custom link for the route', 'chili-lokal' ) . '">';
		echo '<p class="description">' . esc_html__( 'Only a link is output. The visitor opens the map service only when clicking. Maps are not embedded.', 'chili-lokal' ) . '</p></td></tr>';
		if ( 'main' === $id ) {
			echo '<tr><th><label for="cl-schema">' . esc_html__( 'Structured data', 'chili-lokal' ) . '</label></th><td><select id="cl-schema" name="schema">';
			$opts = array(
				'front' => __( 'Output on the front page only', 'chili-lokal' ),
				'alle'  => __( 'Output on all pages', 'chili-lokal' ),
				'aus'   => __( 'Do not output', 'chili-lokal' ),
			);
			foreach ( $opts as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $s['schema'], $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select><p class="description">' . esc_html__( 'Business, address and opening hours as schema.org data for search engines. Turn this off if an SEO plugin already outputs these details.', 'chili-lokal' ) . '</p></td></tr>';
			echo '<tr><th>' . esc_html__( 'When deleting the plugin', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="delete_on_uninstall" value="1"' . checked( ! empty( $s['delete_on_uninstall'] ), true, false ) . '> ' . esc_html__( 'Remove all data and settings of this plugin', 'chili-lokal' ) . '</label></td></tr>';
		}
		echo '</table>';
		self::submit( __( 'Save', 'chili-lokal' ), $edit );
		echo '</form>';
	}

	public static function handle_stamm() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_stamm' );
		$id   = self::loc_id();
		$in   = self::post_array( 'loc' );
		$part = array();
		foreach ( array( 'name', 'type', 'phone', 'email', 'street', 'zip', 'city', 'country', 'whatsapp', 'map', 'route_url' ) as $key ) {
			$part[ $key ] = isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '';
		}
		$ok = self::can_edit( 'location', $id ) && Store::update_location( $id, $part );
		if ( $ok && 'main' === $id ) {
			Store::save_settings(
				array(
					'schema'              => isset( $_POST['schema'] ) ? sanitize_key( wp_unslash( $_POST['schema'] ) ) : 'front',
					'delete_on_uninstall' => empty( $_POST['delete_on_uninstall'] ) ? 0 : 1,
				)
			);
		}
		self::flash( $ok, $ok ? __( 'Business details saved.', 'chili-lokal' ) : __( 'The data could not be saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'stammdaten', 'standort' => $id ) );
	}

	/* ---------------------------------------------------------------- Öffnungszeiten */

	private static function slot_row( $day, $index, $from, $to ) {
		$name = 'hours[' . $day . '][' . $index . ']';
		return '<div class="chili-slot"><input type="time" name="' . esc_attr( $name . '[from]' ) . '" value="' . esc_attr( $from ) . '" aria-label="' . esc_attr_x( 'from', 'start of a time range', 'chili-lokal' ) . '"> ' . esc_html_x( 'to', 'end of a time range', 'chili-lokal' ) . ' <input type="time" name="' . esc_attr( $name . '[to]' ) . '" value="' . esc_attr( $to ) . '" aria-label="' . esc_attr_x( 'to', 'end of a time range', 'chili-lokal' ) . '"> <button type="button" class="button-link chili-del" data-chili-remove>' . esc_html__( 'remove', 'chili-lokal' ) . '</button></div>';
	}

	private static function special_row( $index, $row ) {
		$n = 'special[' . $index . ']';
		return '<tr><td><input type="date" name="' . esc_attr( $n . '[date]' ) . '" value="' . esc_attr( $row['date'] ) . '" aria-label="' . esc_attr__( 'Date', 'chili-lokal' ) . '"></td>'
				. '<td><input type="text" name="' . esc_attr( $n . '[label]' ) . '" value="' . esc_attr( $row['label'] ) . '" placeholder="' . esc_attr__( 'for example Christmas Eve', 'chili-lokal' ) . '" aria-label="' . esc_attr__( 'Label', 'chili-lokal' ) . '"></td>'
				. '<td><input type="text" name="' . esc_attr( $n . '[slots]' ) . '" value="' . esc_attr( Store::slots_input( $row['slots'] ) ) . '" placeholder="' . esc_attr__( 'empty = closed', 'chili-lokal' ) . '" aria-label="' . esc_attr__( 'Times', 'chili-lokal' ) . '"></td>'
				. '<td><label><input type="checkbox" name="' . esc_attr( $n . '[yearly]' ) . '" value="1"' . checked( ! empty( $row['yearly'] ), true, false ) . '> ' . esc_html__( 'every year', 'chili-lokal' ) . '</label></td>'
				. '<td><button type="button" class="button-link chili-del" data-chili-remove>' . esc_html__( 'remove', 'chili-lokal' ) . '</button></td></tr>';
	}

	private static function view_zeiten() {
		$id   = self::loc_id();
		$loc  = Store::location( $id );
		$edit = self::can_edit( 'location', $id );
		self::switcher( 'standort', Store::locations(), 'zeiten', $id, __( 'Location', 'chili-lokal' ) );
		echo '<h2>' . esc_html__( 'Opening hours', 'chili-lokal' ) . '</h2><p>' . esc_html__( 'For each weekday, enter as many time slots as you like (for example morning and afternoon). A day without a time slot counts as closed. If a slot ends after midnight, enter the time of the following day (for example 18:00 to 01:00).', 'chili-lokal' ) . '</p>';
		echo '<p class="description">' . esc_html( sprintf(
		/* translators: 1: time zone of the website, 2: current date and time */
		__( 'Site time zone: %1$s – now %2$s. You change the time zone under “Settings > General”.', 'chili-lokal' ),
		wp_timezone_string(),
		wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
		) ) . '</p>';
		self::locked_note( $edit );
		self::form_open( 'zeiten', array( 'standort' => $id ) );

		echo '<table class="chili-hours" role="presentation">';
		foreach ( Store::days() as $d => $name ) {
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td><div id="cl-day-' . (int) $d . '" data-chili-day="' . (int) $d . '">';
			$i = 0;
			foreach ( $loc['hours'][ $d ] as $slot ) {
				echo wp_kses( self::slot_row( $d, $i++, $slot[0], $slot[1] ), self::row_tags() );
			}
			if ( 0 === $i ) {
				echo wp_kses( self::slot_row( $d, 0, '', '' ), self::row_tags() );
			}
			echo '</div><template id="cl-day-tpl-' . (int) $d . '">' . wp_kses( self::slot_row( $d, '__i__', '', '' ), self::row_tags() ) . '</template>';
			echo '<button type="button" class="button button-small" data-chili-add="cl-day-tpl-' . (int) $d . '" data-chili-into="cl-day-' . (int) $d . '">' . esc_html__( '+ Time slot', 'chili-lokal' ) . '</button>';
			if ( 1 === $d ) {
				echo ' <button type="button" class="button button-small" data-chili-copy-monday>' . esc_html__( 'Copy Monday to Tuesday–Friday', 'chili-lokal' ) . '</button>';
			}
			echo '</td></tr>';
		}
		echo '</table>';

		echo '<h2>' . esc_html__( 'Holidays and special days', 'chili-lokal' ) . '</h2><p>' . wp_kses( __( 'A special day replaces the normal hours of that day. Without times the day counts as closed. Separate several time slots with a comma, for example <code>09:00-12:00, 14:00-16:00</code>. “Every year” suits fixed days such as 25 December.', 'chili-lokal' ), array( 'code' => array() ) ) . '</p>';
		echo '<table class="widefat striped chili-rep" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Date', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Label', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Times', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Repeat', 'chili-lokal' ) . '</th><th></th></tr></thead><tbody id="cl-special">';
		$i     = 0;
		$empty = array(
			'date'   => '',
			'label'  => '',
			'slots'  => array(),
			'yearly' => 0,
		);
		foreach ( $loc['special'] as $row ) {
			echo wp_kses( self::special_row( $i++, $row ), self::row_tags() );
		}
		echo wp_kses( self::special_row( $i, $empty ), self::row_tags() );
		echo '</tbody></table><template id="cl-special-tpl">' . wp_kses( self::special_row( '__i__', $empty ), self::row_tags() ) . '</template>';
		echo '<p><button type="button" class="button button-small" data-chili-add="cl-special-tpl" data-chili-into="cl-special">' . esc_html__( '+ Special day', 'chili-lokal' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Public holidays differ by federal state and sometimes by municipality. Please check your entries yourself.', 'chili-lokal' ) . '</p>';
		self::submit( __( 'Save hours', 'chili-lokal' ), $edit );
		echo '</form>';

		/**
		 * Werkzeuge unter den Öffnungszeiten (Pro-Add-on: Feiertags-Vorlagen).
		 *
		 * @param string $id Standort.
		 */
		do_action( 'chili_lokal_zeiten_tools', $id );
	}

	public static function handle_zeiten() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_zeiten' );
		$id      = self::loc_id();
		$hours   = self::post_array( 'hours' );
		$special = self::post_array( 'special' );
		$clean   = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$clean[ $d ] = isset( $hours[ $d ] ) && is_array( $hours[ $d ] ) ? array_values( $hours[ $d ] ) : array();
		}
		$ok = self::can_edit( 'location', $id ) && Store::update_location(
			$id,
			array(
				'hours'   => $clean,
				'special' => array_values( $special ),
			)
		);
		self::flash( $ok, $ok ? __( 'Opening hours saved.', 'chili-lokal' ) : __( 'The hours could not be saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'zeiten', 'standort' => $id ) );
	}

	/* ---------------------------------------------------------------- Abwesenheiten */

	private static function view_abwesenheit() {
		$id    = self::loc_id();
		$loc   = Store::location( $id );
		$s     = Store::settings();
		$edit  = self::can_edit( 'location', $id );
		$today = Store::today();
		$types = Store::absence_types();
		self::switcher( 'standort', Store::locations(), 'abwesenheit', $id, __( 'Location', 'chili-lokal' ) );

		echo '<h2>' . esc_html__( 'Vacation and absence', 'chili-lokal' ) . '</h2><p>' . esc_html__( 'Enter periods when you are away. The notice appears automatically and disappears by itself after the last day.', 'chili-lokal' ) . '</p>';
		self::locked_note( $edit );

		$cur_id = isset( $_GET['abs'] ) ? sanitize_key( wp_unslash( $_GET['abs'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$cur    = null;
		$past   = 0;
		if ( $loc['absences'] ) {
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'Period', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Type', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Text', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Substitute', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Effect', 'chili-lokal' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $loc['absences'] as $a ) {
				if ( $a['id'] === $cur_id ) {
					$cur = $a;
				}
				$old = $a['to'] < $today;
				if ( $old ) {
					$past++;
				}
				$del = wp_nonce_url( admin_url( 'admin-post.php?action=chili_lokal_del_abs&abs=' . rawurlencode( $a['id'] ) . '&standort=' . rawurlencode( $id ) ), 'chili_lokal_del_abs_' . $a['id'] );
				echo '<tr' . ( $old ? ' class="chili-locked"' : '' ) . '><td>' . esc_html( Store::dmy( $a['from'] ) . ( $a['from'] !== $a['to'] ? ' – ' . Store::dmy( $a['to'] ) : '' ) ) . ( $old ? ' <span class="chili-muted">(' . esc_html__( 'past', 'chili-lokal' ) . ')</span>' : '' ) . '</td>';
				echo '<td>' . esc_html( $types[ $a['type'] ] ) . '</td><td>' . esc_html( wp_trim_words( $a['text'], 12 ) ) . '</td><td>' . esc_html( $a['sub_name'] ) . '</td>';
				echo '<td>' . ( $a['closed'] ? esc_html__( 'closed', 'chili-lokal' ) : esc_html__( 'notice only', 'chili-lokal' ) ) . '</td>';
				echo '<td><a href="' . esc_url( self::url( array( 'tab' => 'abwesenheit', 'standort' => $id, 'abs' => $a['id'] ) ) ) . '">' . esc_html__( 'Edit', 'chili-lokal' ) . '</a>';
				if ( $edit ) {
					echo ' · <a class="chili-del" href="' . esc_url( $del ) . '" data-chili-confirm="' . esc_attr__( 'Delete this absence?', 'chili-lokal' ) . '">' . esc_html__( 'Delete', 'chili-lokal' ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			if ( $past && $edit ) {
				$clean = wp_nonce_url( admin_url( 'admin-post.php?action=chili_lokal_clean_abs&standort=' . rawurlencode( $id ) ), 'chili_lokal_clean_abs' );
				echo '<p><a href="' . esc_url( $clean ) . '" data-chili-confirm="' . esc_attr__( 'Delete all past absences?', 'chili-lokal' ) . '">' . esc_html( sprintf(
				/* translators: %d: number of past entries */
				__( 'Delete past entries (%d)', 'chili-lokal' ),
				(int) $past
				) ) . '</a></p>';
			}
		}

		$a = $cur ? $cur : array(
			'id'          => '',
			'from'        => '',
			'to'          => '',
			'type'        => 'urlaub',
			'text'        => '',
			'closed'      => 1,
			'sub_name'    => '',
			'sub_phone'   => '',
			'sub_address' => '',
			'sub_url'     => '',
			'sub_note'    => '',
		);
		echo '<div class="chili-box"><h3>' . ( $cur ? esc_html__( 'Edit absence', 'chili-lokal' ) : esc_html__( 'New absence', 'chili-lokal' ) ) . '</h3>';
		self::form_open(
			'abs',
			array(
				'standort' => $id,
				'a[id]'    => $a['id'],
			)
		);
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="cl-a-from">' . esc_html__( 'First day', 'chili-lokal' ) . '</label></th><td><input type="date" id="cl-a-from" name="a[from]" value="' . esc_attr( $a['from'] ) . '" required></td></tr>';
		echo '<tr><th><label for="cl-a-to">' . esc_html__( 'Last day', 'chili-lokal' ) . '</label></th><td><input type="date" id="cl-a-to" name="a[to]" value="' . esc_attr( $a['to'] ) . '"><p class="description">' . esc_html__( 'Empty = one day only.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th><label for="cl-a-type">' . esc_html__( 'Type', 'chili-lokal' ) . '</label></th><td><select id="cl-a-type" name="a[type]">';
		foreach ( $types as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $a['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="cl-a-text">' . esc_html__( 'Text (optional)', 'chili-lokal' ) . '</label></th><td><textarea class="large-text" id="cl-a-text" name="a[text]" rows="2" placeholder="' . esc_attr__( 'for example: We are back from 7 January.', 'chili-lokal' ) . '">' . esc_textarea( $a['text'] ) . '</textarea></td></tr>';
		echo '<tr><th>' . esc_html__( 'Effect', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="a[closed]" value="1"' . checked( ! empty( $a['closed'] ), true, false ) . '> ' . esc_html__( 'Closed during this period (affects “open now”)', 'chili-lokal' ) . '</label><p class="description">' . esc_html__( 'Without the tick only the notice appears; the opening hours still apply.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Substitute (optional)', 'chili-lokal' ) . '</th><td>';
		echo '<p><label for="cl-a-sn">' . esc_html__( 'Name', 'chili-lokal' ) . '</label><br><input class="regular-text" id="cl-a-sn" name="a[sub_name]" value="' . esc_attr( $a['sub_name'] ) . '" placeholder="' . esc_attr__( 'for example Dr. Example practice', 'chili-lokal' ) . '"></p>';
		echo '<p><label for="cl-a-sa">' . esc_html__( 'Address', 'chili-lokal' ) . '</label><br><input class="regular-text" id="cl-a-sa" name="a[sub_address]" value="' . esc_attr( $a['sub_address'] ) . '"></p>';
		echo '<p><label for="cl-a-sp">' . esc_html__( 'Phone', 'chili-lokal' ) . '</label><br><input class="regular-text" type="tel" id="cl-a-sp" name="a[sub_phone]" value="' . esc_attr( $a['sub_phone'] ) . '"></p>';
		echo '<p><label for="cl-a-su">' . esc_html__( 'Website', 'chili-lokal' ) . '</label><br><input class="regular-text" type="url" id="cl-a-su" name="a[sub_url]" value="' . esc_attr( $a['sub_url'] ) . '" placeholder="https://"></p>';
		echo '<p><label for="cl-a-so">' . esc_html__( 'Additional note', 'chili-lokal' ) . '</label><br><input class="regular-text" id="cl-a-so" name="a[sub_note]" value="' . esc_attr( $a['sub_note'] ) . '" placeholder="' . esc_attr__( 'for example: by appointment only', 'chili-lokal' ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'Only name a substitute with their consent.', 'chili-lokal' ) . '</p></td></tr>';
		echo '</table>';
		self::submit( $cur ? __( 'Save change', 'chili-lokal' ) : __( 'Create absence', 'chili-lokal' ), $edit );
		if ( $cur ) {
			echo '<p><a href="' . esc_url( self::url( array( 'tab' => 'abwesenheit', 'standort' => $id ) ) ) . '">' . esc_html__( 'Cancel and create a new absence', 'chili-lokal' ) . '</a></p>';
		}
		echo '</form></div>';

		echo '<div class="chili-box"><h3>' . esc_html__( 'Notice bar at the top of the website', 'chili-lokal' ) . '</h3>';
		self::form_open( 'bar', array( 'standort' => $id ) );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Bar', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="bar_on" value="1"' . checked( ! empty( $s['bar_on'] ), true, false ) . '> ' . esc_html__( 'Show absences automatically as a bar at the top of every page', 'chili-lokal' ) . '</label></td></tr>';
		echo '<tr><th><label for="cl-lead">' . esc_html__( 'Announce in advance', 'chili-lokal' ) . '</label></th><td><input type="number" class="small-text" id="cl-lead" name="bar_lead" min="0" max="365" value="' . (int) $s['bar_lead'] . '"> ' . esc_html__( 'days before the first day', 'chili-lokal' ) . '<p class="description">' . esc_html__( 'Applies to the bar, the shortcode and the shop screen. 0 = only from the first day.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th><label for="cl-barbg">' . esc_html__( 'Color of the bar', 'chili-lokal' ) . '</label></th><td><input type="color" id="cl-barbg" name="bar_bg" value="' . esc_attr( $s['bar_bg'] ) . '"> <span class="description">' . esc_html__( 'The text color (light or dark) is chosen to match.', 'chili-lokal' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'Closing', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="bar_close" value="1"' . checked( ! empty( $s['bar_close'] ), true, false ) . '> ' . esc_html__( 'Visitors can close the bar', 'chili-lokal' ) . '</label><p class="description">' . esc_html__( 'Nothing is stored in the browser. The bar therefore reappears on the next page view.', 'chili-lokal' ) . '</p></td></tr>';
		echo '</table>';
		self::submit( __( 'Save bar', 'chili-lokal' ) );
		echo '</form><p class="description">' . wp_kses( __( 'The bar settings apply to the whole website. Instead of the bar you can place the shortcode <code>[chili_lokal_abwesenheit]</code> wherever you like.', 'chili-lokal' ), array( 'code' => array() ) ) . '</p></div>';

		/** Ergänzungen unter den Abwesenheiten (Pro-Add-on). */
		do_action( 'chili_lokal_abwesenheit_after', $id );
	}

	public static function handle_abs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_abs' );
		$id  = self::loc_id();
		$loc = Store::location( $id );
		$row = Store::sanitize_absence( self::post_array( 'a' ) );
		if ( ! $row ) {
			self::flash( false, __( 'Please enter the first day.', 'chili-lokal' ) );
			self::back( array( 'tab' => 'abwesenheit', 'standort' => $id ) );
		}
		$list = array();
		foreach ( $loc['absences'] as $a ) {
			if ( $a['id'] !== $row['id'] ) {
				$list[] = $a;
			}
		}
		$list[] = $row;
		$ok     = self::can_edit( 'location', $id ) && Store::update_location( $id, array( 'absences' => $list ) );
		self::flash( $ok, $ok ? __( 'Absence saved.', 'chili-lokal' ) : __( 'The absence could not be saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'abwesenheit', 'standort' => $id ) );
	}

	public static function handle_del_abs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		$abs = isset( $_GET['abs'] ) ? sanitize_key( wp_unslash( $_GET['abs'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce action contains this ID and is verified right below, before anything is changed.
		check_admin_referer( 'chili_lokal_del_abs_' . $abs );
		$id   = self::loc_id();
		$loc  = Store::location( $id );
		$list = array();
		foreach ( $loc['absences'] as $a ) {
			if ( $a['id'] !== $abs ) {
				$list[] = $a;
			}
		}
		$ok = self::can_edit( 'location', $id ) && Store::update_location( $id, array( 'absences' => $list ) );
		self::flash( $ok, $ok ? __( 'Absence deleted.', 'chili-lokal' ) : __( 'The absence could not be deleted.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'abwesenheit', 'standort' => $id ) );
	}

	public static function handle_clean_abs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_clean_abs' );
		$id    = self::loc_id();
		$loc   = Store::location( $id );
		$today = Store::today();
		$list  = array();
		foreach ( $loc['absences'] as $a ) {
			if ( $a['to'] >= $today ) {
				$list[] = $a;
			}
		}
		$ok = self::can_edit( 'location', $id ) && Store::update_location( $id, array( 'absences' => $list ) );
		self::flash( $ok, $ok ? __( 'Past absences deleted.', 'chili-lokal' ) : __( 'The entries could not be deleted.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'abwesenheit', 'standort' => $id ) );
	}

	public static function handle_bar() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_bar' );
		Store::save_settings(
			array(
				'bar_on'    => empty( $_POST['bar_on'] ) ? 0 : 1,
				'bar_close' => empty( $_POST['bar_close'] ) ? 0 : 1,
				'bar_lead'  => isset( $_POST['bar_lead'] ) ? absint( wp_unslash( $_POST['bar_lead'] ) ) : 7,
				'bar_bg'    => isset( $_POST['bar_bg'] ) ? sanitize_text_field( wp_unslash( $_POST['bar_bg'] ) ) : '',
			)
		);
		self::flash( true, __( 'Bar settings saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'abwesenheit', 'standort' => self::loc_id() ) );
	}

	/* ------------------------------------------------------------------ Anruf-Knopf */

	private static function view_knopf() {
		$s   = Store::settings();
		$loc = Store::location( 'main' );
		echo '<h2>' . esc_html__( 'Floating call button', 'chili-lokal' ) . '</h2><p>' . esc_html__( 'The button uses the phone number, email, address and WhatsApp number from the business details. A way of contact without an entry in the business details is not shown.', 'chili-lokal' ) . '</p>';
		self::form_open( 'knopf' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Button', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="btn_on" value="1"' . checked( ! empty( $s['btn_on'] ), true, false ) . '> ' . esc_html__( 'Show the button on the website', 'chili-lokal' ) . '</label></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Ways of contact', 'chili-lokal' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Ways of contact', 'chili-lokal' ) . '</legend>';
		$ways = array(
			'btn_tel'   => array( __( 'Phone', 'chili-lokal' ), $loc['phone'] ),
			'btn_wa'    => array( __( 'WhatsApp (wa.me link)', 'chili-lokal' ), $loc['whatsapp'] ),
			'btn_mail'  => array( __( 'Email', 'chili-lokal' ), $loc['email'] ),
			'btn_route' => array( __( 'Route', 'chili-lokal' ), Store::address_line( $loc ) ),
		);
		foreach ( $ways as $key => $way ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . esc_html( $way[0] ) . '</label> <span class="chili-muted">' . ( '' !== $way[1] ? esc_html( $way[1] ) : esc_html__( 'not entered in the business details yet', 'chili-lokal' ) ) . '</span><br>';
		}
		echo '</fieldset><p class="description">' . esc_html__( 'With one way of contact the button calls directly. With several it opens a small selection. WhatsApp is a third-party service: the link opens its app or website only after the click. Whether and how you offer this way of contact is your own responsibility.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th><label for="cl-bstyle">' . esc_html__( 'Shape', 'chili-lokal' ) . '</label></th><td><select id="cl-bstyle" name="btn_style"><option value="knopf"' . selected( $s['btn_style'], 'knopf', false ) . '>' . esc_html__( 'Round button in the corner', 'chili-lokal' ) . '</option><option value="leiste"' . selected( $s['btn_style'], 'leiste', false ) . '>' . esc_html__( 'Bar at the bottom edge', 'chili-lokal' ) . '</option></select></td></tr>';
		echo '<tr><th><label for="cl-bpos">' . esc_html__( 'Position', 'chili-lokal' ) . '</label></th><td><select id="cl-bpos" name="btn_pos"><option value="rechts"' . selected( $s['btn_pos'], 'rechts', false ) . '>' . esc_html__( 'Bottom right', 'chili-lokal' ) . '</option><option value="links"' . selected( $s['btn_pos'], 'links', false ) . '>' . esc_html__( 'Bottom left', 'chili-lokal' ) . '</option></select> <span class="description">' . esc_html__( 'Applies to the round button.', 'chili-lokal' ) . '</span></td></tr>';
		echo '<tr><th><label for="cl-bshow">' . esc_html__( 'Show', 'chili-lokal' ) . '</label></th><td><select id="cl-bshow" name="btn_show"><option value="mobil"' . selected( $s['btn_show'], 'mobil', false ) . '>' . esc_html__( 'Phones only (narrow screens)', 'chili-lokal' ) . '</option><option value="alle"' . selected( $s['btn_show'], 'alle', false ) . '>' . esc_html__( 'On all devices', 'chili-lokal' ) . '</option></select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Time', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="btn_open_only" value="1"' . checked( ! empty( $s['btn_open_only'] ), true, false ) . '> ' . esc_html__( 'Show only during opening hours', 'chili-lokal' ) . '</label><p class="description">' . esc_html__( 'The visitor’s browser checks this against your opening hours, special days and absences.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th><label for="cl-bcolor">' . esc_html__( 'Color', 'chili-lokal' ) . '</label></th><td><input type="color" id="cl-bcolor" name="btn_color" value="' . esc_attr( $s['btn_color'] ) . '"> <span class="description">' . esc_html__( 'The text color (light or dark) is chosen to match. Choose a strong color with good contrast to the page.', 'chili-lokal' ) . '</span></td></tr>';
		echo '<tr><th><label for="cl-blabel">' . esc_html__( 'Label', 'chili-lokal' ) . '</label></th><td><input class="regular-text" id="cl-blabel" name="btn_label" value="' . esc_attr( $s['btn_label'] ) . '"><p class="description">' . esc_html__( 'Shown on the button when it bundles several ways of contact.', 'chili-lokal' ) . '</p></td></tr>';
		echo '</table>';
		self::submit( __( 'Save', 'chili-lokal' ) );
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'Accessibility: the button can be reached with the keyboard, has visible focus outlines and labeled links. It does cover a small part of the page, though. Check that it does not hide anything important (for example a cookie notice).', 'chili-lokal' ) . '</p>';
		/** Ergänzungen unter dem Knopf (Pro-Add-on). */
		do_action( 'chili_lokal_knopf_after' );
	}

	public static function handle_knopf() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_knopf' );
		$part = array();
		foreach ( array( 'btn_on', 'btn_tel', 'btn_wa', 'btn_mail', 'btn_route', 'btn_open_only' ) as $key ) {
			$part[ $key ] = empty( $_POST[ $key ] ) ? 0 : 1;
		}
		foreach ( array( 'btn_style', 'btn_pos', 'btn_show', 'btn_color', 'btn_label' ) as $key ) {
			$part[ $key ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		Store::save_settings( $part );
		self::flash( true, __( 'Call button saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'knopf' ) );
	}

	/* -------------------------------------------------------------- Ladenbildschirm */

	private static function view_bildschirm() {
		$id   = self::screen_id();
		$edit = self::can_edit( 'screen', $id );
		if ( $edit ) {
			Store::ensure_token( $id );
		}
		$sc    = Store::screen( $id );
		$types = Store::slide_types();
		$locs  = Store::locations();
		self::switcher( 'schirm', Store::screens(), 'bildschirm', $id, __( 'Screen', 'chili-lokal' ) );

		echo '<h2>' . esc_html__( 'Shop screen', 'chili-lokal' ) . '</h2><p>' . esc_html__( 'Open the secret link in the browser of a TV, tablet or mini PC and switch the browser to full screen. The slides change by themselves. Changes appear after a few minutes without any action on your part.', 'chili-lokal' ) . '</p>';
		self::locked_note( $edit );

		$url = Store::screen_url( $sc );
		echo '<div class="chili-box"><h3>' . esc_html__( 'Secret link', 'chili-lokal' ) . '</h3>';
		if ( '' !== $url ) {
			echo '<p class="chili-link"><input type="text" readonly id="cl-screen-url" value="' . esc_attr( $url ) . '" aria-label="' . esc_attr__( 'Link to the shop screen', 'chili-lokal' ) . '" onfocus="this.select()"> <button type="button" class="button" data-chili-copy="cl-screen-url">' . esc_html__( 'Copy link', 'chili-lokal' ) . '</button> <a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open screen', 'chili-lokal' ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'Anyone who knows the link can see the slides. Do not pass it on. With a new link the old one becomes invalid immediately.', 'chili-lokal' ) . '</p>';
			if ( $edit ) {
				$new = wp_nonce_url( admin_url( 'admin-post.php?action=chili_lokal_token&schirm=' . rawurlencode( $id ) ), 'chili_lokal_token' );
				echo '<p><a href="' . esc_url( $new ) . '" data-chili-confirm="' . esc_attr__( 'Create a new link? The current link will stop working.', 'chili-lokal' ) . '">' . esc_html__( 'Create new link', 'chili-lokal' ) . '</a></p>';
			}
		}
		echo '</div>';

		// Folienliste
		$cur_id = isset( $_GET['folie'] ) ? sanitize_key( wp_unslash( $_GET['folie'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$cur    = null;
		echo '<h3>' . esc_html__( 'Slides', 'chili-lokal' ) . '</h3>';
		if ( $sc['slides'] ) {
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'No.', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Type', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Content', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Duration', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Status', 'chili-lokal' ) . '</th><th></th></tr></thead><tbody>';
			$count = count( $sc['slides'] );
			foreach ( $sc['slides'] as $i => $slide ) {
				if ( $slide['id'] === $cur_id ) {
					$cur = $slide;
				}
				$base = 'admin-post.php?schirm=' . rawurlencode( $id ) . '&folie=' . rawurlencode( $slide['id'] );
				echo '<tr><td>' . (int) ( $i + 1 ) . '</td><td>' . esc_html( isset( $types[ $slide['type'] ] ) ? $types[ $slide['type'] ] : $slide['type'] ) . '</td><td>';
				if ( 'bild' === $slide['type'] && '' !== $slide['image'] ) {
					echo '<img class="chili-thumb" src="' . esc_url( $slide['image'] ) . '" alt="">';
				}
				echo '<strong>' . esc_html( $slide['title'] ) . '</strong> ' . esc_html( wp_trim_words( $slide['text'], 10 ) );
				/**
				 * Zusatzangabe je Folie in der Liste (Pro-Add-on: Zeitplan).
				 *
				 * @param string $info  Text.
				 * @param array  $slide Folie.
				 */
				$info = (string) apply_filters( 'chili_lokal_slide_row_info', '', $slide );
				if ( '' !== $info ) {
					echo '<br><span class="chili-muted">' . esc_html( $info ) . '</span>';
				}
				echo '</td><td>' . ( $slide['duration'] ? esc_html( sprintf(
				/* translators: %d: duration in seconds */
				__( '%d s', 'chili-lokal' ),
				(int) $slide['duration']
				) ) : '<span class="chili-muted">' . esc_html__( 'Default', 'chili-lokal' ) . '</span>' ) . '</td><td>' . ( $slide['active'] ? esc_html__( 'active', 'chili-lokal' ) : '<span class="chili-muted">' . esc_html__( 'paused', 'chili-lokal' ) . '</span>' ) . '</td><td>';
				echo '<a href="' . esc_url( self::url( array( 'tab' => 'bildschirm', 'schirm' => $id, 'folie' => $slide['id'] ) ) ) . '#cl-slide-form">' . esc_html__( 'Edit', 'chili-lokal' ) . '</a>';
				if ( $edit ) {
					if ( $i > 0 ) {
						echo ' · <a href="' . esc_url( wp_nonce_url( admin_url( $base . '&action=chili_lokal_move_slide&dir=up' ), 'chili_lokal_move_slide' ) ) . '" aria-label="' . esc_attr__( 'Move slide up', 'chili-lokal' ) . '">' . esc_html__( 'up', 'chili-lokal' ) . '</a>';
					}
					if ( $i < $count - 1 ) {
						echo ' · <a href="' . esc_url( wp_nonce_url( admin_url( $base . '&action=chili_lokal_move_slide&dir=down' ), 'chili_lokal_move_slide' ) ) . '" aria-label="' . esc_attr__( 'Move slide down', 'chili-lokal' ) . '">' . esc_html__( 'down', 'chili-lokal' ) . '</a>';
					}
					echo ' · <a class="chili-del" href="' . esc_url( wp_nonce_url( admin_url( $base . '&action=chili_lokal_del_slide' ), 'chili_lokal_del_slide' ) ) . '" data-chili-confirm="' . esc_attr__( 'Delete this slide?', 'chili-lokal' ) . '">' . esc_html__( 'Delete', 'chili-lokal' ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No slide yet. As long as no slide fits, the screen shows the clock.', 'chili-lokal' ) . '</p>';
		}

		// Folien-Formular
		$slide = $cur ? $cur : array(
			'id'       => '',
			'type'     => 'text',
			'title'    => '',
			'text'     => '',
			'image'    => '',
			'fit'      => 'cover',
			'duration' => 0,
			'active'   => 1,
			'loc'      => 'main',
		);
		echo '<div class="chili-box" id="cl-slide-form"><h3>' . ( $cur ? esc_html__( 'Edit slide', 'chili-lokal' ) : esc_html__( 'New slide', 'chili-lokal' ) ) . '</h3>';
		self::form_open(
			'slide',
			array(
				'schirm'    => $id,
				'slide[id]' => $slide['id'],
			)
		);
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="cl-s-type">' . esc_html__( 'Type', 'chili-lokal' ) . '</label></th><td><select id="cl-s-type" name="slide[type]" data-chili-slide-type>';
		foreach ( $types as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $slide['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Text: heading and text, optionally with a background image. Image: a full-screen image. Opening hours: table with “open now”. Vacation and notices: appears only when a notice currently applies. Clock: large clock with date.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th><label for="cl-s-title">' . esc_html__( 'Heading', 'chili-lokal' ) . '</label></th><td><input class="regular-text" id="cl-s-title" name="slide[title]" value="' . esc_attr( $slide['title'] ) . '"><p class="description">' . esc_html__( 'For “Image” this is the caption. For “Opening hours” and “Notices” it replaces the default heading.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr data-chili-types="text"><th><label for="cl-s-text">' . esc_html__( 'Text', 'chili-lokal' ) . '</label></th><td><textarea class="large-text" id="cl-s-text" name="slide[text]" rows="4">' . esc_textarea( $slide['text'] ) . '</textarea><p class="description">' . esc_html__( 'Keep it short. Line breaks are kept.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr data-chili-types="text bild"><th><label for="cl-s-image">' . esc_html__( 'Image', 'chili-lokal' ) . '</label></th><td><input class="regular-text" type="url" id="cl-s-image" name="slide[image]" value="' . esc_attr( $slide['image'] ) . '" placeholder="https://"> <button type="button" class="button" data-chili-media="cl-s-image">' . esc_html__( 'Choose from the media library', 'chili-lokal' ) . '</button><br>';
		echo '<label><input type="radio" name="slide[fit]" value="cover"' . checked( 'contain' !== $slide['fit'], true, false ) . '> ' . esc_html__( 'Fill the screen (edges may be cropped)', 'chili-lokal' ) . '</label><br><label><input type="radio" name="slide[fit]" value="contain"' . checked( 'contain' === $slide['fit'], true, false ) . '> ' . esc_html__( 'Show the whole image', 'chili-lokal' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Only use images you hold the necessary rights to.', 'chili-lokal' ) . '</p></td></tr>';
		if ( count( $locs ) > 1 ) {
			echo '<tr data-chili-types="zeiten"><th><label for="cl-s-loc">' . esc_html__( 'Location', 'chili-lokal' ) . '</label></th><td><select id="cl-s-loc" name="slide[loc]">';
			foreach ( $locs as $lid => $l ) {
				echo '<option value="' . esc_attr( $lid ) . '"' . selected( $slide['loc'], $lid, false ) . '>' . esc_html( $l['name'] ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '<tr><th><label for="cl-s-dur">' . esc_html__( 'Duration', 'chili-lokal' ) . '</label></th><td><input type="number" class="small-text" id="cl-s-dur" name="slide[duration]" min="0" max="3600" value="' . (int) $slide['duration'] . '"> ' . esc_html__( 'seconds', 'chili-lokal' ) . ' <span class="description">' . esc_html__( '(0 = screen default)', 'chili-lokal' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'Status', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="slide[active]" value="1"' . checked( ! empty( $slide['active'] ), true, false ) . '> ' . esc_html__( 'Slide is active', 'chili-lokal' ) . '</label></td></tr>';
		/**
		 * Zusätzliche Felder im Folien-Formular (Pro-Add-on: Zeitplan je Folie).
		 *
		 * @param array  $slide Folie.
		 * @param string $id    Bildschirm.
		 */
		do_action( 'chili_lokal_slide_fields', $slide, $id );
		echo '</table>';
		self::submit( $cur ? __( 'Save slide', 'chili-lokal' ) : __( 'Create slide', 'chili-lokal' ), $edit );
		if ( $cur ) {
			echo '<p><a href="' . esc_url( self::url( array( 'tab' => 'bildschirm', 'schirm' => $id ) ) ) . '">' . esc_html__( 'Cancel and create a new slide', 'chili-lokal' ) . '</a></p>';
		}
		echo '</form></div>';

		// Einstellungen des Bildschirms
		echo '<div class="chili-box"><h3>' . esc_html__( 'Screen settings', 'chili-lokal' ) . '</h3>';
		self::form_open( 'screen', array( 'schirm' => $id ) );
		echo '<table class="form-table" role="presentation">';
		self::text_row( 'cl-sc-name', 'sc[name]', __( 'Name', 'chili-lokal' ), $sc['name'], __( 'Only to tell screens apart in the admin area and as the title of the browser window.', 'chili-lokal' ) );
		echo '<tr><th><label for="cl-sc-dur">' . esc_html__( 'Duration per slide', 'chili-lokal' ) . '</label></th><td><input type="number" class="small-text" id="cl-sc-dur" name="sc[duration]" min="3" max="600" value="' . (int) $sc['duration'] . '"> ' . esc_html__( 'seconds', 'chili-lokal' ) . '</td></tr>';
		echo '<tr><th><label for="cl-sc-ref">' . esc_html__( 'Check for changes', 'chili-lokal' ) . '</label></th><td>' . esc_html__( 'every', 'chili-lokal' ) . ' <input type="number" class="small-text" id="cl-sc-ref" name="sc[refresh]" min="1" max="240" value="' . (int) $sc['refresh'] . '"> ' . esc_html__( 'minutes', 'chili-lokal' ) . '<p class="description">' . esc_html__( 'At this interval the screen asks your website whether anything has changed and then reloads.', 'chili-lokal' ) . '</p></td></tr>';
		echo '<tr><th><label for="cl-sc-bg">' . esc_html__( 'Background', 'chili-lokal' ) . '</label></th><td><input type="color" id="cl-sc-bg" name="sc[bg]" value="' . esc_attr( $sc['bg'] ) . '"> <span class="description">' . esc_html__( 'The text color is chosen to match.', 'chili-lokal' ) . '</span></td></tr>';
		echo '<tr><th><label for="cl-sc-ac">' . esc_html__( 'Accent color', 'chili-lokal' ) . '</label></th><td><input type="color" id="cl-sc-ac" name="sc[accent]" value="' . esc_attr( $sc['accent'] ) . '"></td></tr>';
		echo '<tr><th>' . esc_html__( 'Header', 'chili-lokal' ) . '</th><td><label><input type="checkbox" name="sc[head]" value="1"' . checked( ! empty( $sc['head'] ), true, false ) . '> ' . esc_html__( 'Show the business name at the top left', 'chili-lokal' ) . '</label><br><label><input type="checkbox" name="sc[clock]" value="1"' . checked( ! empty( $sc['clock'] ), true, false ) . '> ' . esc_html__( 'Show the time at the top right', 'chili-lokal' ) . '</label></td></tr>';
		echo '</table>';
		self::submit( __( 'Save settings', 'chili-lokal' ), $edit );
		echo '</form></div>';

		/** Ergänzungen unter dem Ladenbildschirm (Pro-Add-on). */
		do_action( 'chili_lokal_bildschirm_after', $id );
	}

	public static function handle_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_screen' );
		$id   = self::screen_id();
		$in   = self::post_array( 'sc' );
		$part = array(
			'name'     => isset( $in['name'] ) ? (string) $in['name'] : '',
			'duration' => isset( $in['duration'] ) ? (int) $in['duration'] : 12,
			'refresh'  => isset( $in['refresh'] ) ? (int) $in['refresh'] : 5,
			'bg'       => isset( $in['bg'] ) ? (string) $in['bg'] : '',
			'accent'   => isset( $in['accent'] ) ? (string) $in['accent'] : '',
			'head'     => empty( $in['head'] ) ? 0 : 1,
			'clock'    => empty( $in['clock'] ) ? 0 : 1,
		);
		$ok   = self::can_edit( 'screen', $id ) && Store::update_screen( $id, $part );
		self::flash( $ok, $ok ? __( 'Screen saved.', 'chili-lokal' ) : __( 'The screen could not be saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'bildschirm', 'schirm' => $id ) );
	}

	public static function handle_slide() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_slide' );
		$id  = self::screen_id();
		$sc  = Store::screen( $id );
		$raw = self::post_array( 'slide' );
		$old = null;
		$pos = -1;
		foreach ( $sc['slides'] as $i => $s ) {
			if ( isset( $raw['id'] ) && $s['id'] === $raw['id'] ) {
				$old = $s;
				$pos = $i;
			}
		}
		if ( ! $old ) {
			$raw['id'] = '';
		}
		$slide = Store::sanitize_slide( $raw, $old );
		if ( $pos >= 0 ) {
			$sc['slides'][ $pos ] = $slide;
		} else {
			$sc['slides'][] = $slide;
		}
		$ok = self::can_edit( 'screen', $id ) && Store::update_screen( $id, array( 'slides' => $sc['slides'] ) );
		self::flash( $ok, $ok ? __( 'Slide saved.', 'chili-lokal' ) : __( 'The slide could not be saved.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'bildschirm', 'schirm' => $id ) );
	}

	public static function handle_del_slide() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_del_slide' );
		$id     = self::screen_id();
		$sc     = Store::screen( $id );
		$folie  = isset( $_GET['folie'] ) ? sanitize_key( wp_unslash( $_GET['folie'] ) ) : '';
		$slides = array();
		foreach ( $sc['slides'] as $s ) {
			if ( $s['id'] !== $folie ) {
				$slides[] = $s;
			}
		}
		$ok = self::can_edit( 'screen', $id ) && Store::update_screen( $id, array( 'slides' => $slides ) );
		self::flash( $ok, $ok ? __( 'Slide deleted.', 'chili-lokal' ) : __( 'The slide could not be deleted.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'bildschirm', 'schirm' => $id ) );
	}

	public static function handle_move_slide() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_move_slide' );
		$id     = self::screen_id();
		$sc     = Store::screen( $id );
		$folie  = isset( $_GET['folie'] ) ? sanitize_key( wp_unslash( $_GET['folie'] ) ) : '';
		$up     = isset( $_GET['dir'] ) && 'up' === sanitize_key( wp_unslash( $_GET['dir'] ) );
		$slides = $sc['slides'];
		foreach ( $slides as $i => $s ) {
			if ( $s['id'] !== $folie ) {
				continue;
			}
			$j = $up ? $i - 1 : $i + 1;
			if ( isset( $slides[ $j ] ) ) {
				$slides[ $i ] = $slides[ $j ];
				$slides[ $j ] = $s;
			}
			break;
		}
		$ok = self::can_edit( 'screen', $id ) && Store::update_screen( $id, array( 'slides' => $slides ) );
		self::flash( $ok, $ok ? __( 'Order changed.', 'chili-lokal' ) : __( 'The order could not be changed.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'bildschirm', 'schirm' => $id ) );
	}

	public static function handle_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'chili-lokal' ), 403 );
		}
		check_admin_referer( 'chili_lokal_token' );
		$id = self::screen_id();
		$ok = self::can_edit( 'screen', $id ) && Store::update_screen( $id, array( 'token' => Store::new_token() ) );
		self::flash( $ok, $ok ? __( 'New link created. Please enter it again on the screen.', 'chili-lokal' ) : __( 'The link could not be renewed.', 'chili-lokal' ) );
		self::back( array( 'tab' => 'bildschirm', 'schirm' => $id ) );
	}

	/* -------------------------------------------------------------------- Einbinden */

	private static function view_einbinden() {
		echo '<h2>' . esc_html__( 'Embedding', 'chili-lokal' ) . '</h2><p>' . esc_html__( 'Place the shortcodes in a page, a post, a text widget or in the Elementor shortcode widget.', 'chili-lokal' ) . '</p>';
		echo '<table class="widefat striped chili-codes" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'Shortcode', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Shows', 'chili-lokal' ) . '</th><th>' . esc_html__( 'Options', 'chili-lokal' ) . '</th></tr></thead><tbody>';
		echo '<tr><td><code>[chili_lokal_zeiten]</code></td><td>' . esc_html__( 'Table of the opening hours with “open now” and the special days of the next 60 days', 'chili-lokal' ) . '</td><td><code>titel="' . esc_html__( 'Our hours', 'chili-lokal' ) . '"</code><br><code>status="nein"</code><br><code>sondertage="nein"</code></td></tr>';
		echo '<tr><td><code>[chili_lokal_status]</code></td><td>' . esc_html__( 'One line: “Open now · closes at 6:00 pm” or “Closed now · opens again tomorrow at 9:00 am”', 'chili-lokal' ) . '</td><td>–</td></tr>';
		echo '<tr><td><code>[chili_lokal_abwesenheit]</code></td><td>' . esc_html__( 'Current and announced absences with substitute', 'chili-lokal' ) . '</td><td><code>alle="ja"</code> ' . esc_html__( 'also shows later entries right now', 'chili-lokal' ) . '<br><code>leer="' . esc_html__( 'No absences are planned at the moment.', 'chili-lokal' ) . '"</code></td></tr>';
		echo '<tr><td><code>[chili_lokal_kontakt]</code></td><td>' . esc_html__( 'Name, address, phone and email from the business details, with a link to the route', 'chili-lokal' ) . '</td><td><code>status="ja"</code><br><code>route="nein"</code></td></tr>';
		/** Weitere Zeilen (Pro-Add-on). */
		do_action( 'chili_lokal_einbinden_rows' );
		echo '</tbody></table>';
		if ( count( Store::locations() ) > 1 ) {
			echo '<h3>' . esc_html__( 'Locations', 'chili-lokal' ) . '</h3><p>' . wp_kses( __( 'For a specific location add <code>standort="…"</code>:', 'chili-lokal' ), array( 'code' => array() ) ) . '</p><ul class="ul-disc">';
			foreach ( Store::locations() as $id => $loc ) {
				echo '<li>' . esc_html( $loc['name'] ) . ': <code>[chili_lokal_zeiten standort="' . esc_html( $id ) . '"]</code></li>';
			}
			echo '</ul>';
		}
		echo '<p class="description">' . esc_html__( 'The opening status is calculated in the visitor’s browser. Pages can therefore be cached by a caching plugin. Without JavaScript the table and notices stay visible; only the “open now” line is missing.', 'chili-lokal' ) . '</p>';
	}

	/* ---------------------------------------------------------------------- Hinweise */

	private static function view_info() {
		echo '<h2>' . esc_html__( 'Notes', 'chili-lokal' ) . '</h2><div class="chili-box chili-legal"><p><strong>' . esc_html__( 'A tool, not advice.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'This plugin is a technical tool. It does not replace legal, tax or data protection advice.', 'chili-lokal' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Responsibility.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'You, as the operator of the website, are responsible for the correctness of the opening hours, holidays, absences, substitute details and contact data as well as for the content and image rights of the slides. All information is provided without guarantee.', 'chili-lokal' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Data protection.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'The plugin itself sends no data to external servers, sets no cookies and stores nothing in the visitors’ browsers. The “Route” and “WhatsApp” links lead to third-party services; data flows there only when a visitor clicks the link. Whether you offer these ways of contact and how you inform about them is your decision and your responsibility.', 'chili-lokal' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Substitute.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'Only name a substitute (name, address, phone) with their consent.', 'chili-lokal' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Shop screen.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'The screen can be reached through a secret link, not through a password. Anyone who knows the link can see the slides. Do not show confidential content or patient or customer data there. Whether TVs and their browsers run reliably in the long term depends on the device.', 'chili-lokal' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Structured data.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'Whether and how search engines display the details is up to the search engines.', 'chili-lokal' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Liability.', 'chili-lokal' ) . '</strong> ' . esc_html__( 'Use is at your own risk. The plugin is released under the GPL and provided without warranty. Otherwise the statutory liability rules apply.', 'chili-lokal' ) . '</p></div>';
		if ( ! apply_filters( 'chili_lokal_has_pro', false ) ) {
			$url = (string) apply_filters( 'chili_lokal_pro_url', 'https://chili-cooperation.com/wp-apps/#lokal' );
			echo '<div class="chili-box"><h3>' . esc_html__( 'More possibilities with the Pro add-on', 'chili-lokal' ) . '</h3><p>' . esc_html( __( 'Optionally there is an add-on plugin for businesses with several locations or screens: several locations, several screens with a schedule per slide, planned notices, several contacts in the button, click counting without personal data, substitute rules and holiday templates per federal state. It is sold to businesses. All features of this plugin stay free permanently.', 'chili-lokal' ) ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'chili-lokal' ) . '</a></p></div>';
		}
	}
}
