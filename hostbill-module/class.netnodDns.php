<?php
/**
 * HostBill Server Module: Netnod DNS (Secondary DNS via nordnic API)
 *
 * Provisions secondary DNS zones on Netnod DNSNODE via api.nordnic.net.
 *
 * Installation:
 *   1. Copy this file to: includes/modules/Hosting/netnodDns/class.netnodDns.php
 *   2. In HostBill admin: Settings → Apps & Integrations → Server Modules → Netnod DNS
 *   3. Add a server and fill in the configuration fields
 *   4. Create a product linked to this module
 *
 * All config is on the server — customer only provides domain name.
 */

class netnodDns extends HostingModule {

    protected $description = 'Netnod DNSNODE - Secondary DNS Provisioning';

    protected $options = [
        'option1' => [
            'name'    => 'api_url',
            'label'   => 'API URL',
            'type'    => 'input',
            'default' => 'api.nordnic.net',
        ],
        'option2' => [
            'name'    => 'api_key',
            'label'   => 'API Key (X-API-Key)',
            'type'    => 'input',
            'default' => '',
        ],
        'option3' => [
            'name'    => 'master_ip',
            'label'   => 'Master IP (your DNS server)',
            'type'    => 'input',
            'default' => '',
        ],
        'option4' => [
            'name'    => 'tsig_key',
            'label'   => 'TSIG Key Name',
            'type'    => 'input',
            'default' => '',
        ],
        'option5' => [
            'name'    => 'netnod_product',
            'label'   => 'Netnod Product (e.g. premium-b)',
            'type'    => 'input',
            'default' => 'premium-b',
        ],
        'option6' => [
            'name'    => 'endcustomer',
            'label'   => 'End Customer ID (your Netnod customer ID)',
            'type'    => 'input',
            'default' => '',
        ],
        'option7' => [
            'name'    => 'ns1',
            'label'   => 'NS1',
            'type'    => 'input',
            'default' => '',
        ],
        'option8' => [
            'name'    => 'ns2',
            'label'   => 'NS2',
            'type'    => 'input',
            'default' => '',
        ],
        'option9' => [
            'name'    => 'ns3',
            'label'   => 'NS3',
            'type'    => 'input',
            'default' => '',
        ],
        'option10' => [
            'name'    => 'ns4',
            'label'   => 'NS4',
            'type'    => 'input',
            'default' => '',
        ],
        'option11' => [
            'name'    => 'ns5',
            'label'   => 'NS5',
            'type'    => 'input',
            'default' => '',
        ],
        'option12' => [
            'name'    => 'ns6',
            'label'   => 'NS6',
            'type'    => 'input',
            'default' => '',
        ],
        'option13' => [
            'name'    => 'ns7',
            'label'   => 'NS7',
            'type'    => 'input',
            'default' => '',
        ],
    ];

    /**
     * Called when order is activated — create the DNS zone.
     */
    public function create() {
        $zone = $this->getDomain();
        if (empty($zone)) {
            return $this->error('Missing domain name');
        }

        $payload = $this->buildZonePayload($zone);
        if ($payload === false) {
            return false; // error already set
        }

        $result = $this->apiCall('POST', '/zones', $payload);
        if ($result === false) {
            return $this->error('Failed to create zone: ' . $this->lastError);
        }

        // Return NS records to customer
        $nsInfo = $this->getNsRecords();
        $this->addInfo('Zone created: ' . $zone . '. NS records: ' . $nsInfo);
        return true;
    }

    /**
     * Called when service is terminated — delete the DNS zone.
     */
    public function terminate() {
        $zone = $this->getDomain();
        if (empty($zone)) {
            return $this->error('Missing domain name');
        }

        $result = $this->apiCall('DELETE', '/zones/' . urlencode($zone));
        if ($result === false) {
            return $this->error('Failed to delete zone: ' . $this->lastError);
        }

        $this->addInfo('Zone deleted: ' . $zone);
        return true;
    }

    /**
     * Called when service is suspended — no action at Netnod.
     */
    public function suspend() {
        $this->addInfo('Zone suspended (zone remains active on Netnod)');
        return true;
    }

    /**
     * Called when service is unsuspended.
     */
    public function unsuspend() {
        $this->addInfo('Zone unsuspended');
        return true;
    }

    /**
     * Called when package/plan is changed — update zone config.
     */
    public function changePackage() {
        $zone = $this->getDomain();
        if (empty($zone)) {
            return $this->error('Missing domain name');
        }

        $payload = $this->buildZonePayload($zone);
        if ($payload === false) {
            return false;
        }
        unset($payload['name']);

        $result = $this->apiCall('PUT', '/zones/' . urlencode($zone), $payload);
        if ($result === false) {
            return $this->error('Failed to update zone: ' . $this->lastError);
        }

        $this->addInfo('Zone updated: ' . $zone);
        return true;
    }

    /**
     * Test connection to the API.
     */
    public function testConnection() {
        $result = $this->apiCall('GET', '/health');
        if ($result === false) {
            return $this->error('Connection failed: ' . $this->lastError);
        }

        if (isset($result['status']) && $result['status'] === 'ok') {
            $info  = 'Connection OK.';
            $info .= ' Master: ' . ($this->getOption('master_ip') ?: '(not set)');
            $info .= ' TSIG: '   . ($this->getOption('tsig_key') ?: '(not set)');
            $info .= ' NS: '     . ($this->getNsRecords() ?: '(not set)');
            $this->addInfo($info);
            return true;
        }

        return $this->error('Unexpected response from API');
    }

    // ── Internal helpers ─────────────────────────────────────────────

    private $lastError = '';

    private function getDomain() {
        // Try custom field
        $domain = $this->getCustomField('domain');
        if (!empty($domain)) {
            return $domain;
        }
        // Fall back to HostBill's built-in domain
        if (!empty($this->options['domain'])) {
            return trim($this->options['domain']);
        }
        return '';
    }

    /**
     * Get a module option value by name.
     */
    private function getOption($name) {
        // Search through options array for matching name
        foreach ($this->options as $key => $opt) {
            if (is_array($opt) && isset($opt['name']) && $opt['name'] === $name) {
                // The saved value is stored with the option key
                $val = $this->getConfigOption($key);
                if (!empty($val)) {
                    return trim($val);
                }
                return trim($opt['default'] ?? '');
            }
        }
        return '';
    }

    /**
     * Get saved config option value from HostBill.
     */
    private function getConfigOption($key) {
        // HostBill stores saved options in $this->settings or via parent methods
        if (method_exists($this, 'getSettings')) {
            $settings = $this->getSettings();
            if (isset($settings[$key])) {
                return $settings[$key];
            }
        }
        if (isset($this->configuration[$key])) {
            return $this->configuration[$key];
        }
        return '';
    }

    /**
     * Build NS records string from config.
     */
    private function getNsRecords() {
        $ns = [];
        for ($i = 1; $i <= 7; $i++) {
            $val = $this->getOption('ns' . $i);
            if (!empty($val)) {
                $ns[] = $val;
            }
        }
        return implode(', ', $ns);
    }

    /**
     * Build the JSON payload for creating/updating a zone.
     */
    private function buildZonePayload($zone) {
        $masterIp = $this->getOption('master_ip');
        $tsigKey  = $this->getOption('tsig_key');
        $endcust  = $this->getOption('endcustomer');
        $product  = $this->getOption('netnod_product');

        if (empty($masterIp)) {
            $this->addError('Master IP not configured in module settings');
            return false;
        }

        $master = ['ip' => $masterIp];
        if (!empty($tsigKey)) {
            $master['tsig'] = $tsigKey;
        }

        $payload = [
            'name'    => $zone,
            'masters' => [$master],
        ];
        if (!empty($product)) {
            $payload['product'] = $product;
        }
        if (!empty($endcust)) {
            $payload['endcustomer'] = $endcust;
        }

        return $payload;
    }

    private function getApiUrl() {
        $host = $this->getOption('api_url');
        if (empty($host)) {
            return '';
        }
        if (strpos($host, 'http') !== 0) {
            $host = 'https://' . $host;
        }
        return rtrim($host, '/');
    }

    private function getApiKey() {
        return $this->getOption('api_key');
    }

    private function getCustomField($name) {
        if (!empty($this->options[$name]) && !is_array($this->options[$name])) {
            return trim($this->options[$name]);
        }
        if (method_exists($this, 'getParam')) {
            $val = $this->getParam($name);
            if (!empty($val)) {
                return trim($val);
            }
        }
        return '';
    }

    /**
     * Make an API call to the nordnic Netnod API.
     */
    private function apiCall($method, $path, $data = null) {
        $url = $this->getApiUrl() . $path;
        $apiKey = $this->getApiKey();

        if (empty($url) || empty($apiKey)) {
            $this->lastError = 'Module not configured (missing API URL or API Key)';
            return false;
        }

        $headers = [
            'X-API-Key: ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                if ($data) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                }
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                if ($data) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                }
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            $this->lastError = 'cURL error: ' . $curlError;
            return false;
        }

        if ($httpCode >= 400) {
            $this->lastError = "HTTP $httpCode: $response";
            return false;
        }

        if (empty($response)) {
            return true;
        }

        $decoded = json_decode($response, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            $this->lastError = 'Invalid JSON response';
            return false;
        }

        return $decoded;
    }

    private function error($msg) {
        $this->addError($msg);
        return false;
    }
}
