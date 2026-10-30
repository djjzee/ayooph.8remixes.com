package com.jcdevstudio.ayoocustomerapp.ui

import android.Manifest
import android.content.Context
import android.content.Intent
import android.os.Build
import android.provider.Settings
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Menu
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.text.HtmlCompat
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerOrderDetail
import com.jcdevstudio.ayoocustomerapp.notifications.CustomerPush
import kotlinx.coroutines.launch
import kotlinx.coroutines.CancellationException
import org.json.JSONObject

@Composable
internal fun CustomerPushNavigation(state: AyooState, visible: Boolean) {
    val context = LocalContext.current
    val id = CustomerPush.pendingId
    var error by remember { mutableStateOf<String?>(null) }
    var retry by remember { mutableIntStateOf(0) }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { CustomerPush.schedule(context) }
    LaunchedEffect(state.currentUser?.id, visible) {
        if (state.isLoggedIn && visible) {
            CustomerPush.schedule(context)
            val prefs = context.getSharedPreferences("ayoo_push_v2", Context.MODE_PRIVATE)
            if (Build.VERSION.SDK_INT >= 33 && !prefs.getBoolean("permission_requested", false)) {
                prefs.edit().putBoolean("permission_requested", true).apply()
                permission.launch(Manifest.permission.POST_NOTIFICATIONS)
            }
        }
    }
    LaunchedEffect(id, state.currentUser?.id, state.screen, visible, retry) {
        if (id == null || !visible || !state.isLoggedIn || state.screen in listOf(Screen.Splash, Screen.Login, Screen.Register)) return@LaunchedEffect
        val token = state.walletAuthToken ?: return@LaunchedEffect
        runCatching { CustomerPush.request(token, "customer/notifications.php?action=resolve&notification_id=$id") }
            .onSuccess { data ->
                if (state.walletAuthToken != token) return@onSuccess
                val route = data.getJSONObject("route"); val order = route.optString("order_no")
                val target = when (route.getString("type")) {
                    "ORDER_ACCEPTED", "RIDER_ASSIGNED", "ORDER_PICKED_UP", "DELIVERY_STARTED", "RIDER_500M_AWAY", "RIDER_100M_AWAY" -> order.takeIf { it.isNotBlank() }?.let { Screen.TrackOrder(it) }
                    "ORDER_CANCELLED" -> order.takeIf { it.isNotBlank() }?.let { Screen.OrderDetail(it) }
                    "NEW_CHAT_MESSAGE" -> order.takeIf { it.isNotBlank() }?.let { Screen.OrderChat(it) }
                    "PAYMENT_ISSUE_REFUND" -> order.takeIf { it.isNotBlank() }?.let { Screen.PaymentDetail(it) }
                    "VENDOR_DEAL", "AYOO_PROMO", "AYOO_NEWS" -> route.optLong("content_id").takeIf { it > 0 }?.let { Screen.NewsDetail(it) }
                    "TEST_PUSH" -> Screen.PushTest(data.getString("title"), data.getString("message"))
                    else -> null
                }
                if (target == null) { error = "This notification cannot be opened."; return@onSuccess }
                runCatching { CustomerPush.request(token, "customer/notifications.php", JSONObject().put("action", "read").put("notification_id", id)) }
                CustomerPush.consume(context, id); error = null; state.navigate(target)
            }.onFailure { if(it is CancellationException)throw it; error = it.message ?: "Unable to open this notification." }
    }
    if (error != null) AlertDialog(onDismissRequest = { id?.let { CustomerPush.consume(context, it) }; error = null },
        title = { Text("Notification") }, text = { Text(error!!) },
        confirmButton = { TextButton(onClick = { error = null; retry++ }) { Text("Try again") } },
        dismissButton = { TextButton(onClick = { id?.let { CustomerPush.consume(context, it) }; error = null }) { Text("Close") } })
}

private val PushLight = lightColorScheme(primary=Color(0xFFC000C8),onPrimary=Color.White,background=Color(0xFFF7F8FC),onBackground=Color(0xFF202134),surface=Color.White,onSurface=Color(0xFF202134),surfaceVariant=Color(0xFFFCEBFC),onSurfaceVariant=Color(0xFF687083),outline=Color(0xFFDADCE7),error=Color(0xFFBD4054))
private val PushDark = darkColorScheme(primary=Color(0xFFC900CE),onPrimary=Color.White,background=Color(0xFF171827),onBackground=Color(0xFFF5F3FA),surface=Color(0xFF242539),onSurface=Color(0xFFF5F3FA),surfaceVariant=Color(0xFF303149),onSurfaceVariant=Color(0xFFB5B8CC),outline=Color(0xFF666880),error=Color(0xFFFF8798))
internal object PushAppearance { var mode by mutableStateOf("light") }
internal object PushNewsNavigation { var filter by mutableStateOf("all") }
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun CustomerPushShell(state: AyooState, title: String, content: @Composable () -> Unit) {
    val context=LocalContext.current
    val drawer=rememberDrawerState(DrawerValue.Closed)
    val scope=rememberCoroutineScope()
    LaunchedEffect(Unit) { PushAppearance.mode=context.getSharedPreferences("ayoo_push_v2",Context.MODE_PRIVATE).getString("theme","light")?:"light" }
    val dark = PushAppearance.mode=="dark" || (PushAppearance.mode=="system" && isSystemInDarkTheme())
    MaterialTheme(colorScheme=if(dark)PushDark else PushLight) {
        ModalNavigationDrawer(drawerState=drawer,drawerContent={
            ModalDrawerSheet {
                Text("News & Promotions",style=MaterialTheme.typography.titleLarge,modifier=Modifier.padding(20.dp,28.dp,20.dp,14.dp))
                listOf("all" to "All Updates","news" to "AYOO News","promo" to "AYOO Promotions","vendor_deal" to "Food Vendor Deals").forEach { (key,label) ->
                    NavigationDrawerItem(
                        label={Text(label)},
                        selected=state.screen==Screen.News&&PushNewsNavigation.filter==key,
                        onClick={scope.launch{drawer.close()};PushNewsNavigation.filter=key;state.navigate(Screen.News,false)},
                        modifier=Modifier.padding(horizontal=10.dp,vertical=2.dp)
                    )
                }
                HorizontalDivider(Modifier.padding(vertical=8.dp))
                NavigationDrawerItem(label={Text("Notifications")},selected=state.screen==Screen.NotificationHistory,onClick={scope.launch{drawer.close()};state.navigate(Screen.NotificationHistory,false)},modifier=Modifier.padding(horizontal=10.dp,vertical=2.dp))
                NavigationDrawerItem(label={Text("Settings")},selected=state.screen==Screen.NotificationSettings,onClick={scope.launch{drawer.close()};state.navigate(Screen.NotificationSettings,false)},modifier=Modifier.padding(horizontal=10.dp,vertical=2.dp))
                Spacer(Modifier.weight(1f))
                TextButton(onClick={scope.launch{drawer.close()};state.back()},modifier=Modifier.padding(16.dp)){Icon(Icons.Default.ArrowBack,"Back");Spacer(Modifier.width(8.dp));Text("Back")}
            }
        }) {
            Scaffold(containerColor=MaterialTheme.colorScheme.background,topBar={ TopAppBar(title={Text(title)},navigationIcon={IconButton(onClick={scope.launch{drawer.open()}}){Icon(Icons.Default.Menu,"Open news menu")}}) }) { padding ->
                Surface(Modifier.fillMaxSize().padding(padding),color=MaterialTheme.colorScheme.background) {
                    if(state.isLoggedIn) content() else Column(Modifier.padding(20.dp)){Text("Log in to view your notifications and news.");Button(onClick={state.navigate(Screen.Login)}){Text("Log in")}}
                }
            }
        }
    }
}
private fun jsonRows(data: JSONObject, key: String): List<JSONObject> {
    val rows=data.optJSONArray(key)?:return emptyList()
    return (0 until rows.length()).map { rows.getJSONObject(it) }
}
private fun JSONObject.text(key:String):String? = optString(key).takeIf{it.isNotBlank()&&it!="null"}
private fun openNotificationSettings(context:Context) {
    val intent=if(Build.VERSION.SDK_INT>=26)Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE,context.packageName)
        else Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS,Uri.parse("package:${context.packageName}"))
    context.startActivity(intent)
}

@Composable
internal fun CustomerNewsScreen(state: AyooState) {
    val scope=rememberCoroutineScope();var rows by remember {mutableStateOf<List<JSONObject>>(emptyList())};var error by remember {mutableStateOf<String?>(null)};var busy by remember{mutableStateOf(false)};var next by remember{mutableStateOf<Long?>(null)};val filter=PushNewsNavigation.filter
    suspend fun load(more:Boolean=false) {val token=state.walletAuthToken?:return;busy=true;runCatching{CustomerPush.request(token,"customer/news.php"+(if(more&&next!=null)"?before_id=$next" else ""))}.onSuccess{rows=(if(more)rows else emptyList())+jsonRows(it,"content");next=if(it.isNull("next_before_id"))null else it.optLong("next_before_id");error=null}.onFailure{error=it.message};busy=false}
    LaunchedEffect(Unit){load()}
    LazyColumn(contentPadding=PaddingValues(bottom=20.dp),verticalArrangement=Arrangement.spacedBy(12.dp)) {
        if(busy)item{CircularProgressIndicator()}
        error?.let{item{Text(it,color=MaterialTheme.colorScheme.error);TextButton(onClick={scope.launch{load()}}){Text("Retry")}}}
        items(rows.filter{filter=="all"||it.optString("kind")==filter||(filter=="news"&&it.optString("kind")=="announcement")},key={it.getLong("id")}) { c ->
            Card(Modifier.fillMaxWidth().padding(horizontal=12.dp).clickable{state.navigate(Screen.NewsDetail(c.getLong("id")))}) {Column(verticalArrangement=Arrangement.spacedBy(0.dp)){
                c.text("cover_image")?.let{AyooRemoteImage(it,"",Modifier.fillMaxWidth().aspectRatio(16f/9f),ContentScale.Crop)}
                Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(8.dp)) {
                Text(c.optString("kind").replace('_',' '),style=MaterialTheme.typography.labelMedium)
                Text(c.getString("title"),style=MaterialTheme.typography.titleMedium); Text(c.getString("push_message"))
                c.text("vendor_name")?.let{Text(it)}
                c.text("expires_at")?.let{Text("Valid until $it UTC",style=MaterialTheme.typography.labelMedium)}
                }
            }}
        }
        if(!busy&&rows.isEmpty()&&error==null)item{Text("No current news or promotions. Check back soon.")}
        if(next!=null)item{TextButton(enabled=!busy,onClick={scope.launch{load(true)}}){Text("Load more")}}
    }
}
@Composable
internal fun CustomerNewsDetail(state: AyooState,id:Long) {
    var content by remember(id){mutableStateOf<JSONObject?>(null)};var error by remember(id){mutableStateOf<String?>(null)};var retry by remember{mutableIntStateOf(0)}
    LaunchedEffect(id,retry){state.walletAuthToken?.let{token->runCatching{CustomerPush.request(token,"customer/news.php?id=$id")}.onSuccess{content=jsonRows(it,"content").firstOrNull();error=null}.onFailure{error=it.message}}}
    Column(Modifier.verticalScroll(rememberScrollState()),verticalArrangement=Arrangement.spacedBy(0.dp)) {
        error?.let{Column(Modifier.padding(20.dp)){Text(it,color=MaterialTheme.colorScheme.error);TextButton(onClick={retry++}){Text("Retry")}}}
        val c=content
        if(c==null&&error==null)Box(Modifier.fillMaxWidth().padding(32.dp),contentAlignment=Alignment.Center){CircularProgressIndicator()}
        if(c!=null) {
            c.text("cover_image")?.let{AyooRemoteImage(it,"",Modifier.fillMaxWidth().aspectRatio(3f/4f),ContentScale.Fit)}
            Column(Modifier.padding(20.dp),verticalArrangement=Arrangement.spacedBy(14.dp)) {
                Text(c.getString("title"),style=MaterialTheme.typography.headlineSmall)
                c.text("vendor_name")?.let{Text(it,fontWeight=FontWeight.SemiBold)}
                Text(c.getString("push_message"),style=MaterialTheme.typography.titleMedium)
                Text(HtmlCompat.fromHtml(c.getString("body_html"),HtmlCompat.FROM_HTML_MODE_COMPACT).toString())
                c.text("starts_at")?.let{Text("Valid from $it UTC")}; c.text("expires_at")?.let{Text("Valid until $it UTC")}
                c.optLong("vendor_id").takeIf{it>0}?.let{vendor->Button(onClick={state.navigate(Screen.StoreDetail(vendor.toString()))}){Text("Visit vendor")}}
            }
        }
    }
}
@Composable
internal fun CustomerNotificationHistory(state:AyooState) {
    val context=LocalContext.current;val scope=rememberCoroutineScope();var rows by remember{mutableStateOf<List<JSONObject>>(emptyList())};var error by remember{mutableStateOf<String?>(null)};var busy by remember{mutableStateOf(false)};var next by remember{mutableStateOf<Long?>(null)};var unread by remember{mutableIntStateOf(0)}
    suspend fun load(more:Boolean=false){val token=state.walletAuthToken?:return;busy=true;runCatching{CustomerPush.request(token,"customer/notifications.php?action=history"+(if(more&&next!=null)"&before_id=$next" else ""))}.onSuccess{rows=(if(more)rows else emptyList())+jsonRows(it,"notifications");next=if(it.isNull("next_before_id"))null else it.optLong("next_before_id");unread=it.optInt("unread_count");error=null}.onFailure{error=it.message};busy=false}
    LaunchedEffect(Unit){load()}
    LazyColumn(contentPadding=PaddingValues(16.dp),verticalArrangement=Arrangement.spacedBy(10.dp)) {
        item{Text("$unread unread",style=MaterialTheme.typography.titleMedium)}
        if(busy)item{CircularProgressIndicator()}
        error?.let{item{Text(it,color=MaterialTheme.colorScheme.error);TextButton(onClick={scope.launch{load()}}){Text("Retry")}}}
        items(rows,key={it.getLong("id")}) { n -> Card(Modifier.fillMaxWidth().clickable{CustomerPush.receive(context,Intent().putExtra("ayoo_notification_id",n.getLong("id")))}) {Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(6.dp)){
            Text((if(n.isNull("read_at"))"Unread · " else "")+n.getString("title"),fontWeight=if(n.isNull("read_at"))FontWeight.Bold else FontWeight.Normal)
            Text(n.getString("message"));Text(n.getString("created_at")+" UTC",style=MaterialTheme.typography.labelSmall)
            TextButton(onClick={scope.launch{state.walletAuthToken?.let{token->runCatching{CustomerPush.request(token,"customer/notifications.php",JSONObject().put("action","read").put("notification_id",n.getLong("id")))}.onSuccess{load()}.onFailure{error=it.message}}}}){Text("Mark read")}
        }} }
        if(!busy&&rows.isEmpty()&&error==null)item{Text("You have no notifications yet.")}
        if(next!=null)item{TextButton(enabled=!busy,onClick={scope.launch{load(true)}}){Text("Load more")}}
    }
}
@Composable
internal fun CustomerNotificationSettings(state:AyooState) {
    val context=LocalContext.current;val scope=rememberCoroutineScope();var values by remember{mutableStateOf<JSONObject?>(null)};var error by remember{mutableStateOf<String?>(null)};var saving by remember{mutableStateOf(false)};var retry by remember{mutableIntStateOf(0)}
    val permission=rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()){CustomerPush.schedule(context);retry++}
    LaunchedEffect(retry){state.walletAuthToken?.let{token->runCatching{CustomerPush.request(token,"customer/notifications.php?action=preferences")}.onSuccess{values=it.getJSONObject("preferences");error=null}.onFailure{error=it.message}}}
    Column(Modifier.verticalScroll(rememberScrollState()).padding(20.dp),verticalArrangement=Arrangement.spacedBy(12.dp)) {
        Text(if(CustomerPush.permission(context))"Android notifications are enabled." else "Android notifications are disabled. History remains available.")
        OutlinedButton(onClick={if(Build.VERSION.SDK_INT>=33&&!CustomerPush.permission(context))permission.launch(Manifest.permission.POST_NOTIFICATIONS) else openNotificationSettings(context)}){Text("Android notification permission")}
        TextButton(onClick={openNotificationSettings(context)}){Text("Open Android notification settings")}
        Text("Order, arrival, chat and payment alerts are separate from optional marketing subscriptions.")
        if(values==null&&error==null)CircularProgressIndicator()
        error?.let{Text(it,color=MaterialTheme.colorScheme.error);TextButton(onClick={retry++}){Text("Retry")}}
        listOf("order_updates" to "Order Updates","rider_arrival" to "Rider Arrival Alerts","chat_messages" to "Chat Messages","payment_alerts" to "Payment Alerts","vendor_deals" to "Vendor Deals","ayoo_promotions" to "AYOO Promotions","ayoo_news" to "AYOO News").forEach{(key,label)->
            Row(Modifier.fillMaxWidth().heightIn(min=48.dp),verticalAlignment=Alignment.CenterVertically){Text(label,Modifier.weight(1f));Switch(checked=values?.optInt(key)==1,enabled=values!=null&&!saving,onCheckedChange={checked->scope.launch{val token=state.walletAuthToken?:return@launch;saving=true;runCatching{CustomerPush.request(token,"customer/notifications.php",JSONObject().put("action","preferences").put(key,checked))}.onSuccess{values=it.getJSONObject("preferences");error=null}.onFailure{error=it.message};saving=false}})}
        }
        Text("Appearance for News & Notifications",style=MaterialTheme.typography.titleMedium)
        listOf("light" to "Light","dark" to "Dark","system" to "System default").forEach{(mode,label)->Row(verticalAlignment=Alignment.CenterVertically){RadioButton(selected=PushAppearance.mode==mode,onClick={PushAppearance.mode=mode;context.getSharedPreferences("ayoo_push_v2",Context.MODE_PRIVATE).edit().putString("theme",mode).apply()});Text(label)}}
    }
}
@Composable
internal fun CustomerPaymentDetails(state:AyooState,orderNo:String) {
    var detail by remember(orderNo){mutableStateOf<CustomerOrderDetail?>(null)};var error by remember{mutableStateOf<String?>(null)}
    LaunchedEffect(orderNo){state.loadOrderDetail(orderNo).onSuccess{detail=it}.onFailure{error=it.message}}
    Column(Modifier.padding(20.dp),verticalArrangement=Arrangement.spacedBy(14.dp)) {
        error?.let{Text(it,color=MaterialTheme.colorScheme.error)}
        if(detail==null&&error==null)CircularProgressIndicator()
        detail?.order?.let{o->Text("Order #${o.displayOrderNo}",style=MaterialTheme.typography.titleLarge);Text("Payment: ${o.paymentStatus}");Text("Method: ${o.paymentMethod}");Text("Total: ₱${"%.2f".format(o.total)}");if(o.paymentStatus=="refunded")Text("Your refund was recorded. Review your AYOO Pay transactions for wallet credits.");Button(onClick={state.navigate(Screen.OrderDetail(orderNo))}){Text("Order details")};OutlinedButton(onClick={state.navigate(Screen.Wallet)}){Text("AYOO Pay transactions")}}
    }
}
