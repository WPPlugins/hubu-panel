/*
 * Babel configuration.
 *
 * SYNCED FILE — identical in hubu-panel and hubu-panel-pro. See `make sync-config`.
 *
 * Replaces .babelrc. A project-wide babel.config.js applies to files above the
 * package root as well, which .babelrc does not, and it is the single file read
 * by both webpack's babel-loader and build/make-dist.mjs — so the bundles and
 * the standalone scripts cannot end up transpiled differently.
 *
 * Removed from the previous .babelrc, and why:
 *
 *   @babel/plugin-proposal-class-properties, -decorators, -function-sent,
 *   -export-namespace-from, -numeric-separator, -throw-expressions,
 *   -object-rest-spread — every one is either standard syntax that preset-env
 *   already handles, or unused by any source file here. Six packages maintained
 *   for nothing.
 *
 *   @babel/plugin-transform-react-jsx — configured with a wp.element pragma,
 *   but there was no JSX in either plugin then. It was unreachable anyway,
 *   because webpack's babel-loader passed its own `presets` option, which
 *   overrides .babelrc entirely.
 *
 * JSX came back with the ticket desk (ADR-0008), through @babel/preset-react
 * on the CLASSIC runtime: every JSX file imports `createElement` and
 * `Fragment` from '@wordpress/element', which webpack maps to `wp.element`.
 * The automatic runtime is deliberately not used — it imports
 * 'react/jsx-runtime', whose WordPress handle only exists from WordPress 6.6,
 * and the floor is 6.5. Files without JSX are unaffected by the preset.
 *
 * No `targets` key. preset-env reads the browserslist field in package.json,
 * which Autoprefixer reads too — one list, so the CSS and the JS cannot
 * disagree about which browsers are supported.
 */

'use strict';

module.exports = {
	presets: [
		[
			'@babel/preset-env',
			{
				// Smaller, more correct output where a target's bug can be
				// worked around instead of transpiled away entirely.
				bugfixes: true,

				// No core-js polyfills injected. This code runs in a WordPress
				// admin or front end where a polyfill bundle per script would
				// be duplicated across every enqueued file.
				useBuiltIns: false,
			},
		],
		[
			'@babel/preset-react',
			{
				runtime: 'classic',
				pragma: 'createElement',
				pragmaFrag: 'Fragment',
			},
		],
	],
};
