<?php

class ModelExtensionModuleConvead extends Model {
  const CONVEAD_RELEASE = '2.3';
  
  public function updateCart() {
    if (!($tracker = $this->_includeTracker())) return;
    $products_info = array();
    if ($this->cart->hasProducts()) {
      $products = $this->cart->getProducts();
      foreach ($products as $product) {
        $products_info[] = array(
          'product_id' => $product['product_id'],
          'product_name' => htmlspecialchars_decode($product['name']),
          'price' => $product['price'],
          'qnt' => $product['quantity'],
          'product_url' => $this->url->link('product/product', 'product_id=' . $product['product_id'])
        );
      }        
    }
    $tracker->eventUpdateCart($products_info);
  }

  public function productViewed($product_id) {  
    if ($product_id != 0) {
      $this->load->model('catalog/product');
      $product_info = $this->model_catalog_product->getProduct($product_id);
      $this->session->cnv_view_product = array(
        'product_id' => $product_id,
        'product_name' => htmlspecialchars_decode($product_info['name']),
        'price' => ((float)$product_info['special'] ? $product_info['special'] : $product_info['price']),
        'product_url' => htmlspecialchars_decode($this->url->link('product/product', 'product_id=' . $product_id))
      );
    }
  }

  public function orderCreated($id) {
    $this->recordOrder($id, true);
  }

  public function orderState($id) {
    $this->recordOrder($id, false);
  }

  // Legacy success, PayAnyWay and SimpleCheckout callbacks.
  public function orderAdd($id) {
    $this->recordOrder($id, false);
  }

  private function recordOrder($id, $created) {
    if (!$this->config->get('convead_status') || !$this->config->get('convead_app_key')
        || isset($_COOKIE['convead_track_disable'])) return;
    try {
      require_once DIR_SYSTEM . 'library/convead_orders.php';
      require_once __DIR__ . '/conveadTracker.php';
      $orders = new ConveadOrders($this->db, $this->config, $this->log);
      $guest = isset($_COOKIE['convead_guest_uid']) ? $_COOKIE['convead_guest_uid'] : '';
      $orders->record($id, $guest, $created);
    } catch (Exception $e) {
      $this->log->write('Convead 2.3: order processing failed ' . get_class($e));
    } catch (Throwable $e) {
      $this->log->write('Convead 2.3: order processing failed ' . get_class($e));
    }
  }

  private function _getBaseURL() {     
    return $_SERVER['HTTP_HOST'];
  }
  
  private function _includeTracker() {
    include_once 'conveadTracker.php';
    $this->load->model('account/customer');
    $app_key = $this->config->get('convead_app_key');
    if (!$app_key) return false;
    if ($this->customer->isLogged()) {
      $guest_uid = false;
      $uid = $this->customer->getId();
      $this->getVisitorInfo();
    }
    else {
      $guest_uid = !empty($_COOKIE['convead_guest_uid']) ? $_COOKIE['convead_guest_uid'] : false;
      $uid = false;
    }
    $tracker = new ConveadTracker($app_key, $this->_getBaseURL(), $guest_uid, $uid, (count($this->visitor_info) > 0 ? $this->visitor_info : false));
    return $tracker;
  }

  public $visitor_info = array();
  
  public function getVisitorInfo() {
    if ($this->customer->isLogged()) {
      $customer_info = $this->model_account_customer->getCustomer($this->customer->getId());
      if (!empty($customer_info['firstname'])) $this->visitor_info['first_name'] = $customer_info['firstname'];
      if (!empty($customer_info['lastname'])) $this->visitor_info['last_name'] = $customer_info['lastname'];
      if (!empty($customer_info['email'])) $this->visitor_info['email'] = $customer_info['email'];
      if (!empty($customer_info['telephone'])) $this->visitor_info['phone'] = $customer_info['telephone'];
    }
    return $this->visitor_info;
  }
}
