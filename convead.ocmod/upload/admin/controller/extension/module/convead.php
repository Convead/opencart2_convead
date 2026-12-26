<?php

class ControllerExtensionModuleConvead extends Controller {
	
	private $error = array();
	
	public function install() {
		$this->registerOrderEvents();
		$this->addCustomField();
        if ($this->config->get('convead_status') && $this->config->get('convead_app_key')) {
            require_once DIR_SYSTEM . 'library/convead_orders.php';
            $orders = new ConveadOrders($this->db,$this->config);
            $orders->install();
            $orders->syncCatalog(true);
        }
	}

	private function registerOrderEvents() {
		$this->load->model('extension/event');
		$events = $this->model_extension_event;
		$events->deleteEvent('convead');
		foreach (array('addOrder'=>'order_add', 'editOrder'=>'order_update', 'addOrderHistory'=>'order_update') as $method=>$handler) {
			$events->addEvent('convead', 'catalog/model/checkout/order/' . $method . '/after', 'extension/module/convead/' . $handler . '_2_2');
		}
	}

	public function customErrorHandler($errno, $errstr, $errfile, $errline) {
		if (!(error_reporting() & $errno)) return;
		
		throw new \Exception($errstr);
	}
	
	private function addCustomField() {
		$old_handler = set_error_handler(array($this, 'customErrorHandler'), E_USER_NOTICE);
		
		try {
			$this->load->model('sale/custom_field');
			$model_custom_field = $this->model_sale_custom_field;
		}
		catch(\Exception $e) {		
			try {
				$this->load->model('customer/custom_field');
				$model_custom_field = $this->model_customer_custom_field;
			}
			catch(\Exception $ex){}				
		}
		set_error_handler($old_handler);
		
		if (isset($model_custom_field)) {
			$custom_fields = $model_custom_field->getCustomFields();
			
			$convead_uid_field = array_filter($custom_fields, function($custom_field){
				if ($custom_field['name'] == 'convead_uid')
				return $custom_field;
			});
			
			if (!$convead_uid_field) {
				$data =array("type"=>"text", "location"=>"account", "status"=>"0", "sort_order"=>"0");
				set_error_handler(array($this, 'customErrorHandler'), E_USER_NOTICE);
				try {
					$this->load->model('sale/customer_group');
					$model_customer_group = $this->model_sale_customer_group;
				}
				catch(\Exception $e) {
					try {
						$this->load->model('customer/customer_group');
						$model_customer_group = $this->model_customer_customer_group;
					}
					catch(\Exception $ex){}
				}
				set_error_handler($old_handler);

				$customer_groups = $model_customer_group->getCustomerGroups();
				foreach ($customer_groups as $customer_group) {
					$data['custom_field_customer_group'][] = array('customer_group_id' => $customer_group['customer_group_id']);
				}
				
				$this->load->model('localisation/language');
				$languages = $this->model_localisation_language->getLanguages();
				foreach ($languages as $language) {
					$data['custom_field_description'][$language['language_id']] = array("name"=>"convead_uid");
				}
				
				$custom_fields = $model_custom_field->addCustomField($data);
			}
		}
	}
	
	private function deleteCustomField()
	{
		$old_handler = set_error_handler(array($this,'customErrorHandler'),E_USER_NOTICE);
		
		try {
			$this->load->model('sale/custom_field');
			$model_custom_field = $this->model_sale_custom_field;
		}
		catch(\Exception $e) {
			try {
				$this->load->model('customer/custom_field');
				$model_custom_field = $this->model_customer_custom_field;
			}
			catch(\Exception $ex){}
		}
		set_error_handler($old_handler);
		
		if ($model_custom_field) {
			$custom_fields = $model_custom_field->getCustomFields();
			
			$convead_uid_field = array_filter($custom_fields, function($custom_field) {
				if ($custom_field['name'] == 'convead_uid')
				return $custom_field;
			});			
			
			if ($convead_uid_field) {
				$model_custom_field->deleteCustomField($convead_uid_field);
			}
		}
	}
	
	public function uninstall() {
		if (strpos(VERSION,'2.0.0.0') === false) {
			$this->load->model('extension/event');
			$modelEvent = $this->model_extension_event;
		}
		else {
			$this->load->model('tool/event');
			$modelEvent = $this->model_tool_event;
		}
		$modelEvent->deleteEvent('convead');
		$this->deleteCustomField();
	}
	
	private function checkFiles() {
		$files = array(
			DIR_CATALOG . 'controller/extension/module/convead.php',
			DIR_CATALOG . 'model/extension/module/convead.php',
			DIR_CATALOG . 'model/extension/module/conveadTracker.php',
			DIR_SYSTEM . 'library/convead_orders.php'
		);
		foreach ($files as $file) {
			// In the admin application modification() resolves paths under admin/.
			$cache = DIR_MODIFICATION . 'catalog/' . substr($file, strlen(DIR_CATALOG));
			$effective = (strpos($file, DIR_CATALOG) === 0 && is_file($cache)) ? $cache : $file;
			if (!is_readable($effective) || strpos(file_get_contents($effective), "const CONVEAD_RELEASE = '2.3';") === false) {
				$this->error['warning'] = $this->language->get('error_version') . ' ' . basename($file);
				return;
			}
		}
	}

	public function index() {
		$this->load->language('extension/module/convead');
		
		$this->load->model('setting/setting');
		$this->checkFiles();
		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			require_once DIR_SYSTEM . 'library/convead_orders.php';
			$this->config->set('convead_app_key', $this->request->post['convead_app_key']);
			// The module settings apply to all stores that inherit store zero.
			$stores = $this->db->query("SELECT store_id FROM `" . DB_PREFIX . "store`")->rows;
			$stores[] = array('store_id'=>0);
			foreach ($stores as $store) {
				$config = clone $this->config;
				$config->set('config_store_id', $store['store_id']);
				$orders = new ConveadOrders($this->db, $config, $this->log);
				$orders->install();
			}
			$this->registerOrderEvents();
			$this->model_setting_setting->editSetting('convead', $this->request->post);
			if (!empty($this->request->post['convead_status'])) $orders->syncCatalog(true);
            $this->response->redirect($this->url->link('extension/module/convead', 'token=' . $this->session->data['token'], 'SSL'));
		}
		
		$data['heading_title'] = $this->language->get('heading_title') . ' 2.3';
		require_once DIR_SYSTEM . 'library/convead_orders.php';
        $orders = new ConveadOrders($this->db,$this->config);
        $data['diag'] = $orders->diagnostics();
        $data['diag_title'] = $this->language->get('diag_title');
        $data['diag_hint'] = $this->language->get('diag_hint');
        $data['diag_errors'] = $this->language->get('diag_errors');
        $data['entry_statuses'] = $this->language->get('entry_statuses');
		$data['help_statuses'] = $this->language->get('help_statuses');
		$data['statuses'] = isset($this->request->post['convead_purchase_statuses']) ? $this->request->post['convead_purchase_statuses'] : $this->config->get('convead_purchase_statuses');
		$data['text_edit'] = $this->language->get('text_edit');
		$data['text_enabled'] = $this->language->get('text_enabled');
		$data['text_disabled'] = $this->language->get('text_disabled');		
		
		$data['entry_status'] = $this->language->get('entry_status');
		$data['entry_app_key'] = $this->language->get('entry_app_key');
		
		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		}
		else {
			$data['error_warning'] = '';
		}
		
		if (!function_exists('curl_exec')) $data['error_warning'] .= $this->language->get('curl_disable');
		
		$data['breadcrumbs'] = array();
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'token=' . $this->session->data['token'], 'SSL')
		);
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_module'),
			'href' => $this->url->link('extension/module', 'token=' . $this->session->data['token'], 'SSL')
		);
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('module/category', 'token=' . $this->session->data['token'], 'SSL')
		);
		
		$data['button_save'] = $this->language->get('button_save');
		$data['button_cancel'] = $this->language->get('button_cancel');
		
		$data['action'] = $this->url->link('extension/module/convead', 'token=' . $this->session->data['token'], 'SSL');
		$data['cancel'] = $this->url->link('extension/module', 'token=' . $this->session->data['token'], 'SSL');
		
		if (isset($this->request->post['convead_status'])) {
			$data['convead_status'] = $this->request->post['convead_status'];
		}
		else {
			$data['convead_status'] = $this->config->get('convead_status');
		}
		
		if (isset($this->request->post['convead_app_key'])) {
			$data['convead_app_key'] = $this->request->post['convead_app_key'];
		}
		else {
			$data['convead_app_key'] = $this->config->get('convead_app_key');
		}
		
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		
		$this->response->setOutput($this->load->view('extension/module/convead.tpl', $data));
	}
	
	protected function validate() {
        $key = isset($this->request->post['convead_app_key']) ? $this->request->post['convead_app_key'] : '';
        $key = is_string($key) ? trim($key) : '';
        $this->request->post['convead_app_key'] = $key;
        if (($key !== '' || !empty($this->request->post['convead_status'])) && !preg_match('/^[a-f0-9]{32}$/iD',$key)) {
            $this->error['warning'] = $this->language->get('error_app_key_format');
        }
		if (!$this->user->hasPermission('modify', 'extension/module/convead')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}
		$ids = isset($this->request->post['convead_purchase_statuses']) ? $this->request->post['convead_purchase_statuses'] : '';
		if (!is_string($ids) || (trim($ids) !== '' && !preg_match('/^[1-9][0-9]*( *, *[1-9][0-9]*)*$/D', trim($ids)))) {
			$this->error['warning'] = $this->language->get('help_statuses');
		}
		return !$this->error;
	}
}
