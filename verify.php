<?php
//======================================================================
// | PAYMENT VERIFICATION ROUTER (verify.php) - DYNAMIC GATEWAY VERSION |
// | این فایل نتیجه پرداخت را از درگاه‌ها دریافت و پردازش می‌کند.          |
//======================================================================

require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/functions.php';

// Load all settings from the database
$settings_query = mysqli_query($connect, "SELECT * FROM settings");
$settings = [];
while ($row = mysqli_fetch_assoc($settings_query)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// IDPay sends data via POST, others use GET
$params = !empty($_POST) ? $_POST : $_GET;
$order_id = $params['order_id'] ?? 0;

if ($order_id == 0) {
    die('شماره سفارش برای تایید تراکنش یافت نشد.');
}

// Fetch order details including the gateway used
$order_q = mysqli_query($connect, "SELECT * FROM orders WHERE id = '$order_id' AND (status = 'pending_payment' OR status = 'pending') LIMIT 1");

if (!$order_q || mysqli_num_rows($order_q) == 0) {
    die('فاکتور یافت نشد، نامعتبر است یا قبلاً پردازش شده است.');
}

$order = mysqli_fetch_assoc($order_q);
$gateway_name = $order['gateway'];
$user_id = $order['user_id'];
$amount = $order['final_price'];

if (empty($gateway_name)) {
    die('درگاه پرداخت برای این سفارش مشخص نشده است.');
}

$gateway_file = __DIR__ . '/core/gateways/' . $gateway_name . '.php';

if (file_exists($gateway_file)) {
    require_once $gateway_file;

    // Call the standardized verify_payment function
    $result = verify_payment($order, $params);

    if ($result['success']) {
        $ref_id = $result['ref_id'];
        
        // Update user balance and transaction status
        mysqli_query($connect, "UPDATE user SET coin = coin + $amount WHERE id = '$user_id'");
        $new_desc = mysqli_real_escape_string($connect, "شارژ کیف پول از طریق درگاه " . ucfirst($gateway_name) . " | شماره پیگیری: $ref_id");
        mysqli_query($connect, "UPDATE orders SET status = 'completed', description = '$new_desc' WHERE id = '$order_id'");

        // Send success message to user
        $user_info = mysqli_fetch_assoc(mysqli_query($connect, "SELECT coin FROM user WHERE id='$user_id'"));
        $success_message = "✅ پرداخت شما به مبلغ " . number_format($amount) . " تومان با موفقیت انجام و حساب شما شارژ شد.\n\n" .
                           "موجودی جدید شما: " . number_format($user_info['coin']) . " تومان\n\n" .
                           "شماره پیگیری: `$ref_id`";
        sendMessage($user_id, $success_message);
        
        echo "پرداخت با موفقیت انجام شد. لطفاً به ربات تلگرام بازگردید.";

    } else {
        // Payment failed or was cancelled
        mysqli_query($connect, "UPDATE orders SET status = 'failed' WHERE id = '$order_id'");
        $error_message = "❌ پرداخت شما ناموفق بود.\n\n" . "پیام: " . $result['message'];
        sendMessage($user_id, $error_message);
        
        echo "پرداخت ناموفق بود. لطفاً به ربات بازگشته و مجدداً تلاش کنید. دلیل: " . $result['message'];
    }

} else {
    die('فایل پردازشگر درگاه یافت نشد.');
}
?>