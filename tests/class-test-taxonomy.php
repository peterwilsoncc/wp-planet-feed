<?php
/**
 * Tests for the Planet WordPress taxonomy itself.
 *
 * @package WpPlanetFeed
 */

namespace PWCC\WpPlanetFeed\Tests;

use PWCC\WpPlanetFeed\Taxonomy;
use WP_UnitTestCase;

/**
 * Test the taxonomy's registration and its terms.
 */
class Test_Taxonomy extends WP_UnitTestCase {

	/**
	 * The taxonomy is registered, hidden, and in the REST API.
	 *
	 * The editor panel is the only place the taxonomy is set, so it has no
	 * admin UI of its own but has to be in the REST API for the panel to
	 * read and write it.
	 */
	public function test_taxonomy_is_registered_hidden_and_in_rest() {
		$taxonomy = get_taxonomy( Taxonomy\TAXONOMY );

		$this->assertNotFalse( $taxonomy, 'The taxonomy should be registered.' );
		$this->assertFalse( $taxonomy->public, 'The taxonomy should not be public.' );
		$this->assertFalse( $taxonomy->show_ui, 'The taxonomy should have no admin UI.' );
		$this->assertTrue( $taxonomy->show_in_rest, 'The taxonomy should be in the REST API.' );
		$this->assertSame( Taxonomy\REST_BASE, $taxonomy->rest_base );
	}

	/**
	 * The taxonomy is registered for the post types it is filtered to.
	 */
	public function test_taxonomy_is_registered_for_posts() {
		$this->assertSameSets(
			Taxonomy\get_post_types(),
			get_taxonomy( Taxonomy\TAXONOMY )->object_type
		);
	}

	/**
	 * The post's terms are in the REST API, in both contexts.
	 *
	 * The editor needs the field to read and write the setting. It is
	 * readable too, which is fine: the feed it controls is public.
	 *
	 * @dataProvider data_terms_are_a_rest_field_of_a_post
	 *
	 * @param string $context REST context to check the schema of.
	 */
	public function test_terms_are_a_rest_field_of_a_post( $context ) {
		$schema = ( new \WP_REST_Posts_Controller( 'post' ) )->get_item_schema();

		$this->assertArrayHasKey(
			Taxonomy\REST_BASE,
			$schema['properties'],
			'The terms should be a field of a post.'
		);
		$this->assertContains(
			$context,
			$schema['properties'][ Taxonomy\REST_BASE ]['context'],
			"The terms should be in the $context context."
		);
	}

	/**
	 * Data provider for test_terms_are_a_rest_field_of_a_post.
	 *
	 * @return array[] Test data.
	 */
	public function data_terms_are_a_rest_field_of_a_post() {
		return array(
			'edit' => array( 'edit' ),
			'view' => array( 'view' ),
		);
	}

	/**
	 * The three terms are created, and their IDs stored.
	 */
	public function test_terms_are_created() {
		$term_ids = Taxonomy\get_term_ids();

		$this->assertSameSets( array_keys( Taxonomy\get_term_names() ), array_keys( $term_ids ) );

		foreach ( $term_ids as $slug => $term_id ) {
			$term = get_term( $term_id, Taxonomy\TAXONOMY );

			$this->assertInstanceOf( \WP_Term::class, $term, "The $slug term should exist." );
			$this->assertSame( $slug, $term->slug );
			$this->assertSame( Taxonomy\get_term_names()[ $slug ], $term->name );
		}
	}

	/**
	 * The stored IDs are handed out again rather than more terms being created.
	 */
	public function test_term_ids_are_stored() {
		$term_ids = Taxonomy\get_term_ids();
		$stored   = get_option( Taxonomy\TERMS_OPTION );

		$this->assertSame( Taxonomy\TERMS_VERSION, $stored['version'] );
		$this->assertSameSetsWithIndex( $term_ids, $stored['terms'] );

		$this->assertSameSetsWithIndex( $term_ids, Taxonomy\get_term_ids() );
		$this->assertSame(
			count( Taxonomy\get_term_names() ),
			(int) wp_count_terms(
				array(
					'taxonomy'   => Taxonomy\TAXONOMY,
					'hide_empty' => false,
				)
			),
			'The taxonomy should hold one term for each of its slugs.'
		);
	}

	/**
	 * A term that has gone missing is created again.
	 */
	public function test_missing_term_is_created_again() {
		$term_ids = Taxonomy\get_term_ids();

		wp_delete_term( $term_ids[ Taxonomy\PUBLISH_TERM ], Taxonomy\TAXONOMY );
		delete_option( Taxonomy\TERMS_OPTION );

		$new_ids = Taxonomy\get_term_ids();

		$this->assertSameSets( array_keys( Taxonomy\get_term_names() ), array_keys( $new_ids ) );
		$this->assertNotSame(
			$term_ids[ Taxonomy\PUBLISH_TERM ],
			$new_ids[ Taxonomy\PUBLISH_TERM ],
			'The deleted term should have been created again.'
		);
		$this->assertSame(
			$term_ids[ Taxonomy\DEFAULT_TERM ],
			$new_ids[ Taxonomy\DEFAULT_TERM ],
			'The terms that were there should have been found, not created again.'
		);
	}

	/**
	 * The editor is given the term IDs and the ID of the tag.
	 */
	public function test_editor_settings() {
		$tag_id = self::factory()->term->create(
			array(
				'taxonomy' => 'post_tag',
				'name'     => 'WordPress',
				'slug'     => Taxonomy\TOPIC_TAG,
			)
		);

		$settings = Taxonomy\get_editor_settings();
		$term_ids = Taxonomy\get_term_ids();

		$this->assertSame( Taxonomy\REST_BASE, $settings['restBase'] );
		$this->assertSame( Taxonomy\get_topic_tag(), $settings['topicTag'] );
		$this->assertSame( $tag_id, $settings['topicTagId'] );
		$this->assertSameSetsWithIndex(
			array(
				'default'      => $term_ids[ Taxonomy\DEFAULT_TERM ],
				'publish'      => $term_ids[ Taxonomy\PUBLISH_TERM ],
				'doNotPublish' => $term_ids[ Taxonomy\DO_NOT_PUBLISH_TERM ],
			),
			$settings['terms']
		);
	}

	/**
	 * Without the tag, the editor is given the slug and no ID.
	 *
	 * A tag the site has not used yet is created as it is added to a post,
	 * so the editor resolves it by slug rather than by the ID it was given.
	 */
	public function test_editor_settings_without_the_tag() {
		$settings = Taxonomy\get_editor_settings();

		$this->assertSame( Taxonomy\get_topic_tag(), $settings['topicTag'] );
		$this->assertSame( 0, $settings['topicTagId'] );
	}
}
