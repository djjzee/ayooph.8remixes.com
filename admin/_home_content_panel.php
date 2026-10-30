<?php
$sliderMode=adminSetting($pdo,'home_slider_mode','hybrid');
if(!in_array($sliderMode,['manual','automatic','hybrid'],true))$sliderMode='hybrid';
$sliderSeconds=max(3,min(15,(int)adminSetting($pdo,'home_slider_interval_seconds','6')));
$manualSlides=json_decode(adminSetting($pdo,'home_slider_manual_json','[]'),true);
if(!is_array($manualSlides))$manualSlides=[];
usort($manualSlides,fn($a,$b)=>(int)($b['priority']??0)<=>(int)($a['priority']??0));
$sliderVendors=rowsQ($pdo,"SELECT v.id,v.business_name,v.business_type,v.banner_path,v.logo_path,COALESCE(vp.rating,4.8) rating,(SELECT COUNT(*) FROM orders o WHERE o.vendor_id=v.id AND o.status='delivered') delivered_orders FROM vendors v JOIN users u ON u.id=v.user_id AND u.status='active' LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE ".adminTrashNotDeleted('vendor','v')." ORDER BY delivered_orders DESC,rating DESC,v.business_name ASC LIMIT 200");
?>
<section class="panel">
  <div class="panel-head"><div><h2>Customer app Home slider</h2><p>All banners use a 3:1 layout. Upload <b>1080×360</b> or larger; AYOO automatically creates a lightweight 1080×360 WebP.</p></div></div>
  <form method="post" action="actions.php" class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));align-items:end">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="home_slider_settings"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
    <label>Slider source<select class="input" name="slider_mode"><option value="hybrid" <?=$sliderMode==='hybrid'?'selected':''?>>Hybrid — campaigns first, then smart stores</option><option value="manual" <?=$sliderMode==='manual'?'selected':''?>>Manual campaigns only</option><option value="automatic" <?=$sliderMode==='automatic'?'selected':''?>>Automatic store banners only</option></select></label>
    <label>Automatic slide interval<input class="input" type="number" name="interval_seconds" min="3" max="15" value="<?=$sliderSeconds?>"><small>Seconds per banner. Customers can still swipe manually.</small></label>
    <button class="btn primary" type="submit">Save slider settings</button>
  </form>
</section>

<section class="panel top-gap">
  <div class="panel-head"><div><h2>Add campaign banner</h2><p>Paid ads, events and promos are placed before automatic recommendations. Higher priority appears first.</p></div></div>
  <form method="post" action="actions.php" enctype="multipart/form-data" class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="home_slider_upload"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>">
    <label style="grid-column:1/-1">3:1 banner (recommended 1080×360)<input class="input" type="file" name="asset" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required></label>
    <label>Campaign title<input class="input" name="title" maxlength="120" placeholder="Example: KFC Weekend Promo"></label>
    <label>Open store when tapped<select class="input" name="vendor_id"><option value="0">No store link</option><?php foreach($sliderVendors as $vendor):?><option value="<?=(int)$vendor['id']?>"><?=e((string)$vendor['business_name'])?></option><?php endforeach;?></select></label>
    <label>Campaign type<select class="input" name="slide_kind"><option value="paid_ad">Paid store ad</option><option value="promo">Promo</option><option value="event">Event</option><option value="custom">AYOO announcement</option></select></label>
    <label>Priority<input class="input" type="number" name="priority" min="0" max="999" value="100"><small>999 is first; 0 is last.</small></label>
    <label>Start date (optional)<input class="input" type="datetime-local" name="starts_at"></label>
    <label>End date (optional)<input class="input" type="datetime-local" name="ends_at"></label>
    <button class="btn primary" type="submit" style="grid-column:1/-1">Add to Home slider</button>
  </form>
</section>

<section class="panel top-gap">
  <div class="panel-head"><div><h2>Manual campaign rotation</h2><p>Turn slides on or off and change their order without replacing the image.</p></div></div>
  <?php if(!$manualSlides):?><p class="muted">No manual campaigns yet. Hybrid or Automatic mode can still show eligible store banners.</p><?php endif;?>
  <div style="display:grid;gap:14px">
  <?php foreach($manualSlides as $slide):$slideId=(string)($slide['id']??'');?>
    <article style="display:grid;grid-template-columns:minmax(240px,420px) 1fr;gap:16px;padding:14px;border:1px solid #ece5ef;border-radius:16px">
      <img src="../<?=e(ltrim((string)($slide['image_url']??''),'/'))?>" alt="" style="width:100%;aspect-ratio:3/1;object-fit:cover;border-radius:11px;background:#f3edf6">
      <div>
        <form method="post" action="actions.php" class="form-grid" style="grid-template-columns:2fr 110px auto;align-items:end">
          <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="home_slider_update"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><input type="hidden" name="slide_id[]" value="<?=e($slideId)?>">
          <label>Title<input class="input" name="title[]" maxlength="120" value="<?=e((string)($slide['title']??''))?>"></label>
          <label>Priority<input class="input" type="number" name="priority[]" min="0" max="999" value="<?=(int)($slide['priority']??0)?>"></label>
          <label class="check-row"><input type="checkbox" name="active[]" value="<?=e($slideId)?>" <?=!empty($slide['active'])?'checked':''?>> Active</label>
          <div class="muted" style="grid-column:1/-1"><?=e(strtoupper(str_replace('_',' ',(string)($slide['kind']??'custom'))))?><?=!empty($slide['vendor_id'])?' · Store #'.(int)$slide['vendor_id']:''?><?=!empty($slide['ends_at'])?' · until '.e((string)$slide['ends_at']):''?></div>
          <button class="btn primary" type="submit">Save slide</button>
        </form>
        <form method="post" action="actions.php" onsubmit="return confirm('Remove this slide from rotation? The image file will be preserved.')" style="margin-top:8px"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="home_slider_delete"><input type="hidden" name="slide_id" value="<?=e($slideId)?>"><input type="hidden" name="return_to" value="<?=e($_SERVER['REQUEST_URI'])?>"><button class="btn danger" type="submit">Remove from rotation</button></form>
      </div>
    </article>
  <?php endforeach;?>
  </div>
</section>

<section class="panel top-gap">
  <div class="panel-head"><div><h2>Automatic recommendation rules</h2><p>No manual image upload is needed. The app uses each store's mobile-optimized 1080×360 WebP banner.</p></div></div>
  <div class="stats-grid"><div><small>1 · Campaign priority</small><b>Paid ads, promos and events</b></div><div><small>2 · Customer interest</small><b>Searches, favorites, visits and orders</b></div><div><small>3 · Store quality</small><b>Sales, completed orders and rating</b></div></div>
  <p class="muted">Only active stores with a store-page banner can enter automatic rotation. A customer with no history receives the highest-rated and best-selling stores first.</p>
</section>
