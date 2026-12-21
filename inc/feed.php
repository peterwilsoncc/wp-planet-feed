<?php
/**
 * The Planet WordPress feed.
 *
 * The custom Atom feed at /feed/planet-wordpress/, and the filters that
 * shape its contents.
 *
 * @package WpPlanetFeed
 */

namespace PWCC\WpPlanetFeed\Feed;

use PWCC\WpPlanetFeed;
use PWCC\WpPlanetFeed\Taxonomy;

use const PWCC\WpPlanetFeed\BUFFER;

/**
 * Bootstrap the feed.
 */
function bootstrap() {
	add_action( 'init', __NAMESPACE__ . '\\rewrite_rules' );
	add_action( 'parse_request', __NAMESPACE__ . '\\parse_request' );
}

/**
 * Check if the current request is for the Planet WordPress feed.
 *
 * This function uses a static variable to store the state of whether
 * the current request is for the Planet WordPress feed.
 *
 * This is really just used as a safety check in case I do something
 * silly with the adding the `get_post_modified_time` filter.
 *
 * @param bool|null $update If provided, updates the static variable.
 *                      If null, returns the current state.
 * @return bool True if the current request is for the Planet WordPress feed,
 *          false otherwise.
 */
function is_planet_wordpress_feed( $update = null ) {
	static $is_planet_wordpress_feed = null;

	if ( null !== $update ) {
		$is_planet_wordpress_feed = $update;
	}

	return (bool) $is_planet_wordpress_feed;
}

/**
 * Add rewrite rules.
 *
 * Create the rewrite rule for the custom feed.
 *
 * @global \WP $wp WordPress request object.
 */
function rewrite_rules() {
	add_rewrite_rule(
		'^feed/planet-wordpress/?$',
		'index.php?planet-wordpress=1',
		'top'
	);

	global $wp;
	$wp->add_query_var( 'planet-wordpress' );
}

/**
 * Parse the request.
 *
 * If the request is for the custom feed, alter the query vars
 * to indicate it's a feed and register the filter for posts.
 *
 * @param \WP $wp WordPress request object.
 */
function parse_request( $wp ) {
	if (
		! isset( $wp->query_vars['planet-wordpress'] )
	) {
		return;
	}

	$wp->query_vars['feed'] = 'atom';
	is_planet_wordpress_feed( true );

	// Filter the published and modified times for posts and the feed.
	add_filter( 'get_post_time', __NAMESPACE__ . '\\filter_post_time', 10, 3 );
	add_filter( 'get_post_modified_time', __NAMESPACE__ . '\\filter_post_modified_time', 10, 3 );
	add_filter( 'get_feed_build_date', __NAMESPACE__ . '\\filter_feed_build_date', 10, 2 );
	add_filter( 'wpseo_include_rss_footer', __NAMESPACE__ . '\\filter_wpseo_include_rss_footer', 10, 2 );
	add_filter( 'the_content_more_link', __NAMESPACE__ . '\\filter_the_content_more_link' );

	// Filter the query to posts tagged WordPress.
	add_action(
		'pre_get_posts',
		__NAMESPACE__ . '\\filter_posts'
	);
}

/**
 * Get the query arguments the feed is built from.
 *
 * The posts the Planet WordPress taxonomy says belong in the feed, published
 * long enough ago to have cleared the buffer.
 *
 * @return array Query arguments.
 */
function get_feed_query_args() {
	return array(
		'tax_query'  => Taxonomy\get_feed_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		'date_query' => get_feed_date_query(),
	);
}

/**
 * Get the date query that holds a post back from the feed.
 *
 * A post is out of the feed until it has been published for the length of
 * the buffer, so there is time to fix a typo, or to take the post down
 * again, before it is syndicated.
 *
 * The published time is compared in GMT, as the stored GMT dates are, rather
 * than against the site's clock.
 *
 * @return array The date query.
 */
function get_feed_date_query() {
	return array(
		array(
			'column'    => 'post_date_gmt',
			'before'    => gmdate( 'Y-m-d H:i:s', time() - BUFFER ),
			'inclusive' => true,
		),
	);
}

/**
 * Filter the posts.
 *
 * If the query is for the custom feed, filter the posts to the ones that
 * belong in it, see `get_feed_query_args()`.
 *
 * @param \WP_Query $query WordPress query object.
 */
function filter_posts( $query ) {
	if ( ! is_admin() && $query->is_main_query() && $query->is_feed() ) {
		foreach ( get_feed_query_args() as $key => $value ) {
			$query->set( $key, $value );
		}
	}
}

/**
 * Filter the post's published time for the Planet WordPress feed.
 *
 * The time is moved forward by the buffer, in GMT and in the site's own
 * time, so the moment a post reaches the planet is the moment it claims to
 * have been published. Without it a post would arrive already half an hour
 * old, and sort below posts the planet has had all along.
 *
 * Runs on the `get_post_time` filter, so it reaches the feed alone: the
 * filter is only added for this request, see `parse_request()`.
 *
 * @param string|int $time   The post time, as `get_post_time()` formatted it.
 * @param string     $format The format for the time.
 * @param bool       $gmt    Whether the time is in GMT.
 * @return string|int The buffered time in the same format.
 */
function filter_post_time( $time, $format, $gmt ) {
	if ( ! is_planet_wordpress_feed() ) {
		return $time;
	}

	$post = get_post();

	// This should never be the case but it's here just in case.
	if ( ! $post ) {
		return $time;
	}

	$datetime = get_post_datetime( $post, 'date', $gmt ? 'gmt' : 'local' );

	if ( false === $datetime ) {
		return $time;
	}

	$datetime = $datetime->modify( '+' . BUFFER . ' seconds' );

	if ( 'U' === $format || 'G' === $format ) {
		$timestamp = $datetime->getTimestamp();

		/*
		 * A sum of the timestamp and the offset, as `get_post_time()` itself
		 * returns for a local time. Ideally never used, but it is not this
		 * filter's place to put it right.
		 */
		if ( ! $gmt ) {
			$timestamp += $datetime->getOffset();
		}

		return $timestamp;
	}

	/*
	 * `get_post_datetime()` hands back the time in the site's own timezone
	 * whichever source it was asked for, so a GMT time has to be put back
	 * into GMT before it is formatted, as `get_post_time()` does.
	 */
	if ( $gmt ) {
		$datetime = $datetime->setTimezone( new \DateTimeZone( 'UTC' ) );
	}

	return $datetime->format( $format );
}

/**
 * Filter the post modified time for the Planet WordPress feed.
 *
 * This function returns the post time instead of the modified time
 * to ensure that editing a post does not rebump the post in the
 * Planet WordPress feed. The published time it hands back carries the
 * buffer, see `filter_post_time()`, so both times move together.
 *
 * Runs on the `get_post_modified_time` filter.
 *
 * @param string $time   The original modified time.
 * @param string $format The format for the time.
 * @param bool   $gmt    Whether to return the time in GMT.
 * @return string|false The post time in the specified format, or false if no post.
 */
function filter_post_modified_time( $time, $format, $gmt ) {
	if ( ! is_planet_wordpress_feed() ) {
		return $time;
	}

	$post = get_post();

	// This should never be the case but it's here just in case.
	if ( ! $post ) {
		return false;
	}

	// This is here to prevent the full content from being displayed in the feed.
	// It didn't work when I tried it on the `rss_tag_pre` hook.
	global $more;
	//phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- I know what I'm doing here.
	$more = false;

	return get_post_time( $format, $gmt );
}

/**
 * Filter the feed build date.
 *
 * This function returns the latest post's published date
 * to ensure that editing a post does not rebump the feed's build date.
 *
 * Runs on the `get_feed_build_date` filter.
 *
 * @global WP_Query $wp_query WordPress Query object.
 *
 * @param string|false $max_modified_time Date the last post or comment was modified in the query, in UTC.
 *                                        False on failure.
 * @param string       $format            The date format requested in get_feed_build_date().
 * @return string|false The modified build date.
 */
function filter_feed_build_date( $max_modified_time, $format ) {
	global $wp_query;

	if ( ! $max_modified_time || ! is_planet_wordpress_feed() ) {
		return $max_modified_time;
	}

	$datetime          = false;
	$max_modified_time = false;
	$utc               = new \DateTimeZone( 'UTC' );

	if ( ! empty( $wp_query ) && $wp_query->have_posts() ) {
		// Extract the post modified times from the posts.
		$modified_times = wp_list_pluck( $wp_query->posts, 'post_date_gmt' );

		// If this is a comment feed, check those objects too.
		if ( $wp_query->is_comment_feed() && $wp_query->comment_count ) {
			// Extract the comment modified times from the comments.
			$comment_times = wp_list_pluck( $wp_query->comments, 'comment_date_gmt' );

			// Add the comment times to the post times for comparison.
			$modified_times = array_merge( $modified_times, $comment_times );
		}

		// Determine the maximum modified time.
		$datetime = date_create_immutable_from_format( 'Y-m-d H:i:s', max( $modified_times ), $utc );
	}

	if ( false === $datetime ) {
		// Fall back to last time any post was modified or published.
		$datetime = date_create_immutable_from_format( 'Y-m-d H:i:s', get_lastpostdate( 'GMT' ), $utc );
	}

	if ( false !== $datetime ) {
		/*
		 * The entries carry the buffer, so the feed does too: a post reaches
		 * the feed a buffer after it was published, which is the moment the
		 * feed last changed. Without it the feed would report itself as
		 * older than the newest entry in it, and an aggregator that trusts
		 * the build date could pass the post by.
		 */
		$datetime = $datetime->modify( '+' . BUFFER . ' seconds' );

		$max_modified_time = $datetime->format( $format );
	}

	return $max_modified_time;
}

/**
 * Filter the read more link for the content in the Planet WordPress feed.
 *
 * Modifies the "Read More" link to point to the post on the main site and
 * include the site name and domain.
 *
 * Runs on the `the_content_more_link` filter.
 *
 * @param string $link The original "Read More" link.
 * @return string The modified "Read More" link.
 */
function filter_the_content_more_link( $link ) {
	if ( ! is_planet_wordpress_feed() ) {
		return $link;
	}

	$home_url    = home_url();
	$home_domain = wp_parse_url( $home_url, PHP_URL_HOST );

	$link = sprintf(
		'<p>Continue reading <a href="%s">%s</a> on <a href="%s" rel="nofollow">%s</a></p>',
		get_permalink(),
		the_title_attribute(
			array(
				'echo' => false,
				'post' => get_post(),
			)
		),
		esc_url( $home_url ),
		esc_html( $home_domain )
	);

	return $link;
}

/**
 * Remove the Yoast SEO RSS footer from the Planet WordPress content.
 *
 * This is used in conjunction with the custom "Read More" link to ensure
 * that the content is not duplicated in the footer of the content.
 *
 * Runs on the `wpseo_include_rss_footer` filter.
 *
 * @param bool   $include_footer Whether to include the Yoast SEO RSS footer.
 * @param string $context      The context of the RSS content - 'full' or 'excerpt'.
 * @return bool The modified value whether to include the Yoast SEO RSS footer.
 */
function filter_wpseo_include_rss_footer( $include_footer, $context ) {
	if ( ! is_planet_wordpress_feed() || 'full' !== $context ) {
		return $include_footer;
	}

	return false;
}
