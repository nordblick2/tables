// SPDX-License-Identifier: AGPL-3.0-or-later
import { chromium } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { mkdtempSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import assert from 'node:assert/strict'

const { UPDATE_TEST_URL, UPDATE_TEST_USER, UPDATE_TEST_PASSWORD, UPDATE_TEST_CONTAINER, UPDATE_TEST_OLD_APP, UPDATE_TEST_NEW_APP } = process.env
assert.ok(UPDATE_TEST_URL && UPDATE_TEST_USER && UPDATE_TEST_PASSWORD && UPDATE_TEST_CONTAINER && UPDATE_TEST_OLD_APP && UPDATE_TEST_NEW_APP, 'Configure disposable update test instance and both unpacked app directories')
assert.match(UPDATE_TEST_CONTAINER, /^tables-update-ci-/)
const app = '/var/www/html/custom_apps/tables'
const docker = (...args) => execFileSync('docker', args, { stdio: 'pipe' }).toString()
const occ = (...args) => docker('exec', '-u', 'www-data', UPDATE_TEST_CONTAINER, 'php', '/var/www/html/occ', ...args)
function install(source) {
	occ('app:disable', 'tables')
	docker('exec', UPDATE_TEST_CONTAINER, 'mkdir', '-p', '/var/www/html/custom_apps')
	docker('exec', UPDATE_TEST_CONTAINER, 'rm', '-rf', app)
	docker('cp', source + '/.', UPDATE_TEST_CONTAINER + ':' + app)
	docker('exec', UPDATE_TEST_CONTAINER, 'chown', '-R', 'www-data:www-data', app)
	occ('upgrade')
	occ('app:enable', 'tables')
	docker('exec', UPDATE_TEST_CONTAINER, 'sh', '-c', 'cd ' + app + ' && sha256sum -c BUILD-ASSETS.sha256')
}
const profile = mkdtempSync(join(tmpdir(), 'tables-update-profile-'))
let browser
try {
	install(UPDATE_TEST_OLD_APP)
	browser = await chromium.launchPersistentContext(profile, { headless: true })
	const page = browser.pages()[0]
	const base = UPDATE_TEST_URL.replace(/\/$/, '')
	await page.goto(base + '/login')
	await page.locator('input[name="user"]').fill(UPDATE_TEST_USER)
	await page.locator('input[name="password"]').fill(UPDATE_TEST_PASSWORD)
	await page.locator('button[type="submit"], input[type="submit"]').first().click()
	await page.waitForURL(url => !url.pathname.endsWith('/login'))
	async function load() {
		await page.goto(base + '/apps/tables')
		await page.locator('[data-cy="navigationCreateTableIcon"]').waitFor()
		return await page.locator('script[src*="tables-main"]').evaluateAll(nodes => nodes.map(n => n.src))
	}
	const before = await load()
	assert.equal(before.length, 1)
	await load()
	install(UPDATE_TEST_NEW_APP)
	const after = await load()
	assert.equal(after.length, 1)
	assert.notEqual(after[0], before[0], 'App upgrade must change the entrypoint cache key in the same browser')
	console.log({ before, after })
} finally {
	await browser?.close()
	rmSync(profile, { recursive: true, force: true })
}
