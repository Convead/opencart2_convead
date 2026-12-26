<?php  

class ControllerExtensionModuleConvead extends Controller {
	const CONVEAD_RELEASE = '2.3';

	public function index() {
		$this->load->language('extension/module/convead');
		$this->load->model('setting/setting');
		$this->load->model('extension/module/convead');
		$this->load->model('account/customer');
		
		if (!($app_key = $this->config->get('convead_app_key'))) return false;
		
		if (!is_string($app_key) || !preg_match('/^[a-f0-9]{32}$/iD',trim($app_key))) return false;
        $data['app_key'] = trim($app_key);
		
		$data['visitor_uid'] = false;
		
		if ($this->customer->isLogged()) {
			$data['visitor_uid'] = $this->customer->getId();
			$data['visitor_info'] = $this->model_extension_module_convead->getVisitorInfo();
		}
		
		$data['view_product'] = isset($this->session->cnv_view_product) ? $this->session->cnv_view_product : false;
		
		$template_path = 'extension/module/convead.tpl';
		if (file_exists(DIR_TEMPLATE . $this->config->get('config_template').$template_path )) return $this->load->view($this->config->get('config_template').$template_path, $data);
		else return $this->load->view($template_path, $data);
	}
	
	// The second argument contains the model arguments, never the order ID.
	public function order_add_2_2($route, $data, $order_id) {
		$this->load->model('extension/module/convead');
		$this->model_extension_module_convead->orderCreated($order_id);
	}

	public function order_update_2_2($route, $data) {
		if (is_array($data) && isset($data[0])) {
			$this->load->model('extension/module/convead');
			$this->model_extension_module_convead->orderState($data[0]);
		}
	}
}
