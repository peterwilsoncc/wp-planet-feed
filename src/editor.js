/**
 * The Planet WordPress setting.
 *
 * Gives each post a say in whether it is syndicated to Planet WordPress,
 * overriding the WordPress tag the feed otherwise goes by. The setting is in
 * the post sidebar and on the publish confirmation screen, and while the post
 * is on its way to being published it is held open and highlighted, so the
 * decision is not made by accident.
 */

import { RadioControl } from '@wordpress/components';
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
 * The statuses a post is syndicated in.
 *
 * Scheduled counts: scheduling is a commitment to publish, so the decision is
 * due by then rather than at the moment the post goes out.
 */
const PUBLISHED_STATUSES = [ 'publish', 'future' ];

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
 * @return {Object} The value, whether the post is tagged WordPress, whether
 *                  it is on its way to being published, and a setter.
 */
function usePlanetSetting() {
	// The editor names a taxonomy's attribute for its REST base.
	const field = settings.restBase;

	const { value, isTagged, willPublish } = useSelect(
		( select ) => {
			const { getEditedPostAttribute } = select( editorStore );
			const assigned = getEditedPostAttribute( field ) || [];
			const tags = getEditedPostAttribute( 'tags' ) || [];

			return {
				value: getValue( assigned ),
				isTagged:
					!! settings.topicTagId &&
					tags.includes( settings.topicTagId ),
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

	return { value, isTagged, willPublish, setValue };
}

/**
 * The setting itself.
 *
 * The default is labelled with the answer it gives for this post, so the
 * effect of leaving it alone is on screen rather than recalled.
 *
 * @param {Object} props         Component props.
 * @param {Object} props.setting The setting, as `usePlanetSetting()` reads it.
 * @return {Element} The control.
 */
function PlanetControl( { setting } ) {
	return (
		<RadioControl
			label={ TITLE }
			hideLabelFromVision
			help="Posts tagged WordPress are syndicated to Planet WordPress unless this says otherwise."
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
	);
}

/**
 * The setting in the post sidebar.
 *
 * Once the post is published or scheduled the panel cannot be closed over the
 * decision: a panel draws a function child whether it is open or shut, so the
 * setting is on screen either way, and the stylesheet stops the toggle
 * responding and highlights the panel.
 *
 * @return {Element} The panel.
 */
function DocumentPanel() {
	const setting = usePlanetSetting();
	const control = <PlanetControl setting={ setting } />;

	return (
		<PluginDocumentSettingPanel
			name={ PANEL }
			title={ TITLE }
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
			title={ TITLE }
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
