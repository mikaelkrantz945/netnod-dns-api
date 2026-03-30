<?php
/**
 * HostBill Server Module: Netnod DNS (Secondary DNS via nordnic API)
 *
 * Provisions secondary DNS zones on Netnod DNSNODE via api.nordnic.net.
 *
 * Installation:
 *   1. Copy this file to: includes/modules/Hosting/netnodDns/class.netnodDns.php
 *   2. In HostBill admin: Settings → Apps & Integrations → Server Modules → Netnod DNS
 *   3. Add a server with central config (see Server Fields below)
 *   4. Create a product linked to this module
 *
 * Server Fields (configured once on the server — applies to ALL zones):
 *   - hostname     — API URL (api.nordnic.net)
 *   - password     — API Key (X-API-Key)
 *   - nameserver1  — Primary NS, e.g. ns1.nordnic.net
 *   - nameserver2  — Secondary NS, e.g. ns2.nordnic.net
 *   - nameserver3  — Tertiary NS (optional), e.g. ns3.nordnic.net
 *   - nameserver4  — Quaternary NS (optional), e.g. ns4.nordnic.net
 *   - field1 (Master IP)     — Your authoritative DNS IP that Netnod pulls zones from
 *   - field2 (TSIG Key)      — TSIG key name for authenticated zone transfers
 *   - field3 (End Customer)  — Default endcustomer identifier at Netnod
 *   - field4 (Netnod Product) — Netnod product type (e.g. premium-b, anycast)
 *
 * Product Custom Fields:
 *   - domain (text, required) — the zone name the customer is ordering
 *
 * The customer ONLY provides the domain name. Everything else is centrally configured.
 */

class netnodDns extends HostingModule {

    protected $description = 'Netnod DNSNODE - Secondary DNS Provisioning';
    protected $options = [];
    protected $serverFields = [
        'hostname'    => 'API URL (e.g. api.nordnic.net)',
        'password'    => 'API Key (X-API-Key)',
        'nameserver1' => 'NS1 (e.g. ns1.nordnic.net)',
        'nameserver2' => 'NS2 (e.g. ns2.nordnic.net)',
        'nameserver3' => 'NS3 (optional)',
        'nameserver4' => 'NS4 (optional)',
        'field1'      => 'Master IP (your DNS server that Netnod pulls from)',
        'field2'      => 'TSIG Key (for zone transfer authentication)',
        'field3'      => 'End Customer ID (your Netnod customer identifier)',
        'field4'      => 'Netnod Product (e.g. premium-b)',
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
        unset($payload['name']); // PUT doesn't need name in body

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
            $masterIp = $this->getServerField('field1');
            $tsig     = $this->getServerField('field2');
            $ns1      = $this->getServerField('nameserver1');
            $info     = 'Connection OK.';
            $info    .= ' Master: ' . ($masterIp ?: '(not set)');
            $info    .= ' TSIG: '   . ($tsig ?: '(not set)');
            $info    .= ' NS1: '    . ($ns1 ?: '(not set)');
            $this->addInfo($info);
            return true;
        }

        return $this->error('Unexpected response from API');
    }

    // ── Internal helpers ─────────────────────────────────────────────

    private $lastError = '';

    /**
     * Get the domain from the order. Tries custom field 'domain', then
     * falls back to the account's associated domain.
     */
    private function getDomain() {
        // Try custom field first
        $domain = $this->getCustomField('domain');
        if (!empty($domain)) {
            return $domain;
        }
        // Fall back to HostBill's built-in domain field
        if (!empty($this->options['domain'])) {
            return trim($this->options['domain']);
        }
        return '';
    }

    /**
     * Build the JSON payload for creating/updating a zone.
     * All values come from the SERVER config, not from the customer.
     */
    private function buildZonePayload($zone) {
        $masterIp = $this->getServerField('field1');
        $tsigKey  = $this->getServerField('field2');
        $endcust  = $this->getServerField('field3');
        $product  = $this->getServerField('field4');

        if (empty($masterIp)) {
            return $this->error('Master IP not configured on server');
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

    private function getServerField($field) {
        return trim($this->server[$field] ?? '');
    }

    private function getApiUrl() {
        $host = $this->getServerField('hostname');
        if (empty($host)) {
            return '';
        }
        if (strpos($host, 'http') !== 0) {
            $host = 'https://' . $host;
        }
        return rtrim($host, '/');
    }

    private function getApiKey() {
        return $this->getServerField('password');
    }

    private function getCustomField($name) {
        if (!empty($this->options[$name])) {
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
