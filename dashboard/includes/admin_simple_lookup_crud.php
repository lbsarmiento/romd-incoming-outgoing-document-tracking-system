<?php
/**
 * Shared “simple lookup” CRUD page for whitelisted one-column tables.
 *
 * The including script must set $simpleCrudConfig before this file is loaded:
 *
 *   $simpleCrudConfig = [
 *       'self'     => 'a_paps_tag.php',   // redirect + form action
 *       'table'    => 'paps_tag',
 *       'column'   => 'tag',             // single text column
 *       'title'    => 'PAPs Tag',        // UI label
 *       'post_key' => 'name',           // optional; default 'name' (use 'document_type' for doc_type)
 *   ];
 */
declare(strict_types=1);

if (!isset($simpleCrudConfig) || !is_array($simpleCrudConfig)) {
    http_response_code(500);
    exit('Configuration error');
}

$self       = (string) ($simpleCrudConfig['self'] ?? '');
$tableName  = (string) ($simpleCrudConfig['table'] ?? '');
$columnName = (string) ($simpleCrudConfig['column'] ?? '');
$title      = (string) ($simpleCrudConfig['title'] ?? 'Items');
$postKey    = (string) ($simpleCrudConfig['post_key'] ?? 'name');

$allowed = [
    ['t' => 'doc_type', 'c' => 'document_types', 'p' => 'a_doc_type.php', 'k' => 'document_type'],
    ['t' => 'paps_tag', 'c' => 'tag',            'p' => 'a_paps_tag.php', 'k' => 'name'],
    ['t' => 'status_type', 'c' => 'status',       'p' => 'a_status.php',   'k' => 'name'],
    ['t' => 'action_taken_type', 'c' => 'action_taken', 'p' => 'a_action_taken.php', 'k' => 'name'],
];
$configOk = false;
foreach ($allowed as $row) {
    if ($row['t'] === $tableName
        && $row['c'] === $columnName
        && $row['p'] === $self
        && $row['k'] === $postKey
    ) {
        $configOk = true;
        break;
    }
}
if (!$configOk) {
    http_response_code(500);
    exit('Invalid lookup configuration');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                flash_set('error', 'Invalid record to delete.');
                redirect($self);
            }
            Database::execute("DELETE FROM `{$tableName}` WHERE id = ?", 'i', [$id]);
            flash_set('success', 'Deleted successfully.');
            redirect($self);
        }

        if ($action !== 'add' && $action !== 'edit') {
            flash_set('error', 'Unknown action.');
            redirect($self);
        }

        $name = trim((string) ($_POST[$postKey] ?? ''));
        if ($name === '') {
            flash_set('error', 'The value cannot be empty.');
            redirect($self);
        }
        $len = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($len > 500) {
            flash_set('error', 'The value is too long (max 500 characters).');
            redirect($self);
        }

        if ($action === 'add') {
            Database::execute(
                "INSERT INTO `{$tableName}` (`{$columnName}`) VALUES (?)",
                's',
                [$name]
            );
            flash_set('success', 'Added successfully.');
        } elseif ($action === 'edit') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                flash_set('error', 'Invalid record to update.');
                redirect($self);
            }
            Database::execute(
                "UPDATE `{$tableName}` SET `{$columnName}` = ? WHERE id = ?",
                'si',
                [$name, $id]
            );
            flash_set('success', 'Updated successfully.');
        }
    } catch (Throwable $e) {
        error_log('admin_simple_lookup_crud: ' . $e->getMessage());
        flash_set('error', 'Operation failed. The value may be duplicate or in use by another record.');
    }

    redirect($self);
}

$data         = Database::all("SELECT id, `{$columnName}` AS value_col FROM `{$tableName}` ORDER BY id ASC", '', []);
$flashError   = flash_get('error');
$flashSuccess = flash_get('success');
$formId       = 'lookupCrudForm_' . preg_replace('/\W+/', '_', $self);

require __DIR__ . '/../_partials_admin_lookup_crud.php';
