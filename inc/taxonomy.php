<?php
/**
 * The Planet WordPress taxonomy.
 *
 * A hidden taxonomy giving each post a say in whether it is syndicated to
 * Planet WordPress, overriding the WordPress tag the feed otherwise goes by.
 * The terms are the three states a post can be in: the default, in the feed,
 * and kept out of it.
 *
 * @package WpPlanetFeed
 */

namespace PWCC\WpPlanetFeed\Taxonomy;

use PWCC\WpPlanetFeed;
use WP_Post;

use const PWCC\WpPlanetFeed\BUFFER;

/**
 * The taxonomy name.
 */
const TAXONOMY = 'pwcc_planet_wp';

/**
 * The REST base of the taxonomy.
 *
 * The key the post's terms are read from and written to in the REST API, and
 * so the attribute the editor keeps them in.
 */
const REST_BASE = 'pwcc-planet-wp';

/**
 * The term for leaving the decision to the WordPress tag.
 */
const DEFAULT_TERM = 'planet-wp-default';

/**
 * The term for a post that belongs in the feed.
 */
const PUBLISH_TERM = 'planet-wp-publish';

/**
 * The term for a post that is kept out of the feed.
 */
const DO_NOT_PUBLISH_TERM = 'planet-wp-do-not-publish';

/**
 * The slug of the tag a post is syndicated for by default.
 */
const TOPIC_TAG = 'wordpress';

/**
 * The option the term IDs are stored in.
 */
const TERMS_OPTION = 'pwcc_planet_feed_terms';

/**
 * The version of the stored term IDs.
 *
 * Bump this to have the terms looked up and created again.
 */
const TERMS_VERSION = 1;

/**
 * The name of the editor script, as it is built.
 */
const SCRIPT_NAME = 'editor';

/**
 * Bootstrap the taxonomy.
 */
function bootstrap() {
	add_action( 'init', __NAMESPACE__ . '\\register' );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\enqueue_editor_assets' );
}

/**
 * Get the post types the taxonomy is registered for.
 *
 * @return string[] Post type names.
 */
function get_post_types() {
	/**
	 * Filters the post types a post can be syndicated from.
	 *
	 * @param string[] $post_types Post type names.
	 */
	return (array) apply_filters( 'pwcc_planet_feed_post_types', array( 'post' ) );
}

/**
 * Get the slug of the tag a post is syndicated for by default.
 *
 * @return string Tag slug.
 */
function get_topic_tag() {
	/**
	 * Filters the slug of the tag a post is syndicated for by default.
	 *
	 * @param string $slug Tag slug.
	 */
	return (string) apply_filters( 'pwcc_planet_feed_topic_tag', TOPIC_TAG );
}

/**
 * Register the taxonomy.
 *
 * The taxonomy is hidden: it has no admin UI of its own, as the editor panel
 * in src/editor.js is the only place it is set. It is in the REST API so that
 * panel can read and write it, which also exposes it to readers. That is
 * fine: the feed it controls is public.
 *
 * Runs on the `init` action.
 */
function register() {
	register_taxonomy(
		TAXONOMY,
		get_post_types(),
		array(
			'labels'             => array(
				'name'          => 'Planet WordPress',
				'singular_name' => 'Planet WordPress',
			),
			'description'        => 'Whether a post is syndicated to Planet WordPress.',
			'public'             => false,
			'publicly_queryable' => false,
			'hierarchical'       => false,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_nav_menus'  => false,
			'show_in_quick_edit' => false,
			'show_admin_column'  => false,
			'show_tagcloud'      => false,
			'show_in_rest'       => true,
			'rest_base'          => REST_BASE,
			'query_var'          => false,
			'rewrite'            => false,
			'capabilities'       => array(
				'manage_terms' => 'manage_categories',
				'edit_terms'   => 'manage_categories',
				'delete_terms' => 'manage_categories',
				'assign_terms' => 'edit_posts',
			),
		)
	);
}

/**
 * Get the name of each term, keyed by its slug.
 *
 * @return string[] Term names keyed by slug.
 */
function get_term_names() {
	return array(
		DEFAULT_TERM        => 'Planet WP Default',
		PUBLISH_TERM        => 'Planet WP Publish',
		DO_NOT_PUBLISH_TERM => 'Planet WP Do not publish',
	);
}

/**
 * Get the ID of each term, keyed by its slug, creating any that are missing.
 *
 * The IDs are stored in an autoloaded option, so the terms are looked up once
 * rather than on every request, and checked against the term cache, so IDs
 * left over from a term that has been deleted are not handed out: the editor
 * would write one to a post, and the post would quietly keep the setting it
 * had. A partial set is not stored, so a failure is retried on the next
 * request rather than cached.
 *
 * Only the editor needs the IDs. The feed goes by the slugs, see
 * `get_feed_tax_query()`, which hold whether or not the terms exist, so
 * nothing calls this on a front end request.
 *
 * @return int[] Term IDs keyed by slug. Empty if the terms could not be created.
 */
function get_term_ids() {
	$stored = get_option( TERMS_OPTION );

	if (
		is_array( $stored )
		&& isset( $stored['version'], $stored['terms'] )
		&& TERMS_VERSION === $stored['version']
		&& count( $stored['terms'] ) === count( get_term_names() )
		&& terms_exist( $stored['terms'] )
	) {
		return $stored['terms'];
	}

	$found = array();

	foreach ( get_term_names() as $slug => $name ) {
		$term = get_term_by( 'slug', $slug, TAXONOMY, ARRAY_A );

		if ( ! $term ) {
			$term = wp_insert_term( $name, TAXONOMY, array( 'slug' => $slug ) );
		}

		if ( is_wp_error( $term ) || ! isset( $term['term_id'] ) ) {
			// Try again on the next request rather than store half a set.
			return array();
		}

		$found[ $slug ] = (int) $term['term_id'];
	}

	update_option(
		TERMS_OPTION,
		array(
			'version' => TERMS_VERSION,
			'terms'   => $found,
		),
		true
	);

	return $found;
}

/**
 * Whether every one of the given terms is still there.
 *
 * @param int[] $term_ids Term IDs.
 * @return bool True if each term exists, false otherwise.
 */
function terms_exist( $term_ids ) {
	foreach ( $term_ids as $term_id ) {
		if ( ! get_term( $term_id, TAXONOMY ) instanceof \WP_Term ) {
			return false;
		}
	}

	return true;
}

/**
 * Get the tax query for the Planet WordPress feed.
 *
 * A post is in the feed if it is marked for it, or if it is tagged WordPress
 * and has been left at the default. A post marked as not for the feed is
 * never in it, however it is tagged.
 *
 * @return array The tax query.
 */
function get_feed_tax_query() {
	return array(
		'relation' => 'AND',
		array(
			'taxonomy' => TAXONOMY,
			'field'    => 'slug',
			'terms'    => array( DO_NOT_PUBLISH_TERM ),
			'operator' => 'NOT IN',
		),
		array(
			'relation' => 'OR',
			array(
				'taxonomy' => TAXONOMY,
				'field'    => 'slug',
				'terms'    => array( PUBLISH_TERM ),
			),
			array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => array( get_topic_tag() ),
			),
		),
	);
}

/**
 * Enqueue the editor panel the taxonomy is set in.
 *
 * Runs on the `enqueue_block_editor_assets` action. Only enqueued for the
 * post types the taxonomy is registered for, so the panel is not registered
 * where it has nothing to set.
 */
function enqueue_editor_assets() {
	$post  = get_post();
	$asset = WpPlanetFeed\get_asset( SCRIPT_NAME );

	// A checkout `npm run build` has not been run in has no script to enqueue.
	if (
		null === $asset
		|| ! $post instanceof WP_Post
		|| ! in_array( $post->post_type, get_post_types(), true )
	) {
		return;
	}

	$handle = 'wp-planet-feed-editor';

	wp_enqueue_script(
		$handle,
		plugins_url( 'build/editor.js', WpPlanetFeed\get_plugin_file() ),
		$asset['dependencies'],
		$asset['version'],
		true
	);

	wp_add_inline_script(
		$handle,
		'window.wpPlanetFeed = ' . wp_json_encode( get_editor_settings() ) . ';',
		'before'
	);

	if ( ! file_exists( WpPlanetFeed\get_build_dir() . 'editor.css' ) ) {
		return;
	}

	wp_enqueue_style(
		$handle,
		plugins_url( 'build/editor.css', WpPlanetFeed\get_plugin_file() ),
		array(),
		$asset['version']
	);

	// The build writes build/editor-rtl.css beside it.
	wp_style_add_data( $handle, 'rtl', 'replace' );
}

/**
 * Get the settings the editor panel is built from.
 *
 * @return array {
 *     Editor settings.
 *
 *     @type string $restBase   The post attribute the terms are kept in.
 *     @type int[]  $terms      ID of each term, keyed by the value it stands for.
 *     @type string $topicTag   Slug of the tag a post is syndicated for by default.
 *     @type int    $topicTagId ID of that tag, 0 if the site has not used it yet.
 *     @type int    $buffer     Seconds a post is held back from the feed for.
 * }
 */
function get_editor_settings() {
	$topic_tag = get_term_by( 'slug', get_topic_tag(), 'post_tag' );
	$term_ids  = get_term_ids();

	return array(
		'restBase'   => REST_BASE,
		'terms'      => array(
			'default'      => $term_ids[ DEFAULT_TERM ] ?? 0,
			'publish'      => $term_ids[ PUBLISH_TERM ] ?? 0,
			'doNotPublish' => $term_ids[ DO_NOT_PUBLISH_TERM ] ?? 0,
		),
		'topicTag'   => get_topic_tag(),
		'topicTagId' => $topic_tag ? (int) $topic_tag->term_id : 0,
		'buffer'     => BUFFER,
	);
}
