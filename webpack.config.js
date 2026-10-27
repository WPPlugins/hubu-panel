/**
 * Webpack configuration.
 *
 * SYNCED FILE — identical in hubu-panel and hubu-panel-pro. Every plugin-specific value is
 * read from ./build.config.js. See `make sync-config`.
 *
 * Scope: this bundles only the JavaScript that uses ES module imports. CSS is
 * authored directly and processed by build/make-dist.mjs on the way into a
 * release, and hand-written scripts are enqueued as-is — neither goes through
 * here, which is why there are no style loaders below.
 *
 * What changed from the previous config, and why:
 *
 *   - `devtool: 'cheap-module-eval-source-map'` was a webpack 4 name. Webpack 5
 *     renamed it to 'eval-cheap-module-source-map' and rejects the old spelling,
 *     so development builds were failing to produce source maps at all.
 *
 *   - Mode came from `process.env.npm_config_mode`, an npm-only variable that is
 *     unset when webpack is invoked directly, so `--mode=development` silently
 *     produced a production build. Mode now comes from webpack's own `argv`.
 *
 *   - Every entry point was built one at a time behind `--env what=`, which meant
 *     four sequential builds and four chances to forget one. Webpack takes
 *     multiple entries with per-entry output paths natively.
 *
 *   - css-loader, style-loader and sass-loader were configured but unreachable:
 *     no source file imports a stylesheet, and there is no SCSS in the project.
 *
 *   - `options.presets` on babel-loader silently overrode .babelrc, so the JSX
 *     pragma configured there never applied. Babel config now lives in one place
 *     (babel.config.json) and the loader does not second-guess it.
 */

'use strict';

const path = require('path');
const TerserPlugin = require('terser-webpack-plugin');
const I18nManifestPlugin = require('./build/i18n-manifest-plugin.cjs');
const buildConfig = require('./build.config.js');

/**
 * Map every import that resolves to a global provided by WordPress or the theme.
 *
 * These are `wp_enqueue_script` dependencies at runtime, not bundled code. It is
 * why the output carries no webpack runtime, and why the plugin does not ship a
 * second copy of jQuery.
 */
const externals = {
	jquery: 'jQuery',
	lodash: 'lodash',
	moment: 'moment',

	// WordPress's own React (ADR-0008). Libraries such as Lexical import these
	// directly; mapping them here is what stops a second React being bundled.
	// Lexical's React build also imports the automatic JSX runtime: a bundled
	// copy would be node_modules' React version, not the one WordPress runs.
	react: 'React',
	'react-dom': 'ReactDOM',
	'react/jsx-runtime': 'ReactJSXRuntime',

	'@wordpress/a11y': 'wp.a11y',
	'@wordpress/api-fetch': 'wp.apiFetch',
	'@wordpress/blocks': 'wp.blocks',
	'@wordpress/block-editor': 'wp.blockEditor',
	'@wordpress/components': 'wp.components',
	'@wordpress/compose': 'wp.compose',
	'@wordpress/data': 'wp.data',
	'@wordpress/date': 'wp.date',
	'@wordpress/dom': 'wp.dom',
	'@wordpress/dom-ready': 'wp.domReady',
	'@wordpress/editor': 'wp.editor',
	'@wordpress/edit-post': 'wp.editPost',
	'@wordpress/element': 'wp.element',
	'@wordpress/hooks': 'wp.hooks',
	'@wordpress/html-entities': 'wp.htmlEntities',
	'@wordpress/i18n': 'wp.i18n',
	'@wordpress/keycodes': 'wp.keycodes',
	'@wordpress/media-utils': 'wp.mediaUtils',
	'@wordpress/plugins': 'wp.plugins',
	'@wordpress/rich-text': 'wp.richText',
	'@wordpress/url': 'wp.url',
};

/** Resolve build.config.js's relative alias paths against this directory. */
const alias = Object.fromEntries(
	Object.entries(buildConfig.aliases || {}).map(([key, value]) => [
		key,
		path.resolve(__dirname, value),
	])
);

module.exports = (_env, argv = {}) => {
	const isProduction = argv.mode !== 'development';

	/*
	 * The release build (build/make-dist.mjs) sets DIST_TARGET so the production
	 * bundles land inside the dist copy while the working tree keeps its
	 * development build.
	 *
	 * It has to be an environment variable rather than webpack's --output-path
	 * flag, because that flag applies one path to every config and would
	 * collapse all four bundles into a single directory, overwriting each other.
	 */
	const outputRoot = process.env.DIST_TARGET || __dirname;

	/*
	 * Each bundle writes to its own directory beside the module that owns it, so
	 * a module stays self-contained. Webpack takes one `output.path` per config,
	 * so this exports one config object per bundle rather than one shared entry
	 * map — webpack builds them in a single pass either way.
	 */
	return Object.entries(buildConfig.bundles).map(([name, bundle]) => ({
		name,
		mode: isProduction ? 'production' : 'development',

		/*
		 * Source maps in development only. Shipping them would publish the
		 * unminified source and add weight to every page load.
		 *
		 * `eval-cheap-module-source-map` wraps each module in an eval() string,
		 * which is the fastest option for `--watch` and completely unreadable
		 * as a committed file. That is deliberate: the bundles committed to this
		 * repo are production builds (`npm run build`), and the development
		 * build is a local-only artefact. `.gitignore` excludes *.map so a
		 * stray map file cannot be committed either.
		 */
		devtool: isProduction ? false : 'eval-cheap-module-source-map',

		entry: { [name]: bundle.entry },

		output: {
			path: path.resolve(outputRoot, bundle.outDir),
			filename: '[name].js',
			// Never true: these directories hold hand-written scripts alongside
			// the bundle, and `clean` would delete them.
			clean: false,
		},

		resolve: {
			alias,
			extensions: ['.js', '.jsx', '.json'],
			// Neither runs in the browser; without this webpack tries to
			// polyfill them and fails.
			fallback: { fs: false, path: false },
		},

		/*
		 * A bundle that opts in with `i18n: true` also gets `{name}.i18n.php`
		 * beside it: the strings it uses, which PHP turns into wp.i18n locale
		 * data at enqueue time (ADR-0008 §7).
		 */
		plugins: bundle.i18n
			? [
					new I18nManifestPlugin({
						bundle: name,
						domain: buildConfig.textDomain,
						root: __dirname,
					}),
				]
			: [],

		module: {
			rules: [
				{
					test: /\.jsx?$/,
					exclude: /node_modules/,
					use: {
						loader: 'babel-loader',
						options: {
							// Cache only. Babel's actual configuration lives in
							// babel.config.json so that ESLint, Jest and this
							// loader cannot disagree about it.
							cacheDirectory: true,
						},
					},
				},
			],
		},

		externals,

		optimization: {
			minimize: isProduction,
			minimizer: [
				new TerserPlugin({
					parallel: true,
					extractComments: false,
					terserOptions: {
						// Keep /*! … */ banners: third-party licence headers
						// have to survive minification.
						format: {
							comments: /^\**!|@preserve|@license|@cc_on/i,
						},
					},
				}),
			],
		},

		performance: {
			// These are WordPress admin bundles loaded on demand, not a
			// landing page. The default 244 KB warning is noise here.
			hints: false,
		},

		stats: 'minimal',
	}));
};
