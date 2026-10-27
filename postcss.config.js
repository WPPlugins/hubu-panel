/**
 * PostCSS configuration.
 *
 * SYNCED FILE — identical in hubu-panel and hubu-panel-pro. See `make sync-config`.
 *
 * There is no SCSS in this project — the CSS *is* the source. So the pipeline
 * is PostCSS over the authored stylesheets rather than a compile step:
 *
 *   development  autoprefixer only, plus source maps. The working tree keeps
 *                readable CSS, which is what makes a stylesheet diff reviewable
 *                and what the plugin serves when you run it from a checkout.
 *   production   autoprefixer + cssnano, written into dist/ under the *same*
 *                filenames. No enqueue call has to change, and there is no
 *                `.min.css` twin in the repo to fall out of sync.
 *
 * Browser targets come from the `browserslist` key in package.json, so
 * Autoprefixer and Babel cannot disagree about what they are building for.
 */

'use strict';

const isProduction = process.env.NODE_ENV === 'production';

module.exports = {
	plugins: [
		require('autoprefixer')(),

		...(isProduction
			? [
					require('cssnano')({
						preset: [
							'default',
							{
								/*
								 * Keep every comment marked /*! …
								 * Third-party bundles carry their licence
								 * headers that way, and GPL-compatible
								 * distribution depends on those surviving
								 * minification.
								 */
								discardComments: { removeAll: false },

								/*
								 * Off deliberately. z-index rebasing is only
								 * safe when cssnano can see every stacking
								 * context, and it cannot: this plugin renders
								 * inside arbitrary themes whose z-indexes it
								 * has never seen.
								 */
								zindex: false,

								/*
								 * Off deliberately. Reordering longhand into
								 * shorthand changes the cascade when a later
								 * rule overrides one longhand property.
								 */
								mergeLonghand: false,
							},
						],
					}),
				]
			: []),
	],
};
