/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-20 — Documents list (F-16). Covers document browsing, status awareness,
// and available document actions using FilesListNext, the canonical documents-list
// experience. Confirm FilesListNext is enabled in the environment under test.
export const j20: Journey = {
	id: 'J-20',
	slug: 'browse-and-manage-your-documents',
	name: 'Browse and manage your documents list',
	category: 'Documents',
	status: 'ready',
	difficulty: 'medium',
	duration: '5–10 minutes',
	purpose:
		'Confirm that you can find your documents, understand their status, open them and access the actions available to you.',
	scope:
		'Opening the documents list; reviewing document names and statuses, and modified dates where displayed; recognising Draft, Ready to sign, Partially signed and Signed statuses; opening documents; viewing available document actions such as Manage, Open, Download, Rename, Sign, Validate and Delete; and, when the enhanced list is enabled, filtering, sorting and selecting multiple documents.',
	exclusions:
		'Signing a document (J-02); requesting signatures (J-01); and validating a signed document in detail (J-02).',
	prerequisites: [
		'A GoPaperless account you can log into',
		'At least two documents in different statuses, including one Draft and one Signed document where possible',
	],
	preparation: [
		'Have a few test documents available in different states so you can check their statuses and available actions.',
		'Confirm that FilesListNext is enabled in the environment under test before starting this journey.',
	],
	testData: [
		'The names of the test documents and their expected statuses',
	],
	scenarios: [
		{
			id: 'open-list',
			name: 'Scenario 1 — Open your documents list',
			summary:
				'Open your documents list and check the information displayed for your documents.',
			steps: [
				{
					id: 'J20-01',
					title: 'Open your documents list',
					featureId: 'F-16',
					instruction:
						'Log in to GoPaperless and open your documents list.',
					expected:
						'Your documents are listed. Their names and statuses are visible, along with the modified date where displayed.',
				},
				{
					id: 'J20-02',
					title: 'Check document statuses',
					featureId: 'F-16',
					instruction:
						'Locate your test documents and compare the statuses shown with their expected statuses.',
					expected:
						'The statuses shown match the expected states of your test documents, such as Draft, Ready to sign, Partially signed or Signed.',
				},
			],
		},
		{
			id: 'open-manage',
			name: 'Scenario 2 — Open and manage a document',
			summary:
				'Open a document and view the actions available for it.',
			steps: [
				{
					id: 'J20-03',
					title: 'Open a document',
					featureId: 'F-16',
					instruction:
						'Select a document from your list.',
					expected:
						'The selected document opens for viewing.',
				},
				{
					id: 'J20-04',
					title: 'View the document’s actions',
					featureId: 'F-16',
					instruction:
						'Open the available actions for a document using its row menu or Manage option, where available.',
					expected:
						'The document’s available actions are displayed. You can identify the actions offered for that document, such as Manage, Open, Download or Rename, where available.',
				},
			],
		},
		{
			id: 'status-actions',
			name: 'Scenario 3 — Confirm actions match a document’s status',
			summary:
				'Check the actions offered for documents that are ready to sign or fully signed.',
			steps: [
				{
					id: 'J20-05',
					title: 'Check status-dependent actions',
					featureId: 'F-16',
					instruction:
						'For a document that is Ready to sign, check whether a Sign action is offered. For a fully signed document, check whether a Validate action is offered.',
					expected:
						'The available actions reflect the document’s current state. Sign is available where applicable for the document you can sign, and Validate is available for a fully signed document where applicable.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Delete may also be available for documents you can remove. Do not delete any documents during this check.',
						},
					],
				},
			],
		},
		{
			id: 'enhanced-list',
			name: 'Scenario 4 — Filter, sort and select documents',
			summary: 'Use the documents list filters, sorting and multi-selection controls.',
			steps: [
				{
					id: 'J20-06',
					title: 'Filter documents by status',
					featureId: 'F-16',
					instruction: 'Apply a status filter such as Signed.',
					expected:
						'The list displays documents matching the selected status. The active filter is visible in the list controls.',
					extras: [
						{
							kind: 'troubleshooting',
							text:
								'Status filtering, modified-date filtering, sorting and multi-selection belong to the enhanced documents list. If these controls are unavailable, record that the enhanced list is not enabled and mark this scenario as not applicable rather than failed.',
						},
					],
				},
				{
					id: 'J20-07',
					title: 'Filter by modified date and sort',
					featureId: 'F-16',
					instruction:
						'Apply a modified-date filter and sort the list using one of its available columns.',
					expected:
						'The displayed documents reflect the selected filter and sorting order.',
				},
				{
					id: 'J20-08',
					title: 'Select multiple documents',
					featureId: 'F-16',
					instruction:
						'Select more than one document.',
					expected:
						'The selected documents are visibly marked, and the interface reflects the current selection.',
				},
			],
		},
	],
	featureIds: ['F-16'],
}
