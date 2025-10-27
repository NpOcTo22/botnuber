<?php
//======================================================================
// | PHOTO HANDLER (photo_handler.php) - FINAL PROFESSIONAL VERSION     |
// | این فایل پیام‌های حاوی عکس (فیش واریزی و مدارک KYC) را پردازش می‌کند. |
//======================================================================

if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    die('دسترسی مستقیم به این فایل مجاز نیست.');
}

if ($user) {
    $step = $user['step'];
    $step_parts = explode('_', $step);
    
    // پردازش فیش واریزی
    if (strpos($step, 'awaiting_receipt') === 0) {
        $step_parts_val = explode('|', $step);
        $amount = $step_parts_val[1];
        $file_id = $photo[count($photo) - 1]->file_id;

        mysqli_query($connect, "INSERT INTO manual_payments (user_id, amount, photo_file_id, status) VALUES ('$from_id', '$amount', '$file_id', 'pending')");

        $admins_q = mysqli_query($connect, "SELECT user_id FROM admins WHERE role IN ('full', 'support', 'financial')");
        $notification_text = "🧾 یک فیش واریزی جدید در پنل ثبت شد و در انتظار بررسی شماست.";
        $notification_key = json_encode(['inline_keyboard' => [[['text' => '🔍 بررسی فیش‌ها', 'callback_data' => 'admin_financial_approval']]]]);
        
        while($admin = mysqli_fetch_assoc($admins_q)){
            sendMessage($admin['user_id'], $notification_text, $notification_key);
        }
        
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        sendMessage($chat_id, "✅ فیش شما با موفقیت برای مدیریت ارسال شد. لطفاً تا زمان تایید و شارژ حساب خود شکیبا باشید.", $start_key);
    }
    // پردازش مدارک احراز هویت
    elseif ($step == 'submit_kyc') {
        $file_id = $photo[count($photo) - 1]->file_id;
        $file_type = 'photo';

        mysqli_query($connect, "INSERT INTO kyc_submissions (user_id, file_id, file_type, status) VALUES ('$from_id', '$file_id', '$file_type', 'pending')");

        $admins_q = mysqli_query($connect, "SELECT user_id FROM admins WHERE role IN ('full', 'support', 'kyc')");
        $notification_text = "📝 یک درخواست احراز هویت جدید (عکس) از طرف کاربر `$from_id` ثبت شد.";
        $notification_key = json_encode(['inline_keyboard' => [[['text' => '🔍 بررسی مدارک', 'callback_data' => 'admin_kyc_list']]]]);
        
        while($admin = mysqli_fetch_assoc($admins_q)){
            sendMessage($admin['user_id'], $notification_text, $notification_key);
        }
        
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        sendMessage($chat_id, "✅ مدرک شما با موفقیت برای مدیریت ارسال شد. نتیجه بررسی به زودی به شما اطلاع داده خواهد شد.", $start_key);
    }
    // پردازش عکس برای پاسخ سوالات متداول توسط ادمین
    elseif ($admin_role && isset($step_parts[0], $step_parts[1], $step_parts[2]) && $step_parts[0] == 'admin' && $step_parts[1] == 'faq' && $step_parts[2] == 'answer') {
        $faq_id = $step_parts[3];
        $file_id = $photo[count($photo) - 1]->file_id;
        $caption = $message->caption ? mysqli_real_escape_string($connect, $message->caption) : '';

        mysqli_query($connect, "UPDATE faq SET answer_text = '$caption', answer_file_id = '$file_id', answer_file_type = 'photo' WHERE id = '$faq_id'");
        
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        sendMessage($chat_id, "✅ پاسخ تصویری با موفقیت برای سوال ثبت شد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به لیست سوالات', 'callback_data' => 'admin_faq_list_1']]]]));
        log_admin_action($from_id, "ثبت/ویرایش پاسخ تصویری برای سوال متداول با آیدی #$faq_id.");
    } 
    else {
        sendMessage($chat_id, "⚠️ ارسال عکس در این مرحله مجاز نیست.");
    }
}
?>