<?php
declare(strict_types=1);
/** Shared Master-category presentation used by Admin and customer storefronts. */
function ayooSoProductCategoryKey(string $name):string {
    return preg_replace('/[^a-z0-9]+/','',strtolower(str_replace('&','and',$name)))??'';
}
function ayooSoProductNavigation(string $brand,array $categories):array {
    $groups=[];
    if($brand==='jollibee'){
        $definitions=[
            'breakfast'=>['Breakfast',['breakfast']],
            'new-products'=>['New Products',['newproducts','new']],
            'family-super-meals'=>['Family Super Meals',['familysupermeals','familymeals']],
            'super-meals'=>['Super Meals',['supermeals']],
            'chickenjoy'=>['Chickenjoy',['chickenjoy']],
            'burgers'=>['Burgers',['burgers','burger']],
            'spaghetti-palabok'=>['Jolly Spaghetti & Palabok',['jollyspaghettiandpalabok','spaghettiandpalabok','spaghettipalabok','spaghetti','jollyspaghetti','palabok','palabokfiesta','pasta']],
            'burger-steak-fillet'=>['Burger Steak & Chicken Fillet',['burgersteakandchickenfillet','burgersteakchickenfillet','burgersteak','chickenfillet']],
            'sandwiches-pies'=>['Sandwiches & Savory Pies',['sandwichesandsavorypies','sandwichessavorypies','sandwiches','savorypies']],
            'chicken-nuggets'=>['Chicken Nuggets',['chickennuggets','nuggets']],
            'fries-sides'=>['Fries & Sides',['friesandsides','friessides','fries','sides']],
            'desserts-pies'=>['Desserts & Sweet Pies',['dessertsandsweetpies','dessertssweetpies','dessertsandpies','dessertspies','desserts','sweetpies']],
            'beverages'=>['Beverages',['beverages','drinks']],
            'kids-meal'=>['Jollibee Kids Meal',['jollibeekidsmeal','jollibeekidsmeals','kidsmeal','kidsmeals']],
        ];
        foreach($definitions as $key=>[$label,$aliases])$groups[$key]=['label'=>$label,'ids'=>[],'count'=>0,'aliases'=>$aliases];
    }
    foreach($categories as $category){
        $nameKey=ayooSoProductCategoryKey((string)$category['name']);$found=null;
        foreach($groups as $key=>$group)if(in_array($nameKey,$group['aliases'],true)){$found=$key;break;}
        if($found===null){$found='category-'.(int)$category['id'];$groups[$found]=['label'=>$category['name'],'ids'=>[],'count'=>0,'aliases'=>[$nameKey]];}
        $groups[$found]['ids'][]=(int)$category['id'];$groups[$found]['count']+=(int)($category['product_count']??0);
    }
    return $groups;
}
