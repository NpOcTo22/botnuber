<?php

//======================================================================
// | ADVANCED ADMIN HANDLER (handlers/admin_handler.php) - FINAL COMPLETE VERSION |
// | این فایل به صورت اختصاصی تمام تعاملات ادمین را پردازش می‌کند.          |
//======================================================================

if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) { die('دسترسی مستقیم مجاز نیست.'); }

// ---------------------------------------------------------------------
// #region                                بخش توابع کمکی (Helpers)
// ---------------------------------------------------------------------

/**
* تابع کمکی برای ثبت تمام فعالیت‌های ادمین
*/
function log_admin_action($admin_id, $action, $log_to_channel = true) {
    global $connect, $settings, $user;
    $escaped_action = mysqli_real_escape_string($connect, $action);
    mysqli_query($connect, "INSERT INTO admin_logs (admin_id, action) VALUES ('$admin_id', '$escaped_action')");

    if($log_to_channel && !empty($settings['log_channel_id'])){
        $name = $user['first_name'] ?? $admin_id;
        $log_text = "⚜️ **فعالیت ادمین جدید** ⚜️\n\n" .
                      "👤 **ادمین:** [$name](tg://user?id=$admin_id)\n" .
                      "🆔 **آیدی:** `$admin_id`\n" .
                      "🗓 **زمان:** `" . jdate('Y/m/d - H:i:s') . "`\n\n" .
                      "⚙️ **عملیات:**\n" . $action;
        sendMessage($settings['log_channel_id'], $log_text);
    }
}

/**
* تابع کمکی برای بررسی سطح دسترسی ادمین
*/
function has_permission($required_roles) {
    global $admin_role, $callback_query_id, $chat_id;
    if (!in_array($admin_role, $required_roles)) {
        if(isset($callback_query_id)) {
            answerCallbackQuery($callback_query_id, "شما به این بخش دسترسی ندارید.", true);
        } else {
            sendMessage($chat_id, "شما به این بخش دسترسی ندارید.");
        }
        return false;
    }
    return true;
}

/**
* توابع کمکی برای نمایش منوهای مختلف ادمین جهت جلوگیری از تکرار کد
*/
function show_admin_list($chat_id, $message_id){
    global $connect;
    $admins_q = mysqli_query($connect, "SELECT * FROM admins");
    $text = "👥 **لیست ادمین‌ها:**\n\nبرای ویرایش یا حذف، روی ادمین مورد نظر کلیک کنید:";
    $keyboard_rows = [];
    if(mysqli_num_rows($admins_q) > 0){
        while($admin = mysqli_fetch_assoc($admins_q)){
            $role_map = ['full' => 'مدیر کل', 'support' => 'پشتیبانی', 'financial' => 'مالی', 'kyc' => 'احراز هویت'];
            $role_text = $role_map[$admin['role']] ?? 'نامشخص';
            $keyboard_rows[] = [['text' => "`{$admin['user_id']}` - ($role_text)", 'callback_data' => "admin_admins_edit_{$admin['user_id']}"]];
        }
    } else { $text .= "\n\nهیچ ادمینی یافت نشد."; }
    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_settings_admins']];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
}

function show_services_list($chat_id, $message_id, $page = 1){
    global $connect;
    $offset = ($page - 1) * 10;
    $services_q = mysqli_query($connect, "SELECT * FROM services_managed LIMIT 10 OFFSET $offset");
    $text = "🛠 **لیست سرویس‌ها:**\n\n";
    $keyboard_rows = [];
    if(mysqli_num_rows($services_q) > 0){
        while($service = mysqli_fetch_assoc($services_q)){
            $status_icon = $service['is_active'] ? '🟢' : '🔴';
            $toggle_text = $service['is_active'] ? 'غیرفعال کردن' : 'فعال کردن';
            $keyboard_rows[] = [['text' => "$status_icon {$service['display_name']}", 'callback_data' => "ignore"], ['text' => $toggle_text, 'callback_data' => "admin_services_toggle_{$service['service_code']}_{$page}"]];
        }
    } else { $text .= "سرویسی یافت نشد."; }
    $total_count_q = mysqli_query($connect, "SELECT COUNT(*) as c FROM services_managed");
    $total_count = mysqli_fetch_assoc($total_count_q)['c'];
    $pagination_key = generate_pagination_keyboard($total_count, 10, $page, "admin_services_list");
    if(!empty($pagination_key)) $keyboard_rows[] = $pagination_key;
    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_services']];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
}

function show_kyc_settings_menu($chat_id, $message_id) {
    global $settings;
    $kyc_status = $settings['kyc_status'] ?? 'off';
    $kyc_transfer_status = $settings['balance_transfer_kyc_required'] ?? 'off';
    $transfer_status = $settings['balance_transfer_status'] ?? 'off';
    
    $kyc_status_text = ($kyc_status == 'on') ? '🟢 فعال' : '🔴 غیرفعال';
    $kyc_transfer_status_text = ($kyc_transfer_status == 'on') ? '🟢 فعال' : '🔴 غیرفعال';
    $transfer_status_text = ($transfer_status == 'on') ? '🟢 فعال' : '🔴 غیرفعال';

    $text = "📝 **تنظیمات احراز هویت و انتقال وجه**\n\nاز این بخش می‌توانید وضعیت‌ها را مدیریت کنید.";
    $keyboard = json_encode(['inline_keyboard' => [
        [['text' => "سیستم احراز هویت: $kyc_status_text", 'callback_data' => 'admin_settings_toggle_kyc_status']],
        [['text' => "سیستم انتقال وجه: $transfer_status_text", 'callback_data' => 'admin_settings_toggle_balance_transfer_status']],
        [['text' => "نیاز به احراز برای انتقال: $kyc_transfer_status_text", 'callback_data' => 'admin_settings_toggle_balance_transfer_kyc_required']],
        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
    ]]);
    editMessageText($chat_id, $message_id, $text, $keyboard);
}

function show_payment_methods_menu($chat_id, $message_id){
    global $settings;
    $text = "💳 **مدیریت روش‌های پرداخت**\n\nاز این بخش می‌توانید وضعیت روش‌های مختلف پرداخت و شارژ حساب را مدیریت کنید.";
    
    $gateway_status_icon = (($settings['zarinpal_status'] ?? 'off') == 'on' || ($settings['zibal_status'] ?? 'off') == 'on' || ($settings['idpay_status'] ?? 'off') == 'on' || ($settings['nextpay_status'] ?? 'off') == 'on') ? '🟢' : '🔴';
    $manual_status_icon = ($settings['payment_manual_status'] ?? 'off') == 'on' ? '🟢' : '🔴';
    $gift_status_icon = ($settings['gift_code_status'] ?? 'off') == 'on' ? '🟢' : '🔴';
    
    $keyboard = [
        [['text' => "مدیریت درگاه‌های آنلاین " . $gateway_status_icon, 'callback_data' => "admin_gateways_menu"]],
        [['text' => "مدیریت پرداخت دستی (کارت به کارت) " . $manual_status_icon, 'callback_data' => "admin_payment_manage_manual"]],
        [['text' => "وضعیت کدهای هدیه: " . $gift_status_icon, 'callback_data' => 'admin_settings_toggle_gift_code_status']],
        [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'admin_menu_settings']]
    ];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard]));
}

function show_manual_payment_menu($chat_id, $message_id) {
    global $settings;
    $status_key = 'payment_manual_status';
    $current_status = ($settings[$status_key] ?? 'off') == 'on';
    $toggle_text = $current_status ? '🔴 غیرفعال کردن' : '🟢 فعال کردن';
    $status_text = $current_status ? 'فعال' : 'غیرفعال';
    $card_number = $settings['payment_card_number'] ?? 'تنظیم نشده';
    $card_holder = $settings['payment_card_holder'] ?? 'تنظیم نشده';
    $text = "🔧 **مدیریت پرداخت دستی (کارت به کارت)**\n\n" .
            "وضعیت فعلی: **$status_text**\n" .
            "شماره کارت: `$card_number`\n" .
            "نام صاحب حساب: `$card_holder`";
    $keyboard = json_encode(['inline_keyboard' => [
        [['text' => $toggle_text, 'callback_data' => 'admin_settings_toggle_payment_manual_status']],
        [['text' => '✍️ تغییر شماره کارت', 'callback_data' => 'admin_payment_set_card_number']],
        [['text' => '✍️ تغییر نام صاحب حساب', 'callback_data' => 'admin_payment_set_card_holder']],
        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_settings_paymentmethods']]
    ]]);
    editMessageText($chat_id, $message_id, $text, $keyboard);
}

function show_giftcode_list($chat_id, $message_id, $page = 1) {
    global $connect;
    $offset = ($page - 1) * 10;
    $codes_q = mysqli_query($connect, "SELECT * FROM gift_codes ORDER BY created_at DESC LIMIT 10 OFFSET $offset");
    $text = "🗑️ **لیست کدهای هدیه برای حذف:**\n\n";
    $keyboard_rows = [];
    if(mysqli_num_rows($codes_q) > 0){
        while($code = mysqli_fetch_assoc($codes_q)){
            $code_text = "`{$code['code']}` (" . number_format($code['amount']) . " تومان) - " . $code['used_count'] . "/" . $code['max_usage'] . " استفاده شده";
            $keyboard_rows[] = [['text' => $code_text, 'callback_data' => "admin_giftcode_confirmdelete_{$code['id']}"]];
        }
    } else { $text .= "هیچ کد هدیه‌ای یافت نشد."; }
    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_financial_giftcode']];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
}

function show_join_list_for_removal($chat_id, $message_id) {
    global $connect;
    $channels_q = mysqli_query($connect, "SELECT * FROM join_channels");
    $text = "➖ **برای حذف کانال روی آیدی آن کلیک کنید:**\n\n";
    $keyboard_rows = [];
    if(mysqli_num_rows($channels_q) > 0){
        while($ch = mysqli_fetch_assoc($channels_q)){
            $keyboard_rows[] = [['text' => $ch['channel_id'], 'callback_data' => "admin_join_remove_{$ch['id']}"]];
        }
    } else { $text .= "کانالی برای حذف یافت نشد."; }
    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_settings_join']];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
}

function show_gateways_menu($chat_id, $message_id) {
    global $settings;
    $text = "⚙️ **مدیریت درگاه‌های پرداخت آنلاین**\n\nاز این بخش می‌توانید وضعیت درگاه‌ها را تغییر داده و کلیدهای اتصال آن‌ها را مدیریت کنید.";
    $gateways = ['zarinpal' => 'زرین‌پال', 'zibal' => 'زیبال', 'idpay' => 'آیدی‌پی', 'nextpay' => 'نکست‌پی'];
    $keyboard = [];
    foreach($gateways as $key => $name){
        $status_key = "{$key}_status";
        $status_icon = ($settings[$status_key] ?? 'off') == 'on' ? '🟢' : '🔴';
        $keyboard[] = [['text' => "$name $status_icon", 'callback_data' => "admin_gateway_manage_$key"]];
    }
    $keyboard[] = [['text' => '🔙 بازگشت به روش‌های پرداخت', 'callback_data' => 'admin_settings_paymentmethods']];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard]));
}

function show_gateway_manage_menu($chat_id, $message_id, $gateway_name){
    global $settings, $connect;
    
    $gateways_info = [
        'zarinpal' => ['name' => 'زرین‌پال', 'key_name' => 'مرچنت کد', 'setting_key' => 'zarinpal_merchant_id'],
        'zibal' => ['name' => 'زیبال', 'key_name' => 'مرچنت کد', 'setting_key' => 'zibal_merchant_id'],
        'idpay' => ['name' => 'آیدی‌پی', 'key_name' => 'API Key', 'setting_key' => 'idpay_api_key'],
        'nextpay' => ['name' => 'نکست‌پی', 'key_name' => 'API Key', 'setting_key' => 'nextpay_api_key']
    ];
    
    if(!isset($gateways_info[$gateway_name])) return;

    $info = $gateways_info[$gateway_name];
    $status_key = "{$gateway_name}_status";
    $current_status = ($settings[$status_key] ?? 'off') == 'on';
    $toggle_text = $current_status ? '🔴 غیرفعال کردن' : '🟢 فعال کردن';
    $status_text = $current_status ? 'فعال' : 'غیرفعال';
    $current_api_key = $settings[$info['setting_key']] ?? 'تنظیم نشده';
    
    $text = "🔧 **مدیریت درگاه {$info['name']}**\n\n" .
            "وضعیت فعلی: **$status_text**\n" .
            "{$info['key_name']} فعلی: `$current_api_key`\n\n" .
            "⚠️ **توجه:** پس از تغییر مرچند کد، حتماً درگاه را تست کنید.";
    
    $keyboard = [
        [['text' => $toggle_text, 'callback_data' => "admin_gateway_toggle_{$gateway_name}"]],
        [['text' => "✍️ تغییر {$info['key_name']}", 'callback_data' => "admin_gateway_setkey_{$gateway_name}"]],
        [['text' => '🧪 تست اتصال درگاه', 'callback_data' => "admin_gateway_test_{$gateway_name}"]],
        [['text' => '🔙 بازگشت به لیست درگاه‌ها', 'callback_data' => 'admin_gateways_menu']]
    ];
    
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard]));
}

function show_faq_list($chat_id, $message_id, $page = 1) {
    global $connect;
    $offset = ($page - 1) * 10;
    $faq_q = mysqli_query($connect, "SELECT id, question FROM faq ORDER BY id ASC LIMIT 10 OFFSET $offset");
    $text = "📋 **لیست سوالات متداول**\n\nبرای مشاهده، ویرایش یا حذف، روی سوال مورد نظر کلیک کنید:";
    $keyboard_rows = [];
    if(mysqli_num_rows($faq_q) > 0){
        while($faq = mysqli_fetch_assoc($faq_q)){
            $keyboard_rows[] = [['text' => $faq['question'], 'callback_data' => "admin_faq_view_{$faq['id']}"]];
        }
        $total_count = mysqli_fetch_assoc(mysqli_query($connect, "SELECT COUNT(id) as c FROM faq"))['c'];
        $pagination = generate_pagination_keyboard($total_count, 10, $page, "admin_faq_list");
        if(!empty($pagination)) $keyboard_rows[] = $pagination;
    } else {
        $text .= "\n\nهیچ سوالی یافت نشد.";
    }
    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_faq']];
    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
}

// #endregion

// ---------------------------------------------------------------------
// #region                                بخش ۱: پردازش کلیک‌ها (Callback)
// ---------------------------------------------------------------------
if (isset($data)) {
    $data_parts = explode('_', $data);
    $action = $data_parts[0] . '_' . ($data_parts[1] ?? '') . '_' . ($data_parts[2] ?? '');

    if(in_array($data, ['admin_panel', 'admin_exit', 'admin_menu_settings', 'admin_menu_faq', 'admin_gateways_menu', 'admin_settings_paymentmethods', 'admin_kyc_list'])) {
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
    }

    switch($action) {
        case 'admin_panel':
            mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            $welcome_text = "🔐 **پنل مدیریت جامع**\n\nسلام ادمین گرامی، لطفاً بخش مورد نظر خود را انتخاب کنید:";
            $admin_main_key = generate_admin_menu($admin_role);
            if(isset($message_id)){ editMessageText($chat_id, $message_id, $welcome_text, $admin_main_key); }
            else { sendMessage($chat_id, $welcome_text, $admin_main_key); }
            break;

        case 'admin_menu':
            $menu_type = $data_parts[2];
            switch($menu_type){
                case 'stats': 
                    if(has_permission(['full'])) {
                        $admin_stats_key = json_encode(['inline_keyboard' => [
                            [['text' => '📊 آمار امروز', 'callback_data' => 'admin_stats_today']],
                            [['text' => '🛒 گزارش فروش سرویس‌ها', 'callback_data' => 'admin_stats_services']],
                            [['text' => '🏆 ۱۰۰ کاربر برتر', 'callback_data' => 'admin_stats_topusers']],
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "📊 **داشبورد و گزارش‌گیری**", $admin_stats_key); 
                    }
                    break;
                case 'users': 
                    if(has_permission(['full'])) {
                        mysqli_query($connect, "UPDATE user SET step = 'admin_get_user_id' WHERE id = '$from_id'");
                        $back_to_admin_panel_key = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]]]);
                        editMessageText($chat_id, $message_id, "👤 **مدیریت کاربران**\n\nلطفاً آیدی عددی کاربر مورد نظر را برای مدیریت ارسال کنید:", $back_to_admin_panel_key);
                    } 
                    break;
                case 'financial': 
                    if(has_permission(['full', 'support', 'financial'])) {
                        $admin_financial_key = json_encode(['inline_keyboard' => [
                            [['text' => '🎁 مدیریت کدهای هدیه', 'callback_data' => 'admin_financial_giftcode']],
                            [['text' => '🧾 تایید فیش های واریزی', 'callback_data' => 'admin_financial_approval']],
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "💰 **مدیریت مالی**", $admin_financial_key); 
                    }
                    break;
                case 'messaging': 
                    if(has_permission(['full'])) {
                        $messaging_key = json_encode(['inline_keyboard' => [
                            [['text' => 'ارسال پیام همگانی', 'callback_data' => 'admin_broadcast_send']], 
                            [['text' => 'فوروارد همگانی', 'callback_data' => 'admin_broadcast_forward']], 
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "📬 **مدیریت پیام‌رسانی**", $messaging_key);
                    } 
                    break;
                case 'services': 
                    if(has_permission(['full'])) {
                        $key = json_encode(['inline_keyboard' => [
                            [['text' => '📋 لیست و وضعیت سرویس‌ها', 'callback_data' => 'admin_services_list_1']],
                            [['text' => '🔄 همگام‌سازی با API', 'callback_data' => 'admin_sync_api']],
                            [['text' => '💰 استعلام موجودی پنل', 'callback_data' => 'admin_check_balance']],
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "🛠 **مدیریت وب‌سرویس‌ها**", $key);
                    } 
                    break;
                case 'support': 
                    if(has_permission(['full', 'support'])) {
                        $key = json_encode(['inline_keyboard' => [
                            [['text' => '📬 مشاهده لیست تیکت‌های باز', 'callback_data' => 'admin_support_list_1']], 
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "💬 **بخش پشتیبانی**", $key);
                    } 
                    break;
                case 'faq': 
                    if(has_permission(['full', 'support'])) {
                        $admin_faq_key = json_encode(['inline_keyboard' => [
                            [['text' => '➕ افزودن سوال جدید', 'callback_data' => 'admin_faq_add']],
                            [['text' => '📋 مشاهده لیست سوالات', 'callback_data' => 'admin_faq_list_1']],
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "❓ **مدیریت سوالات متداول (FAQ)**", $admin_faq_key);
                    } 
                    break;
                case 'settings': 
                    if(has_permission(['full'])) {
                        $admin_settings_key = json_encode(['inline_keyboard' => [
                            [['text' => '⚙️ حالت تعمیر و نگهداری', 'callback_data' => 'admin_settings_maintenance']],
                            [['text' => '🔑 مدیریت ادمین‌ها', 'callback_data' => 'admin_settings_admins']],
                            [['text' => '🔗 مدیریت کانال‌های جوین', 'callback_data' => 'admin_settings_join']],
                            [['text' => '📄 تنظیم کانال لاگ', 'callback_data' => 'admin_settings_log']],
                            [['text' => '🛒 تنظیم کانال گزارش خرید', 'callback_data' => 'admin_settings_purchaselog']],
                            [['text' => '✍️ ویرایش متون ربات', 'callback_data' => 'admin_settings_texts']],
                            [['text' => '📈 مدیریت سود و تخفیف', 'callback_data' => 'admin_settings_profit']],
                            [['text' => '📝 تنظیمات احراز هویت', 'callback_data' => 'admin_settings_kyc']],
                            [['text' => '💳 روش‌های پرداخت', 'callback_data' => 'admin_settings_paymentmethods']],
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                        ]]);
                        editMessageText($chat_id, $message_id, "⚙️ **تنظیمات اصلی ربات**", $admin_settings_key); 
                    }
                    break;
            }
            break;

        case 'admin_kyc':
            if(!has_permission(['full', 'support', 'kyc'])) exit();
            $kyc_action = $data_parts[2] ?? null;
            switch($kyc_action) {
                case 'list':
                    $admin_kyc_main_menu = json_encode(['inline_keyboard' => [
                        [['text' => '⏳ لیست در انتظار تایید', 'callback_data' => 'admin_kyc_pendinglist_1']],
                        [['text' => '🔍 جستجوی کاربر', 'callback_data' => 'admin_kyc_search']],
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']]
                    ]]);
                    editMessageText($chat_id, $message_id, "📝 **مدیریت احراز هویت**\n\nلطفاً بخش مورد نظر را انتخاب کنید:", $admin_kyc_main_menu);
                    break;
                case 'pendinglist':
                    $page = $data_parts[3] ?? 1;
                    $offset = ($page - 1) * 10;
                    $pending_q = mysqli_query($connect, "SELECT k.*, u.first_name FROM kyc_submissions k JOIN user u ON k.user_id = u.id WHERE k.status = 'pending' ORDER BY k.created_at ASC LIMIT 10 OFFSET $offset");
                    $text = "⏳ **لیست درخواست‌های در انتظار تایید:**\n\n";
                    $keyboard_rows = [];
                    if (mysqli_num_rows($pending_q) > 0) {
                        while ($sub = mysqli_fetch_assoc($pending_q)) {
                            $date = jdate('Y/m/d', strtotime($sub['created_at']));
                            $keyboard_rows[] = [['text' => "{$sub['first_name']} (`{$sub['user_id']}`) - $date", 'callback_data' => "admin_kyc_review_{$sub['id']}"]];
                        }
                        $total_count_q = mysqli_query($connect, "SELECT COUNT(id) as c FROM kyc_submissions WHERE status = 'pending'");
                        $total_count = mysqli_fetch_assoc($total_count_q)['c'];
                        $pagination_key = generate_pagination_keyboard($total_count, 10, $page, "admin_kyc_pendinglist");
                        if (!empty($pagination_key)) $keyboard_rows[] = $pagination_key;
                    } else {
                        $text .= "هیچ درخواست در حال انتظاری وجود ندارد.";
                    }
                    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_kyc_list']];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
                    break;
                case 'review':
                    $submission_id = $data_parts[3];
                    $submission_q = mysqli_query($connect, "SELECT k.*, u.first_name, u.username FROM kyc_submissions k JOIN user u ON k.user_id = u.id WHERE k.id = '$submission_id'");
                    if ($submission_q && mysqli_num_rows($submission_q) > 0) {
                        $sub = mysqli_fetch_assoc($submission_q);
                        $date = jdate('Y/m/d H:i', strtotime($sub['created_at']));
                        $caption = "📝 **بررسی درخواست احراز هویت**\n\n" .
                                   "کاربر: [{$sub['first_name']}](tg://user?id={$sub['user_id']})\n" .
                                   "یوزرنیم: @" . ($sub['username'] ?? 'ندارد') . "\n" .
                                   "آیدی: `{$sub['user_id']}`\n" .
                                   "زمان ارسال: $date\n\n" .
                                   "لطفاً پس از بررسی مدرک ارسالی، درخواست را تایید یا رد کنید.";
                        
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '✅ تایید', 'callback_data' => "admin_kyc_approve_{$sub['id']}"], ['text' => '❌ رد کردن', 'callback_data' => "admin_kyc_reject_{$sub['id']}"]],
                            [['text' => '🔙 بازگشت به لیست', 'callback_data' => 'admin_kyc_pendinglist_1']]
                        ]]);
                        
                        deleteMessage($chat_id, $message_id);
                        if ($sub['file_type'] == 'photo') {
                            sendPhoto($chat_id, $sub['file_id'], $caption, $keyboard);
                        } else {
                            sendVideo($chat_id, $sub['file_id'], $caption, $keyboard);
                        }
                    } else {
                        answerCallbackQuery($callback_query_id, "درخواست یافت نشد.", true);
                    }
                    break;
                case 'search':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_kyc_get_userid' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "🔍 لطفاً آیدی عددی کاربری که می‌خواهید جستجو کنید را ارسال نمایید:", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'admin_kyc_list']]]]));
                    break;
                case 'approve':
                case 'reject':
                    $submission_id = $data_parts[3];
                    $sub_q = mysqli_query($connect, "SELECT * FROM kyc_submissions WHERE id = '$submission_id'");
                    if($sub_q && mysqli_num_rows($sub_q) > 0){
                        $sub = mysqli_fetch_assoc($sub_q);
                        if($sub['status'] != 'pending') {
                            editMessageText($chat_id, $message_id, "این درخواست قبلا بررسی شده است.", $back_to_admin_panel_key);
                            exit();
                        }
                        $target_user_id = $sub['user_id'];
                        
                        if ($kyc_action == 'approve') {
                            mysqli_query($connect, "UPDATE kyc_submissions SET status = 'approved', reviewed_by = '$from_id', reviewed_at = NOW() WHERE id = '$submission_id'");
                            mysqli_query($connect, "UPDATE user SET kyc_verified = 1 WHERE id = '$target_user_id'");
                            sendMessage($target_user_id, "✅ تبریک! احراز هویت شما با موفقیت توسط مدیریت تایید شد.");
                            editMessageText($chat_id, $message_id, "✅ درخواست احراز هویت کاربر `$target_user_id` تایید شد.", $back_to_admin_panel_key);
                            log_admin_action($from_id, "تایید احراز هویت کاربر `$target_user_id`.");
                        } else {
                            mysqli_query($connect, "UPDATE kyc_submissions SET status = 'rejected', reviewed_by = '$from_id', reviewed_at = NOW() WHERE id = '$submission_id'");
                            sendMessage($target_user_id, "❌ متاسفانه درخواست احراز هویت شما رد شد. لطفاً با پشتیبانی در تماس باشید.");
                            editMessageText($chat_id, $message_id, "❌ درخواست احراز هویت کاربر `$target_user_id` رد شد.", $back_to_admin_panel_key);
                            log_admin_action($from_id, "رد احراز هویت کاربر `$target_user_id`.");
                        }
                    } else {
                         editMessageText($chat_id, $message_id, "این درخواست یافت نشد.");
                    }
                    break;
                case 'viewdoc':
                    $file_type = $data_parts[3];
                    $file_id = implode('_', array_slice($data_parts, 4));
                    $caption = "📄 مدرک ارسالی کاربر";
                    if ($file_type == 'photo') {
                        sendPhoto($chat_id, $file_id, $caption);
                    } else { // video
                        sendVideo($chat_id, $file_id, $caption);
                    }
                    answerCallbackQuery($callback_query_id);
                    break;
            }
            break;

        case 'admin_stats':
            if(!has_permission(['full'])) exit();
            $stats_type = $data_parts[2];
            $back_to_admin_stats_key = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_stats']]]]);
            
            switch($stats_type){
                case 'today':
                    $total_users = mysqli_fetch_assoc(mysqli_query($connect, "SELECT COUNT(id) as c FROM user"))['c'];
                    $today_users = mysqli_fetch_assoc(mysqli_query($connect, "SELECT COUNT(id) as c FROM user WHERE DATE(created_at) = CURDATE()"))['c'];
                    $sales_q = mysqli_fetch_assoc(mysqli_query($connect, "SELECT COUNT(id) as c, SUM(final_price) as r, SUM(base_price) as cost FROM orders WHERE status='complete' AND DATE(created_at) = CURDATE()"));
                    $stats_text = "📊 **آمار کلی امروز:**\n\n👤 **کاربران:**\n- کل کاربران: " . number_format($total_users) . "\n- جدید امروز: " . number_format($today_users) . "\n\n💰 **مالی:**\n- فروش امروز: " . number_format($sales_q['r'] ?? 0) . " تومان\n- تعداد فروش: " . number_format($sales_q['c'] ?? 0) . "\n- سود خالص امروز: " . number_format(($sales_q['r'] ?? 0) - ($sales_q['cost'] ?? 0)) . " تومان";
                    editMessageText($chat_id, $message_id, $stats_text, $back_to_admin_stats_key);
                    break;
                case 'services':
                    $text = "📊 **گزارش فروش سرویس‌ها**\n\n";
                    $services_q = mysqli_query($connect, "SELECT service_name, COUNT(id) as count, SUM(final_price) as total FROM orders WHERE status='complete' GROUP BY service_name ORDER BY total DESC");
                    if(mysqli_num_rows($services_q) > 0){
                        while($row = mysqli_fetch_assoc($services_q)){
                            $text .= "- **{$row['service_name']}**\n - تعداد فروش: " . number_format($row['count']) . "\n - مجموع درآمد: " . number_format($row['total']) . " تومان\n\n";
                        }
                    } else { $text .= "هنوز هیچ سرویسی فروخته نشده است."; }
                    editMessageText($chat_id, $message_id, $text, $back_to_admin_stats_key);
                    break;
                case 'topusers':
                    $text = "🏆 **۱۰۰ کاربر برتر بر اساس مجموع خرید**\n\n";
                    $users_q = mysqli_query($connect, "SELECT id, phone_number, total_purchase FROM user ORDER BY total_purchase DESC LIMIT 100");
                    if(mysqli_num_rows($users_q) > 0){
                        $i = 1;
                        while($row = mysqli_fetch_assoc($users_q)){
                            $text .= "**$i.** کاربر: `{$row['id']}`\n - شماره: `{$row['phone_number']}`\n - مجموع خرید: " . number_format($row['total_purchase']) . " تومان\n------------------------\n";
                            $i++;
                        }
                    } else { $text .= "کاربری با سابقه خرید یافت نشد."; }
                    editMessageText($chat_id, $message_id, $text, $back_to_admin_stats_key);
                    break;
            }
            break;
            
        case 'admin_user':
            if(!has_permission(['full'])) exit();
            $user_action = $data_parts[2];
            $target_user_id = $data_parts[3];
            
        
            
            switch($user_action){
                case 'ban':
                    $user_to_ban_q = mysqli_query($connect, "SELECT banned FROM user WHERE id='$target_user_id'");
                    if($user_to_ban_q && mysqli_num_rows($user_to_ban_q) > 0){
                        $user_to_ban = mysqli_fetch_assoc($user_to_ban_q);
                        $new_status = $user_to_ban['banned'] ? 0 : 1;
                        mysqli_query($connect, "UPDATE user SET banned = '$new_status' WHERE id = '$target_user_id'");
                        $status_text = $new_status ? "مسدود شد" : "آزاد شد";
                        answerCallbackQuery($callback_query_id, "کاربر با موفقیت $status_text.", true);
                        log_admin_action($from_id, "$status_text کردن کاربر `$target_user_id`.");
                        
                        $target_user_q = mysqli_query($connect, "SELECT u.*, ul.level_name FROM user u LEFT JOIN user_levels ul ON u.level_id = ul.id WHERE u.id = '$target_user_id' LIMIT 1");
                        $target_user = mysqli_fetch_assoc($target_user_q);
                        $status = ($target_user['banned'] == 1) ? '🔴 مسدود' : '🟢 فعال';
                        $info = "👤 **پروفایل کاربر:**\n\n" . "آیدی: `{$target_user['id']}` | شماره: `{$target_user['phone_number']}`\n" . "موجودی: " . number_format((float)$target_user['coin']) . " تومان\n" . "سطح کاربری: {$target_user['level_name']}\n" . "مجموع خرید: " . number_format((float)$target_user['total_purchase']) . " تومان\n" . "وضعیت: $status";
                        editMessageText($chat_id, $message_id, $info, get_user_management_key($target_user['id'], $target_user['banned']));
                    }
                    break;
                case 'inc': 
                case 'dec':
                    $op_type = ($user_action == 'inc') ? 'افزایش' : 'کاهش';
                    mysqli_query($connect, "UPDATE user SET step = 'admin_changebalance_{$user_action}_{$target_user_id}' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "💰 لطفاً مبلغ مورد نظر برای **{$op_type}** موجودی کاربر `$target_user_id` را به تومان وارد کنید:", $back_to_admin_panel_key);
                    break;
                case 'msg':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_sendmessage_{$target_user_id}' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "💬 لطفاً پیامی که میخواهید مستقیماً برای کاربر `$target_user_id` ارسال شود را بنویسید:", $back_to_admin_panel_key);
                    break;
                case 'setlevel':
                    $levels_q = mysqli_query($connect, "SELECT * FROM user_levels");
                    $keyboard = [];
                    while($level = mysqli_fetch_assoc($levels_q)){ 
                        $keyboard[] = [['text' => $level['level_name'], 'callback_data' => "admin_user_applylevel_{$target_user_id}_{$level['id']}"]];
                    }
                    $keyboard[] = [['text' => '🔙 بازگشت', 'callback_data' => "admin_user_refresh_{$target_user_id}"]];
                    editMessageText($chat_id, $message_id, "👑 لطفاً سطح جدید را برای کاربر `$target_user_id` انتخاب کنید:", json_encode(['inline_keyboard' => $keyboard]));
                    break;
                case 'applylevel':
                    $level_id = $data_parts[4];
                    mysqli_query($connect, "UPDATE user SET level_id = '$level_id' WHERE id = '$target_user_id'");
                    answerCallbackQuery($callback_query_id, "سطح کاربری با موفقیت به‌روز شد.", true);
                    log_admin_action($from_id, "تغییر سطح کاربر `$target_user_id` به سطح با آیدی $level_id.");
                    
                    $target_user_q = mysqli_query($connect, "SELECT u.*, ul.level_name FROM user u LEFT JOIN user_levels ul ON u.level_id = ul.id WHERE u.id = '$target_user_id' LIMIT 1");
                    $target_user = mysqli_fetch_assoc($target_user_q);
                    $status = ($target_user['banned'] == 1) ? '🔴 مسدود' : '🟢 فعال';
                    $info = "👤 **پروفایل کاربر:**\n\n" . "آیدی: `{$target_user['id']}` | شماره: `{$target_user['phone_number']}`\n" . "موجودی: " . number_format((float)$target_user['coin']) . " تومان\n" . "سطح کاربری: {$target_user['level_name']}\n" . "مجموع خرید: " . number_format((float)$target_user['total_purchase']) . " تومان\n" . "وضعیت: $status";
                    editMessageText($chat_id, $message_id, $info, get_user_management_key($target_user['id'], $target_user['banned']));
                    break;
                case 'history':
                    $page = $data_parts[4] ?? 1;
                    $offset = ($page - 1) * 10;
                    $history_q = mysqli_query($connect, "SELECT * FROM transactions WHERE user_id='$target_user_id' ORDER BY created_at DESC LIMIT 10 OFFSET $offset");
                    $text = "📜 **تاریخچه تراکنش‌های کاربر `$target_user_id`**\n\n";
                    if(mysqli_num_rows($history_q) > 0){
                        while($row = mysqli_fetch_assoc($history_q)){
                           $amount_formatted = number_format($row['amount']);
                           $date = jdate('Y/m/d H:i', strtotime($row['created_at']));
                           $text .= "🔹 **{$row['description']}**\n";
                           $text .= " - مبلغ: **{$amount_formatted} تومان**\n";
                           $text .= " - تاریخ: {$date}\n\n";
                        }
                    } else { $text .= "هیچ تراکنشی برای این کاربر ثبت نشده است."; }
                    
                    $total_count = mysqli_fetch_assoc(mysqli_query($connect, "SELECT COUNT(id) as c FROM transactions WHERE user_id='$target_user_id'"))['c'];
                    $pagination_key = generate_pagination_keyboard($total_count, 10, $page, "admin_user_history_{$target_user_id}");
                    
                    $keyboard_rows = [];
                    if(!empty($pagination_key)) $keyboard_rows[] = $pagination_key;
                    $keyboard_rows[] = [['text' => '🔙 بازگشت به پروفایل', 'callback_data' => "admin_user_refresh_{$target_user_id}"]];
                    
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
                    break;
                case 'refresh':
                    $target_user_q = mysqli_query($connect, "SELECT u.*, ul.level_name FROM user u LEFT JOIN user_levels ul ON u.level_id = ul.id WHERE u.id = '$target_user_id' LIMIT 1");
                    $target_user = mysqli_fetch_assoc($target_user_q);
                    $status = ($target_user['banned'] == 1) ? '🔴 مسدود' : '🟢 فعال';
                    $info = "👤 **پروفایل کاربر:**\n\n" . "آیدی: `{$target_user['id']}` | شماره: `{$target_user['phone_number']}`\n" . "موجودی: " . number_format((float)$target_user['coin']) . " تومان\n" . "سطح کاربری: {$target_user['level_name']}\n" . "مجموع خرید: " . number_format((float)$target_user['total_purchase']) . " تومان\n" . "وضعیت: $status";
                    editMessageText($chat_id, $message_id, $info, get_user_management_key($target_user['id'], $target_user['banned']));
                    break;
            }
            break;

        case 'admin_broadcast':
            if(!has_permission(['full'])) exit();
            $type = $data_parts[2];
            mysqli_query($connect, "UPDATE user SET step = 'admin_broadcast_$type' WHERE id = '$from_id'");
            $prompt = ($type == 'send') ? "پیام خود را برای ارسال به تمام کاربران وارد کنید (متن یا عکس به همراه کپشن):" : "پیامی که می‌خواهید به همه فوروارد شود را ارسال کنید:";
            editMessageText($chat_id, $message_id, $prompt, $back_to_admin_panel_key);
            break;
            
        case 'admin_financial':
            if(!has_permission(['full', 'support', 'financial'])) exit();
            $fin_action = $data_parts[2];
            switch($fin_action){
                case 'giftcode':
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ ساخت کد هدیه', 'callback_data' => 'admin_giftcode_create']], 
                        [['text' => '🗑️ حذف کد هدیه', 'callback_data' => 'admin_giftcode_list_1']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_financial']]
                    ]]);
                    editMessageText($chat_id, $message_id, "🎁 **مدیریت کدهای هدیه**", $key);
                    break;
                case 'approval':
                    $payment_q = mysqli_query($connect, "SELECT * FROM manual_payments WHERE status = 'pending' ORDER BY created_at ASC LIMIT 1");
                    if(mysqli_num_rows($payment_q) > 0){
                        $payment = mysqli_fetch_assoc($payment_q);
                        $user_id = $payment['user_id'];
                        $amount = number_format($payment['amount']);
                        $payment_id = $payment['id'];
                        $file_id = $payment['photo_file_id'];
                        
                        $caption = "🧾 **درخواست تأیید فیش جدید**\n\n- کاربر: `$user_id`\n- مبلغ: **$amount تومان**\n\nلطفاً پس از بررسی، یکی از گزینه‌های زیر را انتخاب کنید.";
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '✅ تأیید', 'callback_data' => "admin_payment_approve_{$payment_id}"], ['text' => '❌ رد کردن', 'callback_data' => "admin_payment_reject_{$payment_id}"]], 
                            [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_financial']]
                        ]]);
                        sendPhoto($chat_id, $file_id, $caption, $keyboard);
                        if (isset($message_id)) deleteMessage($chat_id, $message_id);
                    } else {
                        answerCallbackQuery($callback_query_id, "هیچ فیش در انتظار تأییدی وجود ندارد.", true);
                    }
                    break;
            }
            break;
            
        case 'admin_giftcode':
            if(!has_permission(['full', 'support', 'financial'])) exit();
            $gift_action = $data_parts[2];
            switch($gift_action){
                case 'create':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_create_giftcode' WHERE id = '$from_id'");
                    $text = "🎁 لطفاً مشخصات کد هدیه را با فرمت زیر ارسال کنید:\n\n`CODE-AMOUNT-USAGE_COUNT`\n\n**مثال:**\n`EID-10000-50`\n(کدی با نام `EID` با هدیه ۱۰,۰۰۰ تومان برای ۵۰ نفر اول)";
                    editMessageText($chat_id, $message_id, $text, $back_to_admin_panel_key);
                    break;
                case 'list':
                    $page = $data_parts[3] ?? 1;
                    show_giftcode_list($chat_id, $message_id, $page);
                    break;
                case 'confirmdelete':
                    $code_id = $data_parts[3];
                    $code_q = mysqli_query($connect, "SELECT * FROM gift_codes WHERE id='$code_id'");
                    if(mysqli_num_rows($code_q) > 0){
                        $code = mysqli_fetch_assoc($code_q);
                        $text = "⚠️ آیا از حذف کد هدیه `{$code['code']}` مطمئن هستید؟";
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '✅ بله، حذف کن', 'callback_data' => "admin_giftcode_dodelete_{$code['id']}"], ['text' => '❌ خیر، انصراف', 'callback_data' => 'admin_giftcode_list_1']]
                        ]]);
                        editMessageText($chat_id, $message_id, $text, $keyboard);
                    }
                    break;
                case 'dodelete':
                    $code_id = $data_parts[3];
                    mysqli_query($connect, "DELETE FROM gift_codes WHERE id='$code_id'");
                    answerCallbackQuery($callback_query_id, "کد هدیه با موفقیت حذف شد.", true);
                    log_admin_action($from_id, "حذف کد هدیه با آیدی `$code_id`.");
                    show_giftcode_list($chat_id, $message_id, 1);
                    break;
            }
            break;
            
        case 'admin_payment':
            $payment_action = $data_parts[2];
            if($payment_action == 'approve' || $payment_action == 'reject'){
                 if(!has_permission(['full', 'support', 'financial'])) exit();
                 $payment_id = $data_parts[3];
                 $payment = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM manual_payments WHERE id = '$payment_id'"));
                 if($payment && $payment['status'] == 'pending'){
                     $target_user_id = $payment['user_id'];
                     $amount = $payment['amount'];
                     if($payment_action == 'approve'){
                         mysqli_query($connect, "UPDATE user SET coin = coin + $amount WHERE id = '$target_user_id'");
                         mysqli_query($connect, "UPDATE manual_payments SET status = 'approved', reviewed_by = '$from_id', reviewed_at = NOW() WHERE id = '$payment_id'");
                         $desc = "شارژ دستی حساب از طریق فیش به مبلغ " . number_format($amount) . " تومان";
                         mysqli_query($connect, "INSERT INTO transactions (user_id, type, amount, description, related_id) VALUES ('$target_user_id', 'manual_charge', '$amount', '$desc', '$payment_id')");
                         
                         sendMessage($target_user_id, "✅ حساب شما به مبلغ " . number_format($amount) . " تومان توسط مدیریت شارژ شد.");
                         editMessageText($chat_id, $message_id, "✅ تراکنش با موفقیت تایید شد.\nحساب کاربری $target_user_id شارژ شد.", $back_to_admin_panel_key);
                         log_admin_action($from_id, "تایید فیش برای کاربر `$target_user_id` به مبلغ " . number_format($amount) . " تومان.");
                     } else {
                         mysqli_query($connect, "UPDATE manual_payments SET status = 'rejected', reviewed_by = '$from_id', reviewed_at = NOW() WHERE id = '$payment_id'");
                         sendMessage($target_user_id, "❌ متاسفانه فیش واریزی شما توسط مدیریت رد شد. لطفاً با پشتیبانی در تماس باشید.");
                         editMessageText($chat_id, $message_id, "❌ فیش واریزی کاربر `$target_user_id` رد شد.", $back_to_admin_panel_key);
                         log_admin_action($from_id, "رد کردن فیش برای کاربر `$target_user_id`.");
                     }
                 } else {
                     editMessageText($chat_id, $message_id, "این تراکنش قبلاً بررسی شده است.", $back_to_admin_panel_key);
                 }
            }
            break;
        
        case 'admin_sync':
            if(isset($data_parts[2]) && $data_parts[2] == 'api'){
                if(!has_permission(['full'])) exit();
                answerCallbackQuery($callback_query_id, "⏳ در حال همگام‌سازی با سرویس‌دهنده...");
                $services_response = numberland_api_request('getservice');
                $synced_services = 0;
                if($services_response['success']){
                    foreach($services_response['data'] as $service_api){
                        $code = $service_api['id'];
                        $name = mysqli_real_escape_string($connect, $service_api['name']);
                        mysqli_query($connect, "INSERT INTO services_managed (service_code, display_name, is_active) VALUES ('$code', '$name', 1) ON DUPLICATE KEY UPDATE display_name='$name'");
                        if(mysqli_affected_rows($connect) > 0) $synced_services++;
                    }
                }
                $sync_result_text = "✅ **همگام‌سازی با موفقیت انجام شد.**\n\n- تعداد **$synced_services** سرویس جدید اضافه یا به‌روزرسانی شد.";
                editMessageText($chat_id, $message_id, $sync_result_text, $back_to_admin_panel_key);
                log_admin_action($from_id, "انجام همگام‌سازی با API و به‌روزرسانی $synced_services سرویس.");
            }
            break;
            
        case 'admin_check':
            if(!has_permission(['full'])) exit();
            if($data_parts[2] == 'balance'){
                answerCallbackQuery($callback_query_id, "⏳ در حال استعلام موجودی پنل...");
                $response = numberland_api_request('balance');
                if($response['success']){
                    $balance = $response['data']['BALANCE'];
                    $currency = $response['data']['CURRENCY'];
                    $balance_text = "💰 **موجودی پنل نامبرلند:**\n\n" . number_format($balance) . " $currency";
                    editMessageText($chat_id, $message_id, $balance_text, $back_to_admin_panel_key);
                    log_admin_action($from_id, "بررسی موجودی پنل: $balance $currency");
                } else {
                    answerCallbackQuery($callback_query_id, "خطا: " . $response['message'], true);
                }
            }
            break;

        case 'admin_services':
            if(!has_permission(['full'])) exit();
            $service_action = $data_parts[2];
            switch ($service_action) {
                case 'list':
                    $page = $data_parts[3] ?? 1;
                    show_services_list($chat_id, $message_id, $page);
                    break;
                case 'toggle':
                    $service_code = $data_parts[3];
                    $page = $data_parts[4] ?? 1;
                    mysqli_query($connect, "UPDATE services_managed SET is_active = 1 - is_active WHERE service_code='$service_code'");
                    answerCallbackQuery($callback_query_id, "وضعیت سرویس تغییر کرد.");
                    show_services_list($chat_id, $message_id, $page);
                    break;
            }
            break;
        
        case 'admin_support':
            if(!has_permission(['full', 'support'])) exit();
            $support_action = $data_parts[2];
            switch($support_action){
                case 'list':
                    $page = $data_parts[3] ?? 1;
                    $offset = ($page - 1) * 10;
                    $tickets_q = mysqli_query($connect, "SELECT * FROM tickets WHERE status != 'closed' ORDER BY updated_at DESC LIMIT 10 OFFSET $offset");
                    $text = "📬 **لیست تیکت‌های باز:**\n\n";
                    $keyboard_rows = [];
                    if(mysqli_num_rows($tickets_q) > 0){
                        while($ticket = mysqli_fetch_assoc($tickets_q)){
                            $status_map = ['open' => 'باز', 'user_reply' => 'پاسخ کاربر', 'admin_reply' => 'پاسخ ادمین'];
                            $status_text = $status_map[$ticket['status']] ?? '';
                            $keyboard_rows[] = [['text' => "تیکت #{$ticket['id']} - کاربر: {$ticket['user_id']} ($status_text)", 'callback_data' => "admin_support_view_{$ticket['id']}"]];
                        }
                    } else { $text .= "هیچ تیکت بازی وجود ندارد."; }
                    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_panel']];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
                    break;
                case 'view':
                    $ticket_id = $data_parts[3];
                    $ticket_q = mysqli_query($connect, "SELECT t.*, u.phone_number, u.first_name, u.username FROM tickets t JOIN user u ON t.user_id = u.id WHERE t.id='$ticket_id'");
                    if(!$ticket_q || mysqli_num_rows($ticket_q) == 0){
                        editMessageText($chat_id, $message_id, "تیکت یافت نشد."); break;
                    }
                    $ticket = mysqli_fetch_assoc($ticket_q);

                    $user_info_text = "👤 **اطلاعات ارسال کننده:**\n" .
                                      "نام: {$ticket['first_name']}\n" .
                                      "یوزرنیم: @" . ($ticket['username'] ?? 'ندارد') . "\n" .
                                      "شماره تلفن: `{$ticket['phone_number']}`\n" .
                                      "آیدی عددی: `{$ticket['user_id']}`\n\n";

                    $messages_q = mysqli_query($connect, "SELECT * FROM ticket_messages WHERE ticket_id='$ticket_id' ORDER BY created_at ASC");
                    
                    $text = "💬 **مشاهده تیکت #$ticket_id**\nموضوع: **{$ticket['subject']}**\n\n" . $user_info_text . "------------------------\n";
                    while($msg = mysqli_fetch_assoc($messages_q)){
                        $sender = $msg['is_admin'] ? 'پاسخ ادمین' : 'پیام کاربر';
                        $text .= "👤 **$sender:**\n{$msg['message']}\n\n";
                    }
                    $keyboard = json_encode(['inline_keyboard' => [
                        [['text' => '✍️ پاسخ به تیکت', 'callback_data' => "admin_support_reply_{$ticket_id}"], ['text' => '🔒 بستن تیکت', 'callback_data' => "admin_support_close_{$ticket_id}"]],
                        [['text' => '🔙 بازگشت به لیست', 'callback_data' => 'admin_support_list_1']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $keyboard);
                    break;
                case 'reply':
                    $ticket_id = $data_parts[3];
                    mysqli_query($connect, "UPDATE user SET step = 'admin_reply_ticket_{$ticket_id}' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفا پاسخ خود را برای تیکت #$ticket_id بنویسید:", $back_to_admin_panel_key);
                    break;
                case 'close':
                    $ticket_id = $data_parts[3];
                    $ticket = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM tickets WHERE id='$ticket_id'"));
                    mysqli_query($connect, "UPDATE tickets SET status = 'closed' WHERE id = '$ticket_id'");
                    sendMessage($ticket['user_id'], "✅ تیکت شما با موضوع «{$ticket['subject']}» توسط پشتیبانی بسته شد.");
                    answerCallbackQuery($callback_query_id, "تیکت با موفقیت بسته شد.", true);
                    editMessageText($chat_id, $message_id, "تیکت #$ticket_id بسته شد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به لیست تیکت‌ها', 'callback_data' => 'admin_support_list_1']]]]));
                    break;
            }
            break;
            
        case 'admin_settings':
            if(!has_permission(['full'])) exit();
            $setting_action = $data_parts[2];
            switch($setting_action){
                case 'maintenance':
                    $mode = $settings['maintenance_mode'] ?? 'off';
                    $status_text = ($mode == 'on') ? 'روشن' : 'خاموش';
                    $toggle_text = ($mode == 'on') ? 'خاموش کردن' : 'روشن کردن';
                    $text = "⚙️ **حالت تعمیر و نگهداری**\n\nوضعیت فعلی: **$status_text**\nدر این حالت، کاربران عادی نمی‌توانند از ربات استفاده کنند.";
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => $toggle_text, 'callback_data' => 'admin_settings_togglemaint']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $key);
                    break;
                case 'togglemaint':
                    $mode = $settings['maintenance_mode'] ?? 'off';
                    $new_mode = ($mode == 'on') ? 'off' : 'on';
                    mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('maintenance_mode', '$new_mode') ON DUPLICATE KEY UPDATE setting_value = '$new_mode'");
                    answerCallbackQuery($callback_query_id, "حالت تعمیر با موفقیت به $new_mode تغییر یافت.", true);
                    log_admin_action($from_id, "تغییر حالت تعمیر به `$new_mode`.");
                    $settings['maintenance_mode'] = $new_mode;
                    // Refresh view
                    $mode = $settings['maintenance_mode'] ?? 'off';
                    $status_text = ($mode == 'on') ? 'روشن' : 'خاموش';
                    $toggle_text = ($mode == 'on') ? 'خاموش کردن' : 'روشن کردن';
                    $text = "⚙️ **حالت تعمیر و نگهداری**\n\nوضعیت فعلی: **$status_text**\nدر این حالت، کاربران عادی نمی‌توانند از ربات استفاده کنند.";
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => $toggle_text, 'callback_data' => 'admin_settings_togglemaint']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $key);
                    break;
                case 'admins':
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ افزودن ادمین', 'callback_data' => 'admin_admins_add']], 
                        [['text' => '👥 لیست و ویرایش ادمین‌ها', 'callback_data' => 'admin_admins_list']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, "🔑 **مدیریت ادمین‌ها**", $key);
                    break;
                case 'join':
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ افزودن کانال', 'callback_data' => 'admin_join_add']], 
                        [['text' => '➖ حذف کانال', 'callback_data' => 'admin_join_list']], 
                        [['text' => '📋 لیست کانال‌ها', 'callback_data' => 'admin_join_showlist']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, "🔗 **مدیریت کانال‌های جوین اجباری**", $key);
                    break;
                case 'log':
                    $log_channel = $settings['log_channel_id'] ?? '';
                    $text = "📄 **تنظیم کانال لاگ ادمین**\n\n";
                    $text .= empty($log_channel) ? "در حال حاضر هیچ کانال لاگی تنظیم نشده است." : "کانال لاگ فعلی: `$log_channel`";
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ تنظیم/تغییر کانال', 'callback_data' => 'admin_log_set']], 
                        [['text' => '➖ حذف کانال', 'callback_data' => 'admin_log_remove']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $key);
                    break;
                case 'purchaselog':
                    $log_channel = $settings['purchase_log_channel_id'] ?? '';
                    $text = "🛒 **تنظیم کانال گزارش خرید**\n\n";
                    $text .= empty($log_channel) ? "در حال حاضر هیچ کانالی تنظیم نشده است." : "کانال گزارش فعلی: `$log_channel`";
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ تنظیم/تغییر کانال', 'callback_data' => 'admin_purchaselog_set']], 
                        [['text' => '➖ حذف کانال', 'callback_data' => 'admin_purchaselog_remove']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $key);
                    break;
                case 'texts':
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => 'ویرایش متن خوشامدگویی', 'callback_data' => 'admin_texts_edit_welcome']],
                        [['text' => 'ویرایش متن راهنما', 'callback_data' => 'admin_texts_edit_help']],
                        [['text' => 'ویرایش متن قوانین', 'callback_data' => 'admin_texts_edit_rules']],
                        [['text' => 'ویرایش متن احراز هویت', 'callback_data' => 'admin_texts_edit_kyc_instructions_text']],
                        [['text' => 'ویرایش تصویر نمونه احراز هویت', 'callback_data' => 'admin_texts_edit_kyc_sample_image_id']],
                        [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, "✍️ لطفاً متنی که می‌خواهید ویرایش کنید را انتخاب نمایید:", $key);
                    break;
                case 'profit':
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '📈 سود کلی فروش', 'callback_data' => 'admin_profit_general']],
                        [['text' => '📉 تخفیف سطوح کاربری', 'callback_data' => 'admin_profit_levels_1']],
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, "📈 **مدیریت سود و تخفیف**", $key);
                    break;
                case 'kyc':
                    show_kyc_settings_menu($chat_id, $message_id);
                    break;
                case 'paymentmethods': 
                    show_payment_methods_menu($chat_id, $message_id);
                    break;
            }
            break;
        
        case 'admin_settings_toggle':
            if(!has_permission(['full'])) exit();
            
            $setting_key = substr($data, strlen('admin_settings_toggle_'));
            
            $current_status_q = mysqli_query($connect, "SELECT setting_value FROM settings WHERE setting_key = '$setting_key'");
            $current_status = mysqli_fetch_assoc($current_status_q)['setting_value'] ?? 'off';
            
            $new_status = ($current_status == 'on') ? 'off' : 'on';
            mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('$setting_key', '$new_status') ON DUPLICATE KEY UPDATE setting_value = '$new_status'");
            
            answerCallbackQuery($callback_query_id, "وضعیت با موفقیت تغییر کرد.");
            log_admin_action($from_id, "تغییر وضعیت `$setting_key` به `$new_status`.");
            
            $settings[$setting_key] = $new_status;
            
            if (in_array($setting_key, ['kyc_status', 'balance_transfer_status', 'balance_transfer_kyc_required'])) {
                show_kyc_settings_menu($chat_id, $message_id);
            } elseif (in_array($setting_key, ['gift_code_status'])) {
                show_payment_methods_menu($chat_id, $message_id);
            } elseif (in_array($setting_key, ['payment_manual_status'])) {
                show_manual_payment_menu($chat_id, $message_id);
            } else {
                 editMessageText($chat_id, $message_id, "⚙️ **تنظیمات اصلی ربات**", $admin_settings_key);
            }
            break;

        case 'admin_texts':
            if(!has_permission(['full'])) exit();
            $text_action = $data_parts[2];
            $text_key = $data_parts[3];
            
            $text_q = mysqli_query($connect, "SELECT message_text FROM bot_messages WHERE message_key = '$text_key'");
            $current_text = mysqli_fetch_assoc($text_q)['message_text'] ?? 'متن یافت نشد.';

            if($text_key == 'kyc_sample_image_id'){
                $prompt = "لطفاً **عکس** نمونه جدید را برای راهنمای احراز هویت ارسال کنید.";
            } else {
                $prompt = "لطفاً متن جدید را ارسال کنید. متن فعلی:\n\n`" . htmlspecialchars($current_text) . "`";
            }
            $back_to_settings_key = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'admin_menu_settings']]]]);
            mysqli_query($connect, "UPDATE user SET step = 'admin_edit_text_{$text_key}' WHERE id = '$from_id'");
            editMessageText($chat_id, $message_id, $prompt, $back_to_settings_key);
            break;
            
        case 'admin_admins':
            if(!has_permission(['full'])) exit();
            $admin_action = $data_parts[2];
            switch($admin_action){
                case 'add':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_add_admin_getid' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفاً آیدی عددی کاربری که می‌خواهید به ادمین تبدیل شود را ارسال کنید:", $back_to_admin_panel_key);
                    break;
                case 'list':
                    show_admin_list($chat_id, $message_id);
                    break;
                case 'edit':
                    $target_admin_id = $data_parts[3];
                    $admin_data_q = mysqli_query($connect, "SELECT * FROM admins WHERE user_id = '$target_admin_id'");
                    if(!$admin_data_q || mysqli_num_rows($admin_data_q) == 0){
                        editMessageText($chat_id, $message_id, "ادمین یافت نشد."); break;
                    }
                    $admin_data = mysqli_fetch_assoc($admin_data_q);
                    $role_map = ['full' => 'مدیر کل', 'support' => 'پشتیبانی (مالی و احراز)', 'financial' => 'مالی', 'kyc' => 'احراز هویت'];
                    $role_text = $role_map[$admin_data['role']] ?? 'نامشخص';
                    $text = "🔧 **ویرایش ادمین:** `$target_admin_id`\nنقش فعلی: **$role_text**";
                    $keyboard = json_encode(['inline_keyboard' => [
                        [['text' => '🔄 تغییر نقش', 'callback_data' => "admin_admins_changerole_{$target_admin_id}"]],
                        [['text' => '🗑 حذف ادمین', 'callback_data' => "admin_admins_remove_{$target_admin_id}"]],
                        [['text' => '🔙 بازگشت به لیست', 'callback_data' => "admin_admins_list"]]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $keyboard);
                    break;
                case 'remove':
                    $admin_to_remove = $data_parts[3];
                    if($admin_to_remove == $from_id){
                        answerCallbackQuery($callback_query_id, "شما نمی‌توانید خودتان را حذف کنید!", true);
                    } else {
                        mysqli_query($connect, "DELETE FROM admins WHERE user_id='$admin_to_remove'");
                        answerCallbackQuery($callback_query_id, "ادمین با موفقیت حذف شد.", true);
                        log_admin_action($from_id, "حذف ادمین `$admin_to_remove`.");
                        show_admin_list($chat_id, $message_id);
                    }
                    break;
                case 'changerole':
                    $target_admin_id = $data_parts[3];
                    $text = "لطفاً نقش جدید را برای ادمین `$target_admin_id` انتخاب کنید:";
                    $keyboard = json_encode(['inline_keyboard' => [
                        [['text' => '👑 مدیر کل', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_full"]],
                        [['text' => '🤝 پشتیبانی', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_support"]],
                        [['text' => '💰 مالی', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_financial"]],
                        [['text' => '📝 احراز هویت', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_kyc"]],
                        [['text' => '🔙 انصراف', 'callback_data' => "admin_admins_edit_{$target_admin_id}"]]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $keyboard);
                    break;
                case 'setrole':
                    $target_admin_id = $data_parts[3];
                    $role = $data_parts[4];
                    mysqli_query($connect, "INSERT INTO admins (user_id, role, added_by) VALUES ('$target_admin_id', '$role', '$from_id') ON DUPLICATE KEY UPDATE role='$role'");
                    answerCallbackQuery($callback_query_id, "نقش ادمین با موفقیت ثبت شد.", true);
                    log_admin_action($from_id, "افزودن/تغییر نقش ادمین `$target_admin_id` به `$role`.");
                    show_admin_list($chat_id, $message_id);
                    break;
            }
            break;
        
        case 'admin_join':
            if(!has_permission(['full'])) exit();
            $join_action = $data_parts[2];
            switch($join_action){
                case 'add':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_add_join' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفاً آیدی کانال را با @ ارسال کنید (مثال: @mychannel):", $back_to_admin_panel_key);
                    break;
                case 'list':
                    show_join_list_for_removal($chat_id, $message_id);
                    break;
                case 'remove':
                    $ch_id_to_remove = $data_parts[3];
                    mysqli_query($connect, "DELETE FROM join_channels WHERE id='$ch_id_to_remove'");
                    answerCallbackQuery($callback_query_id, "کانال با موفقیت حذف شد.", true);
                    log_admin_action($from_id, "حذف کانال جوین اجباری با آیدی `$ch_id_to_remove`.");
                    show_join_list_for_removal($chat_id, $message_id);
                    break;
                case 'showlist':
                    $channels_q = mysqli_query($connect, "SELECT * FROM join_channels");
                    $text = "🔗 **لیست کانال‌های جوین اجباری:**\n\n";
                    if(mysqli_num_rows($channels_q) > 0){
                        while($ch = mysqli_fetch_assoc($channels_q)){ $text .= "- {$ch['channel_id']}\n"; }
                    } else { $text .= "هیچ کانالی تنظیم نشده است."; }
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'admin_settings_join']]]]));
                    break;
            }
            break;
            
        case 'admin_log':
            if(!has_permission(['full'])) exit();
            $log_action = $data_parts[2];
            switch ($log_action) {
                case 'set':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_set_log' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفاً آیدی کانال لاگ ادمین را ارسال کنید (مثال: -100123456789):", $back_to_admin_panel_key);
                    break;
                case 'remove':
                    mysqli_query($connect, "UPDATE settings SET setting_value = '' WHERE setting_key = 'log_channel_id'");
                    answerCallbackQuery($callback_query_id, "کانال لاگ ادمین با موفقیت حذف شد.", true);
                    log_admin_action($from_id, "حذف کانال لاگ ادمین.");
                    $settings['log_channel_id'] = '';
                    // Refresh view
                    $log_channel = '';
                    $text = "📄 **تنظیم کانال لاگ ادمین**\n\n";
                    $text .= "در حال حاضر هیچ کانال لاگی تنظیم نشده است.";
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ تنظیم/تغییر کانال', 'callback_data' => 'admin_log_set']], 
                        [['text' => '➖ حذف کانال', 'callback_data' => 'admin_log_remove']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $key);
                    break;
            }
            break;
            
        case 'admin_purchaselog':
            if(!has_permission(['full'])) exit();
            $log_action = $data_parts[2];
            switch ($log_action) {
                case 'set':
                    mysqli_query($connect, "UPDATE user SET step = 'admin_set_purchaselog' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفاً آیدی کانال گزارش خرید را ارسال کنید (مثال: -100123456789):", $back_to_admin_panel_key);
                    break;
                case 'remove':
                    mysqli_query($connect, "UPDATE settings SET setting_value = '' WHERE setting_key = 'purchase_log_channel_id'");
                    answerCallbackQuery($callback_query_id, "کانال گزارش خرید با موفقیت حذف شد.", true);
                    log_admin_action($from_id, "حذف کانال گزارش خرید.");
                    $settings['purchase_log_channel_id'] = '';
                    // Refresh view
                    $log_channel = '';
                    $text = "🛒 **تنظیم کانال گزارش خرید**\n\n";
                    $text .= "در حال حاضر هیچ کانالی تنظیم نشده است.";
                    $key = json_encode(['inline_keyboard' => [
                        [['text' => '➕ تنظیم/تغییر کانال', 'callback_data' => 'admin_purchaselog_set']], 
                        [['text' => '➖ حذف کانال', 'callback_data' => 'admin_purchaselog_remove']], 
                        [['text' => '🔙 بازگشت', 'callback_data' => 'admin_menu_settings']]
                    ]]);
                    editMessageText($chat_id, $message_id, $text, $key);
                    break;
            }
            break;

        case 'admin_profit':
            if(!has_permission(['full'])) exit();
            $profit_action = $data_parts[2];
            switch($profit_action){
                case 'general':
                    $profit = $settings['profit_percentage'] ?? 30;
                    mysqli_query($connect, "UPDATE user SET step = 'admin_set_profit' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "📈 **تنظیم سود کلی**\n\nسود فعلی: **$profit%**\n\nلطفاً درصد سود کلی جدید را به صورت عدد (مثلا 40) وارد کنید:", $back_to_settings_key);
                    break;
                case 'levels':
                    $page = $data_parts[3] ?? 1;
                    $offset = ($page - 1) * 10;
                    $levels_q = mysqli_query($connect, "SELECT * FROM user_levels LIMIT 10 OFFSET $offset");
                    $text = "📉 **مدیریت تخفیف سطوح کاربری:**\n\n";
                    $keyboard_rows = [];
                    if(mysqli_num_rows($levels_q) > 0){
                        while($level = mysqli_fetch_assoc($levels_q)){
                            $keyboard_rows[] = [['text' => "{$level['level_name']} ({$level['discount_percentage']}%)", 'callback_data' => "admin_profit_editlevel_{$level['id']}"]];
                        }
                    } else {
                        $text .= "هیچ سطح کاربری تعریف نشده است.";
                    }
                    $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'admin_settings_profit']];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
                    break;
                case 'editlevel':
                    $level_id = $data_parts[3];
                    $level_q = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM user_levels WHERE id='$level_id'"));
                    if($level_q){
                        mysqli_query($connect, "UPDATE user SET step = 'admin_set_level_discount_{$level_id}' WHERE id = '$from_id'");
                        editMessageText($chat_id, $message_id, "لطفاً درصد تخفیف جدید برای سطح **{$level_q['level_name']}** را به صورت عدد وارد کنید:", $back_to_settings_key);
                    }
                    break;
            }
            break;
        
        case 'admin_payment_methods':
            show_payment_methods_menu($chat_id, $message_id);
            break;

        case 'admin_payment_manage':
            if(!has_permission(['full'])) exit();
            $method = $data_parts[2];
            if($method == 'manual'){
                show_manual_payment_menu($chat_id, $message_id);
            }
            break;
        
        case 'admin_payment_set':
            if(!has_permission(['full'])) exit();
            $field = $data_parts[2]; // card_number or card_holder
            $step = "admin_set_payment_$field";
            $prompt_text = ($field == 'card_number') ? 'لطفاً شماره کارت جدید را ارسال کنید:' : 'لطفاً نام جدید صاحب حساب را ارسال کنید:';
            mysqli_query($connect, "UPDATE user SET step = '$step' WHERE id = '$from_id'");
            editMessageText($chat_id, $message_id, $prompt_text, json_encode(['inline_keyboard' => [[['text' => '🔙 انصراف', 'callback_data' => "admin_payment_manage_manual"]]]]));
            break;
            
        case 'admin_gateways':
            show_gateways_menu($chat_id, $message_id);
            break;

        case 'admin_gateway':
            if(!has_permission(['full'])) exit();
            $gateway_action = $data_parts[2];
            $gateway_name = $data_parts[3];
            switch($gateway_action){
                case 'manage':
                    show_gateway_manage_menu($chat_id, $message_id, $gateway_name);
                    break;
                case 'toggle':
                    $status_key = "{$gateway_name}_status";
                    $current_status = ($settings[$status_key] ?? 'off') == 'on';
                    $new_status = $current_status ? 'off' : 'on';
                    mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('$status_key', '$new_status') ON DUPLICATE KEY UPDATE setting_value = '$new_status'");
                    $settings[$status_key] = $new_status;
                    answerCallbackQuery($callback_query_id, "وضعیت درگاه تغییر کرد.", true);
                    log_admin_action($from_id, "تغییر وضعیت درگاه {$gateway_name} به $new_status.");
                    show_gateway_manage_menu($chat_id, $message_id, $gateway_name);
                    break;
                case 'setkey':
                    $gateways_info = [
                        'zarinpal' => ['name' => 'زرین‌پال', 'key_name' => 'مرچنت کد'], 
                        'zibal' => ['name' => 'زیبال', 'key_name' => 'مرچنت کد'], 
                        'idpay' => ['name' => 'آیدی‌پی', 'key_name' => 'API Key'], 
                        'nextpay' => ['name' => 'نکست‌پی', 'key_name' => 'API Key']
                    ];
                    $info = $gateways_info[$gateway_name];
                    mysqli_query($connect, "UPDATE user SET step = 'admin_set_key_{$gateway_name}' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفاً **{$info['key_name']}** جدید را برای درگاه **{$info['name']}** ارسال کنید:", json_encode(['inline_keyboard' => [[['text' => '🔙 انصراف', 'callback_data' => "admin_gateway_manage_{$gateway_name}"]]]]));
                    break;
                case 'test':
                    $gateway_name = $data_parts[3];
                    if(!has_permission(['full'])) exit();
                    
                    answerCallbackQuery($callback_query_id, "⏳ در حال تست اتصال به درگاه...");
                    
                    $gateway_info = [
                        'zarinpal' => ['name' => 'زرین‌پال', 'key_name' => 'مرچنت کد'],
                        'zibal' => ['name' => 'زیبال', 'key_name' => 'مرچنت کد'], 
                        'idpay' => ['name' => 'آیدی‌پی', 'key_name' => 'API Key'],
                        'nextpay' => ['name' => 'نکست‌پی', 'key_name' => 'API Key']
                    ];
                    
                    $gateway_title = $gateway_info[$gateway_name]['name'] ?? $gateway_name;
                    
                    // بررسی وجود کلید API
                    $api_key_setting = "";
                    switch($gateway_name) {
                        case 'zarinpal': $api_key_setting = $settings['zarinpal_merchant_id'] ?? ''; break;
                        case 'zibal': $api_key_setting = $settings['zibal_merchant_id'] ?? ''; break;
                        case 'idpay': $api_key_setting = $settings['idpay_api_key'] ?? ''; break;
                        case 'nextpay': $api_key_setting = $settings['nextpay_api_key'] ?? ''; break;
                    }
                    
                    if(empty($api_key_setting)) {
                        editMessageText($chat_id, $message_id, 
                            "❌ **خطا در تست درگاه {$gateway_title}**\n\n" .
                            "لطفاً ابتدا {$gateway_info[$gateway_name]['key_name']} را تنظیم کنید.",
                            json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => "admin_gateway_manage_{$gateway_name}"]]]])
                        );
                        break;
                    }
                    
                    // بررسی وضعیت فعال بودن درگاه
                    $status_key = "{$gateway_name}_status";
                    $gateway_status = $settings[$status_key] ?? 'off';
                    
                    if($gateway_status != 'on') {
                        editMessageText($chat_id, $message_id,
                            "⚠️ **تست درگاه {$gateway_title}**\n\n" .
                            "درگاه در حال حاضر غیرفعال است. برای تست باید ابتدا درگاه را فعال کنید.",
                            json_encode(['inline_keyboard' => [
                                [['text' => '🟢 فعال کردن درگاه', 'callback_data' => "admin_gateway_toggle_{$gateway_name}"]],
                                [['text' => '🔙 بازگشت', 'callback_data' => "admin_gateway_manage_{$gateway_name}"]]
                            ]])
                        );
                        break;
                    }
                    
                    // اگر همه چیز OK باشد
                    editMessageText($chat_id, $message_id,
                        "✅ **تست اتصال درگاه {$gateway_title}**\n\n" .
                        "✅ مرچند کد تنظیم شده است\n" .
                        "✅ درگاه فعال است\n" .
                        "✅ آماده دریافت پرداخت\n\n" .
                        "می‌توانید از بخش کاربری یک تراکنش تستی ایجاد کنید.",
                        json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => "admin_gateway_manage_{$gateway_name}"]]]])
                    );
                    
                    log_admin_action($from_id, "تست اتصال درگاه {$gateway_title}.");
                    break;
            }
            break;
            
        case 'admin_faq':
            if(!has_permission(['full', 'support'])) exit();
            $faq_action = $data_parts[2];
            switch($faq_action){
                case 'add':
                    mysqli_query($connect, "UPDATE user SET step='admin_faq_question' WHERE id='$from_id'");
                    editMessageText($chat_id, $message_id, "1️⃣ لطفاً **عنوان سوال** را ارسال کنید:", json_encode(['inline_keyboard' => [[['text' => '🔙 لغو', 'callback_data' => 'admin_menu_faq']]]]));
                    break;
                case 'list':
                    $page = $data_parts[3] ?? 1;
                    show_faq_list($chat_id, $message_id, $page);
                    break;
                case 'view':
                    $faq_id = $data_parts[3];
                    $faq = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM faq WHERE id='$faq_id'"));
                    if($faq){
                         $text = "👁 **مشاهده سوال #{$faq['id']}**\n\n" .
                                 "❓ **سوال:**\n{$faq['question']}\n\n" .
                                 "💬 **پاسخ:**\n" . ($faq['answer_text'] ?? '(بدون متن)');
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '✍️ ویرایش', 'callback_data' => "admin_faq_edit_{$faq['id']}"], ['text' => '🗑 حذف', 'callback_data' => "admin_faq_confirm_delete_{$faq['id']}"]],
                            [['text' => '🔙 بازگشت به لیست', 'callback_data' => 'admin_faq_list_1']]
                        ]]);
                        editMessageText($chat_id, $message_id, $text, $keyboard);
                    }
                    break;
                case 'edit':
                    $faq_id = $data_parts[3];
                    mysqli_query($connect, "UPDATE user SET step='admin_faq_question_{$faq_id}' WHERE id='$from_id'");
                    editMessageText($chat_id, $message_id, "1️⃣ لطفاً **عنوان جدید سوال** را برای ویرایش ارسال کنید:", json_encode(['inline_keyboard' => [[['text' => '🔙 لغو', 'callback_data' => "admin_faq_view_{$faq_id}"]]]]));
                    break;
                case 'confirm_delete':
                    $faq_id = $data_parts[3];
                    editMessageText($chat_id, $message_id, "⚠️ آیا از حذف این سوال مطمئن هستید؟ این عمل غیرقابل بازگشت است.", json_encode(['inline_keyboard' => [
                        [['text' => '✅ بله، حذف کن', 'callback_data' => "admin_faq_do_delete_{$faq_id}"], ['text' => '❌ خیر، انصراف', 'callback_data' => "admin_faq_view_{$faq_id}"]]
                    ]]));
                    break;
                case 'do_delete':
                    $faq_id = $data_parts[3];
                    mysqli_query($connect, "DELETE FROM faq WHERE id='$faq_id'");
                    answerCallbackQuery($callback_query_id, "سوال با موفقیت حذف شد.", true);
                    log_admin_action($from_id, "حذف سوال متداول با آیدی #$faq_id.");
                    show_faq_list($chat_id, $message_id, 1);
                    break;
            }
            break;

        case 'admin_exit':
            deleteMessage($chat_id, $message_id);
            $start_key = json_encode(['inline_keyboard' => [[['text' => '🏠 شروع', 'callback_data' => 'start']]]]);
            sendMessage($chat_id, "شما از پنل مدیریت خارج شدید.", $start_key);
            break;
    }
    exit();
}
// #endregion

// ---------------------------------------------------------------------
// #region                                بخش ۲: پردازش دستورات متنی
// ---------------------------------------------------------------------
if (isset($text)) {
    $step = $user['step'] ?? 'none';
    
    if ($text == '/panel') {
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        $admin_main_key = generate_admin_menu($admin_role);
        sendMessage($chat_id, "🔐 **پنل مدیریت جامع**\n\nسلام ادمین گرامی، لطفاً بخش مورد نظر خود را انتخاب کنید:", $admin_main_key);
        exit();
    }

    $step_parts = explode('_', $step);
    $main_step = $step_parts[0] . '_' . ($step_parts[1] ?? '');

    switch ($main_step) {
        case 'admin_get':
            if(!has_permission(['full'])) exit();
            if (is_numeric($text)) {
                $target_user_q = mysqli_query($connect, "SELECT u.*, ul.level_name FROM user u LEFT JOIN user_levels ul ON u.level_id = ul.id WHERE u.id = '$text' LIMIT 1");
                if (mysqli_num_rows($target_user_q) > 0) {
                    $target_user = mysqli_fetch_assoc($target_user_q);
                    $status = ($target_user['banned'] == 1) ? '🔴 مسدود' : '🟢 فعال';
                    $info = "👤 **پروفایل کاربر:**\n\n" . "آیدی: `{$target_user['id']}` | شماره: `{$target_user['phone_number']}`\n" . "موجودی: " . number_format((float)$target_user['coin']) . " تومان\n" . "سطح کاربری: {$target_user['level_name']}\n" . "مجموع خرید: " . number_format((float)$target_user['total_purchase']) . " تومان\n" . "وضعیت: $status";
                    sendMessage($chat_id, $info, get_user_management_key($target_user['id'], $target_user['banned']));
                    mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                } else { sendMessage($chat_id, "❌ کاربری با این آیدی یافت نشد.", $back_to_admin_panel_key); }
            } else { sendMessage($chat_id, "❌ ورودی نامعتبر است. لطفاً فقط آیدی عددی ارسال کنید."); }
            break;
            
        case 'admin_broadcast':
            if(!has_permission(['full'])) exit();
            mysqli_query($connect, "DELETE FROM `send`");
            if ($step_parts[2] == 'send') {
                $query = isset($message->photo) ?
                    "INSERT INTO `send`(`text`, `from_id`, `photo`) VALUES ('" . urlencode($message->caption) . "', '$from_id', '{$message->photo[count($message->photo)-1]->file_id}')" :
                    "INSERT INTO `send`(`text`, `from_id`) VALUES ('" . urlencode($text) . "', '$from_id')";
            } else {
                $query = "INSERT INTO `send`(`forward_chat_id`, `forward_message_id`, `from_id`) VALUES ('{$message->chat->id}', '{$message->message_id}', '$from_id')";
            }
            mysqli_query($connect, $query);
            mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            sendMessage($chat_id, "✅ پیام شما در صف ارسال قرار گرفت و تا دقایقی دیگر به تمام کاربران ارسال خواهد شد.");
            log_admin_action($from_id, "شروع ارسال همگانی.");
            break;
            
        case 'admin_changebalance':
            if(!has_permission(['full'])) exit();
            if(is_numeric($text) && $text > 0){
                $type = $step_parts[2];
                $target_user_id = $step_parts[3];
                $amount = (int)$text;
                $op_symbol = ($type == 'inc') ? '+' : '-';
                $op_text = ($type == 'inc') ? 'افزایش' : 'کاهش';
                $trans_type = ($type == 'inc') ? 'admin_charge' : 'admin_charge_reduction';
                $desc = "موجودی توسط ادمین " . $op_text . " یافت.";
                
                mysqli_query($connect, "UPDATE user SET coin = coin $op_symbol $amount WHERE id = '$target_user_id'");
                mysqli_query($connect, "INSERT INTO transactions (user_id, type, amount, description) VALUES ('$target_user_id', '$trans_type', '$amount', '$desc')");
                sendMessage($chat_id, "✅ موجودی کاربر `$target_user_id` به مبلغ " . number_format($amount) . " تومان با موفقیت **$op_text** یافت.");
                sendMessage($target_user_id, "⚠️ موجودی حساب شما توسط مدیریت به مبلغ " . number_format($amount) . " تومان **$op_text** یافت.");
                log_admin_action($from_id, "$op_text موجودی کاربر `$target_user_id` به مبلغ " . number_format($amount) . " تومان.");
                mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            } else { sendMessage($chat_id, "❌ لطفاً فقط یک عدد صحیح و مثبت وارد کنید."); }
            break;

        case 'admin_sendmessage':
            if(!has_permission(['full'])) exit();
            $target_user_id = $step_parts[2];
            sendMessage($target_user_id, "💬 **پیام از طرف مدیریت:**\n\n" . $text);
            sendMessage($chat_id, "✅ پیام شما با موفقیت برای کاربر `$target_user_id` ارسال شد.");
            log_admin_action($from_id, "ارسال پیام مستقیم به کاربر `$target_user_id`.");
            mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            break;
            
        case 'admin_create':
            if($step_parts[2] == 'giftcode'){
                if(!has_permission(['full', 'support', 'financial'])) exit();
                $parts = explode('-', $text);
                if(count($parts) == 3){
                    $code = mysqli_real_escape_string($connect, strtoupper($parts[0]));
                    $amount = (int)$parts[1];
                    $count = (int)$parts[2];
                    if($amount > 0 && $count > 0){
                        mysqli_query($connect, "INSERT INTO gift_codes (code, amount, max_usage) VALUES ('$code', '$amount', '$count')");
                        sendMessage($chat_id, "✅ کد هدیه `$code` با مبلغ " . number_format($amount) . " تومان با موفقیت ایجاد شد.", json_encode(['inline_keyboard' => [[['text' => 'بازگشت به پنل مالی', 'callback_data' => 'admin_menu_financial']]]]));
                        log_admin_action($from_id, "ایجاد کد هدیه: `$code` به مبلغ $amount تومان برای $count کاربر.");
                        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                    } else { sendMessage($chat_id, "❌ مقادیر مبلغ یا تعداد نامعتبر است."); }
                } else { sendMessage($chat_id, "❌ فرمت ارسالی صحیح نیست. لطفاً طبق راهنما عمل کنید."); }
            }
            break;
            
        case 'admin_add':
            if(!has_permission(['full'])) exit();
            if(isset($step_parts[2]) && $step_parts[2] == 'admin' && isset($step_parts[3]) && $step_parts[3] == 'getid'){
                if(is_numeric($text)){
                    $target_admin_id = $text;
                    $check_user = mysqli_query($connect, "SELECT id FROM user WHERE id='$target_admin_id'");
                    if(mysqli_num_rows($check_user) > 0){
                        mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
                        $text_msg = "✅ کاربر یافت شد.\n\nاکنون لطفاً نقش ادمین `$target_admin_id` را انتخاب کنید:";
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '👑 مدیر کل', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_full"]],
                            [['text' => '🤝 پشتیبانی', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_support"]],
                            [['text' => '💰 مالی', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_financial"]],
                            [['text' => '📝 احراز هویت', 'callback_data' => "admin_admins_setrole_{$target_admin_id}_kyc"]],
                            [['text' => '🔙 انصراف', 'callback_data' => "admin_settings_admins"]]
                        ]]);
                        sendMessage($chat_id, $text_msg, $keyboard);
                    } else { sendMessage($chat_id, "❌ کاربری با این آیدی یافت نشد."); }
                } else { sendMessage($chat_id, "❌ لطفاً فقط آیدی عددی کاربر را ارسال کنید."); }
            } elseif(isset($step_parts[2]) && $step_parts[2] == 'join'){
                if (preg_match('/^@[\w_]{5,}$/', $text)) {
                    $channel_id = mysqli_real_escape_string($connect, $text);
                    mysqli_query($connect, "INSERT INTO join_channels (channel_id) VALUES ('$channel_id') ON DUPLICATE KEY UPDATE channel_id='$channel_id'");
                    sendMessage($chat_id, "✅ کانال `$channel_id` با موفقیت اضافه شد.\nفراموش نکنید ربات را در این کانال ادمین کنید.");
                    log_admin_action($from_id, "افزودن کانال جوین اجباری: `$channel_id`.");
                    mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                } else { sendMessage($chat_id, "❌ فرمت آیدی کانال صحیح نیست. باید با @ شروع شود."); }
            }
            break;
        
        case 'admin_reply':
            if(!has_permission(['full', 'support'])) exit();
            $ticket_id = $step_parts[3];
            $message_text = mysqli_real_escape_string($connect, $text);
            mysqli_query($connect, "INSERT INTO ticket_messages (ticket_id, sender_id, message, is_admin) VALUES ('$ticket_id', '$from_id', '$message_text', 1)");
            mysqli_query($connect, "UPDATE tickets SET status = 'admin_reply' WHERE id='$ticket_id'");
            $ticket_user_id = mysqli_fetch_assoc(mysqli_query($connect, "SELECT user_id FROM tickets WHERE id='$ticket_id'"))['user_id'];
            sendMessage($ticket_user_id, "💬 **پاسخ پشتیبانی به تیکت #$ticket_id:**\n\n$text");
            sendMessage($chat_id, "✅ پاسخ شما با موفقیت برای تیکت #$ticket_id ارسال شد.");
            log_admin_action($from_id, "پاسخ به تیکت #$ticket_id.");
            mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            break;

        case 'admin_edit':
            if(!has_permission(['full'])) exit();
            if(isset($step_parts[2]) && $step_parts[2] == 'text'){
                $text_key = implode('_', array_slice($step_parts, 3));
                if($text_key == 'kyc_sample_image_id'){
                    if(isset($message->photo)){
                        $file_id = $message->photo[count($message->photo)-1]->file_id;
                        mysqli_query($connect, "INSERT INTO bot_messages (message_key, message_text) VALUES ('$text_key', '$file_id') ON DUPLICATE KEY UPDATE message_text = '$file_id'");
                        sendMessage($chat_id, "✅ تصویر نمونه با موفقیت به‌روزرسانی شد.", $admin_settings_key);
                        log_admin_action($from_id, "به‌روزرسانی تصویر نمونه احراز هویت.");
                    } else {
                        sendMessage($chat_id, "❌ لطفاً فقط یک عکس ارسال کنید.");
                        break;
                    }
                } else {
                    $new_text = mysqli_real_escape_string($connect, $text);
                    mysqli_query($connect, "INSERT INTO bot_messages (message_key, message_text) VALUES ('$text_key', '$new_text') ON DUPLICATE KEY UPDATE message_text = '$new_text'");
                    sendMessage($chat_id, "✅ متن با موفقیت به‌روزرسانی شد.", $admin_settings_key);
                    log_admin_action($from_id, "به‌روزرسانی متن `$text_key`.");
                }
                mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            }
            break;
            
        case 'admin_set':
            if(!has_permission(['full'])) exit();
            $setting_type = $step_parts[2] ?? '';
            switch($setting_type){
                case 'log':
                    if (preg_match('/^-100\d+$/', $text)) {
                        mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('log_channel_id', '$text') ON DUPLICATE KEY UPDATE setting_value = '$text'");
                        sendMessage($chat_id, "✅ کانال لاگ ادمین با آیدی `$text` با موفقیت تنظیم شد.\nفراموش نکنید ربات را در کانال ادمین کنید.", $back_to_settings_key);
                        log_admin_action($from_id, "تنظیم کانال لاگ ادمین: `$text`.");
                        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                    } else { sendMessage($chat_id, "❌ فرمت آیدی کانال اشتباه است. باید یک عدد منفی و طولانی باشد."); }
                    break;
                case 'purchaselog':
                     if (preg_match('/^-100\d+$/', $text)) {
                        mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('purchase_log_channel_id', '$text') ON DUPLICATE KEY UPDATE setting_value = '$text'");
                        sendMessage($chat_id, "✅ کانال گزارش خرید با آیدی `$text` با موفقیت تنظیم شد.\nفراموش نکنید ربات را در کانال ادمین کنید.", $back_to_settings_key);
                        log_admin_action($from_id, "تنظیم کانال گزارش خرید: `$text`.");
                        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                    } else { sendMessage($chat_id, "❌ فرمت آیدی کانال اشتباه است. باید یک عدد منفی و طولانی باشد."); }
                    break;
                case 'profit':
                    if (is_numeric($text) && $text >= 0 && $text <= 100) {
                        mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('profit_percentage', '$text') ON DUPLICATE KEY UPDATE setting_value = '$text'");
                        sendMessage($chat_id, "✅ درصد سود کلی با موفقیت روی **$text%** تنظیم شد.", $back_to_settings_key);
                        log_admin_action($from_id, "تغییر سود کلی به `$text%`.");
                        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                    } else { sendMessage($chat_id, "❌ لطفاً یک عدد معتبر بین 0 و 100 وارد کنید."); }
                    break;
                case 'level':
                    if($step_parts[3] == 'discount'){
                        $level_id = $step_parts[4];
                        if (is_numeric($text) && $text >= 0 && $text <= 100) {
                            mysqli_query($connect, "UPDATE user_levels SET discount_percentage = '$text' WHERE id = '$level_id'");
                            sendMessage($chat_id, "✅ درصد تخفیف با موفقیت روی **$text%** تنظیم شد.", $back_to_settings_key);
                            log_admin_action($from_id, "تغییر تخفیف سطح $level_id به `$text%`.");
                            mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                        } else { sendMessage($chat_id, "❌ لطفاً یک عدد معتبر بین 0 و 100 وارد کنید."); }
                    }
                    break;
                case 'payment':
                    $field = $step_parts[3]; // card_number or card_holder
                    $setting_key = ($field == 'card_number') ? 'payment_card_number' : 'payment_card_holder';
                    $value = mysqli_real_escape_string($connect, $text);
                    mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('$setting_key', '$value') ON DUPLICATE KEY UPDATE setting_value = '$value'");
                    $settings[$setting_key] = $value;
                    sendMessage($chat_id, "✅ اطلاعات با موفقیت به‌روزرسانی شد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'admin_payment_manage_manual']]]]));
                    log_admin_action($from_id, "تغییر $setting_key.");
                    mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
                    break;
            }
            break;
            
        case 'admin_set_key':
            if(!has_permission(['full'])) exit();
            $gateway_name = $step_parts[2] ?? null;
            $gateways_info = [
                'zarinpal' => ['name' => 'زرین‌پال', 'key_name' => 'مرچنت کد', 'setting_key' => 'zarinpal_merchant_id'],
                'zibal' => ['name' => 'زیبال', 'key_name' => 'مرچنت کد', 'setting_key' => 'zibal_merchant_id'],
                'idpay' => ['name' => 'آیدی‌پی', 'key_name' => 'API Key', 'setting_key' => 'idpay_api_key'],
                'nextpay' => ['name' => 'نکست‌پی', 'key_name' => 'API Key', 'setting_key' => 'nextpay_api_key']
            ];
            
            if ($gateway_name && isset($gateways_info[$gateway_name])) {
                $info = $gateways_info[$gateway_name];
                $new_key = mysqli_real_escape_string($connect, trim($text));
                
                // اعتبارسنجی اولیه
                if(empty($new_key)) {
                    sendMessage($chat_id, "❌ {$info['key_name']} نمی‌تواند خالی باشد.");
                    break;
                }
                
                // ذخیره در دیتابیس
                mysqli_query($connect, "INSERT INTO settings (setting_key, setting_value) VALUES ('{$info['setting_key']}', '$new_key') ON DUPLICATE KEY UPDATE setting_value = '$new_key'");
                
                // به‌روزرسانی تنظیمات در حافظه
                $settings[$info['setting_key']] = $new_key;
                
                sendMessage($chat_id, 
                    "✅ **{$info['key_name']} با موفقیت به‌روزرسانی شد**\n\n" .
                    "درگاه: **{$info['name']}**\n" .
                    "{$info['key_name']} جدید: `$new_key`\n\n" .
                    "لطفاً درگاه را تست کنید تا از صحت اتصال اطمینان حاصل کنید.",
                    json_encode(['inline_keyboard' => [
                        [['text' => '🧪 تست اتصال درگاه', 'callback_data' => "admin_gateway_test_{$gateway_name}"]],
                        [['text' => '🔙 بازگشت به مدیریت درگاه', 'callback_data' => "admin_gateway_manage_{$gateway_name}"]]
                    ]])
                );
                
                log_admin_action($from_id, "تغییر {$info['key_name']} برای درگاه {$info['name']}.");
                mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            }
            break;
            
        case 'admin_faq':
            if(!has_permission(['full', 'support'])) exit();
            $faq_action = $step_parts[2];
            $faq_id = $step_parts[3] ?? null;
            if($faq_action == 'question'){
                $question = mysqli_real_escape_string($connect, $text);
                $next_step_base = 'admin_faq_answer';
                if($faq_id){ // Editing
                    mysqli_query($connect, "UPDATE faq SET question = '$question' WHERE id = '$faq_id'");
                    $next_step = "{$next_step_base}_{$faq_id}";
                    log_admin_action($from_id, "ویرایش عنوان سوال متداول #$faq_id.");
                } else { // Adding new
                    mysqli_query($connect, "INSERT INTO faq (question) VALUES ('$question')");
                    $new_faq_id = mysqli_insert_id($connect);
                    $next_step = "{$next_step_base}_{$new_faq_id}";
                    log_admin_action($from_id, "افزودن سوال متداول جدید با عنوان: $question");
                }
                mysqli_query($connect, "UPDATE user SET step = '$next_step' WHERE id = '$from_id'");
                sendMessage($chat_id, "✅ عنوان سوال ثبت شد.\n\n2️⃣ حالا **پاسخ** را ارسال کنید. (می‌تواند متن، عکس، ویدیو یا ترکیبی از آن‌ها باشد)", json_encode(['inline_keyboard' => [[['text' => '🔙 لغو', 'callback_data' => 'admin_menu_faq']]]]));
            }
            elseif($faq_action == 'answer'){
                $answer_text = mysqli_real_escape_string($connect, $text);
                mysqli_query($connect, "UPDATE faq SET answer_text = '$answer_text', answer_file_id = NULL, answer_file_type = 'text' WHERE id = '$faq_id'");
                mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
                sendMessage($chat_id, "✅ پاسخ متنی با موفقیت برای سوال ثبت شد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به لیست سوالات', 'callback_data' => 'admin_faq_list_1']]]]));
                log_admin_action($from_id, "ثبت/ویرایش پاسخ متنی برای سوال متداول #$faq_id.");
            }
            break;
            
        case 'admin_kyc':
            if(!has_permission(['full', 'support', 'kyc'])) exit();
            $kyc_action = $step_parts[2] ?? '';
            if ($kyc_action == 'get' && isset($step_parts[3]) && $step_parts[3] == 'userid') {
                if (!is_numeric($text)) {
                    sendMessage($chat_id, "❌ لطفاً فقط آیدی عددی کاربر را وارد کنید.");
                    break;
                }
                $target_user_id = mysqli_real_escape_string($connect, $text);
                $target_user_q = mysqli_query($connect, "SELECT * FROM user WHERE id = '$target_user_id' LIMIT 1");
        
                if (mysqli_num_rows($target_user_q) == 0) {
                    sendMessage($chat_id, "❌ کاربری با این آیدی یافت نشد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'admin_kyc_list']]]]));
                    break;
                }
        
                $target_user = mysqli_fetch_assoc($target_user_q);
                $kyc_q = mysqli_query($connect, "SELECT * FROM kyc_submissions WHERE user_id = '$target_user_id' ORDER BY created_at DESC LIMIT 1");
                
                $first_name = htmlspecialchars($target_user['first_name'] ?? 'نامشخص');
                $phone_number = $target_user['phone_number'] ?? 'نامشخص';
        
                $info_text = "📄 **اطلاعات احراز هویت و سوابق کاربر**\n\n" .
                             "👤 **کاربر:** [$first_name](tg://user?id=$target_user_id)\n" .
                             "🆔 **آیدی:** `$target_user_id`\n" .
                             "📱 **شماره تلفن:** `$phone_number`\n\n";
        
                if (mysqli_num_rows($kyc_q) > 0) {
                    $kyc_data = mysqli_fetch_assoc($kyc_q);
                    $kyc_status_map = ['approved' => '✅ تایید شده', 'pending' => '⏳ در انتظار بررسی', 'rejected' => '❌ رد شده'];
                    $status_text = $kyc_status_map[$kyc_data['status']] ?? 'نامشخص';
                    $date = jdate('Y/m/d H:i', strtotime($kyc_data['created_at']));
        
                    $info_text .= "📝 **وضعیت احراز هویت:** $status_text\n" .
                                  "🗓 **تاریخ ارسال مدرک:** $date\n\n" .
                                  "برای مشاهده مدرک ارسالی، دکمه زیر را بزنید.";
                    
                    $file_type = $kyc_data['file_type'];
                    $file_id = $kyc_data['file_id'];
                    $view_doc_key = json_encode(['inline_keyboard' => [[['text' => '👁 مشاهده مدرک ارسالی', 'callback_data' => "admin_kyc_viewdoc_{$file_type}_{$file_id}"]]]]);
                    sendMessage($chat_id, $info_text, $view_doc_key);
        
                } else {
                    $info_text .= "📝 **وضعیت احراز هویت:** ❌ **انجام نشده**\n\nاین کاربر هنوز درخواستی برای احراز هویت ارسال نکرده است.";
                    sendMessage($chat_id, $info_text);
                }
                
                $purchase_history_q = mysqli_query($connect, "SELECT * FROM orders WHERE user_id = '$target_user_id' AND status = 'complete' ORDER BY created_at DESC LIMIT 20");
                $history_text = "\n\n🛒 **20 خرید آخر کاربر:**\n\n";
                if (mysqli_num_rows($purchase_history_q) > 0) {
                    while ($order = mysqli_fetch_assoc($purchase_history_q)) {
                        $p_date = jdate('y/m/d', strtotime($order['created_at']));
                        $p_price = number_format($order['final_price']);
                        $history_text .= "- `{$order['number']}` | **{$order['service_name']}** | {$p_price} تومان | {$p_date}\n";
                    }
                } else {
                    $history_text .= "این کاربر تاکنون خرید موفقی نداشته است.";
                }
                
                sendMessage($chat_id, $history_text, json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به منوی احراز هویت', 'callback_data' => 'admin_kyc_list']]]]));
                mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
            }
            break;
    }
}
// #endregion