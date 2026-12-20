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
	 * The slug of a tag the feed knows nothing about.
	 */
	const OTHER_TAG = 'taskmaster';

	/**
	 * Create the tags shared by the tests.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory instance.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		$factory->term->create(
			array(
				'taxonomy' => 'post_tag',
				'name'     => 'WordPress',
				'slug'     => Taxonomy\TOPIC_TAG,
			)
		);

		$factory->term->create(
			array(
				'taxonomy' => 'post_tag',
				'name'     => 'Taskmaster',
				'slug'     => self::OTHER_TAG,
			)
		);
	}

	/**
	 * Create a post, tagged and marked as the case asks.
	 *
	 * @param string   $tag   Slug of the tag the post carries, an empty string for none.
	 * @param string[] $terms Slugs of the Planet WordPress terms assigned to the post.
	 * @return int The post ID.
	 */
	private function create_post( $tag, $terms ) {
		$post_id = self::factory()->post->create();

		if ( '' !== $tag ) {
			$term = get_term_by( 'slug', $tag, 'post_tag' );

			$this->assertInstanceOf( \WP_Term::class, $term, "The $tag tag should exist." );

			wp_set_object_terms( $post_id, array( $term->term_id ), 'post_tag' );
		}

		if ( $terms ) {
			wp_set_object_terms( $post_id, $terms, Taxonomy\TAXONOMY );
		}

		return $post_id;
	}

	/**
	 * A post is in the feed for the right combination of terms.
	 *
	 * @dataProvider data_feed_includes_the_expected_posts
	 *
	 * @param string   $tag      Slug of the tag the post carries, an empty string for none.
	 * @param string[] $terms    Slugs of the Planet WordPress terms assigned to the post.
	 * @param bool     $expected Whether the post belongs in the feed.
	 */
	public function test_feed_includes_the_expected_posts( $tag, $terms, $expected ) {
		$post_id = $this->create_post( $tag, $terms );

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
	 * Data provider for:
	 * - test_feed_includes_the_expected_posts
	 * - test_feed_includes_only_the_expected_posts
	 *
	 * Every combination of the tag a post carries and the term it is marked
	 * with, plus the contradictory pairs of terms, which the editor does not
	 * offer but the database allows.
	 *
	 * @return array[] Test data.
	 */
	public function data_feed_includes_the_expected_posts() {
		return array(
			// Tagged WordPress: in the feed unless it says otherwise.
			'tagged wordpress, no term'                 => array( Taxonomy\TOPIC_TAG, array(), true ),
			'tagged wordpress, default'                 => array( Taxonomy\TOPIC_TAG, array( Taxonomy\DEFAULT_TERM ), true ),
			'tagged wordpress, publish'                 => array( Taxonomy\TOPIC_TAG, array( Taxonomy\PUBLISH_TERM ), true ),
			'tagged wordpress, do not publish'          => array( Taxonomy\TOPIC_TAG, array( Taxonomy\DO_NOT_PUBLISH_TERM ), false ),

			// Tagged something else: out of the feed unless it says otherwise.
			'tagged taskmaster, no term'                => array( self::OTHER_TAG, array(), false ),
			'tagged taskmaster, default'                => array( self::OTHER_TAG, array( Taxonomy\DEFAULT_TERM ), false ),
			'tagged taskmaster, publish'                => array( self::OTHER_TAG, array( Taxonomy\PUBLISH_TERM ), true ),
			'tagged taskmaster, do not publish'         => array( self::OTHER_TAG, array( Taxonomy\DO_NOT_PUBLISH_TERM ), false ),

			// Untagged: the same as any tag the feed knows nothing about.
			'untagged, no term'                         => array( '', array(), false ),
			'untagged, default'                         => array( '', array( Taxonomy\DEFAULT_TERM ), false ),
			'untagged, publish'                         => array( '', array( Taxonomy\PUBLISH_TERM ), true ),
			'untagged, do not publish'                  => array( '', array( Taxonomy\DO_NOT_PUBLISH_TERM ), false ),

			// Do not publish wins, whatever it is paired with.
			'tagged wordpress, publish and do not'      => array(
				Taxonomy\TOPIC_TAG,
				array( Taxonomy\PUBLISH_TERM, Taxonomy\DO_NOT_PUBLISH_TERM ),
				false,
			),
			'tagged wordpress, default and do not'      => array(
				Taxonomy\TOPIC_TAG,
				array( Taxonomy\DEFAULT_TERM, Taxonomy\DO_NOT_PUBLISH_TERM ),
				false,
			),
			'untagged, publish and do not'              => array(
				'',
				array( Taxonomy\PUBLISH_TERM, Taxonomy\DO_NOT_PUBLISH_TERM ),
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
			list( $tag, $terms, $is_included ) = $case;

			$post_id = $this->create_post( $tag, $terms );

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

		$topic_tag = get_term_by( 'slug', Taxonomy\TOPIC_TAG, 'post_tag' );

		wp_set_object_terms( $post_id, array( $topic_tag->term_id ), 'post_tag' );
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
