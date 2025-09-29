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

function send_telegram($bot_token, $chat_id, $message) {
    $url = "https://api.telegram.org/bot{$bot_token}/sendMessage";
    $data = [
        'chat_id' => $chat_id,
        'text' => $message,
        'parse_mode' => 'HTML',
        'disable_web_page_preview' => true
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
$last_id = file_exists($state_file) ? (int)trim(file_get_contents($state_file)) : 0;
$max_id = $last_id;
$new_tickets = [];
$page = 1;

do {
    $url = "https://$freshdesk_domain/api/v2/tickets?order_by=created_at&order_type=desc&per_page=30";

    list($resp, $info, $err) = http_get($url, $freshdesk_api_key);

    if ($err) {
        file_put_contents($log_file, date("c")." - Freshdesk request error: $err\n", FILE_APPEND);
        exit;
    }
    if (($info['http_code'] ?? 0) != 200) {
        file_put_contents($log_file, date("c")." - Freshdesk HTTP error: {$info['http_code']} $url\n", FILE_APPEND);
        exit;
    }

    $tickets = json_decode($resp, true);
    if (empty($tickets)) break;

    foreach ($tickets as $t) {
        $id = $t['id'];
        $status = $t['status'] ?? 0;
        if ($id <= $last_id) continue;        // Skip already processed
        if ($status != 2) continue;           // Only Open tickets

        $subject = $t['subject'] ?? '(no subject)';
        $created = $t['created_at'] ?? '';
        $link    = "https://$freshdesk_domain/a/tickets/$id";

        $msg = "<b>New Open Ticket #$id</b>\n".
               "<b>Subject:</b> ".htmlspecialchars($subject)."\n".
               "<b>Created:</b> $created\n".
               "<b>Link:</b> $link";

        $new_tickets[] = ['id'=>$id, 'msg'=>$msg];
        if ($id > $max_id) $max_id = $id;
    }

    $page++;
} while (count($tickets) == $per_page);

// ===== SEND TO TELEGRAM =====
foreach ($new_tickets as $t) {
    list($resp,$err) = send_telegram($telegram_bot_token, $telegram_chat_id, $t['msg']);
    if ($err) {
        file_put_contents($log_file, date("c")." - Telegram send error for ticket {$t['id']}: $err\n", FILE_APPEND);
    } else {
        file_put_contents($log_file, date("c")." - Sent ticket {$t['id']} to Telegram\n", FILE_APPEND);
    }
}

// ===== UPDATE LAST ID =====
if ($max_id > $last_id) {
    file_put_contents($state_file, $max_id);
}

echo count($new_tickets)." new open ticket(s) sent.\n";
?>