<?php
//======================================================================
// | CALLBACK HANDLER (handlers/callback_handler.php) - FINAL CORRECTED VERSION   |
// | این فایل به تمام کلیک‌های روی دکمه‌های شیشه‌ای پاسخ می‌دهد.        |
//======================================================================

if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) die('دسترسی مستقیم مجاز نیست.');

$data_parts = explode('_', $data);
$action = $data_parts[0];
$items_per_page = 10; 

switch($action) {
    case 'pay':
        $method = $data_parts[1];
        if($method == 'giftcode'){
            mysqli_query($connect, "UPDATE user SET step='enter_gift_code' WHERE id='$from_id'");
            editMessageText($chat_id, $message_id, "🎁 لطفاً کد هدیه خود را وارد کنید:", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'cancel_action']]]]));
            break;
        }

        $step_prefix = ($method == 'gateway') ? 'gateway' : 'manual';
        mysqli_query($connect, "UPDATE user SET step = '{$step_prefix}_amount' WHERE id = '$from_id'");
        editMessageText($chat_id, $message_id, "لطفاً مبلغ مورد نظر برای شارژ را به تومان وارد کنید:", json_encode(['inline_keyboard' => [[['text' => '❌ انصراف', 'callback_data' => 'cancel_action']]]]));
        break;

    case 'charge':
        if($data_parts[1] == 'account'){
            $payment_buttons = [];
            $active_gateways = false;
            if(($settings['zarinpal_status'] ?? 'off') == 'on' || ($settings['zibal_status'] ?? 'off') == 'on' || ($settings['idpay_status'] ?? 'off') == 'on' || ($settings['nextpay_status'] ?? 'off') == 'on'){
                $active_gateways = true;
            }

            if ($active_gateways) {
                $payment_buttons[] = [['text' => '💳 پرداخت آنلاین (درگاه امن)', 'callback_data' => 'pay_gateway']];
            }
            if (($settings['payment_manual_status'] ?? 'off') == 'on') {
                $payment_buttons[] = [['text' => 'واریز دستی (کارت به کارت)', 'callback_data' => 'pay_manual']];
            }
            if (($settings['gift_code_status'] ?? 'off') == 'on') {
                $payment_buttons[] = [['text' => '🎁 استفاده از کد هدیه', 'callback_data' => 'pay_giftcode']];
            }
            
            if (empty($payment_buttons)) {
                editMessageText($chat_id, $message_id, "متاسفانه در حال حاضر روشی برای افزایش موجودی فعال نیست. لطفاً بعداً تلاش کنید.");
            } else {
                editMessageText($chat_id, $message_id, "لطفاً روش افزایش موجودی را انتخاب کنید:", json_encode(['inline_keyboard' => $payment_buttons]));
            }
        }
        break;

    case 'cancel':
        mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
        $sub_action = $data_parts[1] ?? 'action';
        if($sub_action == 'action'){
            deleteMessage($chat_id, $message_id);
            sendMessage($chat_id, "عملیات لغو شد و به منوی اصلی بازگشتید.", $start_key);
        } else { // cancel_ORDERID
            $order_id = $sub_action;
            $order_q = mysqli_query($connect, "SELECT * FROM orders WHERE id = '$order_id' AND user_id = '$from_id' AND status = 'pending'");
            if(mysqli_num_rows($order_q) > 0){
                $order = mysqli_fetch_assoc($order_q);
                answerCallbackQuery($callback_query_id, "⏳ در حال لغو سفارش...");
                $response = numberland_api_request('bannumber', ['id' => $order['request_id']]);
                if($response['success']){
                    mysqli_query($connect, "UPDATE orders SET status = 'cancelled' WHERE id = '$order_id'");
                    editMessageText($chat_id, $message_id, "❌ سفارش شما با موفقیت لغو شد.");
                } else {
                    answerCallbackQuery($callback_query_id, "خطا در لغو: " . $response['message'], true);
                }
            } else {
                editMessageText($chat_id, $message_id, "این سفارش یافت نشد یا دیگر قابل لغو نیست.");
            }
        }
        break;
        
    case 'kyc':
        if($data_parts[1] == 'start'){
            mysqli_query($connect, "UPDATE user SET step='submit_kyc' WHERE id='$from_id'");
            editMessageText($chat_id, $message_id, "✅ لطفاً ویدئو یا تصویر مدارک خود را طبق توضیحات ارسال کنید.");
        }
        break;

    case 'user':
        if($data_parts[1] == 'faq'){
            $faq_action = $data_parts[2];
            switch($faq_action){
                case 'list':
                    $page = $data_parts[3] ?? 1;
                    $offset = ($page - 1) * 8;
                    $faq_q = mysqli_query($connect, "SELECT id, question FROM faq ORDER BY id ASC LIMIT 8 OFFSET $offset");
                    
                    $text = "❓ **سوالات متداول**\n\nلطفاً سوال خود را از لیست زیر انتخاب کنید:";
                    $keyboard_rows = [];
                    if(mysqli_num_rows($faq_q) > 0){
                        while($faq = mysqli_fetch_assoc($faq_q)){
                            $keyboard_rows[] = [['text' => $faq['question'], 'callback_data' => "user_faq_view_{$faq['id']}"]];
                        }
                        $total_count = mysqli_fetch_assoc(mysqli_query($connect, "SELECT COUNT(id) as c FROM faq"))['c'];
                        $pagination = generate_pagination_keyboard($total_count, 8, $page, "user_faq_list");
                        if(!empty($pagination)) $keyboard_rows[] = $pagination;
                    } else {
                        $text = "در حال حاضر هیچ سوالی ثبت نشده است.";
                    }
                    $keyboard_rows[] = [['text' => '🔙 بازگشت به پشتیبانی', 'callback_data' => 'back_to_support_menu']];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
                    break;

                case 'view':
                    $faq_id = $data_parts[3];
                    $faq = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM faq WHERE id = '$faq_id'"));
                    if($faq){
                        deleteMessage($chat_id, $message_id);
                        $keyboard = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به لیست سوالات', 'callback_data' => 'user_faq_list_1']]]]);
                        $answer_text = "❓ **" . $faq['question'] . "**\n\n" . $faq['answer_text'];

                        if($faq['answer_file_type'] == 'photo'){
                            sendPhoto($chat_id, $faq['answer_file_id'], $answer_text, $keyboard);
                        } elseif($faq['answer_file_type'] == 'video'){
                            sendVideo($chat_id, $faq['answer_file_id'], $answer_text, $keyboard);
                        } else {
                            sendMessage($chat_id, $answer_text, $keyboard);
                        }
                    } else {
                        answerCallbackQuery($callback_query_id, "سوال مورد نظر یافت نشد.", true);
                    }
                    break;
            }
        }
        elseif($data_parts[1] == 'ticket'){
            $ticket_action = $data_parts[2];
            switch($ticket_action){
                case 'new':
                    mysqli_query($connect, "UPDATE user SET step='create_ticket_subject' WHERE id='$from_id'");
                    editMessageText($chat_id, $message_id, "💬 **ارسال تیکت جدید**\n\nلطفاً یک **موضوع** کوتاه برای تیکت خود بنویسید (مثال: مشکل در خرید، پیشنهاد، گزارش خطا):", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'cancel_action']]]]));
                    break;
                case 'list':
                    $status_filter = $data_parts[3]; // open or closed
                    $page = $data_parts[4] ?? 1;
                    $offset = ($page - 1) * 8;
                    $status_sql = ($status_filter == 'open') ? "status != 'closed'" : "status = 'closed'";
                    $tickets_q = mysqli_query($connect, "SELECT * FROM tickets WHERE user_id = '$from_id' AND $status_sql ORDER BY updated_at DESC LIMIT 8 OFFSET $offset");
                    
                    $text = "📂 **لیست تیکت‌های شما:**\n\n";
                    $keyboard_rows = [];
                    if(mysqli_num_rows($tickets_q) > 0){
                        while($ticket = mysqli_fetch_assoc($tickets_q)){
                            $status_map = ['open' => ' (باز)', 'user_reply' => ' (در انتظار پاسخ پشتیبانی)', 'admin_reply' => ' (پاسخ داده شده)', 'closed' => ' (بسته شده)'];
                            $status_text = $status_map[$ticket['status']] ?? '';
                            $keyboard_rows[] = [['text' => "#{$ticket['id']}: {$ticket['subject']}$status_text", 'callback_data' => "user_ticket_view_{$ticket['id']}"]];
                        }
                    } else {
                        $text .= ($status_filter == 'open') ? "شما هیچ تیکت بازی ندارید." : "شما هیچ تیکت بسته‌ای ندارید.";
                    }
                    
                    if($status_filter == 'open'){
                        $keyboard_rows[] = [['text' => 'مشاهده تیکت‌های بسته', 'callback_data' => 'user_ticket_list_closed_1']];
                    } else {
                        $keyboard_rows[] = [['text' => 'مشاهده تیکت‌های باز', 'callback_data' => 'user_ticket_list_open_1']];
                    }

                    $keyboard_rows[] = [['text' => '🔙 بازگشت به منو اصلی', 'callback_data' => 'cancel_action']];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
                    break;

                case 'view':
                    $ticket_id = $data_parts[3];
                    $ticket = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM tickets WHERE id='$ticket_id' AND user_id='$from_id'"));
                    if(!$ticket) { editMessageText($chat_id, $message_id, "تیکت یافت نشد."); break; }
                    
                    $messages_q = mysqli_query($connect, "SELECT * FROM ticket_messages WHERE ticket_id='$ticket_id' ORDER BY created_at ASC");
                    $text = "💬 **مشاهده تیکت #$ticket_id**\nموضوع: **{$ticket['subject']}**\n\n------------------------\n";
                    while($msg = mysqli_fetch_assoc($messages_q)){
                        $sender = $msg['is_admin'] ? '👤 **پشتیبانی:**' : '👤 **شما:**';
                        $text .= "$sender\n{$msg['message']}\n\n";
                    }

                    $keyboard = [];
                    if($ticket['status'] != 'closed'){
                        $keyboard[] = [['text' => '✍️ ارسال پاسخ', 'callback_data' => "user_ticket_reply_{$ticket['id']}"]];
                    }
                    $back_callback = ($ticket['status'] == 'closed') ? 'user_ticket_list_closed_1' : 'user_ticket_list_open_1';
                    $keyboard[] = [['text' => '🔙 بازگشت به لیست', 'callback_data' => $back_callback]];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard]));
                    break;
                case 'reply':
                    $ticket_id = $data_parts[3];
                    mysqli_query($connect, "UPDATE user SET step = 'user_reply_ticket_{$ticket_id}' WHERE id = '$from_id'");
                    editMessageText($chat_id, $message_id, "لطفا پاسخ خود را بنویسید:", json_encode(['inline_keyboard' => [[['text' => '🔙 انصراف', 'callback_data' => "user_ticket_view_{$ticket['id']}"]]]]));
                    break;
            }
        }
        break;

    case 'check':
        $service_id = $data_parts[1]; // Corrected from $data_parts[2]
        $service_code = $services2[$service_id] ?? null;
        $service_name_fa = array_search($service_id, $services);

        if (!$service_code) {
            answerCallbackQuery($callback_query_id, "❌ سرویس نامعتبر است.", true);
            break;
        }

        answerCallbackQuery($callback_query_id, "⏳ در حال استعلام موجودی برای $service_name_fa...");
        $response = numberland_api_request('getinfo', ['service' => $service_code]);

        if ($response['success'] && !empty($response['data'])) {
            $result_text = "📊 **موجودی شماره برای سرویس $service_name_fa:**\n\n";
            $countries_data = [];
            foreach ($response['data'] as $item) {
                $country_name = array_search($item['country'], $countries2);
                if ($country_name && $item['count'] > 0) {
                    $price = calculate_final_price($item['amount'], $user['level_id']);
                    $countries_data[] = "🔹 **$country_name** (اپراتور: {$item['operator']})\n - تعداد: **{$item['count']}** عدد | قیمت: **" . number_format($price) . "** تومان";
                }
            }

            if (empty($countries_data)) {
                $result_text .= "متاسفانه در حال حاضر هیچ شماره‌ای برای این سرویس موجود نیست.";
            } else {
                $result_text .= implode("\n\n", $countries_data);
            }
            
            editMessageText($chat_id, $message_id, $result_text, json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به منوی اصلی', 'callback_data' => 'cancel_action']]]]));

        } else {
            editMessageText($chat_id, $message_id, "🔴 متاسفانه در حال حاضر برای سرویس **$service_name_fa** هیچ شماره‌ای یافت نشد.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به منوی اصلی', 'callback_data' => 'cancel_action']]]]));
        }
        break;
        
    case 'buy':
        $type = $data_parts[1];

        if($type == 'permanent'){
            $perm_action = $data_parts[2] ?? 'start';
            switch($perm_action) {
                case 'types':
                    $response = numberland_api_request('spnumberstree');
                    if($response['success']){
                        $buttons = [];
                        foreach($response['data'] as $type_info){
                            $buttons[] = [['text' => '🔹 ' . $type_info['DESCRIPTION'], 'callback_data' => "buy_permanent_type_{$type_info['TYPE']}_1"]];
                        }
                        $buttons[] = [['text' => '🔙 بازگشت', 'callback_data' => 'permanent_main_menu']];
                        editMessageText($chat_id, $message_id, "💎 لطفاً نوع شماره دائمی مورد نظر خود را انتخاب کنید:", json_encode(['inline_keyboard' => $buttons]));
                    } else {
                        editMessageText($chat_id, $message_id, "❌ متاسفانه در حال حاضر امکان نمایش شماره‌های دائمی وجود ندارد.\n" . $response['message']);
                    }
                    break;

                case 'type':
                    $num_type = $data_parts[3];
                    $page = $data_parts[4] ?? 1;
                    $response = numberland_api_request('spnumberstree');
                    if($response['success']){
                        $numbers_list = [];
                        $type_desc = '';
                        foreach($response['data'] as $type_info){
                            if($type_info['TYPE'] == $num_type){
                                $numbers_list = $type_info['NUMBERS'];
                                $type_desc = $type_info['DESCRIPTION'];
                                break;
                            }
                        }

                        if(empty($numbers_list)){
                            editMessageText($chat_id, $message_id, "متاسفانه در حال حاضر شماره‌ای از نوع *$type_desc* موجود نیست.", json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به دسته‌بندی', 'callback_data' => 'buy_permanent_types']]]]));
                            break;
                        }
                        
                        $buttons = [];
                        $offset = ($page - 1) * 5;
                        $paginated_numbers = array_slice($numbers_list, $offset, 5);
                        
                        foreach($paginated_numbers as $num){
                            $final_price = calculate_final_price($num['PRICE'], $user['level_id']);
                            $buttons[] = [['text' => "{$num['NUMBER']} | " . number_format($final_price) . " تومان", 'callback_data' => "buy_permanent_confirm_{$num['ID']}"]];
                        }

                        $pagination = generate_pagination_keyboard(count($numbers_list), 5, $page, "buy_permanent_type_{$num_type}");
                        if(!empty($pagination)) $buttons[] = $pagination;
                        
                        $buttons[] = [['text' => '🔙 بازگشت به دسته‌بندی', 'callback_data' => 'buy_permanent_types']];
                        editMessageText($chat_id, $message_id, "لطفاً شماره مورد نظر خود را از لیست ($type_desc) انتخاب کنید:", json_encode(['inline_keyboard' => $buttons]));
                    }
                    break;

                case 'confirm':
                    $number_id = $data_parts[3];
                    $response = numberland_api_request('spnumberslist');
                    if($response['success']){
                        $number_info = null;
                        foreach($response['data'] as $num){
                            if($num['ID'] == $number_id){
                                $number_info = $num;
                                break;
                            }
                        }

                        if($number_info){
                            $final_price = calculate_final_price($number_info['PRICE'], $user['level_id']);
                            $text = "⚠️ **تاییدیه خرید شماره دائمی**\n\n" .
                                "شماره: `{$number_info['NUMBER']}`\n" .
                                "قیمت نهایی: **" . number_format($final_price) . " تومان**\n\n" .
                                "آیا از خرید این شماره اطمینان دارید؟";
                            $keyboard = json_encode(['inline_keyboard' => [
                                [['text' => '✅ بله، تایید و خرید', 'callback_data' => "buy_permanent_execute_{$number_id}"], ['text' => '❌ انصراف', 'callback_data' => 'buy_permanent_types']]
                            ]]);
                            editMessageText($chat_id, $message_id, $text, $keyboard);
                        } else {
                            editMessageText($chat_id, $message_id, "❌ شماره مورد نظر یافت نشد یا فروخته شده است.");
                        }
                    }
                    break;
                
                case 'execute':
                    answerCallbackQuery($callback_query_id, "⏳ در حال انجام عملیات خرید...");
                    $number_id = $data_parts[3];
                    $response = numberland_api_request('spnumberslist');
                    if($response['success']){
                        $number_info = null;
                        foreach($response['data'] as $num){
                            if($num['ID'] == $number_id){
                                $number_info = $num;
                                break;
                            }
                        }

                        if($number_info){
                            $final_price = calculate_final_price($number_info['PRICE'], $user['level_id']);

                            if($user['coin'] < $final_price){
                                $keyboard = json_encode(['inline_keyboard' => [[['text' => '➕ افزایش موجودی', 'callback_data' => 'charge_account']]]]);
                                editMessageText($chat_id, $message_id, "❌ موجودی شما برای خرید این شماره کافی نیست.\n\nموجودی: " . number_format((float)$user['coin']) . " تومان\nقیمت شماره: " . number_format($final_price) . " تومان", $keyboard);
                                break;
                            }

                            $buy_response = numberland_api_request('getspnumber', ['id' => $number_id]);
                            if($buy_response['success'] && !empty($buy_response['data'])){
                                $purchased_info = $buy_response['data'][0];
                                mysqli_query($connect, "UPDATE user SET coin = coin - '$final_price', total_purchase = total_purchase + '$final_price' WHERE id = '$from_id'");
                                $desc = "خرید شماره دائمی: {$purchased_info['NUMBER']}";
                                mysqli_query($connect, "INSERT INTO transactions (user_id, type, amount, description) VALUES ('$from_id', 'purchase_permanent', '$final_price', '$desc')");
                                mysqli_query($connect, "INSERT INTO permanent_purchases (user_id, order_api_id, phone_number, price, username, password, recovery_email, purchase_date) VALUES ('$from_id', '{$purchased_info['ID']}', '{$purchased_info['NUMBER']}', '$final_price', '{$purchased_info['USERNAME']}', '{$purchased_info['PASSWORD']}', '{$purchased_info['RECOVERY']}', NOW())");

                                $success_text = "✅ **خرید شما با موفقیت انجام شد!**\n\n" .
                                    "اطلاعات ورود به حساب گوگل ویس:\n\n" .
                                    "📞 **شماره:** `{$purchased_info['NUMBER']}`\n" .
                                    "📧 **ایمیل (Username):** `{$purchased_info['USERNAME']}`\n" .
                                    "🔑 **رمز عبور (Password):** `{$purchased_info['PASSWORD']}`\n" .
                                    "🤕 **ایمیل ریکاوری:** `{$purchased_info['RECOVERY']}`\n\n" .
                                    "⚠️ لطفاً این اطلاعات را در جایی امن نگهداری کنید. همچنین می‌توانید از بخش «شماره‌های من» به این اطلاعات دسترسی داشته باشید.";
                                editMessageText($chat_id, $message_id, $success_text, json_encode(['inline_keyboard' => [[['text' => ' بازگشت به منوی اصلی', 'callback_data' => 'back_to_main_menu']]]]));
                            } else {
                                editMessageText($chat_id, $message_id, "❌ خطایی در هنگام خرید رخ داد: " . ($buy_response['message'] ?? 'شماره ناموجود است'));
                            }
                        }
                       }
                    break;
            }
            break; 
        }

        $normal_action = $data_parts[1];
        
        switch($normal_action){
            case 'country':
                $service_id = $data_parts[2];
                $service_code = $services2[$service_id];
                $service_name_fa = array_search($service_id, $services);

                answerCallbackQuery($callback_query_id, "⏳ در حال دریافت لیست کشورها...");
                $response = numberland_api_request('getinfo', ['service' => $service_code]);

                if ($response['success']) {
                    $available_countries = [];
                    foreach($response['data'] as $item){
                        $country_name = array_search($item['country'], $countries2);
                        if($country_name && !isset($available_countries[$country_name])){
                            $available_countries[$country_name] = $countries2[$country_name];
                        }
                    }

                    if(empty($available_countries)){
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '🔔 موجود شد به من خبر بده', 'callback_data' => "notify_{$service_id}_all"]],
                            [['text' => '🔙 بازگشت به سرویس‌ها', 'callback_data' => 'back_to_services']]
                        ]]);
                        editMessageText($chat_id, $message_id, "🔴 متاسفانه در حال حاضر برای سرویس **$service_name_fa** هیچ شماره‌ای موجود نیست.", $keyboard);
                    } else {
                        $page = $data_parts[3] ?? 1;
                        $country_keys = array_keys($available_countries);
                        $offset = ($page - 1) * $items_per_page;
                        $paginated_countries = array_slice($country_keys, $offset, $items_per_page);
                        $buttons = []; $row = [];
                        foreach($paginated_countries as $country_name){
                            $country_id = $available_countries[$country_name];
                            $row[] = ['text' => $country_name, 'callback_data' => "buy_operator_{$service_id}_{$country_id}"];
                            if (count($row) == 2) { $buttons[] = $row; $row = []; }
                        }
                        if (!empty($row)) $buttons[] = $row;
                        
                        $pagination_buttons = generate_pagination_keyboard(count($available_countries), $items_per_page, $page, "buy_country_{$service_id}");
                        if(!empty($pagination_buttons)) $buttons[] = $pagination_buttons;

                        $buttons[] = [['text' => '🔙 بازگشت به سرویس‌ها', 'callback_data' => 'back_to_services']];
                        editMessageText($chat_id, $message_id, "2️⃣ کشور مورد نظر برای **$service_name_fa** را انتخاب کنید (صفحه $page):", json_encode(['inline_keyboard' => $buttons]));
                    }
                } else {
                    editMessageText($chat_id, $message_id, "خطا: " . $response['message'], json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'back_to_services']]]]));
                }
                break;

            case 'operator':
                $service_id = $data_parts[2];
                $country_id = $data_parts[3];
                $service_code = $services2[$service_id];
                $service_name_fa = array_search($service_id, $services);
                $country_name_fa = array_search($country_id, $countries2);
                answerCallbackQuery($callback_query_id, "⏳ در حال دریافت اپراتورها...");
                $response = numberland_api_request('getinfo', ['service' => $service_code, 'country' => $country_id]);
                if ($response['success']) {
                    $buttons = [];
                    foreach($response['data'] as $op){
                        if($op['count'] > 0){
                            $price = calculate_final_price($op['amount'], $user['level_id']);
                            $buttons[] = [['text' => "اپراتور {$op['operator']} | " . number_format($price) . " تومان | موجود: {$op['count']}", 'callback_data' => "buy_confirm_{$service_id}_{$country_id}_{$op['operator']}"]];
                        }
                    }
                    if(empty($buttons)){
                        $keyboard = json_encode(['inline_keyboard' => [
                            [['text' => '🔔 موجود شد به من خبر بده', 'callback_data' => "notify_{$service_id}_{$country_id}"]],
                            [['text' => '🔙 بازگشت به کشورها', 'callback_data' => "buy_country_{$service_id}"]]
                        ]]);
                        editMessageText($chat_id, $message_id, "🔴 شماره‌ای برای **$service_name_fa** در کشور **$country_name_fa** یافت نشد.", $keyboard);
                    } else {
                        $buttons[] = [['text' => '🔙 بازگشت به کشورها', 'callback_data' => "buy_country_{$service_id}"]];
                        editMessageText($chat_id, $message_id, "3️⃣ اپراتور/قیمت مورد نظر برای **$service_name_fa** در **$country_name_fa** را انتخاب کنید:", json_encode(['inline_keyboard' => $buttons]));
                    }
                }
                break;
                
            case 'confirm':
                $service_id = $data_parts[2];
                $country_id = $data_parts[3];
                $operator_id = $data_parts[4];
                $service_code = $services2[$service_id];
                $service_name_fa = array_search($service_id, $services);
                $country_name_fa = array_search($country_id, $countries2);
                
                $price_check = numberland_api_request('getinfo', ['service' => $service_code, 'country' => $country_id, 'operator' => $operator_id]);
                if(!$price_check['success'] || !isset($price_check['data'][0]['amount'])){ 
                    editMessageText($chat_id, $message_id, "خطا در استعلام قیمت نهایی."); 
                    break; 
                }
                $base_price = $price_check['data'][0]['amount'];
                $final_price = calculate_final_price($base_price, $user['level_id']);
                
                $text = "⚠️ **تاییدیه خرید**\n\n" .
                        "سرویس: **$service_name_fa**\n" .
                        "کشور: **$country_name_fa**\n" .
                        "اپراتور: **$operator_id**\n\n" .
                        "قیمت نهایی: **" . number_format($final_price) . " تومان**\n\n" .
                        "آیا از خرید این شماره اطمینان دارید؟";
                $keyboard = json_encode(['inline_keyboard' => [
                    [['text' => '✅ بله، خرید', 'callback_data' => "buy_execute_{$service_id}_{$country_id}_{$operator_id}"], ['text' => '❌ انصراف', 'callback_data' => "buy_operator_{$service_id}_{$country_id}"]]
                ]]);
                editMessageText($chat_id, $message_id, $text, $keyboard);
                break;

            case 'execute':
                $service_id = $data_parts[2];
                $country_id = $data_parts[3];
                $operator_id = $data_parts[4];
                $service_code = $services2[$service_id];
                $service_name_fa = array_search($service_id, $services);
                $country_name_fa = array_search($country_id, $countries2);
                
                answerCallbackQuery($callback_query_id, "⏳ در حال دریافت شماره...");
                
                $price_check = numberland_api_request('getinfo', ['service' => $service_code, 'country' => $country_id, 'operator' => $operator_id]);
                if(!$price_check['success'] || !isset($price_check['data'][0]['amount'])){ 
                    editMessageText($chat_id, $message_id, "خطا در استعلام قیمت نهایی."); 
                    break; 
                }
                
                $base_price = $price_check['data'][0]['amount'];
                $final_price = calculate_final_price($base_price, $user['level_id']);

                if($user['coin'] < $final_price){
                    $keyboard = json_encode(['inline_keyboard' => [[['text' => '➕ افزایش موجودی', 'callback_data' => 'charge_account']]]]);
                    editMessageText($chat_id, $message_id, "❌ موجودی شما برای خرید این شماره کافی نیست.\n\nموجودی: " . number_format((float)$user['coin']) . " تومان\nقیمت شماره: " . number_format($final_price) . " تومان", $keyboard);
                    break;
                }

                $response = numberland_api_request('getnum', ['service' => $service_code, 'country' => $country_id, 'operator' => $operator_id]);
                if($response['success'] && isset($response['data']['ID'], $response['data']['NUMBER'])){
                    $number_data = $response['data'];
                    $request_id = $number_data['ID'];
                    $phone_number = '+' . $number_data['NUMBER'];
                    
                    $time_seconds = isset($number_data['TIME']) ? (int)$number_data['TIME'] : 1200;
                    $expires_at = date("Y-m-d H:i:s", time() + $time_seconds);
                    $can_repeat = $number_data['REPEAT'] ?? 0;
                    
                    mysqli_query($connect, "INSERT INTO orders (user_id, service_name, country_name, operator, phone_number, base_price, final_price, request_id, status, expires_at, can_repeat) VALUES ('$from_id', '$service_name_fa', '$country_name_fa', '$operator_id', '$phone_number', '$base_price', '$final_price', '$request_id', 'pending', '$expires_at', '$can_repeat')");
                    $order_id = mysqli_insert_id($connect);

                    $text = "✅ شماره شما با موفقیت دریافت شد (برای کپی روی آن کلیک کنید):\n`$phone_number`\n\n💰 هزینه: **" . number_format($final_price) . " تومان** (فقط در صورت دریافت کد کسر می‌شود)\n\n⏳ شما **" . floor($time_seconds/60) . " دقیقه** برای دریافت کد فرصت دارید.";
                    $keyboard_buttons = [[['text' => "♻️ دریافت کد", 'callback_data' => "getcode_$order_id"]], [['text' => "❌ لغو سفارش", 'callback_data' => "cancel_$order_id"]]];
                    if($can_repeat == 1){
                        $keyboard_buttons[0][] = ['text' => '🔄 کد مجدد', 'callback_data' => "getcode_repeat_{$order_id}"];
                    }
                    $keyboard = json_encode(['inline_keyboard' => $keyboard_buttons]);
                    editMessageText($chat_id, $message_id, $text, $keyboard);
                } else {
                    editMessageText($chat_id, $message_id, "🔴 خطا در دریافت شماره:\n" . ($response['message'] ?? 'پاسخ نامعتبر از سرویس‌دهنده.'));
                }
                break;
        }
        break;
        
    case 'my':
        $my_type = $data_parts[1];
        if($my_type == 'permanent'){
            $perm_action = $data_parts[2] ?? 'list';
            switch($perm_action){
                case 'list':
                    $page = $data_parts[3] ?? 1;
                    $offset = ($page - 1) * 5;
                    $my_numbers_q = mysqli_query($connect, "SELECT * FROM permanent_purchases WHERE user_id = '$from_id' ORDER BY purchase_date DESC LIMIT 5 OFFSET $offset");
                    
                    $text = "💎 **لیست شماره‌های دائمی خریداری شده شما:**\n\n";
                    $buttons = [];
                    if(mysqli_num_rows($my_numbers_q) > 0){
                        while($num = mysqli_fetch_assoc($my_numbers_q)){
                            $date = jdate('Y/m/d', strtotime($num['purchase_date']));
                            $buttons[] = [['text' => "{$num['phone_number']} | تاریخ خرید: {$date}", 'callback_data' => "my_permanent_view_{$num['id']}"]];
                        }

                        $total_count_q = mysqli_query($connect, "SELECT COUNT(id) as c FROM permanent_purchases WHERE user_id = '$from_id'");
                        $total_count = mysqli_fetch_assoc($total_count_q)['c'];
                        $pagination = generate_pagination_keyboard($total_count, 5, $page, "my_permanent_list");
                        if(!empty($pagination)) $buttons[] = $pagination;
                    } else {
                        $text .= "شما تا به حال هیچ شماره دائمی خریداری نکرده‌اید.";
                    }
                    $buttons[] = [['text' => '🔙 بازگشت', 'callback_data' => 'back_to_main_menu']];
                    editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $buttons]));
                    break;

                case 'view':
                    $purchase_id = $data_parts[3];
                    $my_number = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM permanent_purchases WHERE id = '$purchase_id' AND user_id = '$from_id'"));
                    if($my_number){
                        $info_text = "✅ **اطلاعات شماره دائمی شما:**\n\n" .
                            "📞 **شماره:** `{$my_number['phone_number']}`\n" .
                            "📧 **ایمیل (Username):** `{$my_number['username']}`\n" .
                            "🔑 **رمز عبور (Password):** `{$my_number['password']}`\n" .
                            "🤕 **ایمیل ریکاوری:** `{$my_number['recovery_email']}`\n\n" .
                            "🗓️ تاریخ خرید: " . jdate('Y/m/d', strtotime($my_number['purchase_date']));
                        $keyboard = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت به لیست شماره‌ها', 'callback_data' => 'my_permanent_list_1']]]]);
                        editMessageText($chat_id, $message_id, $info_text, $keyboard);
                    }
                    break;
            }
        } elseif ($my_type == 'normal'){
            $page = $data_parts[2] ?? 1;
            $offset = ($page - 1) * 5;
            $my_orders_q = mysqli_query($connect, "SELECT * FROM orders WHERE user_id = '$from_id' AND status != 'pending_payment' ORDER BY created_at DESC LIMIT 5 OFFSET $offset");
            $text = "📂 **تاریخچه 5 سفارش آخر شماره عادی:**\n\n";
            if(mysqli_num_rows($my_orders_q) > 0){
                while($order = mysqli_fetch_assoc($my_orders_q)){
                    $date = jdate('y/m/d', strtotime($order['created_at']));
                    $status_map = ['complete' => '✅ موفق', 'pending' => '⏳ در انتظار', 'cancelled' => '❌ لغو شده', 'expired' => '⌛️ منقضی', 'pending_payment' => 'در انتظار پرداخت', 'failed' => 'ناموفق'];
                    $status_text = $status_map[$order['status']] ?? $order['status'];
                    $text .= "🔹 **{$order['service_name']}** - {$order['country_name']}\n" .
                             "   - شماره: `{$order['phone_number']}`\n" .
                             "   - کد دریافتی: `{$order['sms_code']}`\n" .
                             "   - وضعیت: $status_text | تاریخ: $date\n" .
                             "----------------------------------\n";
                }
            } else {
                $text .= "شما تا به حال هیچ شماره عادی خریداری نکرده‌اید.";
            }
            $total_count_q = mysqli_query($connect, "SELECT COUNT(id) as c FROM orders WHERE user_id = '$from_id' AND status != 'pending_payment'");
            $total_count = mysqli_fetch_assoc($total_count_q)['c'];
            $pagination_key = generate_pagination_keyboard($total_count, 5, $page, "my_normal_list");
            $keyboard_rows = [];
            if(!empty($pagination_key)) $keyboard_rows[] = $pagination_key;
            $keyboard_rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'back_to_main_menu']];
            editMessageText($chat_id, $message_id, $text, json_encode(['inline_keyboard' => $keyboard_rows]));
        }
        break;

    case 'getcode':
        $req_type = 'checkstatus';
        if($data_parts[1] == 'repeat'){
            $order_id = $data_parts[2];
            $req_type = 'repeat';
            answerCallbackQuery($callback_query_id, "⏳ در حال ارسال درخواست کد مجدد...");
        } else {
            $order_id = $data_parts[1];
            answerCallbackQuery($callback_query_id, "⏳ در حال بررسی دریافت کد...");
        }

        $order_q = mysqli_query($connect, "SELECT * FROM orders WHERE id = '$order_id' AND user_id = '$from_id'");
        if(mysqli_num_rows($order_q) > 0){
            $order = mysqli_fetch_assoc($order_q);
            
            if ($order['status'] == 'pending_payment' || empty($order['expires_at'])) {
                answerCallbackQuery($callback_query_id, "❌ این یک سفارش نامعتبر است.", true);
                break;
            }

            if($req_type == 'repeat' && $order['can_repeat'] != 1){
                answerCallbackQuery($callback_query_id, "❌ این شماره قابلیت دریافت کد مجدد را ندارد.", true);
                break;
            }
            if($req_type == 'repeat' && $order['status'] != 'complete'){
                answerCallbackQuery($callback_query_id, "❌ شما تنها پس از دریافت کد اول می‌توانید درخواست کد مجدد بدهید.", true);
                break;
            }
            if($order['status'] == 'complete' && $req_type != 'repeat'){ 
                answerCallbackQuery($callback_query_id, "✅ کد قبلاً دریافت شده است.", true); 
                break; 
            }

            $expires_time = strtotime($order['expires_at']);
            if ($expires_time === false) {
                answerCallbackQuery($callback_query_id, "❌ زمان این سفارش نامعتبر است.", true);
                break;
            }
            
            if($expires_time < time()){ 
                answerCallbackQuery($callback_query_id, "❌ زمان این سفارش به پایان رسیده است.", true); 
                break; 
            }

            $response = numberland_api_request($req_type, ['id' => $order['request_id']]);

            if($response['success'] && isset($response['data']['CODE']) && $response['data']['CODE'] != "0"){
                $code = $response['data']['CODE'];
                $final_price = $order['final_price'];
                
                $text_to_show = "";
                if($order['status'] == 'pending') {
                    mysqli_query($connect, "UPDATE user SET coin = coin - '$final_price', total_purchase = total_purchase + '$final_price' WHERE id = '$from_id'");
                    $desc = "خرید شماره برای {$order['service_name']} - {$order['country_name']}";
                    mysqli_query($connect, "INSERT INTO transactions (user_id, type, amount, description, related_id) VALUES ('$from_id', 'purchase_service', '$final_price', '$desc', '$order_id')");
                    
                    if($user['referrer_id'] && !$order['commission_paid']){
                        $ref_percentage = $settings['referral_percentage'] ?? 5;
                        $commission = $final_price * ($ref_percentage / 100);
                        mysqli_query($connect, "UPDATE user SET coin = coin + '$commission', referral_commission = referral_commission + '$commission' WHERE id = '{$user['referrer_id']}'");
                        mysqli_query($connect, "UPDATE orders SET commission_paid = 1 WHERE id = '$order_id'");
                        sendMessage($user['referrer_id'], "💰 تبریک! مبلغ " . number_format($commission) . " تومان بابت خرید زیرمجموعه به حساب شما اضافه شد.");
                    }
                    $text_to_show = "✅ کد فعالسازی دریافت شد:\n\n📞 شماره: `{$order['phone_number']}`\n🔑 کد (برای کپی روی آن کلیک کنید): `$code`\n\n💰 مبلغ " . number_format($final_price) . " تومان از حساب شما کسر گردید.";

                    if(!empty($settings['purchase_log_channel_id'])){
                        $bot_info = bot('getMe')['result'];
                        $bot_username = $bot_info['username'];
                        $log_text = "#خرید جدید برای سرویس **{$order['service_name']}** در کشور **{$order['country_name']}** انجام شد.\n\n" .
                                  "کاربر: `$from_id`\n" .
                                  "شماره: `{$order['phone_number']}`\n" .
                                  "کد: `$code`\n" .
                                  "زمان: `" . jdate('Y/m/d - H:i:s') . "`\n" .
                                  "قیمت: " . number_format($final_price) . " تومان";
                        $log_key = json_encode(['inline_keyboard' => [[['text' => 'ورود به ربات', 'url' => "https://t.me/$bot_username"]]]]);
                        sendMessage($settings['purchase_log_channel_id'], $log_text, $log_key);
                    }
                } else {
                    $text_to_show = "✅ کد جدید دریافت شد:\n\n🔑 کد (برای کپی روی آن کلیک کنید): `$code`";
                }

                mysqli_query($connect, "UPDATE orders SET status = 'complete', sms_code = CONCAT(IFNULL(sms_code, ''), ' | ', '$code') WHERE id = '$order_id'");
                
                $keyboard_buttons = [[['text' => ' بازگشت به منوی اصلی', 'callback_data' => 'back_to_main_menu']]];
                if($order['can_repeat'] == 1){
                    $keyboard_buttons[0][] = ['text' => '🔄 کد مجدد', 'callback_data' => "getcode_repeat_{$order_id}"];
                }
                $keyboard = json_encode(['inline_keyboard' => $keyboard_buttons]);
                editMessageText($chat_id, $message_id, $text_to_show, $keyboard);

            } else {
                if ($req_type == 'repeat'){
                    answerCallbackQuery($callback_query_id, "درخواست کد مجدد ثبت شد، لطفاً چند ثانیه دیگر دکمه «دریافت کد» را بزنید.", true);
                } else {
                    $remaining_time = $expires_time - time();
                    answerCallbackQuery($callback_query_id, "هنوز کدی دریافت نشده. " . floor($remaining_time / 60) . " دقیقه فرصت باقیست.", false);
                }
            }
        }
        break;

    case 'notify':
        $service_id = $data_parts[1];
        $country_id = $data_parts[2];
        mysqli_query($connect, "INSERT INTO notifications (user_id, service_id, country_id) VALUES ('$from_id', '$service_id', '$country_id')");
        answerCallbackQuery($callback_query_id, "✅ ثبت شد! به محض موجود شدن به شما اطلاع خواهیم داد.", true);
        break;
    
    case 'permanent':
        if($data_parts[1] == 'main' && $data_parts[2] == 'menu'){
            editMessageText($chat_id, $message_id, "💎 **بخش شماره‌های دائمی (گوگل ویس)**\n\nلطفاً یکی از گزینه‌های زیر را انتخاب کنید:", $permanent_numbers_main_menu);
        }
        break;
        
    case 'back':
        mysqli_query($connect, "UPDATE user SET step='none' WHERE id='$from_id'");
        $target = $data_parts[1] ?? '';
        if($target == 'to' && $data_parts[2] == 'main'){
            deleteMessage($chat_id, $message_id);
            sendMessage($chat_id, "به منوی اصلی بازگشتید.", $start_key);
        } elseif ($target == 'to' && $data_parts[2] == 'services'){
            $services_q = mysqli_query($connect, "SELECT * FROM services_managed WHERE is_active = 1");
            $buttons = [];
            $row = [];
            if(mysqli_num_rows($services_q) > 0){
                while($service = mysqli_fetch_assoc($services_q)){
                    $service_id_from_db = array_search($service['service_code'], $services2);
                    if($service_id_from_db){
                        $row[] = ['text' => $service['display_name'], 'callback_data' => "buy_country_{$service_id_from_db}"];
                        if (count($row) == 2) { $buttons[] = $row; $row = []; }
                    }
                }
            }
            if (!empty($row)) $buttons[] = $row;
            $buttons[] = [['text' => '❌ انصراف', 'callback_data' => 'cancel_action']];
            editMessageText($chat_id, $message_id, "1️⃣ لطفاً سرویس مورد نظر برای **خرید شماره عادی** را انتخاب کنید:", json_encode(['inline_keyboard' => $buttons]));
        } elseif ($target == 'to' && $data_parts[2] == 'support' && $data_parts[3] == 'menu'){
            editMessageText($chat_id, $message_id, "☎️ به بخش پشتیبانی خوش آمدید.\n\nلطفاً یکی از گزینه‌های زیر را انتخاب کنید:", $support_menu_key);
        }
        break;
        
    case 'ignore':
        answerCallbackQuery($callback_query_id);
        break;
}