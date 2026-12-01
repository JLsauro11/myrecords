<?php
// Copy OUTSIDE public_html as myrecords-config.php. Never commit real values.
return [
    'base_url' => 'https://myrecords.rs8cert.com',
    'db_host' => 'localhost',
    'db_name' => 'YOUR_DATABASE_NAME',
    'db_user' => 'YOUR_DATABASE_USER',
    'db_password' => 'YOUR_DATABASE_PASSWORD',
    'google_client_id' => '',
    'google_client_secret' => '',
    'bootstrap_admin_email' => '', // First HR administrator's verified Google email.
    'smtp_host' => 'smtp.hostinger.com',
    'smtp_port' => 465,
    'smtp_user' => '',
    'smtp_password' => '',
    'brevo_api_key' => '', // Optional: same-account Brevo API key for credit monitoring only.
    'mail_from' => '', // Authorized sender mailbox, usually same as smtp_user.
];
