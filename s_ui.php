<?php
require_once 'config.php';
ini_set('error_log', 'error_log');

/**
 * Call the MHSanaei 3x-ui API using Bearer Token Authentication
 */
function call_s_ui_api($namepanel, $endpoint, $method = 'GET', $payload = null)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $namepanel, "select");
    if (!$marzban_list_get) {
        return array('success' => false, 'msg' => 'Panel not found');
    }

    $url = rtrim($marzban_list_get['url_panel'], '/') . $endpoint;

    $curl = curl_init();
    $options = array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer ' . $marzban_list_get['password_panel'],
            'Content-Type: application/json'
        ),
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    );

    if ($payload !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($payload);
    }

    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $err = curl_error($curl);
    curl_close($curl);

    if ($err) {
        error_log("3x-ui Curl Error ($url): $err");
        return array(
            'success' => false,
            'msg' => 'Curl Error: ' . $err
        );
    }

    $decoded = json_decode($response, true);
    if ($decoded === null) {
        return array(
            'success' => false,
            'msg' => 'Invalid JSON response: ' . $response
        );
    }

    return $decoded;
}

/**
 * Deprecated fallback to maintain compatibility.
 */
function get_Clients_ui($username, $namepanel)
{
    return GetClientsS_UI($username, $namepanel);
}

/**
 * Retrieve client details, traffic stats, and links.
 */
function GetClientsS_UI($username, $namepanel)
{
    // 1. Get client record from panel
    $current = call_s_ui_api($namepanel, '/panel/api/clients/get/' . urlencode($username), 'GET');
    if (!$current || !isset($current['success']) || !$current['success'] || !isset($current['obj']['client'])) {
        return [];
    }

    $clientRecord = $current['obj']['client'];
    $inboundIds = $current['obj']['inboundIds'];

    // 2. Get traffic stats
    $traffic = call_s_ui_api($namepanel, '/panel/api/clients/traffic/' . urlencode($username), 'GET');
    $up = 0;
    $down = 0;
    $total = 0;
    $expiryTime = 0;
    $enable = false;

    if ($traffic && isset($traffic['success']) && $traffic['success'] && isset($traffic['obj'])) {
        $trafficObj = $traffic['obj'];
        $up = isset($trafficObj['up']) ? intval($trafficObj['up']) : 0;
        $down = isset($trafficObj['down']) ? intval($trafficObj['down']) : 0;
        $total = isset($trafficObj['total']) ? intval($trafficObj['total']) : 0;
        $expiryTime = isset($trafficObj['expiryTime']) ? intval($trafficObj['expiryTime']) : 0;
        $enable = isset($trafficObj['enable']) ? (bool)$trafficObj['enable'] : false;
    } else {
        $total = isset($clientRecord['totalGB']) ? intval($clientRecord['totalGB']) : 0;
        $expiryTime = isset($clientRecord['expiryTime']) ? intval($clientRecord['expiryTime']) : 0;
        $enable = isset($clientRecord['enable']) ? (bool)$clientRecord['enable'] : false;
    }

    // 3. Get client links
    $linksRes = call_s_ui_api($namepanel, '/panel/api/clients/links/' . urlencode($username), 'GET');
    $links = [];
    if ($linksRes && isset($linksRes['success']) && $linksRes['success'] && is_array($linksRes['obj'])) {
        foreach ($linksRes['obj'] as $lnk) {
            $links[] = array('uri' => $lnk);
        }
    }

    $clientId = $clientRecord['uuid'] ?: ($clientRecord['password'] ?: $clientRecord['auth']);

    // Construct the old v2 response structure
    return array(
        'id' => $clientId,
        'enable' => $enable,
        'name' => $username,
        'volume' => $total,
        'expiry' => ($expiryTime > 0) ? intval($expiryTime / 1000) : $expiryTime,
        'expiryTime' => $expiryTime,
        'up' => $up,
        'down' => $down,
        'desc' => $clientRecord['comment'] ?? '',
        'config' => array(
            'vless' => array('uuid' => $clientRecord['uuid'] ?? ''),
            'vmess' => array('uuid' => $clientRecord['uuid'] ?? ''),
            'trojan' => array('password' => $clientRecord['password'] ?? ''),
            'shadowsocks' => array('password' => $clientRecord['password'] ?? ''),
            'hysteria' => array('auth_str' => $clientRecord['auth'] ?? ''),
            'hysteria2' => array('password' => $clientRecord['password'] ?? '')
        ),
        'inbounds' => $inboundIds,
        'links' => $links
    );
}

/**
 * Add a client to the new panel.
 */
function addClientS_ui($namepanel, $usernameac, $Expire, $Total, $inboundid, $note)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $namepanel, "select");
    if (!$marzban_list_get) {
        return array(
            'success' => false,
            'msg' => 'Panel not found'
        );
    }

    if ($usernameac == null) {
        return array(
            'success' => false,
            'msg' => "error"
        );
    }

    // Determine timeservice
    if ($marzban_list_get['conecton'] == "onconecton") {
        if ($Expire == 0) {
            $timeservice = 0;
        } else {
            $timelast = $Expire - time();
            $timeservice = -intval(($timelast / 86400) * 86400000);
        }
    } else {
        $timeservice = $Expire * 1000;
    }

    $uuid = generateUUID();
    $password = generateAuthStr();
    $auth = generateAuthStr();

    $inbounds = [];
    if (is_array($inboundid)) {
        foreach ($inboundid as $id) {
            $inbounds[] = intval($id);
        }
    } else if (is_numeric($inboundid)) {
        $inbounds[] = intval($inboundid);
    }

    $client = array(
        'id' => $uuid,
        'security' => 'auto',
        'password' => $password,
        'flow' => '',
        'auth' => $auth,
        'email' => $usernameac,
        'limitIp' => 0,
        'totalGB' => intval($Total),
        'expiryTime' => $timeservice,
        'enable' => true,
        'tgId' => 0,
        'subId' => $usernameac, // Set subId to the usernameac/email to match subscription URL
        'group' => '',
        'comment' => $note,
        'reset' => 0
    );

    $payload = array(
        'client' => $client,
        'inboundIds' => $inbounds
    );

    $res = call_s_ui_api($namepanel, '/panel/api/clients/add', 'POST', $payload);
    return $res;
}

/**
 * Update an existing client.
 */
function updateClientS_ui($namepanel, array $config)
{
    $oldData = json_decode($config['data'], true);
    if (!$oldData) {
        return array('success' => false, 'msg' => 'Invalid data payload');
    }

    $email = $oldData['name'];

    $current = call_s_ui_api($namepanel, '/panel/api/clients/get/' . urlencode($email), 'GET');
    if (!$current || !isset($current['success']) || !$current['success'] || !isset($current['obj']['client'])) {
        return array('success' => false, 'msg' => 'Client not found or API error: ' . ($current['msg'] ?? ''));
    }

    $clientRecord = $current['obj']['client'];
    $inboundIds = $current['obj']['inboundIds'];

    $updatedClient = array(
        'id' => $clientRecord['uuid'] ?: ($clientRecord['password'] ?: $clientRecord['auth']),
        'security' => $clientRecord['security'] ?: 'auto',
        'password' => $clientRecord['password'],
        'flow' => $clientRecord['flow'] ?? '',
        'auth' => $clientRecord['auth'],
        'email' => $email,
        'limitIp' => intval($clientRecord['limitIp']),
        'totalGB' => intval($clientRecord['totalGB']),
        'expiryTime' => intval($clientRecord['expiryTime']),
        'enable' => (bool)$clientRecord['enable'],
        'tgId' => intval($clientRecord['tgId']),
        'subId' => $clientRecord['subId'] ?: $email,
        'group' => $clientRecord['group'] ?? '',
        'comment' => $clientRecord['comment'] ?? '',
        'reset' => intval($clientRecord['reset']),
    );

    if (isset($oldData['enable'])) {
        $updatedClient['enable'] = (bool)$oldData['enable'];
    }
    if (isset($oldData['volume'])) {
        $updatedClient['totalGB'] = intval($oldData['volume']);
    }
    if (isset($oldData['expiry'])) {
        $expiryVal = intval($oldData['expiry']);
        if ($expiryVal == 0) {
            $updatedClient['expiryTime'] = 0;
        } else if ($expiryVal < 0) {
            $updatedClient['expiryTime'] = $expiryVal;
        } else {
            if ($expiryVal > 10000000000) {
                $updatedClient['expiryTime'] = $expiryVal;
            } else {
                $updatedClient['expiryTime'] = $expiryVal * 1000;
            }
        }
    }
    if (isset($oldData['desc'])) {
        $updatedClient['comment'] = $oldData['desc'];
    }

    if (isset($oldData['config'])) {
        $updatedClient['id'] = generateUUID();
        $updatedClient['password'] = generateAuthStr();
        $updatedClient['auth'] = generateAuthStr();
        $updatedClient['subId'] = $email;
    }

    $inboundFilter = '';
    if (isset($oldData['inbounds'])) {
        $inbounds = [];
        if (is_array($oldData['inbounds'])) {
            foreach ($oldData['inbounds'] as $id) {
                $inbounds[] = intval($id);
            }
        }
        if (!empty($inbounds)) {
            $inboundFilter = '?inboundIds=' . implode(',', $inbounds);
        }
    }

    $endpoint = '/panel/api/clients/update/' . urlencode($email) . $inboundFilter;
    $res = call_s_ui_api($namepanel, $endpoint, 'POST', $updatedClient);
    return $res;
}

/**
 * Reset traffic usages for a client.
 */
function ResetUserDataUsages_ui($usernamepanel, $namepanel)
{
    $endpoint = '/panel/api/clients/resetTraffic/' . urlencode($usernamepanel);
    $res = call_s_ui_api($namepanel, $endpoint, 'POST');
    return $res;
}

/**
 * Remove/delete a client.
 */
function removeClientS_ui($location, $username)
{
    $endpoint = '/panel/api/clients/del/' . urlencode($username);
    $res = call_s_ui_api($location, $endpoint, 'POST');
    return $res;
}

/**
 * Check if the client is currently online.
 */
function get_onlineclients_ui($name_panel, $username)
{
    $res = call_s_ui_api($name_panel, '/panel/api/clients/onlines', 'POST');
    if ($res === null || !isset($res['success']) || !$res['success'] || !isset($res['obj'])) {
        return "offline";
    }
    if (!is_array($res['obj'])) {
        return "offline";
    }
    if (in_array($username, $res['obj'])) {
        return "online";
    }
    return "offline";
}

/**
 * Mock subscription settings fallback.
 */
function get_settig($name_panel)
{
    return array(
        'subPort' => 2096,
        'subPath' => '/sub/'
    );
}
