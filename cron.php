<?php
//======================================================================
// | CRON JOB FILE (cron.php) - FINAL & FIXED VERSION                 |
// | این فایل باید توسط سرور هر دقیقه اجرا شود تا وظایف خودکار را انجام دهد.|
//======================================================================

// ✨ اصلاحیه: استفاده از مسیر مطلق برای جلوگیری از هرگونه خطای مسیردهی
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/functions.php';

// برای اطمینان از اینکه اسکریپت با تمام منابع سرور اجرا می‌شود
set_time_limit(0);

echo "Cron Job Started at: " . date('Y-m-d H:i:s') . "\n";


// -------------------- وظیفه ۱: لغو سفارش‌های منقضی شده --------------------
$expired_orders_query = mysqli_query($connect, "SELECT * FROM `orders` WHERE `status` = 'pending' AND `expires_at` < NOW()");

if ($expired_orders_query && mysqli_num_rows($expired_orders_query) > 0) {
    echo "Found " . mysqli_num_rows($expired_orders_query) . " expired orders.\n";
    while ($order = mysqli_fetch_assoc($expired_orders_query)) {
        // ارسال درخواست لغو شماره به API نامبرلند
        numberland_api_request('bannumber', ['id' => $order['request_id']]);

        // وضعیت سفارش را در پایگاه داده به 'expired' تغییر می‌دهیم
        mysqli_query($connect, "UPDATE `orders` SET `status` = 'expired' WHERE `id` = '{$order['id']}'");

        // اطلاع‌رسانی به کاربر
        sendMessage($order['chat_id'], "⚠️ سفارش شماره `{$order['phone_number']}` به دلیل عدم دریافت کد در زمان مقرر (20 دقیقه) به صورت خودکار لغو شد.");
        echo "Order ID {$order['id']} for user {$order['chat_id']} has been cancelled.\n";
    }
} else {
    echo "No expired orders found.\n";
}


// -------------------- وظیفه ۲: اطلاع‌رسانی برای شماره‌های موجود شده --------------------
$table_exists = mysqli_query($connect, "SHOW TABLES LIKE 'notifications'");
if ($table_exists && mysqli_num_rows($table_exists) == 1) {
    $notifications_query = mysqli_query($connect, "SELECT * FROM `notifications`");
    $checked_combos = [];

    if ($notifications_query && mysqli_num_rows($notifications_query) > 0) {
        echo "Found " . mysqli_num_rows($notifications_query) . " notification requests.\n";
        while ($notif = mysqli_fetch_assoc($notifications_query)) {
            $service_id = $notif['service_id'];
            $country_id = $notif['country_id'];
            $combo_key = "$service_id|$country_id";

            // اگر این ترکیب سرویس و کشور را قبلاً در همین اجرا بررسی کرده‌ایم، از آن عبور می‌کنیم
            if (in_array($combo_key, $checked_combos)) {
                continue;
            }

            $service_code = $services2[$service_id] ?? null;
            if (!$service_code) continue;

            // استعلام موجودی از API نامبرلند
            $response = numberland_api_request('getinfo', ['service' => $service_code, 'country' => $country_id]);

            $is_available = false;
            if ($response['success'] && is_array($response['data'])) {
                foreach ($response['data'] as $operator) {
                    if ($operator['count'] > 0) {
                        $is_available = true;
                        break; // به محض یافتن اولین اپراتور موجود، حلقه را متوقف می‌کنیم
                    }
                }
            }

            if ($is_available) {
                // حالا که شماره موجود شده، تمام کاربرانی که منتظر این ترکیب بودند را پیدا می‌کنیم
                $waiting_users_query = mysqli_query($connect, "SELECT * FROM `notifications` WHERE `service_id` = '$service_id' AND `country_id` = '$country_id'");
                
                $service_name = array_search($service_id, $services);
                $country_name = array_search($country_id, $countries2);
                
                while ($waiting_user = mysqli_fetch_assoc($waiting_users_query)) {
                    $user_id = $waiting_user['user_id'];
                    $notification_message = "🔔 **خبر خوب!**\n\nشماره مجازی برای سرویس **$service_name** و کشور **$country_name** که منتظرش بودید، هم‌اکنون موجود شد!";
                    sendMessage($user_id, $notification_message);
                    echo "Sent notification to user $user_id for $service_name in $country_name.\n";
                }
                
                // پس از اطلاع‌رسانی، تمام رکوردهای انتظار برای این ترکیب را حذف می‌کنیم
                mysqli_query($connect, "DELETE FROM `notifications` WHERE `service_id` = '$service_id' AND `country_id` = '$country_id'");
            }
            
            // این ترکیب را به لیست بررسی‌شده‌ها اضافه می‌کنیم
            $checked_combos[] = $combo_key;
        }
    } else {
        echo "No notification requests found.\n";
    }
} else {
    echo "Table 'notifications' does not exist. Skipping notification task.\n";
}


// --- وظیفه ۳: ارسال پیام همگانی ---
$send_q = mysqli_query($connect, "SELECT * FROM `send` LIMIT 1");
if ($send_q && mysqli_num_rows($send_q) > 0) {
    $send_data = mysqli_fetch_assoc($send_q);
    $offset = $send_data['user_offset'];
    // پیام فقط به کاربران فعال ارسال شود
    $users_q = mysqli_query($connect, "SELECT id FROM `user` WHERE `banned` = 0 LIMIT 100 OFFSET $offset");
    
    $sent_count = 0;
    while ($user_to_send = mysqli_fetch_assoc($users_q)) {
        $user_id = $user_to_send['id'];
        try {
            if ($send_data['forward_message_id']) {
                bot('forwardMessage', [
                    'chat_id' => $user_id,
                    'from_chat_id' => $send_data['forward_chat_id'],
                    'message_id' => $send_data['forward_message_id']
                ]);
            } elseif ($send_data['photo']) {
                 bot('sendPhoto', [
                    'chat_id' => $user_id,
                    'photo' => $send_data['photo'],
                    'caption' => urldecode($send_data['text']),
                    'parse_mode' => 'HTML'
                ]);
            } else {
                 bot('sendMessage', [
                    'chat_id' => $user_id,
                    'text' => urldecode($send_data['text']),
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true
                ]);
            }
            $sent_count++;
        } catch (Exception $e){
            // اگر کاربر ربات را بلاک کرده بود، به کار ادامه بده
            error_log("Broadcast failed for user $user_id: " . $e->getMessage());
        }
        usleep(100000); // 0.1 ثانیه تاخیر برای جلوگیری از اسپم شدن توسط تلگرام
    }

    if ($sent_count > 0 || mysqli_num_rows($users_q) < 100) {
        $new_offset = $offset + $sent_count;
        if (mysqli_num_rows($users_q) == 0) { // اگر هیچ کاربری برای ارسال باقی نمانده بود
             // ارسال تمام شده است
            sendMessage($send_data['from_id'], "✅ پیام همگانی با موفقیت برای تمام کاربران ارسال شد.");
            mysqli_query($connect, "DELETE FROM `send`");
            echo "Broadcast finished.\n";
        } else {
            mysqli_query($connect, "UPDATE `send` SET user_offset = $new_offset");
            echo "$sent_count messages sent. New offset is $new_offset.\n";
        }
    }
} else {
    echo "No broadcast task found.\n";
}

echo "Cron Job Finished at: " . date('Y-m-d H:i:s') . "\n";
?>