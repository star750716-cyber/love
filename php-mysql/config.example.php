<?php
// Copy OUTSIDE public web root to wellness-config.php, then set private values.
// NEVER commit the real config or administrator credentials to GitHub.
return [
 'enabled' => false,
 'dsn' => 'mysql:host=localhost;dbname=CHANGE_ME;charset=utf8mb4',
 'db_user' => 'CHANGE_ME',
 'db_pass' => 'CHANGE_ME',
 'app_key' => 'REPLACE_WITH_64_RANDOM_HEX_CHARACTERS',
 'origin' => 'https://YOUR-DOMAIN.example',
 'question_bank' => __DIR__ . '/wellness-question-bank.json',
 'question_version' => 'PENDING_APPROVAL',
 'consent_version' => 'PENDING_APPROVAL',
 'pairing_days' => 7,
 'retention_days' => 90,
 'sources' => ['direct','chb-line','branch','health-center','hospital','event','social'],
 'life_stages' => ['foundation','family','children','retirement','legacy'],
];
