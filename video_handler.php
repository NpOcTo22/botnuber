<?php
//======================================================================
// | VIDEO HANDLER (video_handler.php) - NEW FILE                       |
// | این فایل پیام‌های حاوی ویدیو (مدارک KYC و پاسخ FAQ) را پردازش می‌کند. |
//======================================================================

if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    die('دسترسی مستقیم به این فایل مجاز نیست.');
}

if ($user) {
    $step = $user['step'];
    $step_parts = explode('_', $step);

    // پردازش ویدیو برای احراز هویت
    if ($step == 'submit_kyc') {
        $file_id = $video->file_id;
        $file_type = 'video';
        
        // ایجاد یک رکورد جدید برای بررسی
        mysqli_query($connect, "INSERT INTO kyc_submissions (user_id, file_id, file_type, status) VALUES ('$from_id', '$file_id', '$file_type', 'pending')");
        
        // اطلاع‌رسانی به ادمین‌ها
        $admins_q = mysqli_query($connect, "SELECT user_id FROM admins WHERE role IN ('full', 'support', 'kyc')");
        $notification_text = "📝 یک درخواست احراز هویت جدید (ویدیو) از طرف کاربر `$from_id` ثبت شد.";
        $notification_key = json_encode(['inline_keyboard' => [[['text' => '🔍 بررسی مدارک', 'callback_data' => 'admin_kyc_list']]]]);
        
        while($admin = mysqli_fetch_assoc($admins_q)){
            sendMessage($admin['user_id'], $notification_text, $notification_key);
        }
        
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        sendMessage($chat_id, "✅ ویدیوی شما با موفقیت برای مدیریت ارسال شد. نتیجه بررسی به زودی به شما اطلاع داده خواهد شد.", $start_key);
    }
    // پردازش ویدیو برای پاسخ سوالات متداول توسط ادمین
    elseif ($admin_role && isset($step_parts[0], $step_parts[1], $step_parts[2]) && $step_parts[0] == 'admin' && $step_parts[1] == 'faq' && $step_parts[2] == 'answer') {
        $faq_id = $step_parts[3];
        $file_id = $video->file_id;
        $caption = $message->caption ? mysqli_real_escape_string($connect, $message->caption) : '';

        mysqli_query($connect, "UPDATE faq SET answer_text = '$caption', answer_file_id = '$file_id', answer_file_type = 'video' WHERE id = '$faq_id'");
        
        mysqli_query($connect, "UPDATE user SET step = 'none' WHERE id = '$from_id'");
        sendMessage($chat_id, "✅ پاسخ ویدیویی با موفقیت برای سوال ثبت شد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به لیست سوالات', 'callback_data' => 'admin_faq_list_1']]]]));
        log_admin_action($from_id, "ثبت/ویرایش پاسخ ویدیویی برای سوال متداول با آیدی #$faq_id.");
    }
    else {
        sendMessage($chat_id, "⚠️ ارسال ویدیو در این مرحله مجاز نیست.");
    }
}
?>