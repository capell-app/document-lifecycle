<?php

declare(strict_types=1);

return [
    'group' => 'Document Lifecycle',
    'document' => 'document',
    'documents' => 'Controlled documents',
    'fields' => [
        'key' => 'Key',
        'title' => 'Title',
        'status' => 'Status',
        'metadata' => 'Metadata',
        'content' => 'Content',
        'metadata_note' => 'Admin note',
        'review_due_at' => 'Review due',
        'expires_at' => 'Expires',
        'publications' => 'Publications',
        'version' => 'Version',
        'hash' => 'Hash',
        'revision' => 'Revision',
        'published_at' => 'Published',
        'context' => 'Context',
        'acceptor' => 'Accepted by',
        'subject' => 'Accepted for',
        'accepted_at' => 'Accepted',
        'updated_at' => 'Updated',
        'all_versions' => 'All versions',
    ],
    'outstanding' => [
        'scope' => 'The outstanding CSV only covers previous acceptors whose latest recorded acceptance does not match the current publication and content hash. People with no recorded acceptance are excluded; use your organisation’s audience list to follow up with them.',
        'empty' => 'No recorded acceptances',
        'empty_description' => 'The outstanding CSV has no previous acceptors to assess. This does not mean everyone has accepted: people who have never accepted are outside this report.',
    ],
    'identities' => [
        'unrecorded' => 'Not recorded',
        'missing' => 'Unavailable identity (:reference)',
    ],
    'relations' => [
        'publications' => 'Publications',
        'acceptances' => 'Acceptances',
    ],
    'comparison' => [
        'from' => 'Previous publication',
        'to' => 'Selected publication',
        'first' => 'First publication: there is no previous version.',
        'unavailable' => 'A publication snapshot is unavailable. The changes cannot be compared reliably.',
        'line' => 'Line :line',
        'before' => 'Before',
        'after' => 'After',
        'unchanged' => 'No content changes.',
        'truncated' => 'This preview is limited to 200 changed lines and 2,000 characters per line. Download the diff JSON for the complete evidence.',
    ],
    'actions' => [
        'compare_publication' => 'Compare with previous',
        'register_document' => 'Register document',
        'publish_version' => 'Publish version',
        'record_acceptance' => 'Record acceptance',
        'archive_document' => 'Archive document',
        'restore_document' => 'Restore document',
        'export_acceptance_evidence' => 'Export evidence CSV',
        'export_outstanding_acceptances' => 'Export outstanding CSV',
        'download_acceptance_certificate' => 'Download signed JSON',
        'download_publication_diff' => 'Download diff JSON',
    ],
    'messages' => [
        'version_published' => 'Document version published.',
        'acceptance_recorded' => 'Document acceptance recorded.',
        'document_archived' => 'Document archived.',
        'document_restored' => 'Document restored.',
    ],
    'commands' => [
        'archive_expired' => [
            'summary' => 'Expired controlled documents archived: :count.',
        ],
    ],
    'portal' => [
        'accepted_status' => 'Accepted',
        'acceptance_description' => 'Accepted version :version.',
        're_acceptance_status' => 'New version to accept',
        're_acceptance_description' => 'A new version was published after you accepted this document. Read it and accept it to keep your agreement current.',
        'review_and_accept' => 'Review and accept',
    ],
    'tabs' => [
        'all' => 'All',
        'review_due' => 'Review due',
        'expired' => 'Expired',
    ],
    'status' => [
        'draft' => 'Draft',
        'active' => 'Active',
        'archived' => 'Archived',
    ],
];
