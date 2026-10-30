<?php
/** AYOO Help Center shared helpers. Public content; no login or database required. */
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
require_once dirname(__DIR__) . '/config/environment.php';
ayooEnvironmentEnableBanner();

function ayooHelpEscape(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Only 'tl' and 'en' are valid. GET takes precedence and saves preference. */
function ayooHelpLanguage(): string {
    $requested = $_GET['lang'] ?? null;
    if (is_string($requested) && in_array($requested, ['tl', 'en'], true)) {
        setcookie('ayoo_help_lang', $requested, [
            'expires' => time() + 60 * 60 * 24 * 180,
            'path' => '/help',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return $requested;
    }
    $remembered = $_COOKIE['ayoo_help_lang'] ?? null;
    return is_string($remembered) && in_array($remembered, ['tl', 'en'], true) ? $remembered : 'tl';
}

function ayooHelpPages(string $lang = 'tl'): array {
    $filename = $lang === 'en' ? 'content.en.json' : 'content.json';
    $contents = @file_get_contents(__DIR__ . '/' . $filename);
    if ($contents === false) { http_response_code(500); exit('Help Center content unavailable.'); }
    try { $pages = json_decode($contents, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { http_response_code(500); exit('Help Center content invalid.'); }
    if (!is_array($pages)) { http_response_code(500); exit('Help Center content invalid.'); }
    return $pages;
}
function ayooHelpUi(string $lang, string $key): string {
    static $labels = [
        'tl' => [
            'home' => 'Home', 'help' => 'Help Center', 'partner' => 'Be Our Partner', 'back' => 'Bumalik sa AYOO',
            'guide_title' => 'MGA GABAY', 'guide_note' => 'Ang mga halagang nasa halimbawa ay hindi awtomatikong final AYOO policy.',
            'public_guide' => 'AYOO Public Guide · Tagalog', 'all_topics' => '← Lahat ng topics',
            'in_this_page' => 'SA PAHINANG ITO', 'note' => 'PAALALA', 'more_questions' => 'May iba ka pang tanong?',
            'more_info' => 'Balikan ang Help Center para sa iba pang gabay.',
            'intro_title1' => 'May tanong ka?', 'intro_title2' => 'Nandito ang sagot.',
            'intro_copy' => 'Mga simpleng gabay sa Tagalog para sa pag-order, deliveries, partners, pagbabayad at marami pang iba.',
            'search_label' => 'Hanapin ang gabay', 'search_placeholder' => 'Hanapin: COD, Rider, Vendor, booking...',
            'hero_1' => 'Paano mag-order?', 'hero_2' => 'Paano ang COD?', 'hero_3' => 'Para sa Riders',
            'explore' => 'EXPLORE BY TOPIC', 'choose_title' => 'Ano ang gusto mong malaman?', 'choose_subtitle' => 'Piliin ang iyong kailangan',
            'filter_label' => 'Filter help topics', 'all' => 'Lahat', 'customer' => 'Customer', 'rider' => 'Rider', 'vendor' => 'Vendor', 'payments' => 'Payments',
            'read_guide' => 'Basahin ang gabay', 'no_results' => 'Walang tugmang paksa. Subukan ang ibang salita.',
            'rider_tag' => 'BAGONG AYOO RIDER?', 'rider_heading' => 'Simulan ang Rider Academy.',
            'rider_copy' => 'Alamin kung paano tumanggap ng booking, mag-pickup, mag-remit ng COD at sumunod sa mga patakaran.',
            'rider_link' => 'Basahin ang Rider Guide', 'privacy' => 'Privacy', 'delete' => 'Delete Account',
            'lang_switch' => 'Pumili ng wika', 'copyright' => 'All rights reserved.', 'meta' => 'Mga Tagalog guide para sa customers, riders, vendors, payments at COD.'
        ],
        'en' => [
            'home' => 'Home', 'help' => 'Help Center', 'partner' => 'Be Our Partner', 'back' => 'Back to AYOO',
            'guide_title' => 'HELP TOPICS', 'guide_note' => 'Amounts shown in examples are for illustration only and are not necessarily AYOO’s final approved policies.',
            'public_guide' => 'AYOO Public Guide · English', 'all_topics' => '← All topics',
            'in_this_page' => 'ON THIS PAGE', 'note' => 'PLEASE NOTE', 'more_questions' => 'Have more questions?',
            'more_info' => 'Explore the Help Center for more guides.',
            'intro_title1' => 'Got questions?', 'intro_title2' => 'Find answers here.',
            'intro_copy' => 'Simple guides in English for ordering, deliveries, partner services, payments, and more.',
            'search_label' => 'Search for guides', 'search_placeholder' => 'Search: COD, rider, vendor, booking...',
            'hero_1' => 'How to order?', 'hero_2' => 'How does COD work?', 'hero_3' => 'For riders',
            'explore' => 'EXPLORE BY TOPIC', 'choose_title' => 'What would you like to learn?', 'choose_subtitle' => 'Choose a topic below',
            'filter_label' => 'Filter help topics', 'all' => 'All', 'customer' => 'Customer', 'rider' => 'Rider', 'vendor' => 'Vendor', 'payments' => 'Payments',
            'read_guide' => 'Read guide', 'no_results' => 'No matching topics. Try a different keyword.',
            'rider_tag' => 'NEW AYOO RIDER?', 'rider_heading' => 'Start the Rider Academy.',
            'rider_copy' => 'Learn how to accept bookings, pick up orders, handle COD remittances, and follow rider guidelines.',
            'rider_link' => 'Read the Rider Guide', 'privacy' => 'Privacy', 'delete' => 'Delete Account',
            'lang_switch' => 'Choose language', 'copyright' => 'All rights reserved.', 'meta' => 'English guides for customers, riders, vendors, payments, and COD.'
        ]
    ];
    return $labels[$lang === 'en' ? 'en' : 'tl'][$key] ?? $key;
}
function ayooHelpHome(string $lang): string { return '/help/?lang=' . $lang; }
function ayooHelpUrl(string $slug, string $lang): string {
    return '/help/' . rawurlencode($slug) . '.php?lang=' . $lang;
}
/** Keep language only on local Help Center links, not on external site destinations. */
function ayooHelpLink(string $url, string $lang): string {
    if ($url === '/help/' || $url === '/help') return ayooHelpHome($lang);
    if (preg_match('~^/help/[a-z0-9_-]+\.php$~', $url)) return $url . '?lang=' . $lang;
    return $url;
}
function ayooHelpLanguageSwitcher(string $lang, string $slug = ''): void {
    $tl = $slug === '' ? ayooHelpHome('tl') : ayooHelpUrl($slug, 'tl');
    $en = $slug === '' ? ayooHelpHome('en') : ayooHelpUrl($slug, 'en');
    $ariaLabel = ayooHelpEscape(ayooHelpUi($lang, 'lang_switch'));
    echo '<div class="help-lang-switch" role="group" aria-label="' . $ariaLabel . '">';
    echo '<a lang="fil" hreflang="fil" href="' . ayooHelpEscape($tl) . '"' . ($lang === 'tl' ? ' class="selected" aria-current="true"' : '') . '>Tagalog</a>';
    echo '<a lang="en" hreflang="en" href="' . ayooHelpEscape($en) . '"' . ($lang === 'en' ? ' class="selected" aria-current="true"' : '') . '>English</a>';
    echo '</div>';
}
