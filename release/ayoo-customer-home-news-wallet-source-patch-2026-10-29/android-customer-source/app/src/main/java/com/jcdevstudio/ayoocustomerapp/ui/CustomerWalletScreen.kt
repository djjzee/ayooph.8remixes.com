package com.jcdevstudio.ayoocustomerapp.ui

import android.net.Uri
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountBalanceWallet
import androidx.compose.material.icons.filled.KeyboardArrowDown
import androidx.compose.material.icons.filled.KeyboardArrowUp
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import com.jcdevstudio.ayoocustomerapp.R
import com.jcdevstudio.ayoocustomerapp.core.network.AyooApiClient
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.util.Locale
import java.util.UUID

private val walletPink=Color(0xFFFF0AAE)
private val walletPurple=Color(0xFF7026DF)
private val walletInk=Color(0xFF21142C)
private val walletMuted=Color(0xFF806F8B)
private val walletSoft=Color(0xFFFFF5FC)
private fun walletPeso(cents:Long)="₱%,.2f".format(Locale.US,cents/100.0)
private fun walletDateKey(value:String)=value.take(10).ifBlank{"Unknown date"}
private fun walletDateLabel(value:String):String=runCatching{
    val input=java.text.SimpleDateFormat("yyyy-MM-dd",Locale.US)
    val output=java.text.SimpleDateFormat("MMMM d, yyyy",Locale.US)
    output.format(input.parse(value)!!)
}.getOrDefault(value)

@Composable
internal fun CustomerWalletScreen(state:AyooState) {
    val token=state.walletAuthToken
    if(token.isNullOrBlank()) { Column(Modifier.padding(24.dp)){Text("Log in to use AYOO Pay");Button(onClick={state.navigate(Screen.Login,false)}){Text("Log in")}};return }
    val context=LocalContext.current
    val scope=rememberCoroutineScope()
    val draft=remember {RegistrationDraft(context)}
    val userKey=state.currentUser?.id.toString()
    var data by remember {mutableStateOf<JSONObject?>(null)}
    var methods by remember {mutableStateOf<List<String>>(emptyList())}
    var amount by remember {mutableStateOf("")}
    var error by remember {mutableStateOf<String?>(null)}
    var note by remember {mutableStateOf<String?>(null)}
    var busy by remember {mutableStateOf(false)}
    var showTopUp by remember {mutableStateOf(false)}
    var reference by remember {mutableStateOf(draft.read("wallet_topup_$userKey",""))}
    var pendingUrl by remember {mutableStateOf("")}
    var requestKey by remember {mutableStateOf(draft.read("wallet_request_$userKey","").takeIf {it.isNotBlank()})}
    var paymentPage by remember {mutableStateOf<String?>(null)}
    var reload by remember {mutableIntStateOf(0)}

    fun topUp() {
        val cents=runCatching{java.math.BigDecimal(amount).movePointRight(2).longValueExact()}.getOrNull()
        if(cents==null||cents !in 2000..5000000){error="Enter an amount from ₱20 to ₱50,000.";return}
        if("gcash" !in methods){error="GCash top-up is temporarily unavailable.";return}
        if(busy||reference.isNotBlank())return
        busy=true;error=null
        if(requestKey==null){requestKey=UUID.randomUUID().toString();draft.write("wallet_request_$userKey",requestKey!!)}
        scope.launch {try {
            val response=AyooApiClient.walletRequest(token,"topup.php",JSONObject().put("amount",amount).put("payment_method","gcash").put("request_key",requestKey).put("channel","android"))
            val url=Uri.parse(response.optString("checkout_url"));require(url.toString().isBlank() || paymentAuthorizationUrl(url.toString())){"Invalid payment destination."}
            pendingUrl=url.toString();reference=response.getString("reference");draft.write("wallet_topup_$userKey",reference);showTopUp=false;paymentPage=pendingUrl.takeIf { it.isNotBlank() }
        }catch(e:Exception){error=e.message ?: "Unable to start top-up."}finally{busy=false}}
    }

    paymentPage?.let { destination -> WalletPaymentDialog(destination,onClose={paymentPage=null;reload++},onReturn={paymentPage=null;reload++}) }
    if(showTopUp) AlertDialog(
        onDismissRequest={if(!busy)showTopUp=false},
        title={Text("Top up AYOO Pay",fontWeight=FontWeight.Bold)},
        text={Column(verticalArrangement=Arrangement.spacedBy(14.dp)){
            Text("Enter an amount, then approve the payment securely in GCash.",color=walletMuted,fontSize=13.sp)
            OutlinedTextField(amount,{if(!busy){amount=it;requestKey=null;draft.write("wallet_request_$userKey","");error=null}},label={Text("Amount (₱)")},keyboardOptions=androidx.compose.foundation.text.KeyboardOptions(keyboardType=KeyboardType.Decimal),singleLine=true,modifier=Modifier.fillMaxWidth())
            Surface(onClick={topUp()},enabled=!busy&&reference.isBlank()&&"gcash" in methods,shape=RoundedCornerShape(16.dp),color=Color(0xFFF5FAFF),border=androidx.compose.foundation.BorderStroke(1.dp,Color(0xFFD9E8FF))){
                Row(Modifier.fillMaxWidth().padding(15.dp),verticalAlignment=Alignment.CenterVertically){Image(painterResource(R.drawable.pay_gcash),"GCash",Modifier.size(48.dp).clip(RoundedCornerShape(12.dp)));Spacer(Modifier.width(12.dp));Column(Modifier.weight(1f)){Text("GCash",fontWeight=FontWeight.Bold,fontSize=16.sp);Text("Continue to secure payment",color=walletMuted,fontSize=12.sp)};Text("›",color=walletPurple,fontSize=28.sp)}
            }
            if(busy)LinearProgressIndicator(Modifier.fillMaxWidth(),color=walletPink)
            error?.let{Text(it,color=MaterialTheme.colorScheme.error,fontSize=12.sp)}
        }},
        confirmButton={},dismissButton={TextButton(onClick={showTopUp=false},enabled=!busy){Text("Cancel")}}
    )

    LaunchedEffect(reference,reload) {
        if(reference.isBlank())return@LaunchedEffect
        repeat(8) {
            kotlinx.coroutines.delay(3000)
            val pending=runCatching{AyooApiClient.walletRequest(token,"status.php?reference="+Uri.encode(reference))}.getOrNull()
            if(pending?.optString("status")=="paid") {paymentPage=null;reference="";draft.write("wallet_topup_$userKey","");requestKey=null;draft.write("wallet_request_$userKey","");note="Top-up received.";reload++;return@LaunchedEffect}
        }
    }
    val owner=LocalLifecycleOwner.current
    DisposableEffect(owner) {val observer=LifecycleEventObserver{_,event->if(event==Lifecycle.Event.ON_RESUME)reload++};owner.lifecycle.addObserver(observer);onDispose{owner.lifecycle.removeObserver(observer)}}
    LaunchedEffect(reload) {
        try {
            if(reference.isNotBlank()) {
                val pending=AyooApiClient.walletRequest(token,"status.php?reference="+Uri.encode(reference));val status=pending.getString("status");pendingUrl=pending.optString("checkout_url","");note=if(status=="paid")"Top-up received." else "Top-up: $status"
                if(status in listOf("paid","failed","expired","cancelled")){paymentPage=null;reference="";draft.write("wallet_topup_$userKey","");requestKey=null;draft.write("wallet_request_$userKey","")}
            }
            data=AyooApiClient.walletRequest(token)
            val settings=AyooApiClient.walletRequest(token,"methods.php")
            val list=settings.optJSONArray("topup_methods")
            methods=if(list==null)emptyList() else (0 until list.length()).map{list.getString(it)}
            error=null
        }catch(e:Exception){error=e.message ?: "Unable to load AYOO Pay."}
    }

    val expandedDates=remember { mutableStateMapOf<String,Boolean>() }
    val activityRows=remember(data) {
        val entries=data?.optJSONArray("entries")
        if(entries==null)emptyList() else (0 until entries.length()).map { entries.getJSONObject(it) }
    }
    val activityByDate=activityRows.groupBy { walletDateKey(it.optString("created_at")) }

    LazyColumn(Modifier.fillMaxSize().background(Color(0xFFFFFAFE)),contentPadding=PaddingValues(12.dp),verticalArrangement=Arrangement.spacedBy(10.dp)) {
        item {
            Surface(shape=RoundedCornerShape(18.dp),color=Color.Transparent,shadowElevation=4.dp) {
                Column(Modifier.fillMaxWidth().background(Brush.linearGradient(listOf(walletPink,walletPurple))).padding(14.dp)) {
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.Top) {
                        Column(Modifier.weight(1f)) {
                            Text("Available balance",color=Color.White.copy(alpha=.86f),fontSize=12.sp)
                            Text(data?.let{walletPeso(it.optLong("balance_cents"))} ?: "—",fontSize=30.sp,fontWeight=FontWeight.Black,color=Color.White,maxLines=1)
                        }
                        Surface(shape=CircleShape,color=Color.White.copy(alpha=.18f),modifier=Modifier.size(44.dp)) {
                            Box(contentAlignment=Alignment.Center){Icon(Icons.Filled.AccountBalanceWallet,"AYOO Pay wallet",tint=Color.White,modifier=Modifier.size(25.dp))}
                        }
                    }
                    Spacer(Modifier.height(10.dp));Row(horizontalArrangement=Arrangement.spacedBy(9.dp)){
                        Button(onClick={error=null;showTopUp=true},modifier=Modifier.weight(1f),colors=ButtonDefaults.buttonColors(containerColor=Color.White,contentColor=walletPurple),shape=RoundedCornerShape(13.dp)){Text("Top up",fontWeight=FontWeight.Bold)}
                        IconButton(onClick={reload++},enabled=!busy,modifier=Modifier.background(Color.White.copy(alpha=.16f),CircleShape)){Icon(Icons.Filled.Refresh,"Refresh balance",tint=Color.White)}
                    }
                }
            }
        }
        error?.let{item{Text(it,color=MaterialTheme.colorScheme.error,fontSize=12.sp)}}
        note?.let{item{Surface(shape=RoundedCornerShape(12.dp),color=Color(0xFFEAF9F0)){Text(it,Modifier.fillMaxWidth().padding(12.dp),color=Color(0xFF137A47),fontSize=13.sp)}}}
        if(reference.isNotBlank()&&pendingUrl.isNotBlank())item{OutlinedButton(onClick={paymentPage=pendingUrl.takeIf { it.isNotBlank() }},modifier=Modifier.fillMaxWidth()){Text("Continue pending top-up")}}
        item{Text("Recent activity",fontSize=18.sp,fontWeight=FontWeight.Bold,color=walletInk)}
        if(activityRows.isEmpty())item{Surface(shape=RoundedCornerShape(14.dp),color=Color.White,shadowElevation=1.dp){Text("Your payments, top-ups and refunds will appear here.",Modifier.fillMaxWidth().padding(16.dp),color=walletMuted)}}
        activityByDate.forEach { (date,entries) ->
            item(key="wallet-date-$date") {
                Surface(
                    modifier=Modifier.fillMaxWidth().clickable{expandedDates[date]=!(expandedDates[date]?:false)},
                    shape=RoundedCornerShape(13.dp),color=Color.White,shadowElevation=1.dp
                ) {
                    Row(Modifier.fillMaxWidth().padding(horizontal=14.dp,vertical=13.dp),verticalAlignment=Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)){Text(walletDateLabel(date),fontWeight=FontWeight.Bold,color=walletInk);Text("${entries.size} activit${if(entries.size==1)"y" else "ies"}",fontSize=11.sp,color=walletMuted)}
                        Icon(if(expandedDates[date]==true)Icons.Filled.KeyboardArrowUp else Icons.Filled.KeyboardArrowDown,if(expandedDates[date]==true)"Hide activities" else "Show activities",tint=walletPink)
                    }
                }
            }
            if(expandedDates[date]==true) items(entries,key={"wallet-entry-${it.optLong("id")}"}) { entry ->
                Surface(shape=RoundedCornerShape(12.dp),color=Color.White,shadowElevation=1.dp) {
                    Row(Modifier.fillMaxWidth().padding(12.dp),verticalAlignment=Alignment.CenterVertically) {
                        Surface(shape=CircleShape,color=walletSoft){Icon(Icons.Filled.AccountBalanceWallet,null,tint=walletPink,modifier=Modifier.padding(8.dp).size(17.dp))}
                        Spacer(Modifier.width(9.dp))
                        Column(Modifier.weight(1f)){Text(entry.optString("description"),fontWeight=FontWeight.SemiBold,fontSize=13.sp,maxLines=2);Text(entry.optString("created_at"),color=walletMuted,fontSize=10.sp)}
                        Text(walletPeso(entry.getLong("amount_cents")),fontWeight=FontWeight.Bold,color=if(entry.getLong("amount_cents")>0)Color(0xFF168457) else walletInk)
                    }
                }
            }
        }
        item{Spacer(Modifier.height(10.dp))}
    }
}

