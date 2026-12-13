<?php
/**
 * Multi-language Support: English (en) & Amharic (am)
 */

if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'am'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

function currentLang(): string {
    return $_SESSION['lang'] ?? 'en';
}

function langUrl(string $lang): string {
    $params = $_GET;
    $params['lang'] = $lang;
    return '?' . http_build_query($params);
}

function t(string $key, ?string $fallback = null): string {
    static $translations = [
        'en' => [
            // General
            'app_subtitle'        => 'Management System',
            'member_portal'       => 'Member Portal',
            'adama_ethiopia'      => 'Adama, Oromia, Ethiopia',
            'bright_mode'         => 'Bright Mode',
            'dark_mode'           => 'Dark Mode',
            'logout'              => 'Logout',
            'search'              => 'Search',
            'save'                => 'Save',
            'cancel'              => 'Cancel',
            'back'                => 'Back',
            'actions'             => 'Actions',
            'view_all'            => 'View All',

            // Login
            'admin_staff'         => 'Admin / Staff',
            'username'            => 'Username',
            'member_id_or_phone'  => 'Member ID or Phone Number',
            'password'            => 'Password',
            'sign_in'             => 'Sign In',
            'member_pwd_hint'     => 'Default password is your phone number registered at the gym.',

            // Sidebar Sections & Links
            'nav_main'            => 'Main',
            'nav_members'         => 'Members',
            'nav_finance'         => 'Finance',
            'nav_analytics'       => 'Analytics',
            'nav_system'          => 'System',
            'dashboard'           => 'Dashboard',
            'members'             => 'Members',
            'attendance'          => 'Attendance',
            'qr_scanner'          => 'QR Scanner',
            'subscriptions'       => 'Subscriptions',
            'payments'            => 'Payments',
            'receipts'            => 'Receipts',
            'analytics'           => 'Analytics',
            'reports'             => 'Reports',
            'notifications'       => 'Notifications',
            'settings'            => 'Settings',

            // Member Sidebar
            'my_account'          => 'My Account',
            'my_qr_code'          => 'My QR Code',
            'my_profile'          => 'My Profile',
            'activity'            => 'Activity',
            'payment_history'     => 'Payment History',

            // Dashboard KPIs & Quick Actions
            'total_members'       => 'Total Members',
            'active_members'      => 'Active Members',
            'expired_members'     => 'Expired Members',
            'expiring_7_days'     => 'Expiring in 7 Days',
            'todays_attendance'   => "Today's Attendance",
            'todays_revenue'      => "Today's Revenue",
            'monthly_revenue'     => 'Monthly Revenue',
            'annual_revenue'      => 'Annual Revenue',
            'new_member'          => 'New Member',
            'new_subscription'    => 'New Subscription',
            'record_payment'      => 'Record Payment',
            'manual_checkin'      => 'Manual Check-in',
            'expiring_soon'       => 'Expiring Soon',
            'recent_members'      => 'Recent Members',
            'recent_payments'     => 'Recent Payments',
            'recent_notifications'=> 'Recent Notifications',
            'active_subscriptions'=> 'Active Subscriptions',
            'attendance_14_days'  => 'Attendance (Last 14 Days)',

            // Member Dashboard
            'welcome'             => 'Welcome',
            'member_id'           => 'Member ID',
            'show_checkin_qr'     => 'Show Check-In QR',
            'membership_status'   => 'Membership Status',
            'days_remaining'      => 'Days Remaining',
            'visits_this_month'   => 'Visits This Month',
            'quick_checkin_qr'    => 'Quick Check-In QR Code',
            'gym_announcements'   => 'Gym Announcements',
            'recent_checkins'     => 'Recent Check-Ins',
        ],
        'am' => [
            // General
            'app_subtitle'        => 'የአስተዳደር ሥርዓት',
            'member_portal'       => 'የአባላት ፖርታል',
            'adama_ethiopia'      => 'አዳማ፣ ኦሮሚያ፣ ኢትዮጵያ',
            'bright_mode'         => 'ብሩህ ገጽታ',
            'dark_mode'           => 'ጨለማ ገጽታ',
            'logout'              => 'ውጣ',
            'search'              => 'ፈልግ',
            'save'                => 'አስቀምጥ',
            'cancel'              => 'ሰርዝ',
            'back'                => 'ተመለስ',
            'actions'             => 'ተግባራት',
            'view_all'            => 'ሁሉንም ይመልከቱ',

            // Login
            'admin_staff'         => 'አስተዳዳሪ / ሠራተኛ',
            'username'            => 'የተጠቃሚ ስም',
            'member_id_or_phone'  => 'የአባል መታወቂያ ወይም ስልክ ቁጥር',
            'password'            => 'የይለፍ ቃል',
            'sign_in'             => 'ግባ',
            'member_pwd_hint'     => 'ነባሪ የይለፍ ቃልዎ በጂም የተመዘገበው ስልክ ቁጥርዎ ነው።',

            // Sidebar Sections & Links
            'nav_main'            => 'ዋና',
            'nav_members'         => 'አባላት',
            'nav_finance'         => 'ፋይናንስ',
            'nav_analytics'       => 'ትንታኔ',
            'nav_system'          => 'ሥርዓት',
            'dashboard'           => 'ዳሽቦርድ',
            'members'             => 'አባላት',
            'attendance'          => 'መገኘት',
            'qr_scanner'          => 'QR ስካነር',
            'subscriptions'       => 'ምዝገባዎች',
            'payments'            => 'ክፍያዎች',
            'receipts'            => 'ደረሰኞች',
            'analytics'           => 'ትንታኔ',
            'reports'             => 'ሪፖርቶች',
            'notifications'       => 'ማሳወቂያዎች',
            'settings'            => 'ቅንብሮች',

            // Member Sidebar
            'my_account'          => 'የእኔ መለያ',
            'my_qr_code'          => 'የእኔ QR ኮድ',
            'my_profile'          => 'የእኔ መገለጫ',
            'activity'            => 'እንቅስቃሴ',
            'payment_history'     => 'የክፍያ ታሪክ',

            // Dashboard KPIs & Quick Actions
            'total_members'       => 'ጠቅላላ አባላት',
            'active_members'      => 'ንቁ አባላት',
            'expired_members'     => 'ጊዜያቸው ያለፈባቸው',
            'expiring_7_days'     => 'በ7 ቀን ውስጥ የሚያልቁ',
            'todays_attendance'   => 'የዛሬ መገኘት',
            'todays_revenue'      => 'የዛሬ ገቢ',
            'monthly_revenue'     => 'ወርሃዊ ገቢ',
            'annual_revenue'      => 'ዓመታዊ ገቢ',
            'new_member'          => 'አዲስ አባል',
            'new_subscription'    => 'አዲስ ምዝገባ',
            'record_payment'      => 'ክፍያ መዝግብ',
            'manual_checkin'      => 'በእጅ መግቢያ',
            'expiring_soon'       => 'በቅርቡ የሚያልቁ',
            'recent_members'      => 'የቅርብ ጊዜ አባላት',
            'recent_payments'     => 'የቅርብ ጊዜ ክፍያዎች',
            'recent_notifications'=> 'የቅርብ ጊዜ ማሳወቂያዎች',
            'active_subscriptions'=> 'ንቁ ምዝገባዎች',
            'attendance_14_days'  => 'መገኘት (ያለፉት 14 ቀናት)',

            // Member Dashboard
            'welcome'             => 'እንኳን ደህና መጡ',
            'member_id'           => 'የአባል መታወቂያ',
            'show_checkin_qr'     => 'የመግቢያ QR አሳይ',
            'membership_status'   => 'የአባልነት ሁኔታ',
            'days_remaining'      => 'የቀሩ ቀናት',
            'visits_this_month'   => 'የዚህ ወር ጉብኝቶች',
            'quick_checkin_qr'    => 'ፈጣን የመግቢያ QR ኮድ',
            'gym_announcements'   => 'የጂም ማስታወቂያዎች',
            'recent_checkins'     => 'የቅርብ ጊዜ መግቢያዎች',
        ],
    ];

    $lang = currentLang();
    return $translations[$lang][$key] ?? $translations['en'][$key] ?? ($fallback ?? $key);
}
