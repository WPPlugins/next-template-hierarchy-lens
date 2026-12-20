=== NExT Template Hierarchy Lens ===
Contributors: next-season
Tags: template hierarchy, site editor, block theme, templates, admin bar
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which templates you customized and the template hierarchy as a tree: in the Site Editor, on its own screen and in the admin bar of public pages.

== Description ==

NExT Template Hierarchy Lens adds badges for customized templates, a filter for customized templates only, and a tree view of the template hierarchy to the Templates list of the Site Editor. The list of template parts gets the badges and the filter too. The Appearance > Template hierarchy screen shows the whole hierarchy, templates not created yet included. On public pages, the admin bar shows the template the page was displayed with.

See which theme templates were edited, and which post type and screen each template is for, right from the list.

= Features =

* **Customization badges**: templates of the theme you edited get a "Customized" badge, and templates you created get a "Created by user" badge. Hover a badge to see the date of the last change.
* **Filter by customization**: a "Customization" filter, and a "Customized" view in the sidebar that lists customized and user-created templates only.
* **Template hierarchy view**: the "Template hierarchy" view in the sidebar groups templates by post type and shows them as a tree. Taxonomies sit under the archive of their post type, and taxonomies of two or more post types are grouped as "Shared taxonomies".
* **Fallback template**: the "Fallback" column shows the template WordPress would use if this one did not exist, and the order in which WordPress looks for templates.
* **Template hierarchy screen**: Appearance > Template hierarchy shows the tree with the templates not created yet, as a logical tree (by post type) or in fallback order. Click a title to open the template in the Site Editor.
* **Admin bar of public pages**: when you view a public page while logged in, the admin bar shows the template the page was displayed with, the order in which WordPress looked for templates, and the template parts and patterns the page loaded. It is the block theme counterpart of Show Current Template, which inspired it.
* **Template parts too**: Patterns > Template parts gets the same badges and "Customization" filter.
* **Only adds to the core screens**: built on the public APIs of the Site Editor (Entity Fields API and view configuration). It never removes or overrides the views or fields of core: deactivating the plugin only removes what it added.

The plugin needs a block theme. It stores no settings, adds no database table, and sends no data to any external service.

= For developers =

Filters let you change the customization status (`ntmhl_template_status`), the post type a taxonomy goes under (`ntmhl_taxonomy_post_type`), the place of a template in the tree (`ntmhl_template_node`), the views the plugin adds (`ntmhl_enabled_views`), the templates the hierarchy screen shows even when they do not exist (`ntmhl_candidate_templates`), and the capability needed for the admin bar (`ntmhl_admin_bar_capability`). The read-only `ntmhl` field of the REST API `/wp/v2/templates` has what the plugin computes for each template.

The source code, the tests and the full documentation are on [GitHub](https://github.com/AtsushiA/NExT-Template-Hierarchy-Lens).

== Installation ==

1. In the admin, go to Plugins > Add New, search for "NExT Template Hierarchy Lens", then install and activate it.
2. Open Site Editor > Templates, or Appearance > Template hierarchy. On public pages, the admin bar shows the template.

The Template hierarchy screen and the item of the admin bar are shown to users who can edit the theme (`edit_theme_options`), with block themes only. For the admin bar, the "Show Toolbar when viewing site" option of the user profile must be on.

== Frequently Asked Questions ==

= Does it work with classic themes? =

No. The plugin is for block themes and the Site Editor. With a classic theme, it adds nothing.

= Why does it need WordPress 7.2? =

It uses the Entity Fields API and the view configuration of the Site Editor, which came with WordPress 7.2. On older versions, the plugin does nothing and shows a notice on the Plugins screen.

= The "Template hierarchy" view is no longer in tree order. =

WordPress stores one setting for all the views of the Templates list. If you change the sort or the columns of another view, the "Template hierarchy" view gets them too. Use the "Reset view" button the screen shows to get the tree back, or use Appearance > Template hierarchy, which is not affected.

= Does it change my templates? =

No. It only displays. Deactivate the plugin and everything it added goes away.

== Screenshots ==

1. Site Editor > Templates: "Customized" and "Created by user" badges, and the "Customization" filter.
2. The "Template hierarchy" view of the Site Editor, with the "Fallback" column.
3. Appearance > Template hierarchy, with the templates not created yet.
4. The admin bar of a public page: the template in use, the order of use, template parts and patterns.

== Changelog ==

= 0.4.1 =
* Prepare for the WordPress.org Plugin Directory: add readme.txt.
* Show the notice for WordPress versions older than 7.2 on the Plugins screen only.

= 0.4.0 =
* Show the template of public pages in the admin bar, with the order of use, template parts and patterns.

= 0.3.1 =
* Fix the template hierarchy screen on narrow screens.

= 0.3.0 =
* Add the Appearance > Template hierarchy screen, with the templates not created yet and the fallback order.

= 0.2.0 =
* Add the badges and the "Customization" filter to template parts.

= 0.1.0 =
* First release: badges, the "Customized" view, the "Template hierarchy" view and the "Fallback" column in the Site Editor.

== Upgrade Notice ==

= 0.4.1 =
First release on the WordPress.org Plugin Directory.
