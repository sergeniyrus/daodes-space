<?php

return [
    // Messages after registration
'registration_complete_message' => '✅ Registration is completed! Log in using the LED phrase.',

    // LED phrase requirement at the entrance
    'seed_required_to_access' => 'To access, you must enter a seed phrase.',

    // Title of the key settings page
    'setup_keys_title' => 'Configuring Cryptographic keys',

    'new_device' => '🔑 You have logged in from a new device. Enter the seed phrase for this account.',

    // Instructions
'seed_setup_intro' => 'Enter the full seed phrase (24 words) to generate your encryption keys.',
    'seed_setup_warning' => '⚠️ Without a seed phrase, you will not be able to access your account.',

    // Placeholders and buttons
    'enter_24_words' => 'Word1 Word2 ... Word24',
    'confirm_seed' => 'Confirm the SEED phrase',

    // Input errors
    'seed_required' => 'Please enter the LED phrase',
    'invalid_seed_phrase' => 'Invalid seed phrase. Make sure that you have entered the same phrase that you received during registration.',

    // Success and errors of saving
    'keys_saved_success' => 'Keys have been successfully generated and saved!',
    'keys_save_failed' => "Couldn't save the keys. Try again.",
    'keys_already_set' => 'The keys are already configured. Access is open.',

    // Blocking after attempts
    'seed_blocked_after_attempts' => 'Too many failed attempts. Repeat later.',
    'seed_blocked_for_minutes' => 'The input is blocked for :minutes minutes due to many errors.',
'seed_blocked' => 'Access is temporarily blocked.',

    'seed_new_device_notice' => 'New device. Enter both recovery secrets to register it.',
    'seed_migration_notice' => 'A new Seed V2 will be created for this account. Old chats and channels will not be migrated.',
    'seed_migration_intro' => 'The app will generate a new standard 24-word BIP-39 phrase. Set a separate passphrase containing at least six different words from the BIP-39 word list. Both secrets stay in your browser; the server receives only the public key.',
    'seed_phrase_heading' => 'New seed phrase — 24 BIP-39 words',
    'seed_generating' => 'Generating a cryptographically secure phrase…',
    'seed_copy_words' => 'Copy 24 words',
    'seed_passphrase_label' => 'New secret passphrase',
    'seed_passphrase_placeholder' => 'At least 6 different words from the BIP-39 list',
    'seed_generate_passphrase' => 'Generate 6 random words',
    'seed_show_passphrase' => 'Show passphrase',
    'seed_hide_passphrase' => 'Hide passphrase',
    'seed_copy_passphrase' => 'Copy passphrase',
    'seed_passphrase_save_warning' => 'The passphrase will be shown after generation. Write it down or copy it before continuing. Do not store both secrets in the same place.',
    'seed_confirm_passphrase_label' => 'Confirm passphrase',
    'seed_confirm_passphrase_placeholder' => 'Enter the same words again',
    'seed_backup_confirm' => 'I have saved all 24 words and the passphrase separately. Losing either secret means the account cannot be recovered.',
    'seed_recovery_intro' => 'To recover your account or register a new device, enter the standard 24-word BIP-39 phrase and a separate passphrase made of six different words from the BIP-39 list. Both secrets are processed locally and are never sent to the server.',
    'seed_words_label' => '24 BIP-39 words',
    'seed_words_placeholder' => '24 BIP-39 words separated by spaces',
    'seed_current_password_label' => 'Current account password to confirm the migration',
    'seed_notice_visible' => 'The passphrase is now visible on screen.',
    'seed_notice_hidden' => 'The passphrase is hidden again.',
    'seed_notice_copied' => 'Copied: the passphrase is now in your clipboard. Paste it into a secure location and store it separately from the 24 words.',
    'seed_notice_empty' => 'Generate or enter a passphrase first.',
    'seed_notice_copy_failed' => 'Your browser blocked clipboard access. Select and copy the passphrase manually.',
    'seed_notice_field_missing' => 'The passphrase field could not be found. Reload the page.',
    'seed_words_copied' => 'The 24 words were copied. Store them in a secure place.',
    'seed_words_copy_failed' => 'Could not copy. Select the 24 words and copy them manually.',
    'seed_passphrase_generated' => 'The passphrase is visible. Store it separately from the 24 words.',
    'seed_phrase_generation_failed' => 'Could not generate the seed phrase. Reload the page.',
    'seed_generation_error' => 'Seed V2 generation error.',
    'seed_backup_required' => 'Confirm that you have saved the 24 words and passphrase first.',
    'seed_passphrase_mismatch' => 'The passphrase and confirmation do not match.',
    'seed_current_password_required' => 'Enter your current account password.',
    'seed_invalid_account_secret' => 'The seed phrase or passphrase does not match this account.',
    'seed_key_verify_failed' => 'Could not verify the account key.',
    'seed_device_key_encrypt_failed' => 'Could not encrypt the device key.',
    'seed_device_register_failed' => 'Could not register this device.',
    'seed_setup_checking' => 'Checking keys…',
    'seed_setup_confirm' => 'Confirm',
    'seed_setup_success_closing' => 'Secrets are stored locally. Closing the page…',
    'seed_setup_failed' => 'Could not verify the keys. Check the information you entered.',
    'seed_setup_request_error' => 'Request failed: :status',
    'seed_setup_encrypted_locally' => 'Secrets are processed locally; they are not sent to the server.',
];