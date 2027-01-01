=== ByeByeBuilder – Builder to Blocks Migrator ===
Contributors: dansart
Tags: blocks, migration, page builder, elementor, avada
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Converts pages built with Elementor or Avada to native WordPress blocks, then removes the builder and everything it left behind.

== Description ==

ByeByeBuilder is a simple plugin for a complex job. It converts pages made with a page builder into native (Gutenberg) blocks, or removes what a builder left behind. After converting, you can edit your posts and pages in the block editor, use them with any block theme and switch off the builder for good.

Currently, **Elementor** (classic and the newer atomic elements) and **Avada** (Avada Builder) are supported.

= How it works =

A wizard under **ByeByeBuilder** in the admin menu takes you through it step by step:

1. **Status check** - which builders, themes and WordPress features this site has.
2. **Select mode** - convert only, remove the builder completely, or only clean up what a removed builder left behind.
3. **Target theme** - colors, fonts, headers and footers are matched to the block theme you choose.
4. **Content & preview** - every page is converted in memory first. You see per page what becomes which block, and what can only be kept as HTML, before anything is saved.
5. **Write mode** - replace the pages directly, or write the blocks into draft copies first.
6. **Run** - migrates your design in the background and in small batches.
7. **Review** - compare each page with the original and restore it with one click if needed.

With **Complete removal** the wizard goes on: anything not converted is saved as static HTML, the new theme is activated, the builder plugins are switched off, and finally the builder's leftover data is deleted.

And if you don't feel like going through all the settings and choices, there is the **Just do it!** button on the start screen: it converts everything, then you turn off each builder plugin and switch the theme with a button each, and it removes the builder's data. If you stop before that ("Not now"), it asks whether to remove the builder's data anyway, once the builder is off. For the brave ones.

= What is converted =

* Sections, containers, rows and columns become Group, Columns and Row blocks.
* Headings, text, images, buttons, icons, lists, dividers, spacers, videos, galleries, tabs and accordions become their core blocks.
* Global colors and fonts are matched to the theme's presets.
* Tablet and mobile settings and "hide on device" are carried over where the running WordPress supports them.
* Avada Portfolio and FAQ items become posts in a category of that name, Elementor landing pages become pages. Post types of other plugins stay as they are.
* Saved templates and global elements become synced patterns; headers, footers and theme builder layouts become templates of a block theme.
* Elements without a matching block are kept as HTML, so the page still looks right, and the scan lists each of them.

= What to expect =

The plugin's focus is on editability without any hacks. It uses only native WordPress blocks, and custom CSS is written into the Custom CSS field of the block or the theme. So, depending on how complex your website is built, don't expect a conversion that looks 100% the same.

= Safe by design =

* A snapshot of every page is kept, so you can restore it byte for byte until you delete the builder data.
* You can also write the blocks into a second draft page and only replace the original after checking it.
* Every change is written to a log you can read and export.
* Deleting builder data always shows the full list first and you need to confirm before it executes.
* No data about your site is sent anywhere. No tracking, no ads. Fonts are only downloaded if you tick that option (see External services).
* The plugin never asks you for code. Custom CSS that is already on your site moves into the block's or the theme's Custom CSS (only for users who may edit CSS), where you edit it with WordPress's own tools.
* Plugins are deactivated and the theme is switched only when you click the button that names them.

= After the builder is gone =

When the cleanup is done, ByeByeBuilder is not needed any more. You can deactivate and delete it; your pages keep working. Uninstalling removes the plugin's own tables and leaves nothing behind.

= WP-CLI =

Every step is also available on the command line: `wp byebyebuilder status`, `scan`, `report`, `convert`, `convert-templates`, `convert-theme`, `restore`, `freeze`, `finalise`, `inventory`, `cleanup` and `log`. Run `wp help byebyebuilder` for details.

= ByeByeBuilder Pro =

The free plugin converts free Elementor and Avada completely. ByeByeBuilder Pro, a separate add-on, also converts Elementor Pro: Pro widgets, Theme Builder templates, popups and Pro custom CSS, and it can rebuild builder forms in a form plugin. With WordPress 7.0 or later it adds an optional AI conversion to get even closer to the original. The wizard tells you when a site uses something that needs Pro.

== External services ==

The plugin contacts no other server unless you turn on "Download missing Google Fonts" in the wizard or "Download fonts from Google" in the Just do it! dialog (or use `--download-fonts` in WP-CLI). It is off by default. Then, once during the conversion:

* WordPress loads its list of Google Fonts from WordPress.org (s.w.org), the same list the Font Library uses. As with every request WordPress makes to WordPress.org, its version and your site address are part of the request. [Privacy policy](https://wordpress.org/about/privacy/).
* The font files your site needs are downloaded from Google Fonts (fonts.gstatic.com). Google sees the IP address of your server and which files were requested; no site or visitor data is sent. [Terms of service](https://developers.google.com/fonts/terms), [privacy policy](https://policies.google.com/privacy).

The files are saved in the Font Library of your site. Your visitors load them from your own server, not from Google.

== Installation ==

1. Install and activate ByeByeBuilder under **Plugins → Add New**.
2. Make a full backup of the site (files and database).
3. Keep the builder plugin active for now: the converter uses it to render elements that have no matching block.
4. Open **ByeByeBuilder** in the admin menu and follow the wizard.

== Frequently Asked Questions ==

= Do I need a backup? =

Yes. Converting keeps a snapshot of every page, so you can restore pages until the cleanup. But deleting builder data is permanent, and a full backup of files and database is the only way back after it. The wizard asks you to confirm that you have one before every step that changes the site.

= Can I undo a conversion? =

Yes, until you delete the builder data. On the Review screen you can restore one page or the whole run, and the builder version comes back exactly as it was. After the cleanup, the snapshots are deleted too.

= What gets lost? =

Most content and layout converts to blocks. Some things have no equivalent in the block editor:

* Animations, motion effects, hover effects other than simple colors, and some advanced styling (shadows, transforms, positioning). The scan lists them per page.
* Builder widgets without a matching block are kept as HTML. They look the same, but you edit them as HTML.
* Builder forms become a static form with the same fields, without the builder's sending and saving. Use a form plugin afterwards. Form submissions stored by the builder are listed and only deleted if you choose to.
* Dynamic content (dynamic tags, custom fields shown by the builder) is saved with its current value.

= Will my pages look exactly the same? =

Close, but not always pixel for pixel. Spacing, fonts and colors come from your block theme afterwards. Check every page on the Review screen before you remove the builder.

= Does it change anything before I start a conversion? =

No. The status check and the scan only read. Nothing is written until you start a run.

= Which versions are supported? =

WordPress 6.6 or later, PHP 8.1 or later, Elementor 3.6 or later (including Elementor 4), and Avada 7.0 or later. It is recommended to update WordPress to its newest version to benefit from all available blocks.

= Does it work on multisite? =

Yes, per site. Each site runs its own wizard.

== Screenshots ==

1. The start screen: follow the wizard, or let Just do it! remove the builder in one go.
2. Status check: the builders, themes and WordPress features of this site.
3. Select mode: convert only, remove the builder completely, or clean up what it left behind.
4. Content & preview: per page, what becomes which block and what stays HTML, before anything is saved.
5. The run: converted in the background, with its log.
6. Review: compare each page with the original and restore it if needed.
7. Delete builder data: the full list of what will be deleted, before anything is.
8. Dark mode.

== Changelog ==

= 0.2.1 =
* Changed: Just do it! no longer turns the builder off by itself: when the pages are converted, a new screen lists each builder plugin and the theme with its own button, and the builder's data is removed only after the last one. Or you stop there.
* Changed: the Just do it! dialog is shorter: one sentence and three checkboxes, with the details behind an eye button.
* Changed: Just do it! downloads Google Fonts only when you tick that option in its dialog (off by default), and keeps custom CSS only when ticked.
* Changed: only the builder plugins themselves and plugins that declare them as required are deactivated; add-ons are no longer recognised by their folder name.
* Changed: a theme counts as a builder theme only when it is Avada or Hello Elementor (folder and name), or a child theme of one.
* Changed: custom CSS is carried over only for users who may edit CSS (edit_css), and the wizard has a switch for the old theme's CSS.
* Fixed: on multisite, themes that are not enabled for the site are no longer offered or switched to.
* Changed: files are read and written through the WordPress Filesystem API; Action Scheduler 4.2.0.
* Fixed: the start screen shows a running Just do it! again after a reload.
* Fixed: the start screen no longer stops with "Could not get a valid response from the server" when one request is lost while Just do it! runs.
* Changed: "Not now" at the end of Just do it! asks whether to remove the builder's data anyway (possible once the builder plugins and theme are off), or to keep it.
* Added: an Avada side header (header section on the left or right) stays beside the page, in a column of its width; on small screens it sits above the page.
* Fixed: a classic image in a text keeps the width it was shown at, also when its file has no own copy in that size.

= 0.2.0 =
* Added: Hello Elementor's own header and footer become template parts.
* Added: Avada highlights, drop caps and tooltips inside text, flip boxes, Google Maps (or a privacy notice when maps are blocked until consent).
* Added: Elementor star ratings, slideshow backgrounds (first slide) and spacers with a background image.
* Added: columns with the featured image as background keep it.
* Added: Avada title lines, and search or cart icons beside a flyout menu button.
* Fixed: blocks with custom CSS only for tablet or mobile no longer show “Attempt block recovery” in the editor on WordPress 7.2.
* Fixed: images with a width in vw, em or rem keep their maximum width.
* Fixed: an overlay stays over background images from custom CSS on phones and tablets, and where the CSS removes the image.
* Fixed: hidden titles with a line and hidden menus with icons beside them hide the line and the icons too.
* Fixed: post lists that leave out categories or tags keep doing so (kept as HTML where WordPress cannot), and keep them next to the categories of former portfolio items.
* Fixed: an Avada FAQ whose answer shows the FAQ again no longer converts endlessly.
* Fixed: Elementor star ratings keep their class and anchor, and unmarked stars are grey as in Elementor.
* Fixed: Hello Elementor's menu keeps its font settings.
* Fixed: columns with the featured image as background keep the place of their content and add no padding of their own.
* Fixed: saved templates that pages use are listed in the WP-CLI preview, name no old theme for their template parts, and are reported when a draft of the same name blocks them.
* Fixed: the cleanup CSV no longer lets a spreadsheet read a title as a formula.
* Fixed: Avada portfolio and blog grids with excluded categories, menu buttons, palette colors, logo width, post meta link color.
* Fixed: image widths in vw, em and rem, overlapping columns, renamed Google Fonts.
* Added: separators keep their thickness, Avada accordion icons keep their box, before/after sliders show their first image, the Avada events list becomes a list of the events.
* Fixed: synced patterns inside a box no longer stick out past the screen edge, rows that do not wrap keep their boxes on one line, Elementor logo widths in rem.
* Fixed: photos beside a quote keep their width on WordPress 7.1 and later, and a builder overlay stays over a background image set in custom CSS.
* Fixed: templates made in the template editor that pages use as their own template go along to the new theme, and converted templates are no longer skipped when the old theme has one of the same name.

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.2.1 =
Just do it! no longer turns anything off by itself: you turn off each builder plugin and switch the theme with its own button. Google Fonts are only downloaded when you tick that option.

= 0.2.0 =
More Avada and Elementor elements convert, and Hello Elementor headers and footers are kept.

= 0.1.0 =
First release.
