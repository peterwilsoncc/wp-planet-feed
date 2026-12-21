<?php
/**
 * Tests for the dates the Planet WordPress feed reports.
 *
 * @package WpPlanetFeed
 */

namespace PWCC\WpPlanetFeed\Tests;

use PWCC\WpPlanetFeed\Feed;
use WP_UnitTestCase;

use const PWCC\WpPlanetFeed\BUFFER;

/**
 * Test that the feed's dates carry the buffer.
 *
 * A post is held back from the feed until it has cleared the buffer, and the
 * dates it reports move forward by the same amount, so the moment it reaches
 * the planet is the moment it claims to have been published.
 */
class Test_Feed_Dates extends WP_UnitTestCase {

	/**
	 * How long ago the post under test was published.
	 */
	const PUBLISHED_AGO = DAY_IN_SECONDS;

	/**
	 * The site's timezone, which is not GMT.
	 */
	const TIMEZONE = 'Australia/Melbourne';

	/**
	 * ID of the post under test.
	 *
	 * @var int
	 */
	public static $post_id;

	/**
	 * When the post under test was published, in GMT.
	 *
	 * @var string
	 */
	public static $published_gmt;

	/**
	 * When the post under test was published, in the site's own time.
	 *
	 * @var string
	 */
	public static $published_local;

	/**
	 * Give the site a timezone of its own, and create the post.
	 *
	 * The timezone is set so the site's own time and GMT are told apart:
	 * left at the default they are the same, and a filter that confused them
	 * would pass. It is set before the post is created, so the post's two
	 * dates are the pair the site would have stored.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory instance.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		update_option( 'timezone_string', self::TIMEZONE );

		self::$published_gmt   = gmdate( 'Y-m-d H:i:s', time() - self::PUBLISHED_AGO );
		self::$published_local = get_date_from_gmt( self::$published_gmt );

		self::$post_id = $factory->post->create(
			array(
				'post_date'     => self::$published_local,
				'post_date_gmt' => self::$published_gmt,
			)
		);
	}

	/**
	 * Add the filters the feed adds.
	 *
	 * They are only added for a request to the feed, so the tests add them
	 * themselves.
	 */
	public function set_up() {
		parent::set_up();

		update_option( 'timezone_string', self::TIMEZONE );

		add_filter( 'get_post_time', 'PWCC\\WpPlanetFeed\\Feed\\filter_post_time', 10, 3 );
		add_filter( 'get_post_modified_time', 'PWCC\\WpPlanetFeed\\Feed\\filter_post_modified_time', 10, 3 );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['post'] = get_post( self::$post_id );
	}

	/**
	 * Leave the feed as it was found.
	 *
	 * Whether the request is for the feed is held in a static, which outlives
	 * the test that set it.
	 */
	public function tear_down() {
		Feed\is_planet_wordpress_feed( false );

		unset( $GLOBALS['post'] );

		parent::tear_down();
	}

	/**
	 * The published time the feed reports is moved forward by the buffer.
	 *
	 * @dataProvider data_published_time_carries_the_buffer
	 *
	 * @param bool $gmt Whether to ask for the time in GMT.
	 */
	public function test_published_time_carries_the_buffer( $gmt ) {
		$unbuffered = get_post_time( 'U', $gmt );

		Feed\is_planet_wordpress_feed( true );

		$this->assertSame(
			$unbuffered + BUFFER,
			get_post_time( 'U', $gmt ),
			'The feed should report the post as published a buffer later.'
		);
	}

	/**
	 * Data provider for:
	 * - test_published_time_carries_the_buffer
	 * - test_published_time_is_untouched_outside_the_feed
	 * - test_modified_time_is_never_updated_in_the_feed
	 *
	 * @return array[] Test data.
	 */
	public function data_published_time_carries_the_buffer() {
		return array(
			'gmt'   => array( true ),
			'local' => array( false ),
		);
	}

	/**
	 * The buffered time is the right time, not merely a later one.
	 *
	 * Checked against both clocks: the site's own time is hours from GMT, so
	 * a filter that reached for the wrong one would be out by them.
	 */
	public function test_published_time_is_formatted_on_both_clocks() {
		Feed\is_planet_wordpress_feed( true );

		$reaches_feed = strtotime( self::$published_gmt . ' UTC' ) + BUFFER;

		$this->assertSame(
			gmdate( 'Y-m-d H:i:s', $reaches_feed ),
			get_post_time( 'Y-m-d H:i:s', true ),
			'The GMT time should be the published time plus the buffer.'
		);

		$this->assertSame(
			get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $reaches_feed ) ),
			get_post_time( 'Y-m-d H:i:s', false ),
			"The site's own time should be the same moment in its timezone."
		);
	}

	/**
	 * The modified time the feed reports is the buffered published time.
	 *
	 * The feed reports the published time in place of the modified time, so
	 * editing a post does not bump it back up the planet. The buffer has to
	 * reach both, or the two would disagree.
	 */
	public function test_modified_time_matches_the_published_time() {
		Feed\is_planet_wordpress_feed( true );

		$this->assertSame(
			get_post_time( 'Y-m-d H:i:s', true ),
			get_post_modified_time( 'Y-m-d H:i:s', true ),
			'The feed should report one time for both.'
		);
	}

	/**
	 * Editing a post does not change the time the feed reports.
	 *
	 * The planet sorts by the modified time, so a post whose modified time
	 * moved would be pushed back to the top of the planet by a typo fixed
	 * weeks later. The feed reports the published time in its place, and
	 * this is the test that says so: the post is edited, which stamps it as
	 * modified now, and the feed goes on reporting the time it did before.
	 *
	 * @dataProvider data_published_time_carries_the_buffer
	 *
	 * @param bool $gmt Whether to ask for the time in GMT.
	 */
	public function test_modified_time_is_never_updated_in_the_feed( $gmt ) {
		Feed\is_planet_wordpress_feed( true );

		$before = get_post_modified_time( 'Y-m-d H:i:s', $gmt );

		wp_update_post(
			array(
				'ID'           => self::$post_id,
				'post_content' => 'Edited a day after it was published.',
			)
		);

		/*
		 * The filter reads the post from the global, which still holds the
		 * post as it was before the edit.
		 */
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['post'] = get_post( self::$post_id );

		$this->assertNotSame(
			$GLOBALS['post']->post_date_gmt,
			$GLOBALS['post']->post_modified_gmt,
			'The edit should have stamped the post as modified since it was published.'
		);

		$this->assertSame(
			$before,
			get_post_modified_time( 'Y-m-d H:i:s', $gmt ),
			'The feed should report the same modified time after an edit as before it.'
		);

		$this->assertSame(
			get_post_time( 'Y-m-d H:i:s', $gmt ),
			get_post_modified_time( 'Y-m-d H:i:s', $gmt ),
			'The feed should still report the published time in place of the modified time.'
		);
	}

	/**
	 * Nothing but the feed sees the buffered time.
	 *
	 * @dataProvider data_published_time_carries_the_buffer
	 *
	 * @param bool $gmt Whether to ask for the time in GMT.
	 */
	public function test_published_time_is_untouched_outside_the_feed( $gmt ) {
		$this->assertSame(
			$gmt ? self::$published_gmt : self::$published_local,
			get_post_time( 'Y-m-d H:i:s', $gmt ),
			'A request that is not the feed should see the stored time.'
		);
	}
}
