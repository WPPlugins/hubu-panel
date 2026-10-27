/**
 * Build manifest for this plugin.
 *
 * PER-PLUGIN FILE — this is the *only* build file that differs between hubu and
 * hubu-panel-pro. gulpfile.js, webpack.config.js, the Makefile and everything under
 * build/ are byte-identical in both repos and read their settings from here, so
 * `make check-config` can prove the shared tooling has not drifted.
 */

'use strict';

const fs = require('fs');
const path = require('path');

const root = __dirname;
const mainFile = 'hubu.php';

/**
 * Read the version out of the plugin header.
 *
 * The header is the single source of truth WordPress itself reads, so the build
 * follows it rather than package.json — those two drifting apart is how a ZIP
 * ends up labelled with a version the plugin does not report.
 *
 * @return {string} Semantic version, e.g. "1.0.0".
 */
function readVersion() {
	const header = fs
		.readFileSync(path.join(root, mainFile), 'utf8')
		.slice(0, 8192);
	const match = header.match(/^[\s*#@]*Version:\s*(.+)$/im);

	if (!match) {
		throw new Error(
			`Could not read "Version:" from the ${mainFile} plugin header.`
		);
	}

	return match[1].trim();
}

module.exports = {
	// The folder name for dist/ and the ZIP, and the WordPress.org slug —
	// which WordPress.org derives from the Plugin Name header ("Hubu Panel").
	// The Makefile also keys the sibling repo off this value.
	slug: 'hubu-panel',
	mainFile,
	// Must equal the WordPress.org slug, or language packs never load.
	textDomain: 'hubu-panel',
	version: readVersion(),

	/**
	 * JavaScript that goes through webpack, because it uses ES module imports.
	 *
	 * Each import in these files resolves to a WordPress or jQuery global via
	 * the `externals` map in webpack.config.js, so the bundles carry no webpack
	 * runtime — verified: zero `__webpack_require__` in the current output.
	 */
	bundles: {
		dashboard: {
			entry: './assets/admin/src/dashboard.js',
			outDir: './assets/admin/js',
		},
		hubu: {
			entry: './assets/front/src/hubu.js',
			outDir: './assets/front/js',
		},
		panel: {
			entry: './includes/modules/panel/assets/src/panel.js',
			outDir: './includes/modules/panel/assets/js',
			// Writes panel.i18n.php, which Script_Translations::attach() turns
			// into wp.i18n locale data at enqueue time (ADR-0008 §7).
			i18n: true,
		},
		auth: {
			entry: './includes/modules/authentication/assets/src/auth.js',
			outDir: './includes/modules/authentication/assets/js',
			i18n: true,
		},
	},

	/**
	 * Import aliases available inside the bundles above.
	 *
	 * Three aliases were dropped from the previous webpack config because they
	 * resolved to directories that do not exist: '@blocks'
	 * (assets/admin/src/blocks), '@helpers' (assets/admin/src/helpers) and
	 * '@login' (includes/modules/login/assets/src — there is no login module;
	 * it was folded into authentication). An alias pointing at nothing does not
	 * fail the build, it just fails whenever someone finally tries to use it.
	 */
	aliases: {
		'@root': './assets/admin/src',
		'@panel': './includes/modules/panel/assets/src',
	},

	/**
	 * Stylesheets and directly enqueued scripts to minify on the way into
	 * dist/, as globs relative to the plugin root ('!' excludes).
	 *
	 * Both are empty on purpose. WordPress.org guideline 4 wants code people
	 * can read, or its source beside it. These files are their own source
	 * (there is no SCSS here), so the free plugin ships them exactly as
	 * written. The webpack bundles are still minified, and their sources ship
	 * with them; see .distignore.
	 */
	styles: [],
	scripts: [],

	/**
	 * Third-party bundles under assets/vendor/. Shipped as-is: they arrive
	 * already minified, and re-processing vendor code is how you introduce a bug
	 * nobody can trace back to a source file you own.
	 */
	vendorAssets: ['assets/vendor/**'],

	pot: {
		// Must match the text domain, or WordPress will not load the
		// translations. The old languages/user-panel.pot never could.
		dest: 'languages/hubu-panel.pot',
		src: [
			'**/*.php',
			'!node_modules/**',
			'!vendor/**',
			'!dist/**',
			'!tests/**',
		],
		// JavaScript sources, merged into the same .pot (build/make-pot.mjs).
		js: ['includes/modules/*/assets/src/**/*.js'],
		package: 'Hubu Panel',
		bugReport: 'https://wordpress.org/support/plugin/hubu-panel/',
		team: 'Hubu <support@hubu.pro>',
		lastTranslator: 'Hubu <support@hubu.pro>',
	},

	/**
	 * Composer must run for the release build: WordPress does not install
	 * dependencies, so vendor/ has to be inside the ZIP — built --no-dev.
	 */
	composer: true,
};
