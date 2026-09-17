<?php
// ─── CRM Email Inbox ────────────────────────────────────────────────────────
define('CRM_IMAP_HOST', '{mail.autotransport-nis.ro:993/imap/ssl/novalidate-cert}INBOX');
define('CRM_IMAP_USER', 'office@autotransport-nis.ro');
define('CRM_IMAP_PASS', 'ngR.nPQ(f*dj');

// ─── OpenRouter AI API ───────────────────────────────────────────────────────
// Cheie gratuită de pe openrouter.ai → Keys → Create key
define('AI_API_KEY',   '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');
define('AI_MODEL',     'google/gemma-4-31b-it:free');

// Director unde se salvează atașamentele PDF din comenzi
define('CRM_UPLOAD_DIR', __DIR__ . '/../uploads/crm_emails/');
define('CRM_UPLOAD_URL', 'uploads/crm_emails/');
