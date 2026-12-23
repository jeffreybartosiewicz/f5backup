<?php
require_once '/opt/f5backup/ui/include/PestJSON.php';

$updates = '';

try {
   // Validate required inputs
    $required = array(
        'sender',
        'sender_title',
        'server',
        'port',
        'tls',
        'login',
        'login_user',
        'password',
        'password2',
        'cert_enabled',
        'cert_recipients',
        'cert_subject',
        'cert_hide',
        'cert_daily',
        'cert_on_day',
        'job_enabled',
        'job_recipients',
        'job_subject'
    );

    foreach ($required as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            throw new Exception("Missing or invalid input: $key");
        }
    }

   // Validate boolean inputs
    $boolean_fields = array(
        'tls',
        'login',
        'cert_enabled',
        'cert_hide',
        'cert_daily',
        'job_enabled'
    );

    foreach ($boolean_fields as $key) {
        if (!in_array($_POST[$key], array('0', '1'), true)) {
            throw new Exception("Invalid input: $key");
        }
    }

   // Validate SMTP server and sender
    foreach (array('server', 'sender') as $key) {
        if (empty(trim($_POST[$key])) || preg_match('/\s/', $_POST[$key])) {
            throw new Exception("Invalid input: $key");
        }
    }

    if (!filter_var($_POST['sender'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception("Invalid sender email address");
    }

   // Validate SMTP port
    if (!ctype_digit($_POST['port']) ||
            (int)$_POST['port'] < 1 ||
            (int)$_POST['port'] > 65535) {
        throw new Exception("Invalid SMTP server port");
    }

   // Validate certificate report day
    if (!in_array($_POST['cert_on_day'],
                array('0', '1', '2', '3', '4', '5', '6'), true)) {
        throw new Exception("Invalid certificate report day");
    }

   // Validate SMTP authentication settings
    if ($_POST['login'] === '1' &&
            trim($_POST['login_user']) === '') {
        throw new Exception("SMTP username is required");
    }

   // Validate enabled reports
    foreach (array('cert', 'job') as $report) {
        if ($_POST[$report . '_enabled'] === '1') {

            if (trim($_POST[$report . '_recipients']) === '') {
                throw new Exception("Recipients are required for the $report report");
            }

            if (trim($_POST[$report . '_subject']) === '') {
                throw new Exception("Subject is required for the $report report");
            }

            foreach (explode(';', $_POST[$report . '_recipients']) as $recipient) {
                if (!filter_var(trim($recipient), FILTER_VALIDATE_EMAIL)) {
                    throw new Exception("Invalid recipient in the $report report");
                }
            }
        }
    }

    // Encrypt new SMTP password, if supplied
    $new_password = null;

    if ($_POST['password'] !== 'nochange' &&
        $_POST['password'] !== '') {

        if ($_POST['password'] !== $_POST['password2']) {
            throw new Exception("Passwords do not match!");
        }

        $pest = new PestJSON('http://127.0.0.1:5380');

        $authhash = $pest->post(
            '/api/v1.0/crypto/encrypt/',
            array('string' => $_POST['password'])
        );

        if (empty($authhash['result'])) {
            throw new Exception("Failed to encrypt SMTP password");
        }

        $new_password = $authhash['result'];
    }

    // Shared mail server settings
    $shared_settings = array(
        'SENDER'       => $_POST['sender'],
        'SENDER_TITLE' => $_POST['sender_title'],
        'TLS'          => $_POST['tls'],
        'SERVER'       => $_POST['server'],
        'PORT'         => $_POST['port'],
        'LOGIN'        => $_POST['login'],
        'LOGIN_USER'   => $_POST['login_user']
    );

   // Certificate report settings
    $cert_settings = array(
        'SEND_REPORT' => $_POST['cert_enabled'],
        'TO_MAIL'     => $_POST['cert_recipients'],
        'SUBJECT'     => $_POST['cert_subject'],
        'HIDE_ACK'    => $_POST['cert_hide'],
        'DAILY'       => $_POST['cert_daily'],
        'ON_DAY'      => $_POST['cert_on_day']
    );

   // Backup job report settings
    $job_settings = array(
        'SEND_REPORT' => $_POST['job_enabled'],
        'TO_MAIL'     => $_POST['job_recipients'],
        'SUBJECT'     => $_POST['job_subject']
    );

   // Start database transaction
    $dbcore->beginTransaction();

   // Retrieve existing encrypted SMTP password
    $sth = $dbcore->prepare(
        "SELECT LOGIN_PASS FROM EMAIL WHERE ID = 0"
    );
    $sth->execute();

    $existing_password = $sth->fetchColumn();

    if ($existing_password === false) {
        throw new Exception("Mail server settings not found");
    }

    // Use new password or retain existing password
    $shared_settings['LOGIN_PASS'] =
        $new_password !== null ? $new_password : $existing_password;

    if ($_POST['login'] === '1' &&
            empty($shared_settings['LOGIN_PASS'])) {
        throw new Exception("SMTP password is required");
    }

   // Create backup job report row if it does not exist
   // Compatible with existing databases without UNIQUE constraints
    $sth = $dbcore->prepare(
        "INSERT INTO EMAIL
            (ID, SEND_REPORT, HIDE_ACK, DAILY, ON_DAY)
        SELECT 1, 0, 0, 1, 0
        WHERE NOT EXISTS (
            SELECT 1 FROM EMAIL WHERE ID = 1
        )"
    );
    $sth->execute();

   // Build complete settings for each report
    $reports = array(
        0 => array_merge($shared_settings, $cert_settings),
        1 => array_merge($shared_settings, $job_settings)
    );

   // Update both report configurations
    foreach ($reports as $id => $settings) {
        $columns = array();
        foreach (array_keys($settings) as $column) {
            $columns[] = "$column = ?";
        }

        $sql = "UPDATE EMAIL SET " .
            implode(', ', $columns) .
            " WHERE ID = ?";

        $params = array_values($settings);
        $params[] = $id;

        $sth = $dbcore->prepare($sql);
        $sth->execute($params);
    }

   // Commit database changes
    $dbcore->commit();

   // Identify changed settings and refresh page variables
    $fields = array(
        'sender'          => 'Sender',
        'sender_title'    => 'Sender Title',
        'tls'             => 'STARTTLS',
        'server'          => 'SMTP Server',
        'port'            => 'Server Port',
        'login'           => 'SMTP Authentication',
        'login_user'      => 'SMTP Username',
        'cert_enabled'    => 'Certificate Report Enabled',
        'cert_recipients' => 'Certificate Report Recipients',
        'cert_subject'    => 'Certificate Report Subject',
        'cert_hide'       => 'Hide Acknowledged Certificates',
        'cert_daily'      => 'Certificate Report Interval',
        'cert_on_day'     => 'Certificate Report Day',
        'job_enabled'     => 'Backup Job Report Enabled',
        'job_recipients'  => 'Backup Job Report Recipients',
        'job_subject'     => 'Backup Job Report Subject'
    );

    foreach ($fields as $field => $label) {
        if (($$field ?? null) != $_POST[$field]) {
            $updates .= '"' . $label . '" ';
        }

        $$field = $_POST[$field];
    }

    if ($new_password !== null) {
        $updates .= '"SMTP Password" ';
    }

} catch (Exception $e) {

    if ($dbcore->inTransaction()) {
        $dbcore->rollBack();
    }

    $message = '<p class="error">Error: ' .
            htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') .
            '</p>';

    $updates = '';
}
?>