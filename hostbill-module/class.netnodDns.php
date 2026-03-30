<?php
/**
 * HostBill Server Module: Netnod DNS (Secondary DNS via nordnic API)
 *
 * Provisions secondary DNS zones on Netnod DNSNODE via api.nordnic.net.
 *
 * Installation:
 *   1. Copy this file to: includes/modules/Hosting/netnodDns/class.netnodDns.php
 *   2. In HostBill admin: Settings → Apps & Integrations → Server Modules → Netnod DNS
 *   3. Add a server: hostname = api.nordnic.net, password = your X-API-Key
 *   4. Create a product linked to this module
 *
 * Custom fields on the product (HostBill admin → Products → Edit → Custom Fields):
 *   - domain      (text, required) — zone name, e.g. "example.com"
 *   - master_ip   (text, required) — master nameserver IP
 *   - tsig_key    (text, optional) — TSIG key name for zone transfers
 *   - endcustomer (text, optional) — end customer identifier
 */

class netnodDns extends HostingModule {

    protected $description = 'Netnod DNSNODE - Secondary DNS Provisioning';
    protected $options = [];
    protected $serverFields = [
        'hostname' => 'API URL (api.nordnic.net)',
        'password' => 'API Key (X-API-Key)',
    ];

    /**
     * Called when order is activated — create the DNS zone.
     */
    public function create() {
        $zone       = $this->getCustomField('domain');
        $masterIp   = $this->getCustomField('master_ip');
        $tsigKey    = $this->getCustomField('tsig_key');
        $endcust    = $this->getCustomField('endcustomer');

        if (empty($zone) || empty($masterIp)) {
            return $this->error('Missing required fields: domain and master_ip');
        }

        $master = ['ip' => $masterIp];
        if (!empty($tsigKey)) {
            $master['tsig'] = $tsigKey;
        }

        $payload = [
            'name'    => $zone,
            'masters' => [$master],
        ];
        if (!empty($endcust)) {
            $payload['endcustomer'] = $endcust;
        }

        $result = $this->apiCall('POST', '/zones', $payload);

        if ($result === false) {
            return $this->error('Failed to create zone: ' . $this->lastError);
        }

        $this->addInfo('Zone created: ' . $zone);
        return true;
    }

    /**
     * Called when service is terminated — delete the DNS zone.
     */
    public function terminate() {
        $zone = $this->getCustomField('domain');

        if (empty($zone)) {
            return $this->error('Missing domain field');
        }

        $result = $this->apiCall('DELETE', '/zones/' . urlencode($zone));

        if ($result === false) {
            return $this->error('Failed to delete zone: ' . $this->lastError);
        }

        $this->addInfo('Zone deleted: ' . $zone);
        return true;
    }

    /**
     * Called when service is suspended — we don't remove the zone, just log it.
     */
    public function suspend() {
        $this->addInfo('Zone suspended (no action on Netnod — zone remains active)');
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
     * Called when package/plan is changed — update masters if needed.
     */
    public function changePackage() {
        $zone       = $this->getCustomField('domain');
        $masterIp   = $this->getCustomField('master_ip');
        $tsigKey    = $this->getCustomField('tsig_key');
        $endcust    = $this->getCustomField('endcustomer');

        if (empty($zone) || empty($masterIp)) {
            return $this->error('Missing required fields: domain and master_ip');
        }

        $master = ['ip' => $masterIp];
        if (!empty($tsigKey)) {
            $master['tsig'] = $tsigKey;
        }

        $payload = ['masters' => [$master]];
        if (!empty($endcust)) {
            $payload['endcustomer'] = $endcust;
        }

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
            $this->addInfo('Connection OK');
            return true;
        }

        return $this->error('Unexpected response from API');
    }

    // ── Internal helpers ─────────────────────────────────────────────

    private $lastError = '';

    private function getApiUrl() {
        $host = trim($this->server['hostname'] ?? '');
        if (empty($host)) {
            return '';
        }
        if (strpos($host, 'http') !== 0) {
            $host = 'https://' . $host;
        }
        return rtrim($host, '/');
    }

    private function getApiKey() {
        return trim($this->server['password'] ?? '');
    }

    private function getCustomField($name) {
        // Try options first (module config), then client data
        if (!empty($this->options[$name])) {
            return trim($this->options[$name]);
        }
        // Check account custom fields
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
            $this->lastError = 'Server not configured (missing hostname or API key)';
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
            return true; // DELETE returns empty on success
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
