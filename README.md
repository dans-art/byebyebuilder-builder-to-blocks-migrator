# ByeByeBuilder – Builder to Blocks Migrator

Converts pages built with **Elementor** or **Avada** to native WordPress blocks, then removes the builder and everything it left behind.

![The start screen](.wordpress-org/screenshot-1.png)

After converting, your posts and pages are edited in the block editor, work with any block theme, and the builder can be switched off for good. The output uses only core blocks; custom CSS goes into the block's or the theme's Custom CSS field. No hacks, no lock-in.

## Features

- **Wizard** under *ByeByeBuilder* in the admin menu: status check, mode, target theme, content & preview, write mode, run, review.
- **Preview before saving**: every page is converted in memory first, showing per page what becomes which block and what stays HTML.
- **Three modes**: convert only, complete removal, or clean up what an already removed builder left behind.
- **Just do it!**: one click converts everything and removes the builder. Use it at your own risk!
- **Safe by design**: a byte-for-byte snapshot of every page, optional draft copies, a full log, and a confirmed list before anything is deleted.
- **Theme matching**: global colors and fonts are mapped to the block theme's presets; headers, footers and theme builder layouts become block theme templates; saved templates become synced patterns.
- **Responsive settings** and "hide on device" are carried over where the running WordPress supports them.
- **WP-CLI** for every step.
- **No tracking**: nothing is sent anywhere unless you turn on downloading missing Google Fonts.

See [readme.txt](readme.txt) for the full description, FAQ and what gets converted.

## Requirements

| | Version |
|---|---|
| WordPress | 6.6 or later |
| PHP | 8.1 or later |
| Elementor | 3.6 or later (including Elementor 4) |
| Avada | 7.0 or later |

Elementor Pro widgets, Theme Builder templates, popups and form rebuilding are handled by **ByeByeBuilder Pro**, a separate add-on.

## Installation

Install it from the WordPress plugin directory, or download a release zip and upload it under **Plugins → Add New → Upload Plugin**.

Make a full backup of the site first, keep the builder active while converting, and follow the wizard.

## WP-CLI

```sh
wp byebyebuilder status       # builders, themes and features of this site
wp byebyebuilder scan         # convert in memory and report, writes nothing
wp byebyebuilder convert      # convert pages
wp byebyebuilder restore      # restore pages from their snapshots
wp help byebyebuilder         # all commands and options
```

Also available: `report`, `convert-templates`, `convert-theme`, `freeze`, `finalise`, `inventory`, `cleanup` and `log`. `wp bbb` is a short alias.

## Development

Requires PHP 8.1+, Composer, Node.js and a local WordPress install with the plugin in `wp-content/plugins/`.

```sh
composer install
npm install
npm run build        # build the admin app from assets/src
npm run start        # rebuild on change
```

### Checks

```sh
composer lint        # PHP_CodeSniffer (WordPress Coding Standards)
composer analyse     # PHPStan
composer test        # PHPUnit (loads the surrounding WordPress)
npm run lint:js      # ESLint / Prettier
```

### Release

```sh
tools/release.sh
```

Builds a production zip in `dist/` without the development files listed in [.distignore](.distignore).

## Contributing

Issues and pull requests are welcome. Please run the checks above before opening a pull request, and include a small example page (builder export or post meta) when reporting a conversion problem.

## License

GPLv2 or later. See [LICENSE](LICENSE).
