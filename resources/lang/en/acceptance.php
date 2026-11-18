<?php

declare(strict_types=1);

return [
    'page_title' => 'Review and accept: :title',
    'version' => 'Version :version, published :date.',
    'text_heading' => 'Document text',
    'confirm_label' => 'I have read and accept :title (version :version).',
    'recorded_explanation' => 'We record the version you accept, the date and time, and a one-way fingerprint of your connection. You can ask the site owner for a copy of this record.',
    'submit' => 'Accept this version',
    'required' => 'Read and accept the current version to continue to the requested page.',
    'continue' => 'Continue to the requested page',
    'recorded' => 'Your acceptance has been recorded. You can close this page.',
    'recorded_continue' => 'Your acceptance has been recorded.',
    'write_interrupted' => 'Your change was not saved. Submit it again after accepting the required documents.',
    'already_accepted' => 'You have already accepted version :version. There is nothing more to do.',
    'errors' => [
        'identity_changed' => 'Your signed-in account has changed. Return to the page you were using and sign in to the original account before accepting. Nothing has been recorded.',
        'version_changed' => 'A newer version was published after you opened this page. Read the version below, then accept it if you agree.',
        'no_publication' => 'This document has no published text to accept yet. Ask the site owner for a new link.',
        'busy' => 'We could not record your acceptance just now. Wait a moment, then submit the form again.',
        'site_mismatch' => 'This person belongs to a different site. Create the link from the site they belong to.',
    ],
];
