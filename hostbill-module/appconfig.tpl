<table border="0" cellpadding="6" cellspacing="0" width="100%" style="margin-bottom:10px;">
    <tr>
        <td colspan="2"><strong>Netnod DNSNODE API Connection</strong></td>
    </tr>
    <tr>
        <td align="right" width="200"><strong>API URL</strong></td>
        <td><input name="hostname" size="60" value="{$server.hostname}" class="inp" placeholder="api.nordnic.net"/></td>
    </tr>
    <tr>
        <td align="right"><strong>API Key</strong></td>
        <td><input type="password" name="password" size="60" value="{$server.password}" class="inp" autocomplete="off"/></td>
    </tr>
    <tr>
        <td colspan="2"><hr/><strong>DNS Master Server (your authoritative DNS)</strong></td>
    </tr>
    <tr>
        <td align="right"><strong>Master IP</strong></td>
        <td><input name="ip" size="40" value="{$server.ip}" class="inp" placeholder="185.231.103.188"/></td>
    </tr>
    <tr>
        <td align="right"><strong>TSIG Key Name</strong></td>
        <td><input name="username" size="60" value="{$server.username}" class="inp" placeholder="netnod-nordnic-key."/></td>
    </tr>
    <tr>
        <td colspan="2"><hr/><strong>Netnod Account</strong></td>
    </tr>
    <tr>
        <td align="right"><strong>End Customer ID</strong></td>
        <td><input name="field1" size="40" value="{$server.field1}" class="inp" placeholder="no-ack"/></td>
    </tr>
    <tr>
        <td align="right"><strong>Netnod Product</strong></td>
        <td><input name="status_url" size="40" value="{$server.status_url}" class="inp" placeholder="premium-b"/></td>
    </tr>
    <tr>
        <td colspan="2"><hr/><strong>Nameservers (shown to customers)</strong></td>
    </tr>
    <tr>
        <td align="right"><strong>NS1</strong></td>
        <td><input name="nameserver1" size="40" value="{$server.nameserver1}" class="inp" placeholder="ns1.nordnic.net"/></td>
    </tr>
    <tr>
        <td align="right"><strong>NS2</strong></td>
        <td><input name="nameserver2" size="40" value="{$server.nameserver2}" class="inp" placeholder="ns2.nordnic.net"/></td>
    </tr>
    <tr>
        <td align="right"><strong>NS3</strong></td>
        <td><input name="nameserver3" size="40" value="{$server.nameserver3}" class="inp" placeholder="ns3.nordnic.net"/></td>
    </tr>
    <tr>
        <td align="right"><strong>NS4</strong></td>
        <td><input name="nameserver4" size="40" value="{$server.nameserver4}" class="inp" placeholder="ns4.nordnic.net"/></td>
    </tr>
    <tr>
        <td align="right"><strong>NS5</strong></td>
        <td><input name="field2" size="40" value="{$server.field2}" class="inp"/></td>
    </tr>
    <tr>
        <td align="right"><strong>NS6</strong></td>
        <td><input name="field3" size="40" value="{$server.field3}" class="inp"/></td>
    </tr>
    <tr>
        <td align="right"><strong>NS7</strong></td>
        <td><input name="field4" size="40" value="{$server.field4}" class="inp"/></td>
    </tr>
</table>
