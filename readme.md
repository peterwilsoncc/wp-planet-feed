# WP Planet Feed

> [!WARNING]
> **Essentially a private plugin.** It is written for one site,
> peterwilson.cc, and the code is public to read rather than to depend on. It
> is not on wordpress.org. There is no support, there are no releases, and
> nothing here promises to keep working the same way: the feed's path, the tag
> it goes by and the wording of the setting are all assumptions about that one
> site, and they change whenever that site needs them to. You are welcome to
> take ideas from it, but installing it as it stands is not a supported thing
> to do.

A custom Atom feed for [Planet WordPress](https://planet.wordpress.org/), and
the per-post setting that decides what is in it.

The feed is at `/feed/planet-wordpress/`. It is an Atom feed of the excerpt of
each post, dated by when the post was published rather than when it was last
modified, so editing a post does not bump it back to the top of the planet.

## What is in the feed

A post is syndicated if it is tagged WordPress. The `pwcc_planet_wp` taxonomy
overrides that, one post at a time:

| Setting | Tagged WordPress | Not tagged WordPress |
| --- | --- | --- |
| **Default**, or nothing set | In the feed | Not in the feed |
| **Yes** (`planet-wp-publish`) | In the feed | In the feed |
| **No** (`planet-wp-do-not-publish`) | Not in the feed | Not in the feed |

The taxonomy is hidden: it has no admin UI of its own, and the editor panel is
the only place it is set. It is in the REST API so the panel can read and write
it, which also exposes it to readers. That is fine, as the feed it controls is
public.

The tag the default goes by, and the post types a post can be syndicated from,
are filterable: `pwcc_planet_feed_topic_tag` and `pwcc_planet_feed_post_types`.

## The buffer

A post is held out of the feed for 30 minutes after it is published, which
leaves room to fix a typo, or to take a post down again, before it goes to the
planet. The dates in the feed move forward by the same 30 minutes, so the
moment a post reaches the planet is the moment it claims to have been
published, rather than arriving half an hour old and sorting below posts the
planet has had all along. The feed's own build date moves with them.

Nothing outside the feed sees the shifted dates: the filters are added for a
request to the feed and nowhere else.

## The setting

"Publish on Planet WP" is in the post sidebar and on the publish confirmation
screen. Its title carries the answer for the post in front of you, "Publish on
Planet WP: Yes", and a post that goes to the planet is marked with a warning,
whatever status it is in: "This post will be published to Planet WordPress",
or "was published" once the post itself is published. The default is labelled with the answer it gives, "Default (Yes)" or
"Default (No)", so the effect of leaving it alone is on screen rather than
recalled.

All of it follows the post as it is edited: tagging a post WordPress turns the
answer to Yes as the tag is added, and untagging it turns it back.

The warning says what happens to the post in front of you rather than what the
setting says. A scheduled post is told the buffer only starts once it goes
live; a published post inside the buffer counts down to the moment it goes; a
private post is told it is not going anywhere, as the feed takes published
posts alone, and its title reads No however it is marked.

Once the post is published or scheduled the panel cannot be collapsed over the
decision.

## Development

The editor panel is built with `@wordpress/scripts`:

```sh
npm install
npm run build   # or npm start, to rebuild as the source changes
```

`build/` is not tracked. A checkout it has not been built in registers the
taxonomy and serves the feed, but enqueues no editor panel.

### Tests

```sh
composer install
bin/install-wp-tests.sh wordpress_test root '' localhost latest
vendor/bin/phpunit
vendor/bin/phpcs
```

The test library is fetched over git and https, so no Subversion client is
needed.

## Branches

`main` is the source. `build` is an orphan branch holding the plugin as it is
installed, the source files plus the built editor assets, one commit for each
commit of `main`. The build branch only moves when the unit tests and the
coding standards pass, so the ref a site installs from is green by
construction. See `.github/workflows/build-branch.yaml`.

Install it with Composer from the build branch:

```json
{
	"repositories": [
		{ "type": "vcs", "url": "git@github.com:peterwilsoncc/wp-planet-feed.git" }
	],
	"require": {
		"peterwilsoncc/wp-planet-feed": "dev-build"
	}
}
```

It installs as a must-use plugin, so the site's mu-plugin loader has to include
`vendor/wp-planet-feed/wp-planet-feed.php`.
