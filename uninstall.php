<?php
/**
 * Uninstall cleanup for Locations for Posts.
 *
 * Removes the plugin's option only. Location terms and their post
 * assignments are left in place so content isn't lost if the plugin
 * is reinstalled.
 *
 * @package LocationsForPosts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $locations_for_posts_site_id ) {
		switch_to_blog( $locations_for_posts_site_id );
		delete_option( 'locations_for_posts_rewrite_version' );
		delete_option( 'locations_for_posts_db_version' );
		restore_current_blog();
	}
} else {
	delete_option( 'locations_for_posts_rewrite_version' );
	delete_option( 'locations_for_posts_db_version' );
}
