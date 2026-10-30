<?php
if(!isset($pdo,$r,$admin))exit;
$prices=$pdo->prepare('SELECT * FROM ayoo_food_price_research WHERE branch_key=? ORDER BY item_name');$prices->execute([$r['branch_key']]);$references=$prices->fetchAll(PDO::FETCH_ASSOC);
?>
<details class="brand-menu"><summary>Foodpanda / public price references · <?=count($references)?></summary>
<p>Reference snapshots only. Foodpanda prices may differ from the store counter and may depend on size, options or promos. This is partial public-page coverage, not a complete live menu. Choose the exact item, verify the final price, and save it in Branch menu &amp; prices below. No automatic publishing or price changes.</p>
<div class="brand-reference-table"><table><thead><tr><th>Exact source item</th><th>Observed price</th><th>Type</th><th>Source</th></tr></thead><tbody>
<?php foreach($references as $reference):?><tr><td><?=e($reference['item_name'])?></td><td>₱<?=number_format((float)$reference['observed_amount_php'],2)?></td><td><?=e($reference['price_kind'])?></td><td><?php if(preg_match('#^https://#i',(string)$reference['reference_url'])):?><a href="<?=e($reference['reference_url'])?>" target="_blank" rel="noopener noreferrer">View branch menu ↗</a><?php endif?><small><?=e($reference['research_recorded_at'])?> · recorded, not verified</small></td></tr><?php endforeach?></tbody></table></div>
</details>
