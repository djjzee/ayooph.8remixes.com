<?php
declare(strict_types=1);
require __DIR__ . '/_common.php';
$helpLang = ayooHelpLanguage();
$pages = ayooHelpPages($helpLang);
$slug = (string)($helpSlug ?? '');
if (!isset($pages[$slug])) { http_response_code(404); exit('Help topic not found.'); }
$page = $pages[$slug];
function ayooHelpTxt(string $key): string { global $helpLang; return ayooHelpEscape(ayooHelpUi($helpLang, $key)); }
?><!doctype html><html lang="<?= $helpLang === 'en' ? 'en' : 'fil' ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#7427e8"><meta name="robots" content="index,follow">
<meta name="description" content="<?=ayooHelpEscape($page['subtitle'])?>">
<link rel="alternate" hreflang="fil" href="<?=ayooHelpEscape(ayooHelpUrl($slug,'tl'))?>">
<link rel="alternate" hreflang="en" href="<?=ayooHelpEscape(ayooHelpUrl($slug,'en'))?>">
<title><?=ayooHelpEscape($page['label'])?> | AYOO Help Center</title>
<link rel="icon" type="image/webp" href="/admin/assets/ayoo-logo-full.webp">
<link rel="stylesheet" href="/help/assets/help.css?v=2"></head><body>
<header class="help-header"><div class="help-wrap help-nav"><a class="help-brand" href="/" aria-label="AYOO homepage"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a><nav aria-label="Help navigation"><a href="<?=ayooHelpEscape(ayooHelpHome($helpLang))?>"><?=ayooHelpTxt('help')?></a><a href="/partners/"><?=ayooHelpTxt('partner')?></a><a href="/"><?=ayooHelpTxt('back')?> <span aria-hidden="true">↗</span></a></nav><?php ayooHelpLanguageSwitcher($helpLang,$slug); ?></div></header>
<main><section class="article-intro"><div class="help-wrap"><nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/"><?=ayooHelpTxt('home')?></a><span>/</span><a href="<?=ayooHelpEscape(ayooHelpHome($helpLang))?>"><?=ayooHelpTxt('help')?></a><span>/</span><span><?=ayooHelpEscape($page['label'])?></span></nav><span class="help-kicker dark"><?=ayooHelpEscape(strtoupper($page['label']))?></span><h1><?=ayooHelpEscape($page['title'])?></h1><p><?=ayooHelpEscape($page['subtitle'])?></p></div></section>
<div class="help-wrap article-layout"><aside class="article-sidebar"><div class="side-label"><?=ayooHelpTxt('guide_title')?></div><nav class="article-side-nav" aria-label="All help topics">
<?php foreach ($pages as $key=>$menuPage): ?><a <?= $key===$slug?'class="active" aria-current="page"':''?> href="<?=ayooHelpEscape(ayooHelpUrl($key,$helpLang))?>"><?=ayooHelpEscape($menuPage['label'])?></a><?php endforeach; ?>
</nav><div class="sidebar-small"><?=ayooHelpTxt('guide_note')?></div></aside>
<div class="article-content"><div class="article-start"><span class="article-updated"><?=ayooHelpTxt('public_guide')?></span><a href="<?=ayooHelpEscape(ayooHelpHome($helpLang))?>"><?=ayooHelpTxt('all_topics')?></a></div>
<?php foreach ($page['sections'] as $idx=>$section): ?>
<section class="article-block" id="section-<?=($idx+1)?>"><h2><?=ayooHelpEscape($section['title'])?></h2>
<?php foreach ($section['items'] as $item): ?>
<?php switch($item['type']):
case 'p': ?><p><?=ayooHelpEscape($item['text'])?></p><?php break;
case 'note': ?><aside class="article-note"><strong><?=ayooHelpTxt('note')?></strong><p><?=ayooHelpEscape($item['text'])?></p></aside><?php break;
case 'example': ?><div class="article-example"><strong><?=ayooHelpEscape($item['title'])?></strong><p><?=ayooHelpEscape($item['text'])?></p></div><?php break;
case 'list': ?><ul><?php foreach ($item['values'] as $v): ?><li><?=ayooHelpEscape($v)?></li><?php endforeach; ?></ul><?php break;
case 'steps': ?><ol class="article-steps"><?php foreach ($item['values'] as $v): ?><li><?=ayooHelpEscape($v)?></li><?php endforeach; ?></ol><?php break;
case 'faq': ?><div class="faq-accordion"><?php foreach ($item['values'] as $pair): ?><details><summary><?=ayooHelpEscape($pair[0])?></summary><p><?=ayooHelpEscape($pair[1])?></p></details><?php endforeach; ?></div><?php break;
case 'links': ?><div class="article-links"><?php foreach ($item['values'] as $pair): ?><a href="<?=ayooHelpEscape(ayooHelpLink($pair[1], $helpLang))?>"><?=ayooHelpEscape($pair[0])?> <span aria-hidden="true">↗</span></a><?php endforeach; ?></div><?php break;
endswitch; ?>
<?php endforeach; ?></section>
<?php endforeach; ?>
<div class="article-cta"><div><strong><?=ayooHelpTxt('more_questions')?></strong><p><?=ayooHelpTxt('more_info')?></p></div><a class="help-primary" href="<?=ayooHelpEscape(ayooHelpLink($page['cta']['href'],$helpLang))?>"><?=ayooHelpEscape($page['cta']['text'])?> <span aria-hidden="true">→</span></a></div>
</div>
<aside class="article-toc"><span class="side-label"><?=ayooHelpTxt('in_this_page')?></span><nav aria-label="Sections on this page"><?php foreach ($page['sections'] as $i=>$sec): ?><a href="#section-<?=($i+1)?>"><?=ayooHelpEscape($sec['title'])?></a><?php endforeach; ?></nav></aside>
</div></main>
<footer class="help-footer"><div class="help-wrap footer-layout"><div><a href="/" class="footer-mark">AYOO</a><p>Everyday needs, one AYOO.</p></div><div><a href="<?=ayooHelpHome($helpLang)?>"><?=ayooHelpTxt('help')?></a><a href="<?=ayooHelpUrl('about',$helpLang)?>">About AYOO</a><a href="/privacy/"><?=ayooHelpTxt('privacy')?></a><a href="/delete-account/"><?=ayooHelpTxt('delete')?></a></div></div><div class="help-wrap help-copyright">© <?=date('Y')?> AYOO. <?=ayooHelpTxt('copyright')?></div></footer>
</body></html>
