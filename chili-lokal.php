<?php
/**
 * Plugin Name:       Chili Lokal – Opening hours, vacation notice, call button and shop screen
 * Plugin URI:        https://chili-cooperation.com/wp-apps/#lokal
 * Description:       For local businesses: opening hours with "open now", vacation notice with substitute, call button and shop screen, all from one set of data.
 * Version:           0.1.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Chili Cooperation
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chili-lokal
 *
 * Hinweis: Dieses Plugin ist ein Hilfsmittel und keine Rechts-, Steuer- oder Datenschutzberatung.
 * Für die Richtigkeit der Angaben (Zeiten, Feiertage, Kontaktwege) ist der Betreiber der Website verantwortlich.
 *
 * @package Chili\Lokal
 */

defined( 'ABSPATH' ) || exit;

define( 'CHILI_LOKAL_VERSION', '0.1.1' );
define( 'CHILI_LOKAL_FILE', __FILE__ );
define( 'CHILI_LOKAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHILI_LOKAL_URL', plugin_dir_url( __FILE__ ) );

require_once CHILI_LOKAL_DIR . 'includes/class-store.php';
require_once CHILI_LOKAL_DIR . 'includes/class-front.php';
require_once CHILI_LOKAL_DIR . 'includes/class-screen.php';
require_once CHILI_LOKAL_DIR . 'includes/class-admin.php';

register_activation_hook(
	__FILE__,
	function () {
		\Chili\Lokal\Store::ensure_token( 'main' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		\Chili\Lokal\Front::boot();
		\Chili\Lokal\Screen::boot();
		if ( is_admin() ) {
			\Chili\Lokal\Admin::boot();
		}
		/**
		 * Erweiterungen (zum Beispiel das Pro-Add-on) hängen sich hier ein.
		 */
		do_action( 'chili_lokal_loaded' );
	}
);
