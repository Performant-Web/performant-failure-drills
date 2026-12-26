import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// The main flow only (SPEC §12): start the mail drill as "Only me", see the countdown and Stop, stop it,
// find the report as "Stopped" and read its disclaimer.
// The test site has no environment type, so it counts as production: make it staging for this flow.
const MU = 'wp-content/mu-plugins/0-perfdrills-staging.php';

test.afterAll( () => {
	testsCli( `rm -f ${ MU }` );
} );

test( 'start, stop and read a drill', async ( { page, requestUtils } ) => {
	await setPluginStatus( requestUtils, 'active' );
	testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-failure-drills/tests/e2e/fixtures/staging-environment.php ${ MU }` );
	await page.goto( OUR_SCREEN ?? '' );
	await expect( page.getByText( /Drills are available on this/ ) ).toBeVisible();

	await page.getByLabel( 'Email' ).check();
	await expect( page.getByLabel( 'Only me, in this browser' ) ).toBeChecked();
	await page.getByLabel( /^Minutes/ ).fill( '5' );
	await page.getByRole( 'button', { name: 'Start drill' } ).click();

	await expect( page.getByRole( 'timer' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Stop' } ).click();

	await expect( page.getByRole( 'cell', { name: 'Stopped' } ).first() ).toBeVisible();
	await page.getByRole( 'link', { name: 'View' } ).first().click();
	await expect( page.getByText( /does not say your site passed or failed/ ) ).toBeVisible();
} );

// The cache option only (F11): choose "Object cache", see its not-covered sentence, start, see the countdown, Stop.
test( 'start and stop the object cache drill', async ( { page, requestUtils } ) => {
	await setPluginStatus( requestUtils, 'active' );
	testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-failure-drills/tests/e2e/fixtures/staging-environment.php ${ MU }` );
	await page.goto( OUR_SCREEN ?? '' );
	await expect( page.getByText( /Drills are available on this/ ) ).toBeVisible();

	await page.getByLabel( 'Object cache' ).check();
	await expect( page.getByText( /does not test a real Redis or Memcached outage/ ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Start drill' } ).click();

	await expect( page.getByRole( 'timer' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Stop' } ).click();

	await expect( page.getByRole( 'cell', { name: 'Stopped' } ).first() ).toBeVisible();
} );
