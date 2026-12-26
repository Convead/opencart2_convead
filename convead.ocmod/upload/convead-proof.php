<?php
// Read-only, short lived proof for the Convead server. No order or config data.
ini_set('display_errors','0');
header('Cache-Control: no-store, private');
header('Content-Type: text/plain');
http_response_code(404);
if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !isset($_GET['id']) || !is_string($_GET['id']) ||
    !preg_match('/^[a-f0-9]{64}$/D', $_GET['id'])) exit;
try {
    require __DIR__.'/config.php';
    require DIR_SYSTEM.'library/db.php';
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', DB_DRIVER)) exit;
    require DIR_SYSTEM.'library/db/'.DB_DRIVER.'.php';
    $db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
    $row = $db->query("SELECT proof FROM `".DB_PREFIX."convead_orders_proof`
        WHERE id='".$_GET['id']."' AND expires>NOW()")->row;
    if (!empty($row['proof'])) {
        http_response_code(200);
        echo $row['proof'];
    }
} catch (Exception $e) { exit; } catch (Throwable $e) { exit; }
