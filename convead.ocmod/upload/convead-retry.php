<?php
// CLI only. Run once per minute from the directory containing config.php.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/config.php';
require DIR_SYSTEM . 'library/config.php';
require DIR_SYSTEM . 'library/log.php';
require DIR_SYSTEM . 'library/db.php';
if (!preg_match('/^[a-zA-Z0-9_]+$/D', DB_DRIVER)) exit(1);
require DIR_SYSTEM . 'library/db/' . DB_DRIVER . '.php';
require DIR_SYSTEM . 'library/convead_orders.php';
require DIR_APPLICATION . 'model/extension/module/conveadTracker.php';
$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
$store = isset($argv[1]) ? (int)$argv[1] : 0;
$config = new Config();
foreach ($db->query("SELECT * FROM `" . DB_PREFIX . "setting` WHERE store_id IN (0,$store) ORDER BY store_id")->rows as $row) {
    $config->set($row['key'], $row['serialized'] ? json_decode($row['value'], true) : $row['value']);
}
$config->set('config_store_id', $store);
if (!$config->get('convead_status') || !$config->get('convead_app_key')) exit;
$orders = new ConveadOrders($db, $config, new Log('convead.log'));
$orders->drain();

$orders->syncCatalog();
