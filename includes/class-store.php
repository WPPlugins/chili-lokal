<?php
/**
 * Daten: Einstellungen, Standort (Stammdaten, Öffnungszeiten, Sondertage, Abwesenheiten)
 * und Ladenbildschirm (Folien). Alles liegt in Optionen, es gibt keine eigenen Tabellen.
 *
 * Erweiterungspunkte für das Pro-Add-on:
 *  - Filter chili_lokal_locations          (weitere Standorte: id => Daten)
 *  - Filter chili_lokal_save_location      (Speichern eines weiteren Standorts)
 *  - Filter chili_lokal_screens            (weitere Bildschirme: id => Daten)
 *  - Filter chili_lokal_save_screen        (Speichern eines weiteren Bildschirms)
 *  - Filter chili_lokal_sanitize_slide     (zusätzliche Felder je Folie)
 *  - Filter chili_lokal_notice_items       (weitere Hinweise für Leiste, Shortcode, Bildschirm)
 *  - Filter chili_lokal_absence_substitute (Vertretung einer Abwesenheit)
 */

namespace Chili\Lokal;

defined( 'ABSPATH' ) || exit;

class Store {

	const SETTINGS = 'chili_lokal_settings';
	const LOCATION = 'chili_lokal_location';
	const SCREEN   = 'chili_lokal_screen';

	/** @var array|null */
	private static $locs = null;

	/** @var array|null */
	private static $screens = null;

	/** Zwischenspeicher leeren (nach dem Speichern). */
	public static function flush() {
		self::$locs    = null;
		self::$screens = null;
	}

	/* ------------------------------------------------------------------ Listen */

	public static function days() {
		return array(
			1 => __( 'Monday', 'chili-lokal' ),
			2 => __( 'Tuesday', 'chili-lokal' ),
			3 => __( 'Wednesday', 'chili-lokal' ),
			4 => __( 'Thursday', 'chili-lokal' ),
			5 => __( 'Friday', 'chili-lokal' ),
			6 => __( 'Saturday', 'chili-lokal' ),
			7 => __( 'Sunday', 'chili-lokal' ),
		);
	}

	public static function days_short() {
		return array(
			1 => _x( 'Mon', 'weekday abbreviation', 'chili-lokal' ),
			2 => _x( 'Tue', 'weekday abbreviation', 'chili-lokal' ),
			3 => _x( 'Wed', 'weekday abbreviation', 'chili-lokal' ),
			4 => _x( 'Thu', 'weekday abbreviation', 'chili-lokal' ),
			5 => _x( 'Fri', 'weekday abbreviation', 'chili-lokal' ),
			6 => _x( 'Sat', 'weekday abbreviation', 'chili-lokal' ),
			7 => _x( 'Sun', 'weekday abbreviation', 'chili-lokal' ),
		);
	}

	public static function absence_types() {
		return array(
			'urlaub'         => __( 'Vacation', 'chili-lokal' ),
			'betriebsferien' => __( 'Company holiday', 'chili-lokal' ),
			'fortbildung'    => __( 'Training', 'chili-lokal' ),
			'geschlossen'    => __( 'Closed', 'chili-lokal' ),
			'sonstiges'      => __( 'Absence', 'chili-lokal' ),
		);
	}

	public static function business_types() {
		return array(
			'LocalBusiness'           => __( 'Local business (general)', 'chili-lokal' ),
			'Store'                   => __( 'Shop, store', 'chili-lokal' ),
			'Restaurant'              => __( 'Restaurant', 'chili-lokal' ),
			'CafeOrCoffeeShop'        => __( 'Café', 'chili-lokal' ),
			'Bakery'                  => __( 'Bakery', 'chili-lokal' ),
			'MedicalBusiness'         => __( 'Medical practice (general)', 'chili-lokal' ),
			'Physician'               => __( 'Doctor’s practice', 'chili-lokal' ),
			'Dentist'                 => __( 'Dental practice', 'chili-lokal' ),
			'HealthAndBeautyBusiness' => __( 'Health and beauty', 'chili-lokal' ),
			'HairSalon'               => __( 'Hair salon', 'chili-lokal' ),
			'AutoRepair'              => __( 'Auto repair shop', 'chili-lokal' ),
			'HomeAndConstructionBusiness' => __( 'Trades, construction', 'chili-lokal' ),
			'ProfessionalService'     => __( 'Service provider, office', 'chili-lokal' ),
		);
	}

	public static function slide_types() {
		return array(
			'text'     => __( 'Text', 'chili-lokal' ),
			'bild'     => __( 'Image', 'chili-lokal' ),
			'zeiten'   => __( 'Opening hours', 'chili-lokal' ),
			'hinweise' => __( 'Vacation and notices', 'chili-lokal' ),
			'uhr'      => __( 'Clock', 'chili-lokal' ),
		);
	}

	/* ----------------------------------------------------------- Kleine Helfer */

	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/** Uhrzeit prüfen, Ergebnis „HH:MM“ oder leer. */
	public static function time( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{1,2})(?:[:.](\d{2}))?$/', $value, $m ) ) {
			$h = (int) $m[1];
			$i = isset( $m[2] ) ? (int) $m[2] : 0;
			if ( 24 === $h && 0 === $i ) {
				return '00:00';
			}
			if ( $h <= 23 && $i <= 59 ) {
				return sprintf( '%02d:%02d', $h, $i );
			}
		}
		return '';
	}

	/** Datum prüfen (JJJJ-MM-TT oder TT.MM.JJJJ), Ergebnis „JJJJ-MM-TT“ oder leer. */
	public static function date( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[0];
		}
		if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1] );
		}
		return '';
	}

	/** Zeitpunkt prüfen (JJJJ-MM-TTTHH:MM), Ergebnis in dieser Form oder leer. */
	public static function stamp( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', $value, $m ) ) {
			$d = self::date( $m[1] );
			$t = self::time( $m[2] );
			if ( '' !== $d && '' !== $t ) {
				return $d . 'T' . $t;
			}
		}
		return '';
	}

	/** Datum um Tage verschieben. */
	public static function shift( $ymd, $days ) {
		return gmdate( 'Y-m-d', strtotime( $ymd . ' 00:00:00 UTC' ) + (int) $days * DAY_IN_SECONDS );
	}

	/** Date in the format of the site settings (stored value: YYYY-MM-DD), optionally with the short weekday. */
	public static function fmt_date( $ymd, $weekday = false ) {
		if ( '' === self::date( $ymd ) ) {
			return '';
		}
		$format = (string) get_option( 'date_format' );
		if ( $weekday ) {
			$format = 'D, ' . $format;
		}
		return wp_date( $format, strtotime( $ymd . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/** Date in the format of the site settings (kept under its old name for extensions). */
	public static function dmy( $ymd ) {
		return self::fmt_date( $ymd );
	}

	/** Time “HH:MM” in the time format of the site settings. */
	public static function fmt_time( $hhmm ) {
		$p = explode( ':', (string) $hhmm );
		if ( 2 !== count( $p ) ) {
			return (string) $hhmm;
		}
		return wp_date( (string) get_option( 'time_format' ), gmmktime( (int) $p[0], (int) $p[1], 0, 1, 1, 2001 ), new \DateTimeZone( 'UTC' ) );
	}

	/** ISO-Wochentag 1 (Montag) bis 7 (Sonntag). */
	public static function weekday( $ymd ) {
		return (int) gmdate( 'N', strtotime( $ymd . ' 00:00:00 UTC' ) );
	}

	public static function range_text( $from, $to ) {
		if ( $from === $to ) {
			/* translators: %s: date */
			return sprintf( __( 'on %s', 'chili-lokal' ), self::fmt_date( $from ) );
		}
		/* translators: 1: start date, 2: end date */
		return sprintf( __( 'from %1$s to %2$s', 'chili-lokal' ), self::fmt_date( $from ), self::fmt_date( $to ) );
	}

	/**
	 * Zeitfenster bereinigen.
	 *
	 * @param mixed $raw Liste aus Paaren (from/to oder 0/1) oder Text wie „9-12, 14:00-18:00“.
	 * @return array Liste aus [von, bis], sortiert. „bis“ kleiner oder gleich „von“ heißt: bis in den nächsten Tag.
	 */
	public static function slots( $raw ) {
		$pairs = array();
		if ( is_string( $raw ) ) {
			foreach ( preg_split( '/[,;\n]+/', $raw ) as $part ) {
				if ( preg_match( '/^\s*(\d{1,2}(?:[:.]\d{2})?)\s*(?:uhr)?\s*(?:-|–|—|bis)\s*(\d{1,2}(?:[:.]\d{2})?)/iu', $part, $m ) ) {
					$pairs[] = array( $m[1], $m[2] );
				}
			}
		} elseif ( is_array( $raw ) ) {
			foreach ( $raw as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$from    = isset( $row['from'] ) ? $row['from'] : ( isset( $row[0] ) ? $row[0] : '' );
				$to      = isset( $row['to'] ) ? $row['to'] : ( isset( $row[1] ) ? $row[1] : '' );
				$pairs[] = array( $from, $to );
			}
		}
		$out = array();
		foreach ( $pairs as $pair ) {
			if ( '' === trim( (string) $pair[0] ) || '' === trim( (string) $pair[1] ) ) {
				continue;
			}
			$from = self::time( $pair[0] );
			$to   = self::time( $pair[1] );
			if ( '' === $from || '' === $to ) {
				continue;
			}
			if ( $from === $to && '00:00' !== $from ) {
				continue;
			}
			$out[ $from . $to ] = array( $from, $to );
		}
		ksort( $out );
		return array_values( $out );
	}

	/** Time slots as text, for example “9:00 am–12:00 pm”. */
	public static function slots_text( array $slots, $sep = ', ' ) {
		if ( ! $slots ) {
			return __( 'closed', 'chili-lokal' );
		}
		$parts = array();
		foreach ( $slots as $slot ) {
			if ( '00:00' === $slot[0] && '00:00' === $slot[1] ) {
				$parts[] = __( 'open all day', 'chili-lokal' );
			} else {
				/* translators: 1: opening time, 2: closing time */
				$parts[] = sprintf( _x( '%1$s–%2$s', 'opening time range', 'chili-lokal' ), self::fmt_time( $slot[0] ), self::fmt_time( $slot[1] ) );
			}
		}
		return implode( $sep, $parts );
	}

	/** Zeitfenster für ein Eingabefeld: „09:00-12:00, 14:00-18:00“. */
	public static function slots_input( array $slots ) {
		$parts = array();
		foreach ( $slots as $slot ) {
			$parts[] = $slot[0] . '-' . $slot[1];
		}
		return implode( ', ', $parts );
	}

	public static function color( $value, $default ) {
		$c = is_scalar( $value ) ? sanitize_hex_color( (string) $value ) : '';
		return $c ? $c : $default;
	}

	/** Gut lesbare Schriftfarbe (dunkel oder weiß) zu einer Hintergrundfarbe. */
	public static function contrast( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$v    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$v    = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			$lum += $w * $v;
		}
		// Kontrast zu Weiß gegen Kontrast zu fast Schwarz (#111111).
		$white = 1.05 / ( $lum + 0.05 );
		$black = ( $lum + 0.05 ) / 0.0562;
		return $white >= $black ? '#ffffff' : '#111111';
	}

	public static function new_id() {
		return substr( md5( uniqid( 'cl', true ) . wp_rand() ), 0, 8 );
	}

	/* ------------------------------------------------------------ Einstellungen */

	public static function setting_defaults() {
		return array(
			'delete_on_uninstall' => 0,
			'schema'              => 'front',
			'bar_on'              => 1,
			'bar_lead'            => 7,
			'bar_bg'              => '#1f2937',
			'bar_close'           => 1,
			'btn_on'              => 0,
			'btn_style'           => 'knopf',
			'btn_pos'             => 'rechts',
			'btn_show'            => 'mobil',
			'btn_color'           => '#b3261e',
			'btn_label'           => __( 'Contact', 'chili-lokal' ),
			'btn_tel'             => 1,
			'btn_mail'            => 0,
			'btn_route'           => 0,
			'btn_wa'              => 0,
			'btn_open_only'       => 0,
		);
	}

	public static function settings() {
		$s = get_option( self::SETTINGS, array() );
		return array_merge( self::setting_defaults(), is_array( $s ) ? $s : array() );
	}

	public static function sanitize_settings( array $in ) {
		$d   = self::setting_defaults();
		$in  = array_merge( $d, $in );
		$out = array();
		foreach ( array( 'delete_on_uninstall', 'bar_on', 'bar_close', 'btn_on', 'btn_tel', 'btn_mail', 'btn_route', 'btn_wa', 'btn_open_only' ) as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}
		$out['schema']    = in_array( $in['schema'], array( 'aus', 'front', 'alle' ), true ) ? $in['schema'] : 'front';
		$out['bar_lead']  = max( 0, min( 365, (int) $in['bar_lead'] ) );
		$out['bar_bg']    = self::color( $in['bar_bg'], $d['bar_bg'] );
		$out['btn_style'] = 'leiste' === $in['btn_style'] ? 'leiste' : 'knopf';
		$out['btn_pos']   = 'links' === $in['btn_pos'] ? 'links' : 'rechts';
		$out['btn_show']  = 'alle' === $in['btn_show'] ? 'alle' : 'mobil';
		$out['btn_color'] = self::color( $in['btn_color'], $d['btn_color'] );
		$label            = sanitize_text_field( (string) $in['btn_label'] );
		$out['btn_label'] = '' !== $label ? $label : $d['btn_label'];
		return $out;
	}

	/** Einen Teil der Einstellungen speichern. */
	public static function save_settings( array $part ) {
		$s = self::sanitize_settings( array_merge( self::settings(), $part ) );
		update_option( self::SETTINGS, $s );
		return $s;
	}

	/* ----------------------------------------------------------------- Standort */

	public static function location_defaults() {
		return array(
			'id'        => 'main',
			'name'      => '',
			'type'      => 'LocalBusiness',
			'phone'     => '',
			'email'     => '',
			'street'    => '',
			'zip'       => '',
			'city'      => '',
			'country'   => 'DE',
			'whatsapp'  => '',
			'map'       => 'google',
			'route_url' => '',
			'hours'     => array(),
			'special'   => array(),
			'absences'  => array(),
		);
	}

	public static function normalize_location( $raw, $id ) {
		$loc       = array_merge( self::location_defaults(), is_array( $raw ) ? $raw : array() );
		$loc['id'] = $id;
		$hours     = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$hours[ $d ] = isset( $loc['hours'][ $d ] ) && is_array( $loc['hours'][ $d ] ) ? array_values( $loc['hours'][ $d ] ) : array();
		}
		$loc['hours']    = $hours;
		$loc['special']  = is_array( $loc['special'] ) ? array_values( $loc['special'] ) : array();
		$loc['absences'] = is_array( $loc['absences'] ) ? array_values( $loc['absences'] ) : array();
		if ( '' === $loc['name'] && 'main' === $id ) {
			$loc['name'] = (string) get_bloginfo( 'name' );
		}
		return $loc;
	}

	public static function sanitize_absence( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$from = self::date( isset( $raw['from'] ) ? $raw['from'] : '' );
		$to   = self::date( isset( $raw['to'] ) ? $raw['to'] : '' );
		if ( '' === $from ) {
			return null;
		}
		if ( '' === $to ) {
			$to = $from;
		}
		if ( $to < $from ) {
			$tmp  = $from;
			$from = $to;
			$to   = $tmp;
		}
		$types = self::absence_types();
		$type  = isset( $raw['type'] ) && isset( $types[ $raw['type'] ] ) ? $raw['type'] : 'urlaub';
		$id    = isset( $raw['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $raw['id'] ) ) : '';
		return array(
			'id'          => '' !== $id ? $id : self::new_id(),
			'from'        => $from,
			'to'          => $to,
			'type'        => $type,
			'text'        => sanitize_textarea_field( isset( $raw['text'] ) ? (string) $raw['text'] : '' ),
			'closed'      => empty( $raw['closed'] ) ? 0 : 1,
			'sub_name'    => sanitize_text_field( isset( $raw['sub_name'] ) ? (string) $raw['sub_name'] : '' ),
			'sub_phone'   => sanitize_text_field( isset( $raw['sub_phone'] ) ? (string) $raw['sub_phone'] : '' ),
			'sub_address' => sanitize_text_field( isset( $raw['sub_address'] ) ? (string) $raw['sub_address'] : '' ),
			'sub_url'     => esc_url_raw( isset( $raw['sub_url'] ) ? (string) $raw['sub_url'] : '', array( 'http', 'https' ) ),
			'sub_note'    => sanitize_text_field( isset( $raw['sub_note'] ) ? (string) $raw['sub_note'] : '' ),
		);
	}

	public static function sanitize_special( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$date = self::date( isset( $raw['date'] ) ? $raw['date'] : '' );
		if ( '' === $date ) {
			return null;
		}
		$slots = self::slots( isset( $raw['slots'] ) ? $raw['slots'] : array() );
		return array(
			'date'   => $date,
			'label'  => sanitize_text_field( isset( $raw['label'] ) ? (string) $raw['label'] : '' ),
			'yearly' => empty( $raw['yearly'] ) ? 0 : 1,
			'slots'  => $slots,
		);
	}

	public static function sanitize_location( array $in, $id ) {
		$in  = array_merge( self::location_defaults(), $in );
		$out = array( 'id' => $id );
		foreach ( array( 'name', 'phone', 'street', 'zip', 'city', 'whatsapp' ) as $key ) {
			$out[ $key ] = sanitize_text_field( (string) $in[ $key ] );
		}
		$types             = self::business_types();
		$out['type']       = isset( $types[ $in['type'] ] ) ? $in['type'] : 'LocalBusiness';
		$out['email']      = sanitize_email( (string) $in['email'] );
		$country           = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $in['country'] ) );
		$out['country']    = 2 === strlen( $country ) ? $country : 'DE';
		$out['map']        = in_array( $in['map'], array( 'google', 'apple', 'osm', 'eigen' ), true ) ? $in['map'] : 'google';
		$out['route_url']  = esc_url_raw( (string) $in['route_url'], array( 'http', 'https' ) );
		$out['hours']      = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$out['hours'][ $d ] = self::slots( isset( $in['hours'][ $d ] ) ? $in['hours'][ $d ] : array() );
		}
		$special = array();
		foreach ( (array) $in['special'] as $row ) {
			$row = self::sanitize_special( $row );
			if ( $row ) {
				$special[ $row['date'] ] = $row;
			}
		}
		ksort( $special );
		$out['special'] = array_values( $special );
		$absences       = array();
		foreach ( (array) $in['absences'] as $row ) {
			$row = self::sanitize_absence( $row );
			if ( $row ) {
				$absences[ $row['from'] . $row['id'] ] = $row;
			}
		}
		ksort( $absences );
		$out['absences'] = array_values( $absences );
		return $out;
	}

	/** Alle Standorte (id => Daten). Das kostenlose Plugin kennt den Standort „main“. */
	public static function locations() {
		if ( null === self::$locs ) {
			$list = array( 'main' => self::normalize_location( get_option( self::LOCATION, array() ), 'main' ) );
			/**
			 * Weitere Standorte ergänzen.
			 *
			 * @param array $extra id => Standortdaten.
			 */
			$extra = apply_filters( 'chili_lokal_locations', array() );
			if ( is_array( $extra ) ) {
				foreach ( $extra as $id => $raw ) {
					$id = sanitize_key( (string) $id );
					if ( '' === $id || 'main' === $id || ! is_array( $raw ) ) {
						continue;
					}
					$list[ $id ] = self::normalize_location( $raw, $id );
				}
			}
			self::$locs = $list;
		}
		return self::$locs;
	}

	/** @return array|null */
	public static function location( $id = 'main' ) {
		$id   = '' === (string) $id ? 'main' : sanitize_key( (string) $id );
		$list = self::locations();
		return isset( $list[ $id ] ) ? $list[ $id ] : null;
	}

	/**
	 * Teil eines Standorts speichern.
	 *
	 * @return bool
	 */
	public static function update_location( $id, array $part ) {
		$loc = self::location( $id );
		if ( ! $loc ) {
			return false;
		}
		$loc = self::sanitize_location( array_merge( $loc, $part ), $loc['id'] );
		if ( 'main' === $loc['id'] ) {
			update_option( self::LOCATION, $loc );
			$ok = true;
		} else {
			/**
			 * Einen weiteren Standort speichern (Pro-Add-on).
			 *
			 * @param bool   $saved Gespeichert?
			 * @param string $id    Standort.
			 * @param array  $loc   Bereinigte Daten.
			 */
			$ok = (bool) apply_filters( 'chili_lokal_save_location', false, $loc['id'], $loc );
		}
		self::flush();
		return $ok;
	}

	/* ------------------------------------------------------- Abgeleitete Angaben */

	public static function tel_link( $phone ) {
		$n = preg_replace( '/[^0-9+]/', '', (string) $phone );
		return '' !== $n ? 'tel:' . $n : '';
	}

	/** wa.me-Link aus einer Nummer. Führende 0 wird bei deutschen Nummern durch 49 ersetzt. */
	public static function whatsapp_link( $number, $country = 'DE' ) {
		$n = preg_replace( '/[^0-9+]/', '', (string) $number );
		if ( '' === $n ) {
			return '';
		}
		if ( '+' === $n[0] ) {
			$n = substr( $n, 1 );
		} elseif ( 0 === strpos( $n, '00' ) ) {
			$n = substr( $n, 2 );
		} elseif ( '0' === $n[0] && 'DE' === $country ) {
			$n = '49' . substr( $n, 1 );
		}
		$n = preg_replace( '/[^0-9]/', '', $n );
		return '' !== $n ? 'https://wa.me/' . $n : '';
	}

	public static function address_line( array $loc ) {
		$city = trim( $loc['zip'] . ' ' . $loc['city'] );
		return trim( implode( ', ', array_filter( array( $loc['street'], $city ) ) ) );
	}

	public static function route_link( array $loc ) {
		if ( 'eigen' === $loc['map'] ) {
			return $loc['route_url'];
		}
		$addr = self::address_line( $loc );
		if ( '' === $addr ) {
			return '';
		}
		$q = rawurlencode( $addr );
		if ( 'apple' === $loc['map'] ) {
			return 'https://maps.apple.com/?daddr=' . $q;
		}
		if ( 'osm' === $loc['map'] ) {
			return 'https://www.openstreetmap.org/search?query=' . $q;
		}
		return 'https://www.google.com/maps/dir/?api=1&destination=' . $q;
	}

	/** Kommende Sondertage eines Standorts (jährliche mit ihrem nächsten Termin). */
	public static function upcoming_special( array $loc, $days = 60 ) {
		$today = self::today();
		$until = self::shift( $today, $days );
		$out   = array();
		foreach ( $loc['special'] as $s ) {
			$date = $s['date'];
			if ( ! empty( $s['yearly'] ) && $date < $today ) {
				$md   = substr( $date, 5 );
				$date = substr( $today, 0, 4 ) . '-' . $md;
				if ( $date < $today ) {
					$date = ( (int) substr( $today, 0, 4 ) + 1 ) . '-' . $md;
				}
				if ( '' === self::date( $date ) ) {
					continue;
				}
			}
			if ( $date < $today || $date > $until ) {
				continue;
			}
			$s['date']    = $date;
			$out[ $date ] = $s;
		}
		ksort( $out );
		return array_values( $out );
	}

	/** Vertretung einer Abwesenheit als Text und als HTML. */
	public static function substitute( array $a, array $loc ) {
		$text = '';
		$html = '';
		if ( '' !== $a['sub_name'] ) {
			$t = array( $a['sub_name'] );
			$h = array( '' !== $a['sub_url'] ? '<a href="' . esc_url( $a['sub_url'] ) . '" rel="noopener">' . esc_html( $a['sub_name'] ) . '</a>' : esc_html( $a['sub_name'] ) );
			if ( '' !== $a['sub_address'] ) {
				$t[] = $a['sub_address'];
				$h[] = esc_html( $a['sub_address'] );
			}
			if ( '' !== $a['sub_phone'] ) {
				/* translators: %s: phone number */
				$t[] = sprintf( __( 'Phone %s', 'chili-lokal' ), $a['sub_phone'] );
				/* translators: %s: phone number as a link */
				$h[] = sprintf( __( 'Phone %s', 'chili-lokal' ), '<a href="' . esc_url( self::tel_link( $a['sub_phone'] ) ) . '">' . esc_html( $a['sub_phone'] ) . '</a>' );
			}
			if ( '' !== $a['sub_note'] ) {
				$t[] = $a['sub_note'];
				$h[] = esc_html( $a['sub_note'] );
			}
			/* translators: %s: name and contact details of the substitute */
			$text = sprintf( __( 'Substitute: %s', 'chili-lokal' ), implode( ', ', $t ) );
			/* translators: %s: name and contact details of the substitute (HTML) */
			$html = sprintf( __( 'Substitute: %s', 'chili-lokal' ), implode( ', ', $h ) );
		}
		/**
		 * Vertretung einer Abwesenheit ändern (Pro-Add-on: Vertretungsregeln).
		 *
		 * @param array $sub text, html.
		 * @param array $a   Abwesenheit.
		 * @param array $loc Standort.
		 */
		$sub = apply_filters(
			'chili_lokal_absence_substitute',
			array(
				'text' => $text,
				'html' => $html,
			),
			$a,
			$loc
		);
		return array(
			'text' => isset( $sub['text'] ) ? (string) $sub['text'] : '',
			'html' => isset( $sub['html'] ) ? (string) $sub['html'] : '',
		);
	}

	/**
	 * Hinweise (Abwesenheiten und Ergänzungen) für Leiste, Shortcode und Bildschirm.
	 *
	 * Jeder Eintrag: id, art, loc, von (ab wann sichtbar), ab (Beginn), bis, titel, text,
	 * vertretung, vertretung_html, link. Zeitangaben als „JJJJ-MM-TTTHH:MM“ in der Zeitzone der Website.
	 * Ob ein Hinweis gerade sichtbar ist, entscheidet der Browser (cache-verträglich).
	 *
	 * @param string $only_loc Nur dieser Standort (leer = alle).
	 */
	public static function notice_items( $only_loc = '' ) {
		$s     = self::settings();
		$lead  = (int) $s['bar_lead'];
		$today = self::today();
		$locs  = self::locations();
		$multi = count( $locs ) > 1;
		$types = self::absence_types();
		$items = array();
		foreach ( $locs as $id => $loc ) {
			if ( '' !== $only_loc && $id !== $only_loc ) {
				continue;
			}
			foreach ( $loc['absences'] as $a ) {
				if ( $a['to'] < $today ) {
					continue;
				}
				$type_label = isset( $types[ $a['type'] ] ) ? $types[ $a['type'] ] : __( 'Absence', 'chili-lokal' );
				/* translators: 1: type of absence (for example Vacation), 2: period (for example “from 1/6/2027 to 1/20/2027”) */
				$title = sprintf( __( '%1$s %2$s', 'chili-lokal' ), $type_label, self::range_text( $a['from'], $a['to'] ) );
				if ( $multi && '' !== $loc['name'] ) {
					$title = $loc['name'] . ': ' . $title;
				}
				$sub     = self::substitute( $a, $loc );
				$items[] = array(
					'id'              => 'a-' . $id . '-' . $a['id'],
					'art'             => 'abwesenheit',
					'loc'             => $id,
					'von'             => self::shift( $a['from'], -$lead ) . 'T00:00',
					'ab'              => $a['from'] . 'T00:00',
					'bis'             => $a['to'] . 'T23:59',
					'titel'           => $title,
					'text'            => $a['text'],
					'vertretung'      => $sub['text'],
					'vertretung_html' => $sub['html'],
					'link'            => '',
				);
			}
		}
		/**
		 * Weitere Hinweise ergänzen (Pro-Add-on: geplante Hinweise).
		 *
		 * @param array  $items    Hinweise.
		 * @param string $only_loc Standort-Filter.
		 */
		$items = (array) apply_filters( 'chili_lokal_notice_items', $items, $only_loc );
		usort(
			$items,
			function ( $a, $b ) {
				return strcmp( $a['ab'], $b['ab'] );
			}
		);
		return $items;
	}

	/** Zeitzone für den Browser: Name (zum Beispiel Europe/Berlin) und Versatz in Minuten als Rückfall. */
	public static function zone() {
		$tz     = wp_timezone_string();
		$offset = (int) round( wp_timezone()->getOffset( new \DateTime( 'now', new \DateTimeZone( 'UTC' ) ) ) / 60 );
		if ( '' === $tz || '+' === $tz[0] || '-' === $tz[0] ) {
			$tz = '';
		}
		return array(
			'tz'     => $tz,
			'offset' => $offset,
			'h12'    => (bool) preg_match( '/[gh]/', (string) get_option( 'time_format' ) ) ? 1 : 0,
			'lang'   => (string) get_bloginfo( 'language' ),
		);
	}

	/**
	 * Daten eines Standorts für den Browser. Daraus berechnet das Skript „jetzt geöffnet“.
	 */
	public static function public_location( array $loc ) {
		$zone  = self::zone();
		$yest  = self::shift( self::today(), -1 );
		$types = self::absence_types();
		$sp    = array();
		foreach ( $loc['special'] as $s ) {
			if ( empty( $s['yearly'] ) && $s['date'] < $yest ) {
				continue;
			}
			$sp[] = array(
				'd' => $s['date'],
				'y' => empty( $s['yearly'] ) ? 0 : 1,
				's' => $s['slots'],
				'l' => $s['label'],
			);
		}
		$abs = array();
		foreach ( $loc['absences'] as $a ) {
			if ( $a['to'] < $yest || empty( $a['closed'] ) ) {
				continue;
			}
			$abs[] = array(
				'f' => $a['from'],
				't' => $a['to'],
				'l' => isset( $types[ $a['type'] ] ) ? $types[ $a['type'] ] : __( 'Absence', 'chili-lokal' ),
			);
		}
		return array(
			'id'      => $loc['id'],
			'name'    => $loc['name'],
			'tz'      => $zone['tz'],
			'offset'  => $zone['offset'],
			'hours'   => (object) $loc['hours'],
			'special' => $sp,
			'abs'     => $abs,
		);
	}

	/* ----------------------------------------------------------- Ladenbildschirm */

	public static function screen_defaults() {
		return array(
			'id'       => 'main',
			'name'     => __( 'Shop screen', 'chili-lokal' ),
			'token'    => '',
			'duration' => 12,
			'refresh'  => 5,
			'bg'       => '#101418',
			'accent'   => '#e53935',
			'clock'    => 1,
			'head'     => 1,
			'slides'   => array(),
		);
	}

	public static function normalize_screen( $raw, $id ) {
		$sc           = array_merge( self::screen_defaults(), is_array( $raw ) ? $raw : array() );
		$sc['id']     = $id;
		$sc['slides'] = is_array( $sc['slides'] ) ? array_values( $sc['slides'] ) : array();
		$d            = self::screen_defaults();
		$sc['bg']     = self::color( $sc['bg'], $d['bg'] );
		$sc['accent'] = self::color( $sc['accent'], $d['accent'] );
		return $sc;
	}

	/**
	 * Eine Folie bereinigen.
	 *
	 * @param array      $raw Eingabe.
	 * @param array|null $old Bisherige Folie (für Erweiterungen, die Felder erhalten wollen).
	 */
	public static function sanitize_slide( $raw, $old = null ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$types = self::slide_types();
		$type  = isset( $raw['type'] ) && isset( $types[ $raw['type'] ] ) ? $raw['type'] : 'text';
		$id    = isset( $raw['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $raw['id'] ) ) : '';
		$slide = array(
			'id'       => '' !== $id ? $id : self::new_id(),
			'type'     => $type,
			'title'    => sanitize_text_field( isset( $raw['title'] ) ? (string) $raw['title'] : '' ),
			'text'     => sanitize_textarea_field( isset( $raw['text'] ) ? (string) $raw['text'] : '' ),
			'image'    => esc_url_raw( isset( $raw['image'] ) ? (string) $raw['image'] : '', array( 'http', 'https' ) ),
			'fit'      => isset( $raw['fit'] ) && 'contain' === $raw['fit'] ? 'contain' : 'cover',
			'duration' => max( 0, min( 3600, isset( $raw['duration'] ) ? (int) $raw['duration'] : 0 ) ),
			'active'   => empty( $raw['active'] ) ? 0 : 1,
			'loc'      => isset( $raw['loc'] ) && '' !== $raw['loc'] ? sanitize_key( (string) $raw['loc'] ) : 'main',
		);
		/**
		 * Zusätzliche Felder einer Folie (Pro-Add-on: Zeitplan).
		 *
		 * @param array      $slide Bereinigte Folie.
		 * @param array      $raw   Eingabe.
		 * @param array|null $old   Bisherige Folie.
		 */
		return (array) apply_filters( 'chili_lokal_sanitize_slide', $slide, $raw, $old );
	}

	public static function sanitize_screen( array $in, $id ) {
		$d             = self::screen_defaults();
		$in            = array_merge( $d, $in );
		$name          = sanitize_text_field( (string) $in['name'] );
		$out           = array(
			'id'       => $id,
			'name'     => '' !== $name ? $name : $d['name'],
			'token'    => preg_replace( '/[^A-Za-z0-9]/', '', (string) $in['token'] ),
			'duration' => max( 3, min( 600, (int) $in['duration'] ) ),
			'refresh'  => max( 1, min( 240, (int) $in['refresh'] ) ),
			'bg'       => self::color( $in['bg'], $d['bg'] ),
			'accent'   => self::color( $in['accent'], $d['accent'] ),
			'clock'    => empty( $in['clock'] ) ? 0 : 1,
			'head'     => empty( $in['head'] ) ? 0 : 1,
			'slides'   => array(),
		);
		foreach ( (array) $in['slides'] as $slide ) {
			if ( is_array( $slide ) && ! empty( $slide['id'] ) ) {
				// Folien sind beim Speichern der einzelnen Folie bereits bereinigt worden.
				$out['slides'][] = $slide;
			}
		}
		return $out;
	}

	/** Alle Bildschirme (id => Daten). Das kostenlose Plugin kennt den Bildschirm „main“. */
	public static function screens() {
		if ( null === self::$screens ) {
			$list = array( 'main' => self::normalize_screen( get_option( self::SCREEN, array() ), 'main' ) );
			/**
			 * Weitere Bildschirme ergänzen.
			 *
			 * @param array $extra id => Bildschirmdaten.
			 */
			$extra = apply_filters( 'chili_lokal_screens', array() );
			if ( is_array( $extra ) ) {
				foreach ( $extra as $id => $raw ) {
					$id = sanitize_key( (string) $id );
					if ( '' === $id || 'main' === $id || ! is_array( $raw ) ) {
						continue;
					}
					$list[ $id ] = self::normalize_screen( $raw, $id );
				}
			}
			self::$screens = $list;
		}
		return self::$screens;
	}

	/** @return array|null */
	public static function screen( $id = 'main' ) {
		$id   = '' === (string) $id ? 'main' : sanitize_key( (string) $id );
		$list = self::screens();
		return isset( $list[ $id ] ) ? $list[ $id ] : null;
	}

	/**
	 * Teil eines Bildschirms speichern.
	 *
	 * @return bool
	 */
	public static function update_screen( $id, array $part ) {
		$sc = self::screen( $id );
		if ( ! $sc ) {
			return false;
		}
		$sc = self::sanitize_screen( array_merge( $sc, $part ), $sc['id'] );
		if ( 'main' === $sc['id'] ) {
			update_option( self::SCREEN, $sc, false );
			$ok = true;
		} else {
			/**
			 * Einen weiteren Bildschirm speichern (Pro-Add-on).
			 *
			 * @param bool   $saved Gespeichert?
			 * @param string $id    Bildschirm.
			 * @param array  $sc    Bereinigte Daten.
			 */
			$ok = (bool) apply_filters( 'chili_lokal_save_screen', false, $sc['id'], $sc );
		}
		self::flush();
		return $ok;
	}

	public static function new_token() {
		return wp_generate_password( 28, false, false );
	}

	/** Sorgt dafür, dass der Bildschirm einen geheimen Schlüssel hat. */
	public static function ensure_token( $id = 'main' ) {
		$sc = self::screen( $id );
		if ( $sc && '' === $sc['token'] ) {
			self::update_screen( $id, array( 'token' => self::new_token() ) );
			$sc = self::screen( $id );
		}
		return $sc ? $sc['token'] : '';
	}

	/** @return array|null */
	public static function screen_by_token( $token ) {
		$token = (string) $token;
		if ( strlen( $token ) < 16 ) {
			return null;
		}
		foreach ( self::screens() as $sc ) {
			if ( '' !== $sc['token'] && hash_equals( $sc['token'], $token ) ) {
				return $sc;
			}
		}
		return null;
	}

	public static function screen_url( array $sc ) {
		return '' === $sc['token'] ? '' : add_query_arg( 'chili_lokal_bildschirm', rawurlencode( $sc['token'] ), home_url( '/' ) );
	}
}
