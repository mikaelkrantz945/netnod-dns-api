<?php
/**
 * HostBill Server Module: Netnod DNS (Secondary DNS via nordnic API)
 *
 * Provisions secondary DNS zones on Netnod DNSNODE via api.nordnic.net.
 *
 * Installation:
 *   1. Copy netnodDns/ folder to: includes/modules/Hosting/netnodDns/
 *   2. In HostBill admin: Settings → Apps → Server Modules → activate Netnod DNS
 *   3. Add a server and fill in the config fields
 *   4. Create a product, assign this server
 *
 * Server config fields (appconfig.tpl):
 *   hostname    = API URL (api.nordnic.net)
 *   password    = API Key (X-API-Key)
 *   ip          = Master DNS IP (your server Netnod pulls from)
 *   username    = TSIG Key Name
 *   field1      = End Customer ID
 *   status_url  = Netnod Product (e.g. premium-b)
 *   nameserver1-4 = NS1-NS4
 *   field2-4    = NS5-NS7
 *
 * Customer only provides: domain name
 */

class netnodDns extends HostingModule {

    protected $description = 'Netnod DNSNODE - Secondary DNS Provisioning';
    protected $serverFieldsDescription = 'Netnod DNS';

    /**
     * Create — provision a new DNS zone on Netnod.
     */
    public function create() {
        $zone = $this->getDomain();
        if (!$zone) {
            return $this->_error('Missing domain name');
        }

        $payload = $this->buildPayload($zone);
        if (!$payload) {
            return false;
        }

        $result = $this->apiCall('POST', '/zones', $payload);
        if ($result === false) {
            return $this->_error('Failed to create zone: ' . $this->lastError);
        }

        $this->addInfo('Zone created: ' . $zone . '. Set NS records to: ' . $this->getNsList());
        return true;
    }

    /**
     * Terminate — remove zone from Netnod.
     */
    public function terminate() {
        $zone = $this->getDomain();
        if (!$zone) {
            return $this->_error('Missing domain name');
        }

        $result = $this->apiCall('DELETE', '/zones/' . urlencode($zone));
        if ($result === false) {
            return $this->_error('Failed to delete zone: ' . $this->lastError);
        }

        $this->addInfo('Zone deleted: ' . $zone);
        return true;
    }

    /**
     * Suspend — no action on Netnod side.
     */
    public function suspend() {
        $this->addInfo('Zone suspended (remains active on Netnod)');
        return true;
    }

    /**
     * Unsuspend — no action needed.
     */
    public function unsuspend() {
        $this->addInfo('Zone unsuspended');
        return true;
    }

    /**
     * Change package — update zone masters/config.
     */
    public function changePackage() {
        $zone = $this->getDomain();
        if (!$zone) {
            return $this->_error('Missing domain name');
        }

        $payload = $this->buildPayload($zone);
        if (!$payload) {
            return false;
        }
        unset($payload['name']);

        $result = $this->apiCall('PUT', '/zones/' . urlencode($zone), $payload);
        if ($result === false) {
            return $this->_error('Failed to update zone: ' . $this->lastError);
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
            return $this->_error('Connection failed: ' . $this->lastError);
        }

        if (isset($result['status']) && $result['status'] === 'ok') {
            $this->addInfo(
                'Connection OK. Master: ' . ($this->server['ip'] ?? '-') .
                ', TSIG: ' . ($this->server['username'] ?? '-') .
                ', NS: ' . $this->getNsList()
            );
            return true;
        }

        return $this->_error('Unexpected API response');
    }

    // ── Helpers ──────────────────────────────────────────────────────

    private $lastError = '';

    private function getDomain() {
        // HostBill passes domain via getParam or options
        if (method_exists($this, 'getParam')) {
            $d = $this->getParam('domain');
            if (!empty($d)) return trim($d);
        }
        if (!empty($this->options['domain'])) {
            return trim($this->options['domain']);
        }
        return '';
    }

    private function buildPayload($zone) {
        $masterIp = trim($this->server['ip'] ?? '');
        $tsigKey  = trim($this->server['username'] ?? '');
        $endcust  = trim($this->server['field1'] ?? '');
        $product  = trim($this->server['status_url'] ?? '');

        if (empty($masterIp)) {
            $this->_error('Master IP not configured on server');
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

    private function getNsList() {
        $ns = [];
        foreach (['nameserver1','nameserver2','nameserver3','nameserver4','field2','field3','field4'] as $f) {
            $v = trim($this->server[$f] ?? '');
            if (!empty($v)) {
                $ns[] = $v;
            }
        }
        return implode(', ', $ns) ?: '(none configured)';
    }

    private function getApiUrl() {
        $host = trim($this->server['hostname'] ?? '');
        if (empty($host)) return '';
        if (strpos($host, 'http') !== 0) {
            $host = 'https://' . $host;
        }
        return rtrim($host, '/');
    }

    private function apiCall($method, $path, $data = null) {
        $url = $this->getApiUrl() . $path;
        $apiKey = trim($this->server['password'] ?? '');

        if (empty($url) || empty($apiKey)) {
            $this->lastError = 'Server not configured (missing API URL or Key)';
            return false;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'X-API-Key: ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                if ($data) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                if ($data) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            $this->lastError = 'cURL: ' . $err;
            return false;
        }
        if ($httpCode >= 400) {
            $this->lastError = "HTTP $httpCode: $response";
            return false;
        }
        if (empty($response)) return true;

        $decoded = json_decode($response, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            $this->lastError = 'Invalid JSON';
            return false;
        }
        return $decoded;
    }

    private function _error($msg) {
        $this->addError($msg);
        return false;
    }
}
