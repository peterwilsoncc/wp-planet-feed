<?php
/**
 * Tests for which posts the Planet WordPress feed includes.
 *
 * @package WpPlanetFeed
 */

namespace PWCC\WpPlanetFeed\Tests;

use PWCC\WpPlanetFeed\Taxonomy;
use WP_Query;
use WP_UnitTestCase;

/**
 * Test the combinations of the WordPress tag and the Planet WordPress term.
 *
 * A post is in the feed if it is marked for it, or if it is tagged WordPress
 * and left at the default. A post marked as not for the feed is never in it.
 */
class Test_Feed_Query extends WP_UnitTestCase {

	/**
	 * ID of the tag the default goes by.
	 *
	 * @var int
	 */
	public static $topic_tag_id;

	/**
	 * ID of a tag the feed knows nothing about.
	 *
	 * @var int
	 */
	public static $other_tag_id;

	/**
	 * Create the tags shared by the tests.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory instance.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$topic_tag_id = $factory->term->create(
			array(
				'taxonomy' => 'post_tag',
				'name'     => 'WordPress',
				'slug'     => Taxonomy\TOPIC_TAG,
			)
		);

		self::$other_tag_id = $factory->term->create(
			array(
				'taxonomy' => 'post_tag',
				'name'     => 'Taskmaster',
				'slug'     => 'taskmaster',
			)
		);
	}

	/**
	 * A post is in the feed for the right combination of terms.
	 *
	 * @dataProvider data_feed_includes_the_expected_posts
	 *
	 * @param bool     $is_tagged Whether the post is tagged WordPress.
	 * @param string[] $terms     Slugs of the Planet WordPress terms assigned to the post.
	 * @param bool     $expected  Whether the post belongs in the feed.
	 */
	public function test_feed_includes_the_expected_posts( $is_tagged, $terms, $expected ) {
		$post_id = self::factory()->post->create();

		wp_set_object_terms(
			$post_id,
			array( $is_tagged ? self::$topic_tag_id : self::$other_tag_id ),
			'post_tag'
		);

		if ( $terms ) {
			wp_set_object_terms( $post_id, $terms, Taxonomy\TAXONOMY );
		}

		$query = new WP_Query(
			array(
				'fields'                 => 'ids',
				'tax_query'              => Taxonomy\get_feed_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$this->assertSame(
			$expected ? array( $post_id ) : array(),
			$query->posts,
			$expected ? 'The post should be in the feed.' : 'The post should not be in the feed.'
		);
	}

	/**
	 * Data provider for test_feed_includes_the_expected_posts.
	 *
	 * @return array[] Test data.
	 */
	public function data_feed_includes_the_expected_posts() {
		return array(
			'tagged, no term'              => array( true, array(), true ),
			'tagged, default'              => array( true, array( Taxonomy\DEFAULT_TERM ), true ),
			'tagged, publish'              => array( true, array( Taxonomy\PUBLISH_TERM ), true ),
			'tagged, do not publish'       => array( true, array( Taxonomy\DO_NOT_PUBLISH_TERM ), false ),
			'untagged, no term'            => array( false, array(), false ),
			'untagged, default'            => array( false, array( Taxonomy\DEFAULT_TERM ), false ),
			'untagged, publish'            => array( false, array( Taxonomy\PUBLISH_TERM ), true ),
			'untagged, do not publish'     => array( false, array( Taxonomy\DO_NOT_PUBLISH_TERM ), false ),
			'tagged, publish and do not'   => array(
				true,
				array( Taxonomy\PUBLISH_TERM, Taxonomy\DO_NOT_PUBLISH_TERM ),
				false,
			),
			'untagged, publish and do not' => array(
				false,
				array( Taxonomy\PUBLISH_TERM, Taxonomy\DO_NOT_PUBLISH_TERM ),
				false,
			),
			'tagged, default and do not'   => array(
				true,
				array( Taxonomy\DEFAULT_TERM, Taxonomy\DO_NOT_PUBLISH_TERM ),
				false,
			),
		);
	}

	/**
	 * Only the posts that belong in the feed are in it.
	 *
	 * The cases above each query one post. This one puts the whole set in
	 * front of the query at once, which is how the feed meets them.
	 */
	public function test_feed_includes_only_the_expected_posts() {
		$expected = array();

		foreach ( $this->data_feed_includes_the_expected_posts() as $case ) {
			list( $is_tagged, $terms, $is_included ) = $case;

			$post_id = self::factory()->post->create();

			wp_set_object_terms(
				$post_id,
				array( $is_tagged ? self::$topic_tag_id : self::$other_tag_id ),
				'post_tag'
			);

			if ( $terms ) {
				wp_set_object_terms( $post_id, $terms, Taxonomy\TAXONOMY );
			}

			if ( $is_included ) {
				$expected[] = $post_id;
			}
		}

		$query = new WP_Query(
			array(
				'fields'                 => 'ids',
				'posts_per_page'         => 100,
				'tax_query'              => Taxonomy\get_feed_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$this->assertSameSets( $expected, $query->posts );
	}

	/**
	 * A post that is not published is not in the feed, however it is marked.
	 *
	 * @dataProvider data_feed_excludes_unpublished_posts
	 *
	 * @param string $status Post status.
	 */
	public function test_feed_excludes_unpublished_posts( $status ) {
		$postarr = array( 'post_status' => $status );

		// A post dated in the past is published on the spot, whatever it asks for.
		if ( 'future' === $status ) {
			$postarr['post_date']     = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			$postarr['post_date_gmt'] = $postarr['post_date'];
		}

		$post_id = self::factory()->post->create( $postarr );

		$this->assertSame( $status, get_post_status( $post_id ), 'The post should have the status under test.' );

		wp_set_object_terms( $post_id, array( self::$topic_tag_id ), 'post_tag' );
		wp_set_object_terms( $post_id, array( Taxonomy\PUBLISH_TERM ), Taxonomy\TAXONOMY );

		$query = new WP_Query(
			array(
				'fields'                 => 'ids',
				'tax_query'              => Taxonomy\get_feed_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$this->assertSame( array(), $query->posts );
	}

	/**
	 * Data provider for test_feed_excludes_unpublished_posts.
	 *
	 * @return array[] Test data.
	 */
	public function data_feed_excludes_unpublished_posts() {
		return array(
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'private' => array( 'private' ),
			'future'  => array( 'future' ),
		);
	}
}
