<?php

$message = '';

try {
   // RBAC check
    if ($_SESSION['role'] != 1) {
        throw new Exception("Only administrators can acknowledge or delete certs!");
    }

   // Validate requested action
    if (!isset($_POST['submit']) ||
            !in_array($_POST['submit'], array('Acknowledge', 'Delete'), true)) {
        throw new Exception("Invalid certificate action!");
    }

   // Verify certificates have been selected
    if (!isset($_POST['selected']) ||
            !is_array($_POST['selected']) ||
            empty($_POST['selected'])) {
        throw new Exception("No certificates selected!");
    }

   // Validate certificate IDs
    $cert_ids = array();

    foreach ($_POST['selected'] as $id) {
        if (!is_string($id) || !ctype_digit($id) || (int)$id < 1) {
            throw new Exception("Invalid certificate ID!");
        }

        $cert_ids[] = (int)$id;
    }

   // Remove duplicate IDs
    $cert_ids = array_unique($cert_ids);

   // Prepare SQL statement based on requested action
    switch ($_POST['submit']) {
        case 'Acknowledge':
            $sql = "UPDATE CERTS SET ACK = 1 WHERE ID = ? AND (ACK = 0 OR ACK IS NULL)";
            $action = "acknowledged";
            break;

        case 'Delete':
            $sql = "DELETE FROM CERTS WHERE ID = ?";
            $action = "deleted";
            break;
    }

   // Start database transaction
    $dbcore->beginTransaction();

    $sth = $dbcore->prepare($sql);
    $affected = 0;

   // Process selected certificates
    foreach ($cert_ids as $id) {
        $sth->execute(array($id));
        $affected += $sth->rowCount();
    }

   // Commit database changes
    $dbcore->commit();
    switch ($action) {
        case 'acknowledged':
            $message = "<p>Successfully acknowledged $affected certificate record(s).</p>";
            break;
        case 'deleted':
            $message = "<p>Successfully deleted $affected certificate record(s) from the local database.</p>";
            break;
    }

} catch (Exception $e) {
    if ($dbcore->inTransaction()) {
        $dbcore->rollBack();
    }

    $message = '<p class="error">Error: ' .
            htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') .
            '</p>';
}

?>