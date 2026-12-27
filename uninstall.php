<?php
/**
 * Deinstallation: löscht Daten nur, wenn das in den Einstellungen ausdrücklich gewählt wurde.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$chili_lokal_settings = get_option( 'chili_lokal_settings', array() );
if ( empty( $chili_lokal_settings['delete_on_uninstall'] ) ) {
	return;
}

delete_option( 'chili_lokal_settings' );
delete_option( 'chili_lokal_location' );
delete_option( 'chili_lokal_screen' );
