<?php
/**
 * Plugin Name:       NExT Template Hierarchy Lens
 * Plugin URI:        https://github.com/AtsushiA/NExT-Template-Hierarchy-Lens
 * Description:       Visualize the template hierarchy as a tree, in the Site Editor and on its own screen, with badges and a filter for customized templates and template parts, and show the template of public pages in the admin bar.
 * Version:           0.4.1
 * Requires at least: 7.2
 * Requires PHP:      7.4
 * Author:            NExT-Season
 * Author URI:        https://next-season.net
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       next-template-hierarchy-lens
 * Domain Path:       /languages
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

define( 'NTMHL_VERSION', '0.4.1' );
define( 'NTMHL_FILE', __FILE__ );
define( 'NTMHL_DIR', plugin_dir_path( __FILE__ ) );
define( 'NTMHL_URL', plugin_dir_url( __FILE__ ) );

require_once NTMHL_DIR . 'includes/class-ntmhl-status-resolver.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-site-context.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-hierarchy-builder.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-template-tree.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-rest.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-entity-fields.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-view-config.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-admin-page.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-template-trace.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-admin-bar.php';
require_once NTMHL_DIR . 'includes/class-ntmhl-plugin.php';

NTMHL_Plugin::boot();
