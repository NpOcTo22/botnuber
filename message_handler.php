<?php
//======================================================================
// | MESSAGE HANDLER (handlers/message_handler.php) - FINAL CORRECTED VERSION |
// | این فایل تمام پیام‌های متنی و دستورات کاربران عادی را پردازش می‌کند.   |
//======================================================================

// جلوگیری از اجرای مستقیم فایل
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    die('دسترسی مستقیم به این فایل مجاز نیست.');
}

// -------------------- بخش ۱: مدیریت دستورات اصلی و منوی کیبورد --------------------

switch ($text) {
    case '/start':
    case '🔙 منو اصلی':
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        sendMessage($chat_id, $bot_messages['welcome'] ?? "به ربات شماره مجازی خوش آمدید!", $start_key);
        break;

    case '🛍 خرید شماره عادی':
        $services_q = mysqli_query($connect, "SELECT * FROM services_managed WHERE is_active = 1");
        $buttons = [];
        $row = [];
        if (mysqli_num_rows($services_q) > 0) {
            while ($service = mysqli_fetch_assoc($services_q)) {
                $service_id_from_db = array_search($service['service_code'], $services2);
                if ($service_id_from_db) {
                    $row[] = ['text' => $service['display_name'], 'callback_data' => "buy_country_{$service_id_from_db}"];
                    if (count($row) == 2) {
                        $buttons[] = $row;
                        $row = [];
                    }
                }
            }
        }
        if (!empty($row)) $buttons[] = $row;
        $buttons[] = [['text' => '❌ انصراف', 'callback_data' => 'cancel_action']];
        sendMessage($chat_id, "1️⃣ لطفاً سرویس مورد نظر برای **خرید شماره عادی** را انتخاب کنید:", json_encode(['inline_keyboard' => $buttons]));
        break;

    case '💎 خرید شماره دائمی':
        sendMessage($chat_id, "💎 **بخش شماره‌های دائمی (گوگل ویس)**\n\nلطفاً یکی از گزینه‌های زیر را انتخاب کنید:", $permanent_numbers_main_menu);
        break;

    case '♻️ استعلام شماره ها':
        $buttons = [];
        $row = [];
        foreach ($services as $name => $id) {
            $row[] = ['text' => $name, 'callback_data' => "check_service_$id"];
            if (count($row) == 2) {
                $buttons[] = $row;
                $row = [];
            }
        }
        if (!empty($row)) $buttons[] = $row;
        $buttons[] = [['text' => '❌ انصراف', 'callback_data' => 'cancel_action']];
        sendMessage($chat_id, "لطفاً سرویسی که می‌خواهید موجودی شماره‌های آن را استعلام کنید، انتخاب نمایید:", json_encode(['inline_keyboard' => $buttons]));
        break;

    case '👤 حساب کاربری':
        $level_q = mysqli_query($connect, "SELECT level_name FROM user_levels WHERE id = '{$user['level_id']}'");
        $level_name = mysqli_fetch_assoc($level_q)['level_name'] ?? 'عادی';
        $bot_username = bot('getMe')['result']['username'];
        $profile_text = "👤 **حساب کاربری شما**\n\n" .
            "▫️ **نام:** " . htmlspecialchars($name) . "\n" .
            "▫️ **شناسه کاربری:** `$from_id`\n" .
            "▫️ **موجودی حساب:** " . number_format((float)$user['coin']) . " تومان\n" .
            "▫️ **سطح کاربری:** $level_name\n" .
            "▫️ **لینک دعوت:** `https://t.me/$bot_username?start=ref_$from_id`";
        sendMessage($chat_id, $profile_text, $start_key);
        break;

    case '➕ افزایش موجودی':
        sendMessage($chat_id, "لطفاً روش افزایش موجودی را انتخاب کنید:", json_encode(['inline_keyboard' => [[['text' => '💳 پرداخت آنلاین', 'callback_data' => 'charge_account']]]]));
        break;

    case '💸 زیرمجموعه‌گیری':
        $ref_count_q = mysqli_query($connect, "SELECT COUNT(id) as c FROM user WHERE referrer_id = '$from_id'");
        $ref_count = mysqli_fetch_assoc($ref_count_q)['c'];
        $bot_username = bot('getMe')['result']['username'];
        $referral_text = "👥 **سیستم زیرمجموعه‌گیری**\n\n" .
            "شما می‌توانید با دعوت دوستان خود به ربات، درآمد کسب کنید.\n\n" .
            "🔗 **لینک دعوت اختصاصی شما:**\n`https://t.me/$bot_username?start=ref_$from_id`\n\n" .
            "▫️ **تعداد زیرمجموعه‌ها:** " . number_format($ref_count) . " نفر\n" .
            "▫️ **کمیسیون خرید:** " . ($settings['referral_percentage'] ?? '0') . "% از هر خرید زیرمجموعه";
        sendMessage($chat_id, $referral_text);
        break;

    case '💳 انتقال موجودی':
        if (($settings['balance_transfer_status'] ?? 'off') != 'on') {
            sendMessage($chat_id, "⛔️ قابلیت انتقال موجودی در حال حاضر غیرفعال است.");
            break;
        }
        if (($settings['balance_transfer_kyc_required'] ?? 'off') == 'on' && $user['kyc_verified'] != 1) {
            sendMessage($chat_id, "⛔️ برای استفاده از قابلیت انتقال وجه، ابتدا باید از طریق منوی پشتیبانی احراز هویت کنید.");
            break;
        }
        mysqli_query($connect, "UPDATE user SET step = 'enter_transfer_target_id' WHERE id = '$from_id'");
        sendMessage($chat_id, "لطفاً شناسه عددی کاربری که می‌خواهید به او موجودی انتقال دهید را وارد کنید:", $back_key);
        break;

    case '☎️ پشتیبانی':
        sendMessage($chat_id, "☎️ به بخش پشتیبانی خوش آمدید.\n\nلطفاً یکی از گزینه‌های زیر را انتخاب کنید:", $support_menu_key);
        break;
        
    case '📂 شماره‌های من':
        sendMessage($chat_id, "کدام دسته از شماره‌های خود را می‌خواهید مشاهده کنید؟", $my_numbers_menu);
        break;

    case '❓ راهنما':
        sendMessage($chat_id, $bot_messages['help'] ?? "به بخش راهنما خوش آمدید.", $start_key);
        break;

    // -------------------- بخش ۲: مدیریت ورودی‌های کاربر (مراحل) --------------------
    default:
        $step = $user['step'];
        if ($step != 'none' && !is_null($step)) {
            $step_parts = explode('|', $step); // FIX: Use a different separator for steps with values
            $step_action = explode('_', $step_parts[0]);

            switch ($step_action[0]) {
                case 'gateway':
                case 'manual':
                    if ($step_action[1] == 'amount' && is_numeric($text) && $text > 0) {
                        $amount = (int)$text;
                        $min_charge = $settings['min_charge_amount'] ?? 1000;
                        if($amount < $min_charge){
                             sendMessage($chat_id, "❌ حداقل مبلغ برای شارژ " . number_format($min_charge) . " تومان است.");
                             break;
                        }
                        
                        if ($step_action[0] == 'gateway') {
                            // FIX: Removed the 'description' column from the INSERT query to prevent the fatal error.
                            mysqli_query($connect, "INSERT INTO orders (user_id, final_price, status) VALUES ('$from_id', '$amount', 'pending_payment')");
                            $order_id = mysqli_insert_id($connect);

                            $gateways = ['zarinpal', 'zibal', 'idpay', 'nextpay'];
                            $gateway_buttons = [];
                            foreach($gateways as $gw){
                                if(($settings["{$gw}_status"] ?? 'off') == 'on'){
                                    $gateway_buttons[] = [['text' => 'پرداخت با ' . ucfirst($gw), 'url' => BOT_URL . "/pay.php?order_id=$order_id&gateway=$gw"]];
                                }
                            }
                            
                            if(empty($gateway_buttons)){
                                sendMessage($chat_id, "⛔️ در حال حاضر هیچ درگاه پرداختی فعال نیست.");
                            } else {
                                $gateway_buttons[] = [['text' => '❌ لغو پرداخت', 'callback_data' => 'cancel_action']];
                                sendMessage($chat_id, "✅ فاکتور شما به مبلغ " . number_format($amount) . " تومان ایجاد شد.\n\nلطفاً یکی از درگاه‌های زیر را برای تکمیل پرداخت انتخاب کنید:", json_encode(['inline_keyboard' => $gateway_buttons]));
                                mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
                            }
                        } else { // manual
                            $card_number = $settings['payment_card_number'] ?? '[تنظیم نشده]';
                            $card_holder = $settings['payment_card_holder'] ?? '[تنظیم نشده]';
                            $manual_text = "لطفاً مبلغ **" . number_format($amount) . " تومان** را به شماره کارت زیر واریز کرده و سپس از رسید خود یک **عکس واضح** ارسال نمایید:\n\n`$card_number`\nبه نام: **$card_holder**";
                            mysqli_query($connect, "UPDATE user SET step='awaiting_receipt|$amount' WHERE id='$from_id'");
                            sendMessage($chat_id, $manual_text, $back_key);
                        }
                    } else {
                        sendMessage($chat_id, "❌ لطفاً مبلغ را به صورت یک عدد صحیح و مثبت (به تومان) وارد کنید.");
                    }
                    break;
                
                case 'enter':
                    if($step_action[1] == 'gift' && $step_action[2] == 'code'){
                        $code = mysqli_real_escape_string($connect, strtoupper($text));
                        $code_q = mysqli_query($connect, "SELECT * FROM gift_codes WHERE code='$code'");
                        if(mysqli_num_rows($code_q) > 0){
                            $code_data = mysqli_fetch_assoc($code_q);
                            if($code_data['used_count'] < $code_data['max_usage']){
                                $check_used = mysqli_query($connect, "SELECT id FROM gift_code_usage WHERE user_id='$from_id' AND code_id='{$code_data['id']}'");
                                if(mysqli_num_rows($check_used) == 0){
                                    $amount = $code_data['amount'];
                                    mysqli_query($connect, "UPDATE user SET coin = coin + $amount WHERE id='$from_id'");
                                    mysqli_query($connect, "UPDATE gift_codes SET used_count = used_count + 1 WHERE id='{$code_data['id']}'");
                                    mysqli_query($connect, "INSERT INTO gift_code_usage (user_id, code_id) VALUES ('$from_id', '{$code_data['id']}')");
                                    sendMessage($chat_id, "✅ تبریک! مبلغ " . number_format($amount) . " تومان به کیف پول شما اضافه شد.", $start_key);
                                    mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
                                } else {
                                    sendMessage($chat_id, "❌ شما قبلاً از این کد هدیه استفاده کرده‌اید.");
                                }
                            } else {
                                sendMessage($chat_id, "❌ ظرفیت استفاده از این کد هدیه به پایان رسیده است.");
                            }
                        } else {
                            sendMessage($chat_id, "❌ کد هدیه وارد شده معتبر نیست.");
                        }
                    }
                    elseif ($step_action[1] == 'transfer') {
                         if ($step_action[2] == 'target' && $step_action[3] == 'id') {
                            if (is_numeric($text) && $text != $from_id) {
                                $target_user_q = mysqli_query($connect, "SELECT id FROM user WHERE id='$text'");
                                if (mysqli_num_rows($target_user_q) > 0) {
                                    mysqli_query($connect, "UPDATE user SET step='enter_transfer_amount|$text' WHERE id='$from_id'");
                                    sendMessage($chat_id, "✅ کاربر یافت شد. اکنون مبلغ مورد نظر برای انتقال را به تومان وارد کنید:", $back_key);
                                } else {
                                    sendMessage($chat_id, "❌ کاربری با این شناسه یافت نشد. لطفاً مجدداً تلاش کنید.");
                                }
                            } else {
                                sendMessage($chat_id, "❌ شناسه عددی نامعتبر است یا شناسه خودتان را وارد کرده‌اید.");
                            }
                        } elseif ($step_action[2] == 'amount') {
                            $target_id = $step_parts[1];
                            if (is_numeric($text) && $text > 0) {
                                $amount = (int)$text;
                                if ($user['coin'] >= $amount) {
                                    mysqli_query($connect, "UPDATE user SET coin = coin - $amount WHERE id = '$from_id'");
                                    mysqli_query($connect, "UPDATE user SET coin = coin + $amount WHERE id = '$target_id'");
                                    
                                    $desc_sender = "انتقال وجه به کاربر $target_id";
                                    $desc_receiver = "دریافت وجه از کاربر $from_id";
                                    mysqli_query($connect, "INSERT INTO transactions (user_id, type, amount, description) VALUES ('$from_id', 'transfer_out', '$amount', '$desc_sender')");
                                    mysqli_query($connect, "INSERT INTO transactions (user_id, type, amount, description) VALUES ('$target_id', 'transfer_in', '$amount', '$desc_receiver')");
                                    
                                    mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
                                    sendMessage($chat_id, "✅ مبلغ " . number_format($amount) . " تومان با موفقیت به کاربر `$target_id` منتقل شد.", $start_key);
                                    sendMessage($target_id, "🎉 شما مبلغ " . number_format($amount) . " تومان از کاربر `$from_id` دریافت کردید.");
                                } else {
                                    sendMessage($chat_id, "❌ موجودی شما برای این انتقال کافی نیست. موجودی فعلی: " . number_format($user['coin']) . " تومان");
                                }
                            } else {
                                sendMessage($chat_id, "❌ لطفاً مبلغ را به صورت یک عدد صحیح و مثبت وارد کنید.");
                            }
                        }
                    }
                    break;
                
                case 'create':
                case 'user':
                    if(strpos($step, 'ticket') !== false){
                         if ($step == 'create_ticket_subject') {
                            $subject = mysqli_real_escape_string($connect, $text);
                            mysqli_query($connect, "UPDATE user SET step='create_ticket_message|$subject' WHERE id='$from_id'");
                            sendMessage($chat_id, "✅ موضوع ثبت شد. اکنون پیام خود را بنویسید:", $back_key);
                        } elseif (strpos($step, 'create_ticket_message') === 0) {
                            $subject = $step_parts[1];
                            $message_text = mysqli_real_escape_string($connect, $text);
                            
                            mysqli_query($connect, "INSERT INTO tickets (user_id, subject, status, updated_at) VALUES ('$from_id', '$subject', 'user_reply', NOW())");
                            $ticket_id = mysqli_insert_id($connect);
                            mysqli_query($connect, "INSERT INTO ticket_messages (ticket_id, sender_id, message, is_admin) VALUES ('$ticket_id', '$from_id', '$message_text', 0)");
                            
                            sendMessage($chat_id, "✅ تیکت شما با موفقیت ثبت و برای پشتیبانی ارسال شد.", $start_key);
                            mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");

                            $admins_q = mysqli_query($connect, "SELECT user_id FROM admins WHERE role IN ('full', 'support')");
                             $notification_text = "📬 یک تیکت جدید از طرف کاربر `$from_id` ثبت شد.";
                             $notification_key = json_encode(['inline_keyboard' => [[['text' => 'مشاهده تیکت', 'callback_data' => "admin_support_view_{$ticket_id}"]]]]);
                             while($admin = mysqli_fetch_assoc($admins_q)){
                                 sendMessage($admin['user_id'], $notification_text, $notification_key);
                             }

                        } elseif(strpos($step, 'user_reply_ticket') === 0){
                            $ticket_id = $step_action[3];
                            $message_text = mysqli_real_escape_string($connect, $text);
                            mysqli_query($connect, "INSERT INTO ticket_messages (ticket_id, sender_id, message, is_admin) VALUES ('$ticket_id', '$from_id', '$message_text', 0)");
                            mysqli_query($connect, "UPDATE tickets SET status = 'user_reply', updated_at = NOW() WHERE id = '$ticket_id'");
                            sendMessage($chat_id, "✅ پاسخ شما با موفقیت ارسال شد.", $start_key);
                             mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");

                             $admins_q = mysqli_query($connect, "SELECT user_id FROM admins WHERE role IN ('full', 'support')");
                             $notification_text = "💬 کاربر `$from_id` به تیکت #$ticket_id پاسخ داد.";
                             $notification_key = json_encode(['inline_keyboard' => [[['text' => 'مشاهده پاسخ', 'callback_data' => "admin_support_view_{$ticket_id}"]]]]);
                             while($admin = mysqli_fetch_assoc($admins_q)){
                                 sendMessage($admin['user_id'], $notification_text, $notification_key);
                             }
                        }
                    }
                    break;
            }
        }
        break;
}