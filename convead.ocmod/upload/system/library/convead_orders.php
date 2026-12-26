<?php
// The table stores delivery state, not a copy of the customer's order.
class ConveadOrders {
    const CONVEAD_RELEASE = '2.3';
    private $db, $config, $table, $scope, $store, $log, $account;

    public function __construct($db, $config, $log = null) {
        $this->db = $db;
        $this->config = $config;
        $this->log = $log;
        $this->table = DB_PREFIX . 'convead_orders';
        $this->store = (int)$config->get('config_store_id');
        $this->account = hash('sha256', trim((string)$config->get('convead_app_key')));
        $this->scope = "store_id={$this->store} AND account='{$this->account}'";
    }

    private $ready = false;
    private function ensureQueue() {
        if ($this->ready) return;
        $name = $this->db->escape(str_replace('_','\\_',$this->table));
        if (!$this->db->query("SHOW TABLES LIKE '$name'")->num_rows ||
            !$this->db->query("SHOW COLUMNS FROM `{$this->table}` LIKE 'transitions'")->num_rows ||
            !$this->get(0)) $this->install();
        $this->ready = true;
    }

    public function install() {
        $this->db->query("CREATE TABLE IF NOT EXISTS `{$this->table}` (
            store_id INT NOT NULL, account CHAR(64) NOT NULL, order_id INT NOT NULL,
            transitions MEDIUMTEXT NULL, cutover INT NOT NULL DEFAULT 0, legacy TINYINT NOT NULL DEFAULT 0,
            guest VARCHAR(128) NOT NULL DEFAULT '', sent_at DATETIME NULL,
            last_hash CHAR(64) NOT NULL DEFAULT '', attempts INT NOT NULL DEFAULT 0,
            due DATETIME NULL, revision INT NOT NULL DEFAULT 1,
            last_error VARCHAR(40) NOT NULL DEFAULT '', created DATETIME NOT NULL,
            KEY recovery(store_id,account,sent_at,created),
            PRIMARY KEY(store_id, account, order_id), KEY pending(store_id,account,due)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        if (!$this->db->query("SHOW COLUMNS FROM `{$this->table}` LIKE 'transitions'")->num_rows) {
            try {
                $this->db->query("ALTER TABLE `{$this->table}` ADD transitions MEDIUMTEXT NULL");
            } catch (Exception $e) {
                if (!$this->db->query("SHOW COLUMNS FROM `{$this->table}` LIKE 'transitions'")->num_rows) throw $e;
            }
        }
        // Order zero records the cutover. Re-saving settings must not move it.
        $this->db->query("INSERT IGNORE INTO `{$this->table}` (store_id,account,order_id,created,cutover)
            SELECT {$this->store},'{$this->account}',0,NOW(),COALESCE(MAX(order_id),0) FROM `" . DB_PREFIX . "order`");
    }

    public function syncCatalog($force = false) {
        $key = trim((string)$this->config->get('convead_app_key'));
        if (!preg_match('/^[a-f0-9]{32}$/iD',$key)) return;
        $table = $this->table . '_sync';
        $this->db->query("CREATE TABLE IF NOT EXISTS `$table` (store_id INT,account CHAR(64),checked DATETIME,
            result VARCHAR(2048), PRIMARY KEY(store_id,account)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        if (!$force && $this->db->query("SELECT 1 FROM `$table` WHERE {$this->scope} AND checked>DATE_SUB(NOW(), INTERVAL 1 HOUR)")->num_rows) return;
        $lang = (int)$this->config->get('config_language_id');
        $code = $this->db->escape((string)$this->config->get('config_language'));
        $default = $this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language` WHERE code='$code'")->row;
        if ($default) $lang=(int)$default['language_id'];
        $rows = $this->db->query("SELECT order_status_id AS id,name FROM `" . DB_PREFIX . "order_status` WHERE language_id=$lang AND order_status_id>0 ORDER BY order_status_id")->rows;
        foreach ($rows as $i=>$row) $rows[$i]['id']=(string)$row['id'];
        $result = !$rows ? 'NO_LANGUAGE' : $this->postCatalog($key,$rows);
        $result = $this->db->escape($result);
        $this->db->query("REPLACE INTO `$table` VALUES ({$this->store},'{$this->account}',NOW(),'$result')");
    }

    private function postCatalog($key,$rows) {
        if (!function_exists('curl_init')) return 'NO_CURL';
        if (preg_match('/[\r\n]/',$key)) return 'INVALID_KEY';
        $body = json_encode($rows,JSON_UNESCAPED_UNICODE);
        if ($body === false) return 'INVALID_DATA';
        if (function_exists('random_bytes')) $bytes = random_bytes(32);
        elseif (function_exists('openssl_random_pseudo_bytes')) {
            $bytes = openssl_random_pseudo_bytes(32,$strong);
            if (!$strong || !$bytes) return 'NO_RANDOM';
        } else return 'NO_RANDOM';
        $secret = bin2hex($bytes);
        $id = hash('sha256',$secret);
        $proof = hash_hmac('sha256',$key."\n".$body,$secret);
        $table = $this->table.'_proof';
        $this->db->query("CREATE TABLE IF NOT EXISTS `$table` (id CHAR(64) PRIMARY KEY, proof CHAR(64),expires DATETIME) ENGINE=InnoDB");
        $this->db->query("DELETE FROM `$table` WHERE expires<=NOW()");
        $this->db->query("INSERT INTO `$table` VALUES ('$id','$proof',DATE_ADD(NOW(), INTERVAL 30 SECOND))");
        $curl = curl_init('https://tracker.convead.io/integration/common/webhook');
        curl_setopt_array($curl,array(CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>6,
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
            CURLOPT_HTTPHEADER=>array('Content-Type: application/json','X-Webhook-Topic: order_states/sync',
                'X-App-Key: '.$key,'X-State-Sync: '.$secret)));
        $response = json_decode(curl_exec($curl),true);
        $status = curl_getinfo($curl,CURLINFO_HTTP_CODE);
        curl_close($curl);
        $this->db->query("DELETE FROM `$table` WHERE id='$id'");
        if ($status!=200 || !isset($response['created'],$response['conflicts']) ||
            !is_array($response['created']) || !is_array($response['conflicts'])) return 'HTTP '.(int)$status;
        return 'OK +'.count($response['created']).($response['conflicts'] ? ' / ID: '.implode(',',array_map('intval',$response['conflicts'])) : '');
    }

    public function diagnostics() {
        $sync = $this->table . '_sync';
        if (!$this->db->query("SHOW TABLES LIKE '".$this->db->escape(str_replace('_','\\_',$sync))."'")->num_rows) return array();
        $row = $this->db->query("SELECT checked,result FROM `$sync` WHERE {$this->scope}")->row;
        if (!$row) return array();
        $row['errors']=$this->db->query("SELECT order_id,last_error,attempts,due FROM `{$this->table}` WHERE {$this->scope}
            AND order_id>0 AND last_error<>'' ORDER BY order_id DESC LIMIT 20")->rows;
        return $row;
    }

    public static function validId($id) {
        return (is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id)
            && $id <= 2147483647;
    }

    private function report($reason, $id = 0) {
        if ($this->log) $this->log->write('Convead ' . self::CONVEAD_RELEASE . ' order=' . (int)$id . ' ' . $reason);
    }

    private function get($id) {
        return $this->db->query("SELECT * FROM `{$this->table}` WHERE {$this->scope} AND order_id=$id")->row;
    }

    public function record($id, $guest = '', $created = false) {
        if (!self::validId($id)) {
            $this->report('invalid_id_type=' . gettype($id));
            return;
        }
        $id = (int)$id;
        $this->ensureQueue();
        $mark = $this->get(0);
        if (!$mark) {
            $this->report('save_module_settings');
            return;
        }
        $old = !$created && $id <= (int)$mark['cutover'];
        $current = $this->db->query("SELECT order_status_id FROM `" . DB_PREFIX . "order` WHERE order_id=$id AND store_id={$this->store}")->row;
        if (!$current) {
            $this->report('missing_order', $id);
            return;
        }
        // Never associate a payment callback's cookie with the shopper.
        if (!$created || !is_string($guest) || !preg_match('/^[a-zA-Z0-9_.:-]{1,128}$/D', $guest)) $guest = '';
        $legacy = (int)$old;
        // Atomically append the observed status to this order's FIFO.
        $state = (int)$current['order_status_id'];
        $entry = $state > 0 ? $state . ',' : '';
        if ($old) $guest = '';
        $this->db->query("INSERT INTO `{$this->table}` (store_id,account,order_id,guest,created,legacy,due,transitions)
            VALUES ({$this->store},'{$this->account}',$id,'$guest',NOW(),$legacy,NOW(),'$entry')
            ON DUPLICATE KEY UPDATE revision=revision+1,
            transitions=CONCAT(IFNULL(transitions,''),VALUES(transitions)),
            guest=IF(guest='' AND sent_at IS NULL,VALUES(guest),guest),
            due=IF(attempts=0 OR due IS NULL,NOW(),due)");
        $this->deliver($id);
    }

    public function drain($limit = 30) {
        $this->ensureQueue();
        // Payment modules can commit the status but throw during email delivery,
        // before OpenCart runs its after-event. Recheck only known recent drafts.
        $states = implode(',', $this->purchaseStates());
        if ($states !== '') {
            $this->db->query("UPDATE `{$this->table}` q JOIN `" . DB_PREFIX . "order` o
                ON q.order_id=o.order_id AND q.store_id=o.store_id SET q.due=NOW()
                WHERE q.store_id={$this->store} AND q.account='{$this->account}' AND q.order_id>0
                AND q.legacy=0 AND q.sent_at IS NULL AND q.due IS NULL AND q.attempts=0
                AND q.created>=DATE_SUB(NOW(),INTERVAL 7 DAY) AND o.order_status_id IN ($states)");
        }
        $this->db->query("UPDATE `{$this->table}` SET guest='' WHERE {$this->scope} AND guest<>''
            AND sent_at IS NULL AND created<DATE_SUB(NOW(),INTERVAL 7 DAY)");

        $rows = $this->db->query("SELECT order_id FROM `{$this->table}` WHERE {$this->scope}
            AND due<=NOW() ORDER BY due,order_id LIMIT " . (int)$limit)->rows;
        foreach ($rows as $row) {
            for ($n=0; $n<30; $n++) {
                if (!$this->deliver((int)$row['order_id'])) break;
            }
        }
    }

    private function deliver($id) {
        $where = "{$this->scope} AND order_id=$id";
        // A conditional lease permits one sender across PHP workers and cron.
        $this->db->query("UPDATE `{$this->table}` SET due=DATE_ADD(NOW(),INTERVAL 60 SECOND),
            attempts=attempts+1 WHERE $where AND due<=NOW()");
        if (!$this->db->countAffected()) return;
        $job = $this->get($id);
        $rev = (int)$job['revision'];
        $pending = (string)$job['transitions'];
        $take = $pending === '' ? 0 : strpos($pending, ',') + 1;
        try {
            $change = $this->sendOrder($job);
        } catch (Exception $e) {
            $change = 'exception';
        } catch (Throwable $e) {
            $change = 'runtime_error';
        }
        if (is_array($change)) {
            $set = "attempts=0,last_error='',due=IF(revision=$rev AND COALESCE(LENGTH(transitions),0)<=$take,NULL,NOW()),
                transitions=SUBSTRING(transitions,1+$take)";
            if (isset($change['hash'])) $set .= ",last_hash='" . $change['hash'] . "',sent_at=COALESCE(sent_at,NOW()),guest=''";
        } else {
            $this->report($change, $id);
            $delay = min(3600, 60 * (1 << min(6, (int)$job['attempts'] - 1)));
            $next = $job['attempts'] >= 8 ? 'NULL' : "DATE_ADD(NOW(),INTERVAL $delay SECOND)";
            $set = "last_error='$change',due=IF(revision=$rev,$next,NOW())";
        }
        $this->db->query("UPDATE `{$this->table}` SET $set WHERE $where");
        return is_array($change) && strlen($pending)>$take;
    }

    private function purchaseStates() {
        $ids = trim((string)$this->config->get('convead_purchase_statuses'));
        $allowed = $ids !== '' ? explode(',', $ids) : array_merge(
                array($this->config->get('config_order_status_id')),
                (array)$this->config->get('config_processing_status'),
                (array)$this->config->get('config_complete_status'));
        return array_filter(array_map('intval', $allowed), function($id) { return $id > 0; });
    }

    private function sendOrder($job) {
        $id = (int)$job['order_id'];
        $order = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE order_id=$id AND store_id={$this->store}")->row;
        if (!$order) return 'missing_order';
        $state = (int)$order['order_status_id'];
        if (!empty($job['transitions'])) {
            if (!$job['sent_at'] && !$job['legacy'] && $state===7 && substr_count($job['transitions'], ',')===1) return array();
            $state = (int)$job['transitions'];
        }
        if (!$state) return array();
        $purchase = !$job['legacy'] && !$job['sent_at'];
        if ($purchase) {
            if (!in_array($state, $this->purchaseStates(), true)) {
                $this->report('unconfirmed_status=' . $state, $id);
                return array();
            }
        }
        $rows = $this->db->query("SELECT product_id,name,quantity,price FROM `" . DB_PREFIX .
            "order_product` WHERE order_id=$id ORDER BY order_product_id")->rows;
        if (!$rows || !is_numeric($order['total'])) return 'incomplete_order';
        $url = $order['store_url'];
        if (!parse_url($url, PHP_URL_HOST)) $url = HTTP_SERVER;
        $items = array();
        foreach ($rows as $row) {
            if (!self::validId($row['product_id']) || $row['quantity'] <= 0 || !is_numeric($row['price'])) return 'invalid_product';
            $items[] = array('product_id'=>$row['product_id'], 'product_name'=>$row['name'],
                'qnt'=>$row['quantity'], 'price'=>$row['price'],
                'product_url'=>rtrim($url,'/') . '/index.php?route=product/product&product_id=' . $row['product_id']);
        }
        $hash = hash('sha256', serialize(array($state,$order['total'],$items)));
        if ($job['last_hash'] === $hash) return array();
        $key = trim($this->config->get('convead_app_key'));
        // Keep the original routing key. Labels belong to the order language.
        $lang = (int)$order['language_id'];
        $fallback = (int)$this->config->get('config_language_id');
        $label = $this->db->query("SELECT name FROM `" . DB_PREFIX . "order_status`
            WHERE order_status_id=$state AND language_id IN ($lang,$fallback) AND TRIM(name)<>''
            ORDER BY (language_id=$lang) DESC LIMIT 1")->row;
        $meta = array('state_id'=>(string)$state);
        if (isset($label['name'])) $meta['state_name'] = trim($label['name']);
        $status = $state === 1 ? 'new' : (string)$state;
        if ($purchase) {
            $info = array_filter(array('first_name'=>$order['firstname'],'last_name'=>$order['lastname'],
                'email'=>$order['email'],'phone'=>$order['telephone']));
            $tracker = new ConveadTracker($key, parse_url($url, PHP_URL_HOST), $job['guest'],
                $order['customer_id'] ?: false, $info);
            $result = $tracker->eventOrder($id, $order['total'], $items, $status, $meta);
        } else {
            $tracker = new ConveadTracker($key, parse_url($url, PHP_URL_HOST));
            $result = $tracker->webHookOrderUpdate($id, $status, $order['total'], $items, !$job['legacy'], $meta);
        }
        if ($result !== true) return 'transport_' . (int)$tracker->httpStatus;
        return array('hash'=>$hash);
    }
}
