## 1. Choose a journey

Open **Testing Journeys** and select the journey that matches what you've been asked to test. If you don't have a specific assignment, start with the recommended journey.

- **Ready** — reviewed by its owner and ready to test. You can use the guided steps and download its Excel checklist.
- **Draft** — available for review, but not yet verified for testing. You can read through the steps, but don't record test results.
- **Planned** — its purpose and scope are defined, but the testing steps are not yet available.

## 2. Prepare

Read the journey overview before starting. Review its prerequisites, complete any preparation required, and gather the test accounts, documents and other data you'll need.

Always use test accounts and sample documents. Never use real customer or personal data.

## 3. Run the test

Follow the steps in order, one at a time. Read the **expected result** before performing each action, then compare it with what actually happens.

The guided view helps you keep your place while testing, as long as the page remains open. It does not save test results or track whether a step has passed or failed.

## 4. Evaluate each step

After performing a step, select the status that best describes the outcome:

- **Pass** — the actual result matches the expected result.
- **Fail** — the actual result differs from the expected result.
- **Blocked** — you couldn't complete the step because something prevented you from proceeding, such as a previous step failing or a required dependency being unavailable.
- **Out of Scope** — the step does not apply to the testing assignment.
- **Not Started** — the step has not been tested yet.

Completing all the guided steps does not automatically mean the journey has passed. Each step must be evaluated against its expected result.

## 5. Record your results

Use the journey's downloadable Excel checklist to record your findings. Each row represents an individual test step.

Complete the following columns:

- **Actual Result** — what happened when you performed the step.
- **Status** — Pass, Fail, Blocked, Out of Scope or Not Started.
- **Tester Notes** — any additional observations, context or details that may help explain the result.

The Hub does not save your results or collect the information you enter. Keep your completed checklist so you can submit it with your findings.

## 6. Report your findings

Submit your findings through the team's Dashboard.

If you're unsure where a finding belongs, check the feature's owning team in **Features & Owners** or ask the feature owner for guidance. The owner is also listed in the journey's Excel checklist.

## What to include in a useful finding

When reporting an issue, include as much of the following as possible:

- **Test ID** — the identifier of the step you were testing, e.g. `GP-UAT-J01-02`.
- **Steps performed** — what you did to reproduce the issue.
- **Expected result** — what you thought should happen.
- **Actual result** — what happened instead, including the exact error message or on-screen behaviour.
- **Environment** — when the issue occurred and which environment you were testing.
- **Device and browser** — e.g. laptop or phone, browser name and version where possible.
- **Evidence** — a screenshot or recording if it helps demonstrate the issue.

Before sharing screenshots or recordings, remove or obscure any personal or sensitive information.

> Never include passwords, one-time verification codes, M-Pesa PINs, card details or other sensitive credentials in a finding, checklist, screenshot or recording.
