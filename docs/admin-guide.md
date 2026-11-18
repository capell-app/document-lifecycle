# Using Document Lifecycle

This guide is for staff who manage controlled documents and owners setting the approval process. Every step uses the labels you see on screen.

## Using Document Lifecycle (editor how-to)

### How to add and version a document

1. Go to **Workflow > Controlled documents**.
2. Add a document with a stable key, title, status, metadata, and any review or expiry dates.
3. Use **Publish version** on the document to add the version label, immutable text content, and an optional admin note. Earlier publications remain in **Publications**.

![Review controlled documents and see which policy or legal records have published versions.](screenshots/controlled-documents-index.png)

### How to update a document's details

1. Open a document from **Workflow > Controlled documents**.
2. Change its title, lifecycle status, or other details. The key field stays fixed so links keep working.
3. Save your changes.

![Update the title, lifecycle status, or details of a controlled document.](screenshots/controlled-document-edit.png)

### How to set review and expiry dates

1. Open the document.
2. Set **Review due** for your organisation’s review process and **Expires** for automatic archiving.
3. Save. Review due is informational: it sends no notification, creates no task, and does not archive the document. Assign someone to check the date and complete the review.
4. Keep Laravel’s scheduler running. The daily archive process archives only Active documents whose expiry time has passed; publications and acceptance evidence are retained. See [Review, expiry, archive, and restore](overview.admin.md#review-expiry-archive-and-restore).

### How to record content after approval

1. Complete review and sign-off through your organisation's approval process. Document Lifecycle does not route approval tasks or track approver status.
2. Open the document and use **Publish version** to record the approved content, version label, and an optional approval note.
3. Use **Publications** to confirm the immutable version and its publish time.

### How to check published versions

1. Open a document and go to **Publications**.
2. Each published version is locked and kept on record, with its own hash, revision reference, and publish time.
3. Use **Compare with previous** to read the previous and selected versions, publication dates and escaped before/after changes. First publications and unavailable snapshots are labelled explicitly. The preview is limited to 200 changed lines and 2,000 characters per line.
4. Use **Download diff JSON** for the complete evidence; comparison does not change the publication.

![Check locked publication versions, hashes, revision references, and publish times for a document.](screenshots/controlled-document-publications.png)

### How to track acceptances

1. Open the document's **Acceptances** tab.
2. Review the recorded acceptances and their publication versions. **Record acceptance** records the signed-in administrator against the latest publication; it does not prove that everybody has read the policy or route approval tasks.
3. Use **Export evidence CSV** for recorded evidence or the outstanding-acceptance report for follow-up. Customers and visitors can accept through private signed links. Developers can also enable `document.acceptance` on selected routes to require signed-in users to accept current documents before continuing; it is disabled by default and guests pass through. See the [configuration and route example](acceptance.md#require-acceptance-before-continuing).

![Confirm which version a person or workflow accepted and when that acceptance was recorded.](screenshots/controlled-document-acceptances.png)

### How to archive a document

1. Open the document.
2. Click **Archive document** when it is retired.
3. It moves out of the active list but stays on record.

## Rolling out Document Lifecycle (for owners)

### Start with versions and dates

Register documents in **Workflow > Controlled documents**, use **Publish version** after approval, and set **Review due** and **Expires**. Assign a document owner to monitor review dates; Capell does not send review or expiry reminders. Ask the site operator to keep the scheduler running for daily expiry archiving.

### Assign each responsibility

| Need                                 | Existing control or responsibility                                                                                                     |
| ------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------- |
| Review content on time               | Document owner checks **Review due** and arranges review externally; the date alone changes no lifecycle state.                        |
| Retire an expired Active document    | Site operator runs Laravel’s scheduler; the daily archive command enforces **Expires**.                                                |
| Require sign-off before publication  | Complete your organisation’s approval process before **Publish version**; there is no Approvals switch in this resource.               |
| Record an administrator’s acceptance | **Record acceptance** records the signed-in administrator against the latest publication.                                              |
| Inspect evidence and follow up       | **Acceptances**, **Export evidence CSV**, and the outstanding-acceptance report show recorded evidence; organise follow-up externally. |

If a registered document is already linked to a Publishing Studio draftable record, a matching published revision creates its publication automatically. This bridge requires the existing relationship; it does not add an approval-routing control to Controlled documents. See [Register and publish a document](overview.admin.md#register-and-publish-a-document) and [Record and export acceptance evidence](overview.admin.md#record-and-export-acceptance-evidence).

### Who does what

| Role           | Responsibility                                                                                        |
| -------------- | ----------------------------------------------------------------------------------------------------- |
| Document owner | Check review dates, obtain external sign-off, then publish the approved version.                      |
| Site operator  | Keep the scheduler and shared scheduler locks working so expired Active documents are archived daily. |
| Evidence owner | Review recorded acceptances and exports; arrange any outstanding acceptance follow-up.                |

## Troubleshooting for editors

| What you see                            | What it means                                                     | What to do                                                                          |
| --------------------------------------- | ----------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| A document expired or was archived      | Its **Expires** date passed and the scheduled archive process ran | Restore it if appropriate, then review the expiry date and status                   |
| People are using an old version         | The new version wasn't published, or acceptances are pending      | Confirm the current version and chase outstanding acceptances                       |
| I can't prove someone accepted a policy | Acceptance wasn't recorded                                        | Use **Export evidence CSV** for recorded acceptances; ensure acceptance is required |
| A retired document still shows          | It wasn't archived                                                | Open it and **Archive document**                                                    |

### Scope of the outstanding acceptance CSV

The outstanding report covers previous acceptors only. It compares each subject’s latest recorded acceptance with the current publication and content hash, and includes those needing renewal. A current acceptance is excluded. People with no recorded acceptance are also excluded: the package does not know your organisation’s complete intended audience. Use your own audience list to find and contact them.

With no previous acceptors, the CSV contains headings only. An empty report is not an all-complete result and does not establish that everyone has accepted.
