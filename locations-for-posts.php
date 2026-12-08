<?php
/**
 * Plugin Name:       Locations for Posts
 * Plugin URI:        https://uxlthemes.com/plugins/
 * Description:       Adds a hierarchical "Locations" taxonomy to posts, available in the block editor, with /location/ archives that work without re-saving permalinks. Also adds a "Link to term archive" setting to the Post Terms block.
 * Author:            UXL Themes
 * Author URI:        https://uxlthemes.com
 * Version:           1.1.2
 * Requires at least: 5.8
 * Requires PHP:      7.0
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       locations-for-posts
 *
 * @package LocationsForPosts
 */

defined( 'ABSPATH' ) || exit;

define( 'LOCATIONS_FOR_POSTS_VERSION', '1.1.2' );

/**
 * Taxonomy name (prefixed to avoid clashes). The public URL slug stays "location".
 */
define( 'LOCATIONS_FOR_POSTS_TAXONOMY', 'locations_for_posts_location' );

/**
 * Bump this whenever the taxonomy's rewrite rules change (slug, new taxonomy, etc.)
 * so existing installs flush their rewrite rules once after updating.
 */
define( 'LOCATIONS_FOR_POSTS_REWRITE_VERSION', '1.0.0' );

/**
 * Register the Locations taxonomy.
 */
function locations_for_posts_register_taxonomy() {
	$labels = array(
		'name'              => _x( 'Locations', 'taxonomy general name', 'locations-for-posts' ),
		'singular_name'     => _x( 'Location', 'taxonomy singular name', 'locations-for-posts' ),
		'search_items'      => __( 'Search Locations', 'locations-for-posts' ),
		'all_items'         => __( 'All Locations', 'locations-for-posts' ),
		'parent_item'       => __( 'Parent Location', 'locations-for-posts' ),
		'parent_item_colon' => __( 'Parent Location:', 'locations-for-posts' ),
		'edit_item'         => __( 'Edit Location', 'locations-for-posts' ),
		'view_item'         => __( 'View Location', 'locations-for-posts' ),
		'update_item'       => __( 'Update Location', 'locations-for-posts' ),
		'add_new_item'      => __( 'Add New Location', 'locations-for-posts' ),
		'new_item_name'     => __( 'New Location Name', 'locations-for-posts' ),
		'not_found'         => __( 'No locations found.', 'locations-for-posts' ),
		'back_to_items'     => __( '&larr; Go to Locations', 'locations-for-posts' ),
		'menu_name'         => __( 'Locations', 'locations-for-posts' ),
	);

	$args = array(
		'hierarchical'       => true,
		'labels'             => $labels,
		'public'             => true,
		'show_ui'            => true,
		'show_admin_column'  => true,
		'show_in_quick_edit' => true,
		'show_in_rest'       => true,        // Required for the block editor sidebar panel.
		'rest_base'          => 'locations', // /wp-json/wp/v2/locations
		'query_var'          => true,
		'rewrite'            => array(
			'slug'         => 'location',
			'with_front'   => true,
			'hierarchical' => true,          // /location/parent/child/
		),
	);

	register_taxonomy( LOCATIONS_FOR_POSTS_TAXONOMY, array( 'post' ), $args );
}
add_action( 'init', 'locations_for_posts_register_taxonomy' );

/**
 * Flush rewrite rules once whenever LOCATIONS_FOR_POSTS_REWRITE_VERSION changes.
 *
 * Covers plugin updates (which don't fire activation hooks) and multisite
 * network activation (where the activation hook only runs on one site).
 * Runs at priority 20, after the taxonomy is registered.
 */
function locations_for_posts_maybe_flush_rewrite_rules() {
	if ( get_option( 'locations_for_posts_rewrite_version' ) !== LOCATIONS_FOR_POSTS_REWRITE_VERSION ) {
		flush_rewrite_rules( false ); // Soft flush: don't rewrite .htaccess.
		update_option( 'locations_for_posts_rewrite_version', LOCATIONS_FOR_POSTS_REWRITE_VERSION );
	}
}
add_action( 'init', 'locations_for_posts_maybe_flush_rewrite_rules', 20 );

/**
 * Database version. Used to run one-off data migrations after updates.
 */
define( 'LOCATIONS_FOR_POSTS_DB_VERSION', '1.1.2' );

/**
 * Run any pending data migrations once per site.
 *
 * Runs at priority 11, after the taxonomy is registered (priority 10) so
 * caches can be cleared properly, and before rewrite rules are flushed (20).
 */
function locations_for_posts_maybe_migrate() {
	$installed = get_option( 'locations_for_posts_db_version', '0' );

	if ( version_compare( $installed, LOCATIONS_FOR_POSTS_DB_VERSION, '>=' ) ) {
		return;
	}

	if ( version_compare( $installed, '1.1.2', '<' ) ) {
		locations_for_posts_migrate_legacy_taxonomy();
	}

	update_option( 'locations_for_posts_db_version', LOCATIONS_FOR_POSTS_DB_VERSION );
}
add_action( 'init', 'locations_for_posts_maybe_migrate', 11 );

/**
 * 1.1.2: move data from the old `lfp_location` taxonomy name to the new one.
 *
 * - Terms (and so their post assignments, parents, descriptions and meta).
 * - Post Terms blocks saved in posts, templates, template parts and patterns.
 * - Navigation menu items that link to a location.
 *
 * Safe to run more than once: each query only matches the old name.
 */
function locations_for_posts_migrate_legacy_taxonomy() {
	global $wpdb;

	$old = 'lfp_location';
	$new = LOCATIONS_FOR_POSTS_TAXONOMY;

	// Terms. Collect IDs first so caches can be cleared afterwards.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$term_ids = $wpdb->get_col(
		$wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $old )
	);

	if ( $term_ids ) {
		$object_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE tt.taxonomy = %s",
				$old
			)
		);

		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => $new ), array( 'taxonomy' => $old ) );

		delete_option( $old . '_children' );
		clean_term_cache( array_map( 'intval', $term_ids ), $new );
		if ( $object_ids ) {
			clean_object_term_cache( array_map( 'intval', $object_ids ), 'post' );
		}
	}

	// Post Terms blocks: <!-- wp:post-terms {"term":"lfp_location"} /-->.
	$search  = '"term":"' . $old . '"';
	$replace = '"term":"' . $new . '"';

	$post_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s",
			'%' . $wpdb->esc_like( $search ) . '%'
		)
	);

	if ( $post_ids ) {
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s ) WHERE post_content LIKE %s",
				$search,
				$replace,
				'%' . $wpdb->esc_like( $search ) . '%'
			)
		);
		foreach ( $post_ids as $post_id ) {
			clean_post_cache( (int) $post_id );
		}
	}

	// Navigation menu items linking to a location.
	$menu_item_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object' AND meta_value = %s",
			$old
		)
	);

	if ( $menu_item_ids ) {
		$wpdb->update(
			$wpdb->postmeta,
			array( 'meta_value' => $new ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
			array(
				'meta_key'   => '_menu_item_object', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value' => $old, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
			)
		);
		foreach ( $menu_item_ids as $menu_item_id ) {
			wp_cache_delete( (int) $menu_item_id, 'post_meta' );
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	// The old plugin's option is no longer used.
	delete_option( 'lfp_rewrite_version' );
}

/**
 * Activation: register the taxonomy so its rules exist, then flush.
 */
function locations_for_posts_activate() {
	locations_for_posts_register_taxonomy();
	locations_for_posts_maybe_migrate();
	flush_rewrite_rules();
	update_option( 'locations_for_posts_rewrite_version', LOCATIONS_FOR_POSTS_REWRITE_VERSION );
}
register_activation_hook( __FILE__, 'locations_for_posts_activate' );

/**
 * Deactivation: remove the taxonomy's rules and flush.
 *
 * The stored version is deleted so the rules are rebuilt on any site
 * where the plugin is later re-enabled without the activation hook firing.
 */
function locations_for_posts_deactivate() {
	unregister_taxonomy( LOCATIONS_FOR_POSTS_TAXONOMY );
	flush_rewrite_rules();
	delete_option( 'locations_for_posts_rewrite_version' );
}
register_deactivation_hook( __FILE__, 'locations_for_posts_deactivate' );

/*
 * -------------------------------------------------------------------------
 * Post Terms block: "Link to term archive" setting.
 *
 * Adds an `lfpIsLink` attribute (default true) to core/post-terms. When it's
 * switched off, term links are replaced with plain text on render.
 * -------------------------------------------------------------------------
 */

/**
 * Register the attribute server-side as well, so it's recognised by the
 * REST API and block validation, not just in the editor.
 *
 * @param array  $args       Block type arguments.
 * @param string $block_type Block type name.
 * @return array
 */
function locations_for_posts_post_terms_register_attribute( $args, $block_type ) {
	if ( 'core/post-terms' === $block_type ) {
		$args['attributes']['lfpIsLink']     = array(
			'type'    => 'boolean',
			'default' => true,
		);
		$args['attributes']['lfpLinkTarget'] = array(
			'type'    => 'string',
			'default' => '_self',
		);
	}
	return $args;
}
add_filter( 'register_block_type_args', 'locations_for_posts_post_terms_register_attribute', 10, 2 );

/**
 * Load the editor script that adds the toggle.
 */
function locations_for_posts_enqueue_editor_script() {
	wp_enqueue_script(
		'locations-for-posts-post-terms-link',
		plugins_url( 'assets/post-terms-link.js', __FILE__ ),
		array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		LOCATIONS_FOR_POSTS_VERSION,
		true
	);
	wp_set_script_translations( 'locations-for-posts-post-terms-link', 'locations-for-posts' );
}
add_action( 'enqueue_block_editor_assets', 'locations_for_posts_enqueue_editor_script' );

/**
 * Load the editor preview styles. Uses enqueue_block_assets (admin only)
 * so the styles also reach the iframed editor canvas.
 */
function locations_for_posts_enqueue_editor_styles() {
	if ( ! is_admin() ) {
		return;
	}
	wp_enqueue_style(
		'locations-for-posts-editor',
		plugins_url( 'assets/editor.css', __FILE__ ),
		array(),
		LOCATIONS_FOR_POSTS_VERSION
	);
}
add_action( 'enqueue_block_assets', 'locations_for_posts_enqueue_editor_styles' );

/**
 * Apply the Post Terms link settings on render.
 *
 * - "Link to term archive" off: term links are replaced with plain text, each
 *   wrapped in a span so themes can still style it.
 * - "Open in new tab" on (and links on): term links get target="_blank".
 *
 * Only anchors with rel="tag" (the term links WordPress outputs) are changed,
 * so any links in the block's prefix or suffix are left alone.
 *
 * @param string $block_content Rendered block HTML.
 * @param array  $block         Parsed block.
 * @return string
 */
function locations_for_posts_render_post_terms( $block_content, $block ) {
	$attrs = isset( $block['attrs'] ) ? $block['attrs'] : array();

	// Links off.
	if ( isset( $attrs['lfpIsLink'] ) && false === $attrs['lfpIsLink'] ) {
		return preg_replace(
			'#<a\s[^>]*\brel=(["\'])[^"\']*\btag\b[^"\']*\1[^>]*>(.*?)</a>#is',
			'<span class="lfp-term">$2</span>',
			$block_content
		);
	}

	// Links on, open in new tab.
	if ( isset( $attrs['lfpLinkTarget'] ) && '_blank' === $attrs['lfpLinkTarget'] ) {
		return preg_replace(
			'#<a(\s(?![^>]*\btarget=)[^>]*\brel=(["\'])[^"\']*\btag\b[^"\']*\2[^>]*)>#i',
			'<a$1 target="_blank">',
			$block_content
		);
	}

	return $block_content;
}
add_filter( 'render_block_core/post-terms', 'locations_for_posts_render_post_terms', 10, 2 );
