<?php
// --- CONFIGURATION ---
$freshdesk_domain = "nxg.freshdesk.com"; // e.g. yourcompany.freshdesk.com
$freshdesk_api_key = "kyXaTKRkctgAMlrcdA53";
$telegram_bot_token = "8496417573:AAHVXbRU4ABIycijkaMAJ4RrxeD_8IUiBQI";
$telegram_chat_id = "-4872590750";
$state_file           = __DIR__ . '/last_ticket_id.txt';
$log_file             = __DIR__ . '/fdtg.log';
$per_page           = 50;                       // up to 100 per page
$filter_id  = "69000394653";  // Your saved filter ID
$input = file_get_contents("php://input");
$data = json_decode($input, true);

// If webhook not used, you can also fetch tickets manually:
$url = "https://$freshdesk_domain/api/v2/tickets/view/$filter_id?per_page=30&page=1";

// ===== FUNCTIONS =====
function http_get($url, $api_key) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, $api_key . ":X");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Accept: application/json"]);
    $resp = curl_exec($ch);
    $info = curl_getinfo($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    return [$resp, $info, $err];
}

function send_telegram($token, $chat_id, $msg) {
    $url = "https://api.telegram.org/bot$token/sendMessage";
    $data = [
        "chat_id" => $chat_id,
        "text" => $msg,
        "parse_mode" => "HTML"
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    return [$resp, $err];
}

// ===== MAIN =====
list($resp, $info, $err) = http_get($url, $freshdesk_api_key);

if ($err || $info['http_code'] != 200) {
    http_response_code(500);
    echo "Freshdesk error";
    exit;
}

$tickets = json_decode($resp, true);

if (!empty($tickets)) {
    foreach ($tickets as $t) {
        if (($t['status'] ?? 0) == 2) { // only Open tickets
            $link = "https://$freshdesk_domain/a/tickets/".$t['id'];
            $msg  = "New Open Ticket: ".$t['subject']."\n".$link;
            send_telegram($telegram_bot_token, $telegram_chat_id, $msg);
        }
    }
}

echo "OK";
?>
