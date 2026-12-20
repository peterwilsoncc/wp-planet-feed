/**
 * The Planet WordPress setting.
 *
 * Gives each post a say in whether it is syndicated to Planet WordPress,
 * overriding the WordPress tag the feed otherwise goes by. The setting is in
 * the post sidebar and on the publish confirmation screen, and a post on its
 * way to Planet WordPress is marked with a warning, so a post does not go out
 * to the planet unnoticed.
 */

import { RadioControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	PluginPrePublishPanel,
	store as editorStore,
} from '@wordpress/editor';
import { registerPlugin } from '@wordpress/plugins';

import './editor.css';

const PLUGIN_NAME = 'wp-planet-feed';
const PANEL = 'planet-wordpress';
const TITLE = 'Publish on Planet WP';

const settings = window.wpPlanetFeed;

/**
 * The statuses a post is held to its decision in.
 *
 * Scheduled counts: scheduling is a commitment to publish, so the decision is
 * due by then rather than at the moment the post goes out.
 */
const PUBLISHED_STATUSES = [ 'publish', 'future' ];

/**
 * The status a post has already gone out in.
 *
 * Scheduled is not one of them: a scheduled post has yet to go anywhere.
 */
const PUBLISHED_STATUS = 'publish';

/**
 * The value of the setting, as the terms assigned to the post.
 *
 * A post with no term of its own is at the default, which is what every post
 * was at while the feed went by the tag alone.
 *
 * @param {number[]} assigned The term IDs assigned to the post.
 * @return {string} One of `default`, `publish` or `doNotPublish`.
 */
function getValue( assigned ) {
	if ( assigned.includes( settings.terms.doNotPublish ) ) {
		return 'doNotPublish';
	}

	if ( assigned.includes( settings.terms.publish ) ) {
		return 'publish';
	}

	return 'default';
}

/**
 * Read the setting, and what the editor says about it.
 *
 * The post's tags are read as records rather than as the ID the tag had when
 * the page was drawn: a tag the site has not used before is created as it is
 * added, so an ID resolved up front answers for a tag that did not exist yet.
 *
 * @return {Object} The value, whether the post is tagged WordPress, whether
 *                  it is syndicated as it stands, whether it is published,
 *                  whether it is on its way to being published, and a setter
 *                  for the value.
 */
function usePlanetSetting() {
	// The editor names a taxonomy's attribute for its REST base.
	const field = settings.restBase;

	const { value, isTagged, isPublished, willPublish } = useSelect(
		( select ) => {
			const { getEditedPostAttribute } = select( editorStore );
			const assigned = getEditedPostAttribute( field ) || [];
			const tags = getEditedPostAttribute( 'tags' ) || [];

			const records = tags.length
				? select( coreStore ).getEntityRecords(
						'taxonomy',
						'post_tag',
						{ include: tags, per_page: -1, context: 'view' }
					)
				: [];

			return {
				value: getValue( assigned ),
				// Until the records arrive, go by the ID the page was drawn with.
				isTagged: records
					? records.some( ( tag ) => tag.slug === settings.topicTag )
					: !! settings.topicTagId &&
						tags.includes( settings.topicTagId ),
				isPublished:
					PUBLISHED_STATUS === getEditedPostAttribute( 'status' ),
				willPublish: PUBLISHED_STATUSES.includes(
					getEditedPostAttribute( 'status' )
				),
			};
		},
		[ field ]
	);

	const { editPost } = useDispatch( editorStore );

	const setValue = ( next ) =>
		editPost( { [ field ]: [ settings.terms[ next ] ] } );

	// What the setting answers for this post, the default resolved.
	const isSyndicated =
		'publish' === value || ( 'default' === value && isTagged );

	return {
		value,
		isTagged,
		isPublished,
		isSyndicated,
		willPublish,
		setValue,
	};
}

/**
 * The title of the panel, which carries the answer for this post.
 *
 * @param {Object}  setting              The setting, as `usePlanetSetting()` reads it.
 * @param {boolean} setting.isSyndicated Whether the post goes to Planet WordPress.
 * @return {string} The title.
 */
function getTitle( { isSyndicated } ) {
	return `${ TITLE }: ${ isSyndicated ? 'Yes' : 'No' }`;
}

/**
 * The setting itself.
 *
 * A post that goes to Planet WordPress is marked with a warning, whatever
 * status it is in, in the past tense once the post is published. The default
 * is labelled with the answer it gives for this post, so both what happens
 * and why are on screen rather than recalled.
 *
 * @param {Object} props         Component props.
 * @param {Object} props.setting The setting, as `usePlanetSetting()` reads it.
 * @return {Element} The control.
 */
function PlanetControl( { setting } ) {
	return (
		<>
			{ setting.isSyndicated && (
				<p className="wp-planet-feed__warning">
					<span
						className="wp-planet-feed__warning-icon"
						aria-hidden="true"
					>
						⚠️
					</span>
					{ setting.isPublished
						? 'This post was published to Planet WordPress.'
						: 'This post will be published to Planet WordPress.' }
				</p>
			) }
			<RadioControl
				label={ TITLE }
				hideLabelFromVision
				help="Posts tagged WordPress go to Planet WordPress unless this says otherwise."
				selected={ setting.value }
				options={ [
					{
						label: `Default (${ setting.isTagged ? 'Yes' : 'No' })`,
						value: 'default',
					},
					{ label: 'Yes', value: 'publish' },
					{ label: 'No', value: 'doNotPublish' },
				] }
				onChange={ setting.setValue }
			/>
		</>
	);
}

/**
 * The setting in the post sidebar.
 *
 * Once the post is published or scheduled the panel cannot be closed over the
 * decision: a panel draws a function child whether it is open or shut, so the
 * setting is on screen either way, and the stylesheet stops the toggle
 * responding.
 *
 * @return {Element} The panel.
 */
function DocumentPanel() {
	const setting = usePlanetSetting();
	const control = <PlanetControl setting={ setting } />;

	return (
		<PluginDocumentSettingPanel
			name={ PANEL }
			title={ getTitle( setting ) }
			className={ `wp-planet-feed${
				setting.willPublish ? ' wp-planet-feed--locked' : ''
			}` }
		>
			{ setting.willPublish ? () => control : control }
		</PluginDocumentSettingPanel>
	);
}

/**
 * The setting on the publish confirmation screen.
 *
 * The screen is only shown on the way to publishing, so the setting is always
 * held open there, by the same function child as the sidebar.
 *
 * @return {Element} The panel.
 */
function PrePublishPanel() {
	const setting = usePlanetSetting();

	return (
		<PluginPrePublishPanel
			title={ getTitle( setting ) }
			initialOpen
			className="wp-planet-feed wp-planet-feed--locked"
		>
			{ () => <PlanetControl setting={ setting } /> }
		</PluginPrePublishPanel>
	);
}

registerPlugin( PLUGIN_NAME, {
	render: () => (
		<>
			<DocumentPanel />
			<PrePublishPanel />
		</>
	),
} );
