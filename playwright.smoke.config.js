// playwright.smoke.config.js
const path = require( 'path' );
const { defineConfig, devices } = require( '@playwright/test' );

require( 'dotenv' ).config( { path: path.resolve( process.cwd(), '.env.e2e' ) } );

module.exports = defineConfig( {
	testDir: './tests/smoke',
	timeout: 90 * 1000,
	expect: {
		timeout: 20 * 1000,
	},
	fullyParallel: false,
	workers: 1,
	retries: 1,
	reporter: [
		[ 'list' ],
		[ 'html', { open: 'never', outputFolder: 'test-results/smoke-report' } ],
	],
	outputDir: 'test-results/smoke',
	use: {
		headless: process.env.E2E_HEADLESS !== 'false',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'retain-on-failure',
	},
	projects: [
		{
			name: 'chromium',
			use: {
				...devices[ 'Desktop Chrome' ],
				permissions: [ 'microphone' ],
				launchOptions: {
					args: [
						'--use-fake-ui-for-media-stream',
						'--use-fake-device-for-media-stream',
					],
				},
			},
		},
	],
} );
