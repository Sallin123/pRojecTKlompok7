<?php
$query = '';
if (!empty($_GET['next'])) {
    $query = '?next=' . rawurlencode((string) $_GET['next']);
}
header('Location: login.php' . $query);
exit;
