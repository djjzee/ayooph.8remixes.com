<?php
// Included only from the authenticated Pabili Stores controller.
if(!isset($admin,$pdo,$r)||!$r)return;
if(!ayooPcMediaReady($pdo)):?>
<p class="brand-estimate-note">Apply SQL 008 to enable store page banner and front page poster uploads.</p>
<?php else:?>
<section class="brand-form"><h3>Store page banner &amp; front page poster</h3><a href="/pabili/?branch=<?=rawurlencode($r['branch_key'])?>" target="_blank" rel="noopener noreferrer">Preview Pabili store page ↗</a>
<p>Choose a shared brand default or an image for this branch only. Branch images take priority over the shared default. Existing vendor images are preserved. JPG, PNG or WebP, up to 5 MB; saved as WebP.</p>
<?php foreach(['pabili_banner'=>['Store page banner','banner_path','3:1 crop · saved as optimized 1080 × 360 WebP. Shown inside the store page.'],'pabili_poster'=>['Front page poster','poster_path','16:9 crop · saved as optimized 960 × 540 WebP. Shown on the Pabili store card.']] as $kind=>[$label,$field,$hint]):?>
<form method="post" enctype="multipart/form-data" class="brand-asset-form">
<input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="upload_asset"><input type="hidden" name="brand" value="<?=e($r['brand_slug'])?>"><input type="hidden" name="branch_key" value="<?=e($r['branch_key'])?>"><input type="hidden" name="kind" value="<?=$kind?>">
<label><?=e($label)?><input type="file" name="image" accept="image/jpeg,image/png,image/webp" required><small><?=e($hint)?></small></label>
<label>Apply to<select name="asset_scope" required><option value="brand"><?=e($r['display_name'])?> — shared default for all branches</option><option value="branch"><?=e($r['branch_name'])?> — this branch only</option></select></label>
<button>Upload <?=e(strtolower($label))?></button>
<?php if($url=ayooPcMediaUrl($r[$field]??null)):?><a href="<?=e($url)?>" target="_blank" rel="noopener noreferrer"><img src="<?=e($url)?>" alt="<?=e($label)?> preview" style="width:200px;max-width:100%;aspect-ratio:<?=$kind==='pabili_banner'?'3':'16/9'?>;object-fit:cover;border-radius:10px"></a><?php else:?><small>No <?=e(strtolower($label))?> uploaded yet.</small><?php endif?>
</form>
<?php endforeach?></section>
<?php endif?>
