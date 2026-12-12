/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

describe('Calculated text columns', () => {
	it('Backfills existing rows and recalculates read-only results after edits', () => {
		cy.createRandomUser().then(user => cy.login(user))
		cy.visit('apps/tables')
		cy.createTable('Calculated text test')
		cy.createTextLineColumn('Source', '', '', true)
		cy.get('[data-cy="createRowBtn"]').click()
		cy.get('[data-cy="createRowModal"] input').first().clear().type('Anna')
		cy.get('[data-cy="createRowSaveButton"]').click()
		cy.contains('tbody td', 'Anna').should('be.visible')

		cy.openCreateColumnModal(false)
		cy.get('[data-cy="columnTypeFormInput"]').clear().type('Display')
		cy.get('[data-cy="createColumnCalculatedTextSwitch"]').contains('Calculated text').click()
		cy.get('[data-cy="calculatedTextTemplate"]').should('be.visible')
		cy.contains('.template-form button', '{Source}').click()
		cy.get('[data-cy="calculatedTextTemplate"]').type('!')
		cy.intercept('POST', '**/apps/tables/api/1/columns').as('createCalculatedColumn')
		cy.get('[data-cy="createColumnSaveBtn"]').click()
		cy.wait('@createCalculatedColumn').then(({ response }) => {
			expect(response.statusCode).to.eq(200)
			expect(response.body.subtype).to.eq('template')
			expect(response.body.title).to.eq('Display')
		})
		cy.contains('table th', 'Display').should('exist')
		cy.contains('tbody td', 'Anna!').should('be.visible')

		cy.contains('tbody tr', 'Anna!').find('[data-cy="rowActionMenu"] button').first().click()
		cy.get('[data-cy="editRowBtn"]').should('be.visible').click()
		cy.get('[data-cy="editRowModal"] input').first().clear().type('Berta')
		cy.get('[data-cy="editRowModal"] input').should('have.length', 1)
		cy.get('[data-cy="editRowSaveButton"]').click()
		cy.contains('tbody td', 'Berta!').should('be.visible')
		cy.reload()
		cy.contains('tbody td', 'Berta!').should('be.visible')
	})
})
