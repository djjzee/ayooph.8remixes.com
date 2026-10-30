<?php
declare(strict_types=1);

function ayooOrderDisplayNumber(PDO $pdo,int $orderId):string
{
    try{$st=$pdo->prepare('SELECT display_order_number FROM orders WHERE id=?');$st->execute([$orderId]);$n=$st->fetchColumn();if($n!==false&&$n!==null)return str_pad((string)(int)$n,4,'0',STR_PAD_LEFT);}catch(Throwable $ignored){}
    return str_pad((string)((($orderId-1)%9999)+1),4,'0',STR_PAD_LEFT);
}

/** Caller must already own an order transaction. Internal order_no remains globally unique. */
function ayooAssignOrderDisplayNumber(PDO $pdo,int $orderId):string
{
    try{
        $pdo->exec("INSERT IGNORE INTO ayoo_order_display_sequence(sequence_key,current_value) VALUES('orders',0)");
        $st=$pdo->query("SELECT current_value FROM ayoo_order_display_sequence WHERE sequence_key='orders' FOR UPDATE");
        $next=((int)$st->fetchColumn()%9999)+1;
        $pdo->prepare("UPDATE ayoo_order_display_sequence SET current_value=? WHERE sequence_key='orders'")->execute([$next]);
        $pdo->prepare('UPDATE orders SET display_order_number=? WHERE id=?')->execute([$next,$orderId]);
        return str_pad((string)$next,4,'0',STR_PAD_LEFT);
    }catch(Throwable $ignored){return ayooOrderDisplayNumber($pdo,$orderId);}
}
