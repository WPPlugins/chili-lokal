<?php
/**
 * Ladenbildschirm: eigene Vollbild-Seite ohne Theme, erreichbar über einen geheimen Link.
 *
 * Die Seite lädt nur Dateien dieses Plugins und Bilder aus der eigenen Mediathek.
 * Sie fragt regelmäßig einen kurzen Prüfwert ab und lädt sich neu, wenn sich Inhalte geändert haben.
 *
 * Erweiterungspunkte:
 *  - Filter chili_lokal_screen_payload (Daten für die Bildschirmseite)
 *  - Action chili_lokal_screen_scripts (zusätzliche Skripte, z. B. Zeitplan je Folie im Pro-Add-on)
 */

namespace Chili\Lokal;

defined( 'ABSPATH' ) || exit;

class Screen {

	const QUERY = 'chili_lokal_bildschirm';

	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	/** Daten für die Bildschirmseite. */
	public static function payload( array $sc ) {
		$slides = array();
		$used   = array( 'main' => true );
		foreach ( $sc['slides'] as $slide ) {
			if ( empty( $slide['active'] ) ) {
				continue;
			}
			if ( 'zeiten' === $slide['type'] ) {
				$used[ $slide['loc'] ] = true;
			}
			$slides[] = $slide;
		}
		$locs = array();
		foreach ( array_keys( $used ) as $id ) {
			$loc = Store::location( $id );
			if ( $loc ) {
				$locs[ $id ] = Store::public_location( $loc );
			}
		}
		$notes = array();
		foreach ( Store::notice_items() as $item ) {
			$notes[] = array(
				'von'        => $item['von'],
				'bis'        => $item['bis'],
				'titel'      => $item['titel'],
				'text'       => $item['text'],
				'vertretung' => $item['vertretung'],
			);
		}
		$main    = Store::location( 'main' );
		$payload = array(
			'name'     => $sc['name'],
			'firma'    => $main['name'],
			'duration' => (int) $sc['duration'],
			'refresh'  => (int) $sc['refresh'],
			'clock'    => (int) $sc['clock'],
			'head'     => (int) $sc['head'],
			'zone'     => Store::zone(),
			'slides'   => $slides,
			'locs'     => (object) $locs,
			'notes'    => $notes,
		);
		/**
		 * Daten der Bildschirmseite ändern.
		 *
		 * @param array $payload Daten.
		 * @param array $sc      Bildschirm.
		 */
		$payload      = (array) apply_filters( 'chili_lokal_screen_payload', $payload, $sc );
		$payload['v'] = md5( (string) wp_json_encode( $payload ) . '|' . $sc['bg'] . $sc['accent'] . CHILI_LOKAL_VERSION );
		return $payload;
	}

	public static function maybe_render() {
		if ( ! isset( $_GET[ self::QUERY ] ) || ! is_string( $_GET[ self::QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Public read access through a secret link.
			return;
		}
		$token = preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET[ self::QUERY ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- Public read access through a secret link.
		$sc    = Store::screen_by_token( $token );

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard-Konstante, die Cache-Plugins auswerten.
		}
		$can_send = ! headers_sent();
		if ( $can_send ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
		}

		if ( ! $sc ) {
			if ( $can_send ) {
				status_header( 404 );
				header( 'Content-Type: text/html; charset=utf-8' );
			}
			echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>' . esc_html__( 'Screen not found', 'chili-lokal' ) . '</title></head><body style="font-family:system-ui,sans-serif;padding:40px"><h1>' . esc_html__( 'This screen link is not valid.', 'chili-lokal' ) . '</h1><p>' . esc_html__( 'Please copy the current link from the admin area under “Chili Lokal” > “Shop screen”.', 'chili-lokal' ) . '</p></body></html>';
			exit;
		}

		$payload = self::payload( $sc );
		if ( isset( $_GET['stand'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_send_json( array( 'v' => $payload['v'] ) );
		}
		if ( $can_send ) {
			status_header( 200 );
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		self::render( $sc, $payload );
		exit;
	}

	/** Print the full HTML page of the screen. */
	public static function render( array $sc, array $payload ) {
		Front::register_assets();
		if ( ! wp_style_is( 'chili-lokal-screen', 'registered' ) ) {
			wp_register_style( 'chili-lokal-screen', CHILI_LOKAL_URL . 'assets/screen.css', array(), CHILI_LOKAL_VERSION );
			wp_register_script( 'chili-lokal-screen', CHILI_LOKAL_URL . 'assets/screen.js', array( 'chili-lokal' ), CHILI_LOKAL_VERSION, true );
			wp_set_script_translations( 'chili-lokal-screen', 'chili-lokal' );
		}
		$d      = Store::screen_defaults();
		$bg     = Store::color( $sc['bg'], $d['bg'] );
		$accent = Store::color( $sc['accent'], $d['accent'] );
		wp_add_inline_style(
			'chili-lokal-screen',
			':root{--bg:' . sanitize_hex_color( $bg ) . ';--fg:' . sanitize_hex_color( Store::contrast( $bg ) ) . ';--accent:' . sanitize_hex_color( $accent ) . ';--accentf:' . sanitize_hex_color( Store::contrast( $accent ) ) . '}'
		);
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $sc['name'] ); ?></title>
		<?php wp_print_styles( 'chili-lokal-screen' ); ?>
</head>
<body class="cls">
<header class="cls-head" id="cls-head"><span class="cls-name" id="cls-name"></span><span class="cls-clock" id="cls-clock"></span></header>
<main class="cls-stage" id="cls-stage"></main>
<noscript><p style="padding:40px;font-size:24px"><?php esc_html_e( 'JavaScript must be enabled in the browser for the shop screen.', 'chili-lokal' ); ?></p></noscript>
		<?php
		wp_print_inline_script_tag(
			(string) wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type' => 'application/json',
				'id'   => 'cls-data',
			)
		);
		wp_print_scripts( 'chili-lokal' );
		/**
		 * Additional scripts of the screen page (before the slides start).
		 *
		 * @param array $sc Screen.
		 */
		do_action( 'chili_lokal_screen_scripts', $sc );
		wp_print_scripts( 'chili-lokal-screen' );
		?>
</body>
</html>
		<?php
	}
}
