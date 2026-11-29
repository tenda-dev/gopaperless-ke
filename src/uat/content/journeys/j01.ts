/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-01 (was Hub J-02 "Request a signature from others").
// Draft pending owner spot-check; the signature positions editor is still changing.
export const j01: Journey = {
	id: 'J-01',
	slug: 'create-a-document-and-request-signatures',
	name: 'Create a document and request signatures',
	category: 'Documents',
	status: 'ready',
	difficulty: 'medium',
	duration: '~8 min',
	recommended: true,
	tier: 'core',
	coreOrder: 3,
	purpose: 'Confirm you can prepare a document and send it to someone else to sign.',
	scope: 'Document creation, signer selection and search, signature positioning, and publishing a signing request.',
	exclusions: 'Signing as the recipient (J-02); buying credits (J-03, J-04) and sponsoring signers (J-07), which this journey depends on but does not cover; and the deeper signer-discovery policy and privacy qualification (J-17, feature F-22).',
	prerequisites: [
		'A GoPaperless account that is allowed to request signatures',
		'A second test account to act as the signer',
		'A sample PDF with no sensitive information',
	],
	preparation: [
		'Log in to GoPaperless.',
		'Have the sample PDF ready.',
	],
	testData: [
		'The second test account’s details',
	],
	scenarios: [
		{
			id: 'prepare',
			name: 'Prepare the request',
			summary: 'Add the document, a signer and a signature position.',
			steps: [
				{ id: 'J01-01', title: 'Upload your PDF', featureId: 'F-07', instruction: 'Choose **Request Signature** in the left navigation and upload the sample PDF.', expected: 'The document is added and shows its name.' },
				{ id: 'J01-02', title: 'Find and add a signer', featureId: 'F-22', instruction: 'Choose **Add signer** and start typing in the account-or-email field — a name, account or email. Review the suggestions, then pick your second test account. To invite someone who has no account, type their full email address instead.', expected: 'The person you chose is added to the request as a signer; a full email you type that has no account is added as an external signer.', extras: [ { kind: 'checkpoint', text: 'Only people you are allowed to find appear as suggestions. The deeper discovery, privacy and policy behaviour is qualified in J-17 (feature F-22).' } ] },
				{ id: 'J01-03', title: 'Set the signature position', featureId: 'F-13', instruction: 'Open **Setup signature positions**, place a signature field for the signer on the last page, and save your changes.', expected: 'The positions are saved, and the field is in the same place when you reopen the editor.' },
			],
		},
		{
			id: 'send',
			name: 'Send and track',
			summary: 'Send the request and find it again.',
			steps: [
				{ id: 'J01-04', title: 'Send the request', featureId: 'F-07', instruction: 'Send the signature request and confirm when prompted.', expected: 'The request is sent successfully, and GoPaperless confirms that it has been sent.' },
				{ id: 'J01-05', title: 'Check My Documents', featureId: 'F-16', instruction: 'Open **My Documents** and find the request.', expected: 'The document is listed with the status "Ready to sign".' },
				{ id: 'J01-06', title: 'Manage the pending request', featureId: 'F-07', instruction: 'Open the pending request and view its signing progress; send a reminder or edit a signer if you need to.', expected: 'You can see that the request is waiting for the signer, view its progress, and manage it while it is pending.' },
			],
		},
	],
}
