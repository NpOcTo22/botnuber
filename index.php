<?php

//======================================================================
// | MAIN ROUTER FILE (index.php) - FINAL OPTIMIZED VERSION            |
// | این فایل، مغز متفکر ربات و نقطه ورود تمام درخواست‌های کاربران است.   |
//======================================================================

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('log_errors', '1');

require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/jdf.php';

// -------------------- بخش ۱: دریافت و تحلیل ورودی از تلگرام --------------------

$update = json_decode(file_get_contents('php://input'));
if (!$update) exit();

$message = $update->message ?? null;
$callback_query = $update->callback_query ?? null;
$from_id = $message->from->id ?? $callback_query->from->id ?? null;

if (!$from_id) exit();

$chat_id = $message->chat->id ?? $callback_query->message->chat->id ?? null;
$message_id = $message->message_id ?? $callback_query->message->message_id ?? null;
$name = htmlspecialchars($message->from->first_name ?? $callback_query->from->first_name ?? 'کاربر');
$username = $message->from->username ?? $callback_query->from->username ?? null;
$text = $message->text ?? null;
$data = $callback_query->data ?? null;
$callback_query_id = $callback_query->id ?? null;
$contact = $message->contact ?? null;
$photo = $message->photo ?? null;
$video = $message->video ?? null;

// -------------------- بخش ۲: مدیریت کاربر و دروازه‌های امنیتی --------------------

$user_query = mysqli_query($connect, "SELECT * FROM user WHERE id = '$from_id' LIMIT 1");
$user = mysqli_fetch_assoc($user_query);

$settings_query = mysqli_query($connect, "SELECT * FROM settings");
$settings = [];
while ($row = mysqli_fetch_assoc($settings_query)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$bot_messages_query = mysqli_query($connect, "SELECT * FROM bot_messages");
$bot_messages = [];
while ($row = mysqli_fetch_assoc($bot_messages_query)) {
    $bot_messages[$row['message_key']] = $row['message_text'];
}

$admin_role = null;
$admin_q = mysqli_query($connect, "SELECT role FROM admins WHERE user_id = '$from_id' LIMIT 1");
if ($admin_q && mysqli_num_rows($admin_q) > 0) {
    $admin_role = mysqli_fetch_assoc($admin_q)['role'];
}

// --- دروازه ۱: ثبت‌نام کاربر جدید ---
if (!$user) {
    if ($text && preg_match('/^\/start(?: (ref_(\d+)))?$/', $text, $matches)) {
        $referrer_id = isset($matches[2]) ? "'$matches[2]'" : "NULL";
        mysqli_query($connect, "INSERT INTO user (id, referrer_id) VALUES ('$from_id', $referrer_id)");
        if ($referrer_id != "NULL") {
            sendMessage((int)$matches[2], "🎉 یک نفر با لینک شما وارد ربات شد!");
        }
        $user_query = mysqli_query($connect, "SELECT * FROM user WHERE id = '$from_id' LIMIT 1");
        $user = mysqli_fetch_assoc($user_query);
    } else {
        exit();
    }
}

// --- دروازه ۲: حالت تعمیر ---
if (($settings['maintenance_mode'] ?? 'off') == 'on' && !$admin_role) {
    if($text) sendMessage($from_id, "🔧 ربات در حال حاضر در دست تعمیر و به‌روزرسانی است. لطفاً کمی بعداً مراجعه کنید.");
    exit();
}

// --- دروازه ۳: کاربر مسدود شده ---
if ($user['banned'] == 1) {
    if($text) sendMessage($from_id, "⛔️ شما توسط مدیریت از ربات مسدود شده‌اید و امکان استفاده از آن را ندارید.");
    exit();
}

// --- دروازه ۴: عضویت اجباری ---
if ($data == "joined") {
    if (check_join($from_id)) {
        deleteMessage($chat_id, $message_id);
        sendMessage($chat_id, "✅ عضویت شما تایید شد.\n\n⚠️ مرحله بعد: برای امنیت حساب خود و استفاده از ربات، لطفا با دکمه زیر شماره تلفن خود را تایید نمایید.", $request_contact_key);
    } else {
        answerCallbackQuery($callback_query_id, "❌ شما هنوز در تمام کانال‌ها عضو نشده‌اید!", true);
    }
    exit();
}

if (!check_join($from_id)) {
    $join_keyboard_rows = [];
    $channels_q = mysqli_query($connect, "SELECT channel_id FROM join_channels");
    while($ch = mysqli_fetch_assoc($channels_q)){
        $channel_name = str_replace('@', '', trim($ch['channel_id']));
        $join_keyboard_rows[] = [['text' => "📢 کانال: $channel_name", 'url' => "https://t.me/$channel_name"]];
    }
    $join_keyboard_rows[] = [['text' => '✅ عضو شدم', 'callback_data' => 'joined']];
    $join_keyboard = json_encode(['inline_keyboard' => $join_keyboard_rows]);
    
    sendMessage($from_id, "👋 سلام!\n\n⚠️ برای استفاده از ربات، ابتدا باید در کانال‌های زیر عضو شوید و سپس دکمه «✅ عضو شدم» را بزنید:", $join_keyboard);
    exit();
}

// --- دروازه ۵: تایید شماره تلفن ---
if ($contact) {
    if ($contact->user_id == $from_id) {
        $phone_number = $contact->phone_number;
        mysqli_query($connect, "UPDATE user SET phone_verified = 1, phone_number = '$phone_number' WHERE id = '$from_id'");
        sendMessage($chat_id, "✅ شماره تلفن شما با موفقیت تایید شد. به ربات ما خوش آمدید!", $start_key);
    } else {
        sendMessage($chat_id, "❌ خطا: لطفاً فقط شماره تلفن متعلق به حساب تلگرام خود را ارسال کنید.", $request_contact_key);
    }
    exit();
}

if ($user['phone_verified'] != 1) {
    sendMessage($from_id, "⚠️ برای ادامه، لطفاً با استفاده از دکمه زیر شماره تلفن خود را ارسال و هویت خود را تایید کنید.", $request_contact_key);
    exit();
}

// -------------------- بخش ۳: مسیریابی هوشمند درخواست‌ها --------------------

// --- مسیر ۱: درخواست‌های ادمین (اصلاح شده) ---
if ($admin_role) {
    $is_admin_action = ($data && strpos($data, 'admin_') === 0) || 
                      ($user['step'] && strpos($user['step'], 'admin_') === 0) ||
                      ($text == '/panel');
    
    if ($is_admin_action) {
        require_once 'handlers/admin_handler.php';
        exit();
    }
}

// --- مسیر ۲: درخواست‌های کاربران عادی ---

if ($data) {
    require_once 'handlers/callback_handler.php';
    exit();
}

// NEW: Added video handler routing
if ($video) {
    require_once 'handlers/video_handler.php';
    exit();
}

if ($photo) {
    require_once 'handlers/photo_handler.php';
    exit();
}

if ($text) {
    require_once 'handlers/message_handler.php';
    exit();
}

?>