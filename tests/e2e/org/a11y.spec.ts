import { test, expect, type Page, type TestInfo } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC §12 F1, F8): axe-core on our screen in four states:
// the start form, an active drill, one report, and the refusal on a site that is not staging. Serious
// and critical violations fail the test; moderate and minor ones are attached to the report only.
// Only our markup is checked: #wpbody-content leaves out the admin chrome, which is core's.
// The tests site has no environment type, so it counts as production until the staging fixture is in
// place. The tests run in order (serial), each state after the one before it.
const MU = 'wp-content/mu-plugins/0-perfdrills-staging.php';
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

type Violation = { id: string; impact: string | null; help: string; targets: string[] };

/** Runs axe on our markup, attaches every violation, and returns the ones that fail the test. */
async function scan( page: Page, testInfo: TestInfo, state: string ): Promise< Violation[] > {
	await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
	const found: Violation[] = await page.evaluate( async ( tags: string[] ) => {
		const axe = ( globalThis as unknown as { axe: { run: ( context: string, options: object ) => Promise< { violations: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] }[] } > } } ).axe;
		const { violations } = await axe.run( '#wpbody-content', { runOnly: { type: 'tag', values: tags } } );
		return violations.map( ( v ) => ( { id: v.id, impact: v.impact, help: v.help, targets: v.nodes.map( ( n ) => n.target.join( ' ' ) ) } ) );
	}, TAGS );
	await testInfo.attach( `axe-${ state }.json`, { body: JSON.stringify( found, null, 2 ), contentType: 'application/json' } );
	return found.filter( ( v ) => v.impact === 'serious' || v.impact === 'critical' );
}

test.describe.configure( { mode: 'serial' } );

test.beforeAll( async ( { requestUtils } ) => {
	await setPluginStatus( requestUtils, 'active' );
	testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-failure-drills/tests/e2e/fixtures/staging-environment.php ${ MU }` );
} );

test.afterAll( () => {
	// Stop any drill this spec left running (exit 4: there was none), then remove the staging fixture.
	testsCli( 'wp performant-drills stop || [ $? -eq 4 ]' );
	testsCli( `rm -f ${ MU }` );
} );

test( 'the start form', async ( { page }, testInfo ) => {
	await page.goto( OUR_SCREEN ?? '' );
	await expect( page.getByText( /Drills are available on this/ ) ).toBeVisible();
	expect( await scan( page, testInfo, 'start-form' ), 'serious or critical axe violations on the start form' ).toEqual( [] );
} );

test( 'an active drill', async ( { page }, testInfo ) => {
	await page.goto( OUR_SCREEN ?? '' );
	await page.getByLabel( 'Email' ).check();
	await page.getByLabel( /^Minutes/ ).fill( '5' );
	await page.getByRole( 'button', { name: 'Start drill' } ).click();
	await expect( page.getByRole( 'timer' ) ).toBeVisible();
	await expect( page.getByRole( 'button', { name: 'Stop' } ) ).toBeVisible();
	expect( await scan( page, testInfo, 'active-drill' ), 'serious or critical axe violations during an active drill' ).toEqual( [] );
} );

test( 'one report', async ( { page }, testInfo ) => {
	await page.goto( OUR_SCREEN ?? '' );
	await page.getByRole( 'button', { name: 'Stop' } ).click();
	await expect( page.getByRole( 'cell', { name: 'Stopped' } ).first() ).toBeVisible();
	await page.getByRole( 'link', { name: 'View' } ).first().click();
	await expect( page.getByText( /does not say your site passed or failed/ ) ).toBeVisible();
	expect( await scan( page, testInfo, 'report' ), 'serious or critical axe violations on a report' ).toEqual( [] );
} );

test( 'the refusal on a site that is not staging', async ( { page }, testInfo ) => {
	testsCli( `rm -f ${ MU }` );
	await page.goto( OUR_SCREEN ?? '' );
	await expect( page.getByText( /only run on local, development and staging sites/ ) ).toBeVisible();
	expect( await scan( page, testInfo, 'refusal' ), 'serious or critical axe violations on the refusal' ).toEqual( [] );
} );
