
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-22 — Ready. Covers the structured agreement intake flow for
// Tuandikiane: open the details form, select an agreement template, provide
// the required information, correct validation errors, and continue to review.
// Maps to F-20 (WhatsApp-originated signing intake). Template content and
// field definitions are supplied to the form and are not maintained here.
// Owner: Nelson (SSO & Signing).
export const j22: Journey = {
	id: 'J-22',
	slug: 'complete-a-structured-agreement-form',
	name: 'Complete a structured agreement form',
	category: 'Signing',
	status: 'ready',
	difficulty: 'medium',
	duration: '~10 mins',
	purpose:
		'Confirm that a requester can open the structured agreement form, choose an agreement template, provide the required information, correct invalid entries, and continue to review when the form is valid.',
	scope:
		'Opening the agreement details form; viewing and choosing an agreement template; identifying required and optional fields; filling in agreement details; validation of incorrect entries and correcting them; continuing to review when the form is valid; and accessing the Terms & Conditions and Privacy Policy.',
	exclusions:
		'Reviewing and sending the agreement once drafted (J-19); signing the agreement (J-20, J-21). Agreement wording and template-specific field definitions are supplied to the form and are not defined or tested exhaustively here.',
	prerequisites: [
		'A valid agreement details-form link for a WhatsApp-originated agreement',
		'The details needed to complete at least one agreement template, including the parties’ names and WhatsApp numbers where required',
		'An example of an invalid entry to use when testing form validation, such as an incomplete phone number',
	],
	preparation: [
		'Open the form link in the browser. The link may be time-limited, so use a recent one.',
		'Choose one template to complete during this journey. You do not need to complete all available templates.',
		'Have the information required by your selected template ready.',
		'Have one invalid value ready to test validation, such as an incomplete phone number.',
	],
	testData: [
		'The details-form link',
		'The parties’ names and WhatsApp numbers for the selected template',
		'The information required to complete the selected agreement template',
		'One deliberately invalid entry, such as an incomplete Kenyan phone number',
	],
	scenarios: [
		{
			id: 'pick-template',
			name: 'Scenario 1 — Open the form and pick a template',
			summary:
				'Open the agreement details form, inspect the available templates, and choose the one you want to complete.',
			steps: [
				{
					id: 'J22-01',
					title: 'Open the agreement details form',
					featureId: 'F-20',
					instruction:
						'Open the details-form link in your browser.',
					expected:
						'The agreement details form opens and presents the available agreement templates to choose from.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Confirm that the available templates include Loan, Lease, Sale, Service, Photo consent, and a general Agreement. Record any missing template or unexpected option.',
						},
					],
				},
				{
					id: 'J22-02',
					title: 'Choose an agreement template',
					featureId: 'F-20',
					instruction:
						'Choose one template to complete, for example Loan agreement.',
					expected:
						'The selected template opens its corresponding form, displaying the fields and any description associated with that agreement type.',
				},
			],
		},
		{
			id: 'fill-details',
			name: 'Scenario 2 — Fill in the agreement details',
			summary:
				'Complete the selected template and confirm that required and optional fields behave as expected.',
			steps: [
				{
					id: 'J22-03',
					title: 'Fill in the agreement details',
					featureId: 'F-20',
					instruction:
						'Fill in the required fields for the selected template. Leave fields marked optional blank, and provide the relevant details for the parties and agreement.',
					expected:
						'Required fields accept the supplied information, optional fields can be left blank, and the information you enter remains visible in the corresponding fields.',
				},
			],
		},
		{
			id: 'fill-continue',
			name: 'Scenario 3 — Continue to review with valid information',
			summary:
				'Continue from a completed form and confirm that valid agreement details are accepted.',
			steps: [
				{
					id: 'J22-04',
					title: 'Continue to review',
					featureId: 'F-20',
					instruction:
						'With the required fields completed using valid information, choose to continue.',
					expected:
						'The form accepts the information and takes you to the agreement review stage. The details you entered are reflected in the resulting agreement.',
				},
			],
		},
		{
			id: 'validation',
			name: 'Scenario 4 — Correct an invalid entry',
			summary:
				'Confirm that invalid information is rejected, the validation message is clear, and correcting the entry allows you to proceed.',
			steps: [
				{
					id: 'J22-05',
					title: 'Enter and correct an invalid value',
					featureId: 'F-20',
					instruction:
						'Enter an invalid value in a field that requires validation, such as an incomplete phone number, and attempt to continue. Read the validation message, correct the value, and try again.',
					expected:
						'The form identifies the invalid field and displays a message explaining what needs to be corrected. Your other previously entered details remain intact. After correcting the invalid value, the form accepts it and allows you to continue.',
					extras: [
						{
							kind: 'troubleshooting',
							text:
								'If the form reports that the link has expired, start again using a fresh details-form link sent through WhatsApp. Record the expired-link behavior if it prevents completing this scenario.',
						},
					],
				},
			],
		},
		{
			id: 'legal-links',
			name: 'Scenario 5 — Open the Terms & Conditions and Privacy Policy',
			summary:
				'Confirm that the legal-document links are available from the agreement form and open the expected documents.',
			steps: [
				{
					id: 'J22-06',
					title: 'Verify the Terms & Conditions and Privacy Policy links',
					featureId: 'F-20',
					instruction:
						'From the agreement form, locate the Terms & Conditions and Privacy Policy links. Open each link and return to the form.',
					expected:
						'Both links are available, open their respective documents, and allow you to return to the agreement form.',
				},
			],
		},
	],
	featureIds: ['F-20'],
}
