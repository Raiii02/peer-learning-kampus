<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$types = [
    'success' => 'alert-success',
    'error'   => 'alert-danger',
    'warning' => 'alert-warning',
    'info'    => 'alert-info',
];

foreach ($types as $type => $alertClass):
    foreach ((array) ($_SESSION['flash'][$type] ?? []) as $msg): ?>
        <div class="alert <?= $alertClass ?> alert-dismissible" role="alert">
            <span><?= htmlspecialchars($msg) ?></span>
            <button type="button" class="alert-close" onclick="this.parentElement.remove();">&times;</button>
        </div>
<?php endforeach;
    unset($_SESSION['flash'][$type]); 
endforeach;
?>