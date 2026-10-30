<?php
declare(strict_types=1);
require __DIR__ . '/_common.php';
$helpLang = ayooHelpLanguage();
$pages = ayooHelpPages($helpLang);
function ayooHelpTxt(string $key): string { global $helpLang; return ayooHelpEscape(ayooHelpUi($helpLang, $key)); }
?><!doctype html>
<html lang="<?= $helpLang === 'en' ? 'en' : 'fil' ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#7427e8"><meta name="robots" content="index,follow">
<meta name="description" content="<?=ayooHelpTxt('meta')?>">
<link rel="alternate" hreflang="fil" href="<?=ayooHelpEscape(ayooHelpHome('tl'))?>">
<link rel="alternate" hreflang="en" href="<?=ayooHelpEscape(ayooHelpHome('en'))?>">
<title>Help Center | AYOO</title>
<link rel="icon" type="image/webp" href="/admin/assets/ayoo-logo-full.webp">
<link rel="stylesheet" href="/help/assets/help.css?v=2">
</head><body>
<header class="help-header"><div class="help-wrap help-nav">
<a class="help-brand" href="/" aria-label="AYOO homepage"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a>
<nav aria-label="Help navigation"><a class="active" href="<?=ayooHelpEscape(ayooHelpHome($helpLang))?>" aria-current="page"><?=ayooHelpTxt('help')?></a><a href="/partners/"><?=ayooHelpTxt('partner')?></a><a href="/"><?=ayooHelpTxt('back')?> <span aria-hidden="true">↗</span></a></nav>
<?php ayooHelpLanguageSwitcher($helpLang); ?>
</div></header>
<main>
<section class="help-hero"><div class="help-wrap hero-grid"><div>
<span class="help-kicker">AYOO HELP CENTER</span>
<h1><?=ayooHelpTxt('intro_title1')?><br><em><?=ayooHelpTxt('intro_title2')?></em></h1>
<p><?=ayooHelpTxt('intro_copy')?></p>
<div class="help-search"><span aria-hidden="true">⌕</span><label for="helpSearch" class="visually-hidden"><?=ayooHelpTxt('search_label')?></label><input id="helpSearch" type="search" placeholder="<?=ayooHelpTxt('search_placeholder')?>" autocomplete="off"><kbd>Search</kbd></div>
</div><div class="hero-visual" aria-hidden="true"><div class="hero-orb orb-one"></div><div class="hero-orb orb-two"></div><div class="hero-ticket ticket-one"><b>01</b><span><?=ayooHelpTxt('hero_1')?></span><strong>→</strong></div><div class="hero-ticket ticket-two"><b>02</b><span><?=ayooHelpTxt('hero_2')?></span><strong>→</strong></div><div class="hero-ticket ticket-three"><b>03</b><span><?=ayooHelpTxt('hero_3')?></span><strong>→</strong></div></div></div></section>
<section class="help-wrap help-section" aria-labelledby="guidesTitle"><div class="help-section-heading"><div><span class="help-kicker dark"><?=ayooHelpTxt('explore')?></span><h2 id="guidesTitle"><?=ayooHelpTxt('choose_title')?></h2></div><span class="subtle-text"><?=ayooHelpTxt('choose_subtitle')?></span></div>
<div class="help-filters" role="group" aria-label="<?=ayooHelpTxt('filter_label')?>"><button class="selected" type="button" data-category="all" aria-pressed="true"><?=ayooHelpTxt('all')?></button><button type="button" data-category="customer" aria-pressed="false"><?=ayooHelpTxt('customer')?></button><button type="button" data-category="rider" aria-pressed="false"><?=ayooHelpTxt('rider')?></button><button type="button" data-category="vendor" aria-pressed="false"><?=ayooHelpTxt('vendor')?></button><button type="button" data-category="payments" aria-pressed="false"><?=ayooHelpTxt('payments')?></button></div>
<div class="help-grid" id="helpGrid">
<?php foreach ($pages as $slug=>$page): ?>
<a class="help-topic" data-category="<?=ayooHelpEscape($page['category'])?>" href="<?=ayooHelpEscape(ayooHelpUrl($slug, $helpLang))?>"><span class="topic-top"><span class="topic-icon topic-<?=ayooHelpEscape($slug)?>"><?=ayooHelpEscape($page['symbol'])?></span><span class="topic-arrow" aria-hidden="true">↗</span></span><span class="topic-name"><?=ayooHelpEscape($page['label'])?></span><span class="topic-desc"><?=ayooHelpEscape($page['subtitle'])?></span><span class="topic-read"><?=ayooHelpTxt('read_guide')?> <span aria-hidden="true">→</span></span></a>
<?php endforeach; ?>
</div><p id="noResults" class="no-results" hidden><?=ayooHelpTxt('no_results')?></p>
</section>
<section class="help-wrap help-bottom"><div><span class="help-kicker dark"><?=ayooHelpTxt('rider_tag')?></span><h2><?=ayooHelpTxt('rider_heading')?></h2><p><?=ayooHelpTxt('rider_copy')?></p></div><a href="<?=ayooHelpEscape(ayooHelpUrl('rider',$helpLang))?>" class="help-primary"><?=ayooHelpTxt('rider_link')?> <span aria-hidden="true">→</span></a></section>
</main>
<footer class="help-footer"><div class="help-wrap footer-layout"><div><a href="/" class="footer-mark">AYOO</a><p>Everyday needs, one AYOO.</p></div><div><a href="<?=ayooHelpEscape(ayooHelpUrl('about',$helpLang))?>">About AYOO</a><a href="<?=ayooHelpEscape(ayooHelpUrl('faq',$helpLang))?>">FAQs</a><a href="/privacy/"><?=ayooHelpTxt('privacy')?></a><a href="/delete-account/"><?=ayooHelpTxt('delete')?></a></div></div><div class="help-wrap help-copyright">© <?=date('Y')?> AYOO. <?=ayooHelpTxt('copyright')?></div></footer>
<script src="/help/assets/help.js?v=2" defer></script>
</body></html>
