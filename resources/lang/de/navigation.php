<?php

declare(strict_types=1);

return [
    'group' => 'Dokumentenlebenszyklus',
    'document' => 'Dokument',
    'documents' => 'Kontrollierte Dokumente',
    'fields' => [
        'key' => 'Schlüssel',
        'title' => 'Titel',
        'status' => 'Status',
        'metadata' => 'Metadaten',
        'content' => 'Inhalt',
        'metadata_note' => 'Admin-Notiz',
        'review_due_at' => 'Prüfung fällig',
        'expires_at' => 'Läuft ab',
        'publications' => 'Veröffentlichungen',
        'version' => 'Version',
        'hash' => 'Hash',
        'revision' => 'Revision',
        'published_at' => 'Veröffentlicht',
        'context' => 'Kontext',
        'acceptor' => 'Akzeptiert von',
        'subject' => 'Akzeptiert für',
        'accepted_at' => 'Akzeptiert',
        'updated_at' => 'Aktualisiert',
        'all_versions' => 'Alle Versionen',
    ],
    'outstanding' => [
        'scope' => 'Die CSV-Datei der ausstehenden Zustimmungen umfasst nur frühere Akzeptierende, deren zuletzt erfasste Zustimmung nicht zur aktuellen Veröffentlichung und zum aktuellen Inhalts-Hash passt. Personen ohne erfasste Zustimmung sind nicht enthalten; nutzen Sie die Verteilerliste Ihrer Organisation, um sie nachzuverfolgen.',
        'empty' => 'Keine erfassten Zustimmungen',
        'empty_description' => 'Die CSV-Datei der ausstehenden Zustimmungen enthält keine früheren Akzeptierenden, die bewertet werden könnten. Das bedeutet nicht, dass alle zugestimmt haben: Personen, die noch nie zugestimmt haben, sind in diesem Bericht nicht enthalten.',
    ],
    'identities' => [
        'unrecorded' => 'Nicht erfasst',
        'missing' => 'Nicht verfügbare Identität (:reference)',
    ],
    'relations' => [
        'publications' => 'Veröffentlichungen',
        'acceptances' => 'Zustimmungen',
    ],
    'comparison' => [
        'from' => 'Vorherige Veröffentlichung',
        'to' => 'Ausgewählte Veröffentlichung',
        'first' => 'Erste Veröffentlichung: Es gibt keine vorherige Version.',
        'unavailable' => 'Ein Veröffentlichungs-Snapshot ist nicht verfügbar. Die Änderungen lassen sich nicht zuverlässig vergleichen.',
        'line' => 'Zeile :line',
        'before' => 'Vorher',
        'after' => 'Nachher',
        'unchanged' => 'Keine inhaltlichen Änderungen.',
        'truncated' => 'Diese Vorschau ist auf 200 geänderte Zeilen und 2.000 Zeichen pro Zeile begrenzt. Laden Sie die Diff-JSON-Datei herunter, um den vollständigen Nachweis zu erhalten.',
    ],
    'actions' => [
        'compare_publication' => 'Mit vorheriger vergleichen',
        'register_document' => 'Dokument registrieren',
        'publish_version' => 'Version veröffentlichen',
        'record_acceptance' => 'Zustimmung erfassen',
        'archive_document' => 'Dokument archivieren',
        'restore_document' => 'Dokument wiederherstellen',
        'export_acceptance_evidence' => 'Nachweis-CSV exportieren',
        'export_outstanding_acceptances' => 'CSV der ausstehenden Zustimmungen exportieren',
        'download_acceptance_certificate' => 'Signierte JSON-Datei herunterladen',
        'download_publication_diff' => 'Diff-JSON herunterladen',
    ],
    'messages' => [
        'version_published' => 'Dokumentversion veröffentlicht.',
        'acceptance_recorded' => 'Dokumentzustimmung erfasst.',
        'document_archived' => 'Dokument archiviert.',
        'document_restored' => 'Dokument wiederhergestellt.',
    ],
    'commands' => [
        'archive_expired' => [
            'summary' => 'Abgelaufene kontrollierte Dokumente archiviert: :count.',
        ],
    ],
    'portal' => [
        'accepted_status' => 'Akzeptiert',
        'acceptance_description' => 'Version :version akzeptiert.',
        're_acceptance_status' => 'Neue Version zur Zustimmung',
        're_acceptance_description' => 'Nach Ihrer Zustimmung wurde eine neue Version dieses Dokuments veröffentlicht. Lesen Sie sie und stimmen Sie ihr zu, damit Ihre Zustimmung aktuell bleibt.',
        'review_and_accept' => 'Prüfen und akzeptieren',
    ],
    'tabs' => [
        'all' => 'Alle',
        'review_due' => 'Prüfung fällig',
        'expired' => 'Abgelaufen',
    ],
    'status' => [
        'draft' => 'Entwurf',
        'active' => 'Aktiv',
        'archived' => 'Archiviert',
    ],
];
