<?php
//======================================================================
// | PAYMENT ROUTER (pay.php) - DYNAMIC GATEWAY VERSION                |
// | این فایل درخواست پرداخت را به ماژول درگاه مربوطه هدایت می‌کند.       |
//======================================================================

require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/functions.php';

// Load all settings from the database
$settings_query = mysqli_query($connect, "SELECT * FROM settings");
$settings = [];
while ($row = mysqli_fetch_assoc($settings_query)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
$gateway_name = isset($_GET['gateway']) ? htmlspecialchars($_GET['gateway']) : '';

if ($order_id == 0 || empty($gateway_name)) {
    die('اطلاعات پرداخت ناقص است.');
}

// Fetch order details from DB
$order_q = mysqli_query($connect, "SELECT * FROM orders WHERE id = '$order_id' AND status = 'pending_payment'");
if (!$order_q || mysqli_num_rows($order_q) == 0) {
    die('فاکتور یافت نشد یا قبلاً پرداخت شده است.');
}
$order = mysqli_fetch_assoc($order_q);
$amount = $order['final_price'];
$user_id = $order['user_id'];

// Define gateway configurations
$gateways_config = [
    'zarinpal' => [
        'file' => 'zarinpal.php',
        'key' => $settings['zarinpal_merchant_id'] ?? '',
        'status' => $settings['zarinpal_status'] ?? 'off'
    ],
    'zibal' => [
        'file' => 'zibal.php',
        'key' => $settings['zibal_merchant_id'] ?? '',
        'status' => $settings['zibal_status'] ?? 'off'
    ],
    'idpay' => [
        'file' => 'idpay.php',
        'key' => $settings['idpay_api_key'] ?? '',
        'status' => $settings['idpay_status'] ?? 'off'
    ],
    'nextpay' => [
        'file' => 'nextpay.php',
        'key' => $settings['nextpay_api_key'] ?? '',
        'status' => $settings['nextpay_status'] ?? 'off'
    ]
];

// Check if the selected gateway is valid and active
if (!isset($gateways_config[$gateway_name]) || $gateways_config[$gateway_name]['status'] != 'on' || empty($gateways_config[$gateway_name]['key'])) {
    die('درگاه پرداخت انتخاب شده نامعتبر یا غیرفعال است.');
}

$config = $gateways_config[$gateway_name];
$gateway_file = __DIR__ . '/core/gateways/' . $config['file'];

if (file_exists($gateway_file)) {
    require_once $gateway_file;

    // Save the chosen gateway for the verification step
    mysqli_query($connect, "UPDATE orders SET gateway = '$gateway_name' WHERE id = '$order_id'");

    // Call the standardized request_payment function
    $result = request_payment($amount, $order_id, $user_id, $config['key']);

    if ($result['success']) {
        header('Location: ' . $result['redirect_url']);
        exit();
    } else {
        // In case of error, you can notify the user
        die('خطا هنگام ایجاد تراکنش: ' . $result['message']);
    }

} else {
    die('فایل پیکربندی درگاه پرداخت یافت نشد.');
}
?>