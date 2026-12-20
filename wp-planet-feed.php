<?php
/**
 * WP Planet Feed
 *
 * @package           WpPlanetFeed
 * @author            Peter Wilson
 * @copyright         2026 Peter Wilson
 * @license           MIT
 *
 * @wordpress-plugin
 * Plugin Name: WP Planet Feed
 * Description: A custom Atom feed for Planet WordPress (https://planet.wordpress.org/), and the per-post setting that decides what is in it.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Peter Wilson
 * Author URI: https://peterwilson.cc
 * License: MIT
 * Text Domain: wp-planet-feed
 */

namespace PWCC\WpPlanetFeed;

require_once __DIR__ . '/inc/namespace.php';
require_once __DIR__ . '/inc/taxonomy.php';
require_once __DIR__ . '/inc/feed.php';

bootstrap();
