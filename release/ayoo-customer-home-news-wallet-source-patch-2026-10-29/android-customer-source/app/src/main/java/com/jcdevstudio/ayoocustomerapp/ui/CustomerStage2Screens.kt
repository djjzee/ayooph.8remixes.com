package com.jcdevstudio.ayoocustomerapp.ui

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.background
import androidx.compose.foundation.Image
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material.icons.filled.Map
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.ReportProblem
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.draw.clip
import androidx.compose.ui.zIndex
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.jcdevstudio.ayoocustomerapp.R
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerAddress
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerOrderDetail
import com.jcdevstudio.ayoocustomerapp.model.Product
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.osmdroid.config.Configuration
import org.osmdroid.events.MapEventsReceiver
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.MapEventsOverlay
import org.osmdroid.views.overlay.Marker
import java.text.NumberFormat
import java.util.Locale

private val C2Pink = Color(0xFFFF00B7)
private val C2Ink = Color(0xFF28242C)
private val C2Gray = Color(0xFF77737D)
private val C2Soft = Color(0xFFF5F4F7)
private val C2Green = Color(0xFF2EAD63)
private val C2Red = Color(0xFFB3261E)

@Composable
internal fun CustomerEditProfileScreen(state: AyooState) {
    val user = state.currentUser
    val fixedName = user?.name.orEmpty()
    var email by remember(user?.id) { mutableStateOf(user?.email.orEmpty()) }
    var phone by remember(user?.id) { mutableStateOf(user?.phone.orEmpty()) }
    var loading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }
    var photoBusy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val photoPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            photoBusy = true
            error = null
            scope.launch {
                try {
                    val bytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: throw IllegalStateException("Unable to read selected photo.")
                    val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
                    error = state.uploadProfilePhoto(bytes, mime)
                    success = if (error == null) "Profile photo updated." else null
                } catch (e: Exception) { error = e.message ?: "Unable to upload profile photo." } finally { photoBusy = false }
            }
        }
    }

    Column(Modifier.fillMaxSize().padding(20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        AyooProfilePhoto(state.currentUser?.profilePhoto, 88.dp)
        OutlinedButton(
            onClick = { photoPicker.launch("image/*") },
            enabled = !photoBusy,
            modifier = Modifier.align(Alignment.CenterHorizontally)
        ) { Text(if (photoBusy) "Uploading..." else if (state.currentUser?.profilePhoto.isNullOrBlank()) "Add profile photo" else "Change profile photo") }
        OutlinedTextField(value=fixedName,onValueChange={},label={Text("Full name")},supportingText={Text("Your registered name cannot be changed.")},readOnly=true,modifier=Modifier.fillMaxWidth(),singleLine=true)
        OutlinedTextField(email, { email = it; error = null }, label = { Text("Email") }, modifier = Modifier.fillMaxWidth(), singleLine = true)
        OutlinedTextField(phone, { phone = it; error = null }, label = { Text("Phone") }, modifier = Modifier.fillMaxWidth(), singleLine = true)
        error?.let { Text(it, color = C2Red, fontSize = 12.sp) }
        success?.let { Text(it, color = C2Green, fontSize = 12.sp) }
        Button(
            onClick = { scope.launch { loading = true; error = state.updateProfile(fixedName, email, phone); success = if (error == null) "Profile updated." else null; loading = false } },
            enabled = !loading,
            modifier = Modifier.fillMaxWidth().height(50.dp),
            colors = ButtonDefaults.buttonColors(containerColor = C2Pink)
        ) { if (loading) CircularProgressIndicator(Modifier.size(20.dp), color = Color.White, strokeWidth = 2.dp) else Text("Save changes", fontWeight = FontWeight.Bold) }
    }
}

@Composable
internal fun CustomerAddressesScreen(state: AyooState) {
    var editing by remember { mutableStateOf<CustomerAddress?>(null) }
    var adding by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var serviceCenterLat by remember { mutableStateOf<Double?>(null) }
    var serviceCenterLng by remember { mutableStateOf<Double?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        if (state.isLoggedIn) state.refreshCustomerData()
        state.loadActiveCustomerServiceCities().onSuccess { cities ->
            val first = cities.firstOrNull { it.centerLatitude != null && it.centerLongitude != null }
            serviceCenterLat = first?.centerLatitude
            serviceCenterLng = first?.centerLongitude
        }
    }

    if (adding || editing != null) {
        AddressEditorDialog(
            existing = editing,
            initialLat = editing?.latitude ?: state.defaultLatitude ?: serviceCenterLat ?: 14.5995,
            initialLng = editing?.longitude ?: state.defaultLongitude ?: serviceCenterLng ?: 120.9842,
            initialText = editing?.addressText ?: state.defaultAddress,
            onDismiss = { adding = false; editing = null },
            onSave = { address ->
                val message = state.saveAddress(address)
                if (message == null) { adding = false; editing = null; error = null }
                message
            }
        )
    }

    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        item {
            Button(
                onClick = {
                    adding = true
                },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = C2Pink)
            ) {
                Icon(Icons.Filled.Add, null); Spacer(Modifier.width(8.dp)); Text("Add delivery address")
            }
        }
        error?.let { item { Text(it, color = C2Red, fontSize = 12.sp) } }
        if (state.addresses.isEmpty()) item { C2Empty("No saved addresses", "Add Home, Work or another delivery location.") }
        items(state.addresses, key = { it.id }) { address ->
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), shape = RoundedCornerShape(10.dp), elevation = CardDefaults.cardElevation(2.dp)) {
                Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Filled.LocationOn, null, tint = C2Pink)
                        Spacer(Modifier.width(8.dp))
                        Column(Modifier.weight(1f)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(address.label, fontWeight = FontWeight.Bold)
                                if (address.isDefault) { Spacer(Modifier.width(8.dp)); Text("DEFAULT", color = C2Green, fontSize = 10.sp, fontWeight = FontWeight.Bold) }
                            }
                            Text(address.addressText, color = C2Gray, fontSize = 12.sp)
                            Text("%.6f, %.6f".format(Locale.US, address.latitude, address.longitude), color = C2Gray, fontSize = 10.sp)
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(onClick = { editing = address }, modifier = Modifier.weight(1f)) { Text("Edit") }
                        if (!address.isDefault) {
                            OutlinedButton(onClick = { scope.launch { error = state.saveAddress(address.copy(isDefault = true)) } }, modifier = Modifier.weight(1f)) { Text("Set default") }
                        }
                        IconButton(onClick = { scope.launch { error = state.deleteAddress(address.id) } }) { Icon(Icons.Filled.Delete, null, tint = C2Red) }
                    }
                }
            }
        }
    }
}

@Composable
private fun AddressEditorDialog(
    existing: CustomerAddress?,
    initialLat: Double,
    initialLng: Double,
    initialText: String,
    onDismiss: () -> Unit,
    onSave: suspend (CustomerAddress) -> String?
) {
    val scope=rememberCoroutineScope()
    SyncedAddressDialog(initialText,initialLat,initialLng,onDismiss) { lat,lng,address ->
        scope.launch {
            onSave(CustomerAddress(existing?.id ?: 0L,existing?.label ?: "Home",address,lat,lng,existing?.isDefault ?: false))
        }
    }
}

@Composable
internal fun AddressMapPicker(initialLat: Double, initialLng: Double, onDismiss: () -> Unit, onConfirm: (Double, Double) -> Unit) {
    val context = LocalContext.current
    var lat by remember { mutableStateOf(initialLat) }
    var lng by remember { mutableStateOf(initialLng) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Tap your exact delivery point") },
        text = {
            AndroidView(
                modifier = Modifier.fillMaxWidth().height(360.dp),
                factory = {
                    Configuration.getInstance().userAgentValue = context.packageName
                    MapView(context).apply {
                        setTileSource(TileSourceFactory.MAPNIK); setMultiTouchControls(true)
                        controller.setZoom(16.0); controller.setCenter(GeoPoint(lat, lng))
                        val mapView = this
                        val marker = Marker(mapView).apply { position = GeoPoint(lat, lng); setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM); title = "Delivery pin" }
                        overlays.add(marker)
                        overlays.add(MapEventsOverlay(object : MapEventsReceiver {
                            override fun singleTapConfirmedHelper(p: GeoPoint?): Boolean { if (p != null) { lat = p.latitude; lng = p.longitude; marker.position = p; mapView.invalidate() }; return true }
                            override fun longPressHelper(p: GeoPoint?): Boolean = false
                        }))
                    }
                }
            )
        },
        confirmButton = { Button(onClick = { onConfirm(lat, lng) }, colors = ButtonDefaults.buttonColors(containerColor = C2Pink)) { Text("Use this pin") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )
}

@Composable
internal fun CustomerFavoritesScreen(state: AyooState) {
    val scope = rememberCoroutineScope()
    var error by remember { mutableStateOf<String?>(null) }
    var tab by remember { mutableIntStateOf(0) }
    LaunchedEffect(Unit) { state.refreshHome(force = true); if (state.isLoggedIn) state.refreshCustomerData() }
    val allStores = (state.stores + state.branchStores + state.pabiliStores).distinctBy { it.id }
    val favStores = allStores.filter { state.favoriteStoreIds.contains(it.id) }
    val favProducts = allStores.flatMap { it.products }.distinctBy { it.id }.filter { state.favoriteProductIds.contains(it.id) }

    LazyColumn(Modifier.fillMaxSize().background(Color(0xFFFFFBFE)), contentPadding = PaddingValues(10.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        error?.let { item { Text(it, color = C2Red, fontSize = 12.sp) } }
        item {
            Row(Modifier.fillMaxWidth().background(Color.White).padding(horizontal=8.dp)) {
                listOf("Stores","Products").forEachIndexed { index,label ->
                    Column(Modifier.weight(1f).clickable{tab=index}.padding(top=8.dp),horizontalAlignment=Alignment.CenterHorizontally) {
                        Text(label,color=if(tab==index)C2Pink else C2Gray,fontWeight=if(tab==index)FontWeight.Bold else FontWeight.Medium)
                        Spacer(Modifier.height(8.dp));Box(Modifier.fillMaxWidth().height(2.dp).background(if(tab==index)C2Pink else Color.Transparent))
                    }
                }
            }
        }
        if(tab==0) {
            if (favStores.isEmpty()) item { Text("No followed stores yet.", color = C2Gray,modifier=Modifier.padding(12.dp)) }
            items(favStores, key = { "s${it.id}" }) { store ->
                Surface(Modifier.fillMaxWidth().clickable { state.navigate(Screen.StoreDetail(store.id)) }, shape = RoundedCornerShape(11.dp), color = Color.White, shadowElevation = 2.dp) {
                    Row(Modifier.padding(10.dp), verticalAlignment = Alignment.CenterVertically) {
                        AyooRemoteImage(store.logoUrl ?: store.imageUrl, store.emoji, Modifier.size(48.dp).clip(CircleShape), ContentScale.Crop); Spacer(Modifier.width(9.dp)); Column(Modifier.weight(1f)) { Text(store.name, fontWeight = FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis); Text((store.operatingStatusLabel)+" · "+store.deliveryMinutes, color = if (store.displayIsOpen) C2Green else C2Red, fontSize = 11.sp) }
                        IconButton(onClick = { scope.launch { error = state.toggleStoreFavorite(store.id) } }) { Icon(Icons.Filled.Favorite, null, tint = C2Pink) }
                    }
                }
            }
        } else {
            if (favProducts.isEmpty()) item { Text("No favorite products yet.", color = C2Gray,modifier=Modifier.padding(12.dp)) }
            items(favProducts, key = { "p${it.id}" }) { product -> FavoriteProductRow(product, state, { scope.launch { error = state.toggleProductFavorite(product.id) } }) }
        }
    }
}

@Composable
private fun FavoriteProductRow(product: Product, state: AyooState, onRemove: () -> Unit) {
    Surface(shape = RoundedCornerShape(11.dp), color = Color.White, shadowElevation = 2.dp) {
        Row(Modifier.fillMaxWidth().padding(9.dp), verticalAlignment = Alignment.CenterVertically) {
            AyooRemoteImage(product.imageUrl, product.emoji, Modifier.size(52.dp).clip(RoundedCornerShape(9.dp)), ContentScale.Crop); Spacer(Modifier.width(9.dp))
            Column(Modifier.weight(1f)) { Text(product.name, fontWeight = FontWeight.Bold, maxLines = 2, overflow = TextOverflow.Ellipsis); Text(c2Money(product.price), color = C2Pink, fontWeight = FontWeight.Bold); if (!product.isAvailable) Text("Sold out", color = C2Red, fontSize = 11.sp) }
            IconButton(onClick = onRemove) { Icon(Icons.Filled.Favorite, null, tint = C2Pink) }
            IconButton(onClick = { if (state.canAddProduct(product)) { state.add(product); state.navigate(Screen.Cart) } }, enabled = state.canAddProduct(product)) { Icon(Icons.Filled.ShoppingCart, "Add to cart", tint=if(state.canAddProduct(product))C2Pink else C2Gray,modifier=Modifier.size(25.dp)) }
        }
    }
}

@Composable
internal fun CustomerOrderDetailScreen(state: AyooState, orderNo: String) {
    val callContext = androidx.compose.ui.platform.LocalContext.current
    var detail by remember(orderNo) { mutableStateOf<CustomerOrderDetail?>(null) }
    var loading by remember(orderNo) { mutableStateOf(true) }
    var error by remember(orderNo) { mutableStateOf<String?>(null) }
    var showCancel by remember { mutableStateOf(false) }
    var showEdit by remember { mutableStateOf(false) }
    var showReview by remember { mutableStateOf(false) }
    var showIssue by remember { mutableStateOf(false) }
    var showNotReceived by remember { mutableStateOf(false) }
    var receiptRating by remember(orderNo) { mutableIntStateOf(0) }
    var showInbox by remember(orderNo) { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    fun reload() { scope.launch { loading = true; state.loadOrderDetail(orderNo).onSuccess { detail = it; error = null }.onFailure { error = it.message }; loading = false } }
    LaunchedEffect(orderNo) {
        while (true) {
            state.loadOrderDetail(orderNo)
                .onSuccess { detail = it; error = null }
                .onFailure { if (detail == null) error = it.message }
            loading = false
            delay(5_000)
        }
    }
    LaunchedEffect(detail?.order?.rawStatus) {
        if (detail?.order?.rawStatus == "delivered") {
            state.navigate(Screen.Orders, rememberCurrent = false)
        }
    }

    if (showCancel) CancelOrderDialog({ showCancel = false }) { reason -> scope.launch { val msg = state.cancelOrder(orderNo, reason); if (msg == null) { showCancel = false; reload() } else error = msg } }
    if (showReview) ReviewOrderDialog({ showReview = false }) { rating, comment -> scope.launch { val msg = state.reviewOrder(orderNo, rating, comment); if (msg == null) { showReview = false; reload() } else error = msg } }
    if (showIssue) IssueDialog({ showIssue = false }) { category, message -> scope.launch { val msg = state.reportOrderIssue(orderNo, category, message); if (msg == null) { showIssue = false; reload() } else error = msg } }
    if (showNotReceived) NotReceivedDialog({ showNotReceived = false }) { reason, note -> scope.launch { val msg = state.confirmOrderReceipt(orderNo,"not_received",reason=reason,note=note); if (msg == null) { showNotReceived = false; reload() } else error = msg } }
    if (showInbox) { CustomerOrderChatScreen(state, orderNo, detail?.rider?.name ?: "AYOO Rider") { showInbox = false }; return }

    if (loading) { Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = C2Pink) }; return }
    val data = detail
    if (data == null) { C2Empty("Unable to load order", error ?: "Try again."); return }
    if (showEdit) EditCustomerOrderDialog(data, { showEdit = false }) { updatedItems, tip ->
        scope.launch { val msg = state.editOrder(orderNo, updatedItems, tip); if (msg == null) { showEdit = false; reload() } else error = msg }
    }

    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        item { CustomerShoppingPanel(state.walletAuthToken, orderNo) }
        item {
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), shape = RoundedCornerShape(10.dp), elevation = CardDefaults.cardElevation(2.dp)) {
                Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(5.dp)) {
                    Row { Text("Order #${data.order.displayOrderNo}", fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f)); Text(data.order.status, color = if (data.order.status == "Delivered") C2Green else C2Pink, fontWeight = FontWeight.Bold) }
                    Text(data.order.storeName, fontSize = 18.sp, fontWeight = FontWeight.Bold)
                    Text(data.order.deliveryAddress, color = C2Gray, fontSize = 12.sp)
                    Text("Payment: ${data.order.paymentMethod.uppercase()} • ${data.order.paymentStatus}", color = C2Gray, fontSize = 12.sp)
                }
            }
        }
        data.cancellationReason?.let { reason -> item {
            Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFFFEEF1)), shape = RoundedCornerShape(10.dp)) {
                Column(Modifier.fillMaxWidth().padding(14.dp)) { Text("Order cancelled", color = C2Red, fontWeight = FontWeight.Bold); Text(reason, color = C2Red, fontSize = 13.sp) }
            }
        } }
        if (data.canConfirmReceipt) item {
            Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFFFF8FE)), shape = RoundedCornerShape(12.dp), border = androidx.compose.foundation.BorderStroke(1.dp, Color(0xFFE8D6F2))) {
                Column(Modifier.fillMaxWidth().padding(16.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(9.dp)) {
                    Text("RATE YOUR EXPERIENCE", color = C2Pink, fontSize = 10.sp, fontWeight = FontWeight.Bold)
                    Text("Did you receive your order?", fontSize = 18.sp, fontWeight = FontWeight.Bold)
                    if (data.receiptStatus == "not_received") Text("AYOO support was notified. Confirm when the order arrives.", color = C2Red, fontSize = 12.sp)
                    Row(horizontalArrangement = Arrangement.Center) { (1..5).forEach { n -> Text(if (n <= receiptRating) "★" else "☆", fontSize = 34.sp, color = Color(0xFFE2A600), modifier = Modifier.clickable { receiptRating = n }.padding(2.dp)) } }
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(onClick = { showNotReceived = true }, modifier = Modifier.weight(1f)) { Text("Not yet") }
                        Button(onClick = { if (receiptRating == 0) error = "Choose 1 to 5 stars first." else scope.launch { val msg = state.confirmOrderReceipt(orderNo,"received",rating=receiptRating); if (msg == null) reload() else error = msg } }, modifier = Modifier.weight(1f), colors = ButtonDefaults.buttonColors(containerColor = C2Pink)) { Text("Order Received") }
                    }
                }
            }
        }
        item {
            OutlinedButton(onClick = { showInbox = true }, modifier = Modifier.fillMaxWidth()) {
                Text("💬  Order inbox", color = C2Pink, fontWeight = FontWeight.SemiBold)
            }
        }
        if (data.timeline.isNotEmpty()) item {
            Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFFFFBF0)), shape = RoundedCornerShape(12.dp)) {
                Column(Modifier.fillMaxWidth().padding(15.dp)) {
                    Text("Track order", fontSize = 19.sp, fontWeight = FontWeight.Bold)
                    Spacer(Modifier.height(8.dp))
                    data.timeline.forEachIndexed { index, step -> OrderTimelineRow(step.label, step.createdAt, step.completed, step.current, index < data.timeline.lastIndex) }
                }
            }
        }
        data.rider?.let { rider ->
            item {
                Card(colors = CardDefaults.cardColors(containerColor = Color.White), shape = RoundedCornerShape(12.dp), elevation = CardDefaults.cardElevation(2.dp)) {
                    Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                        AyooRemoteImage(rider.profilePhoto, "🛵", Modifier.size(58.dp).clip(CircleShape), ContentScale.Crop)
                        Spacer(Modifier.width(11.dp))
                        Column(Modifier.weight(1f)) {
                            Text("Your rider", color = C2Gray, fontSize = 10.sp)
                            Text(rider.name, fontWeight = FontWeight.Bold, fontSize = 16.sp)
                            val ratingText = rider.rating?.let { "★ ${String.format(Locale.US, "%.1f", it)}" } ?: "New rider"
                            Text(ratingText + (rider.vehiclePlate?.let { "  •  Plate $it" } ?: ""), color = C2Pink, fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                            OutlinedButton(onClick = { com.jcdevstudio.ayoocustomerapp.calling.CallApi.launch(callContext,"order",orderNo) }, enabled = data.order.rawStatus !in listOf("delivered","cancelled")) { Text("Call Rider") }
                            rider.vehicleType?.let { Text(it, color = C2Gray, fontSize = 11.sp) }
                        }
                    }
                }
            }
            if(data.order.riderCompletingPreviousDelivery) item {
                Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFFFF3FC)), shape = RoundedCornerShape(12.dp)) {
                    Column(Modifier.fillMaxWidth().padding(14.dp)) {
                        Text("Rider reserved", color = C2Pink, fontWeight = FontWeight.Bold)
                        Text("Your rider is completing a previous delivery. Pickup tracking will start afterward.", color = C2Gray, fontSize = 12.sp)
                        data.order.estimatedPickupSeconds?.let { Text("Estimated pickup in about ${kotlin.math.ceil(it/60.0).toInt()} minutes", fontWeight = FontWeight.SemiBold, fontSize = 12.sp) }
                    }
                }
            }
            if (data.order.trackingAvailable) item {
                Button(
                    onClick = { state.navigate(Screen.TrackOrder(data.order.id)) },
                    modifier = Modifier.fillMaxWidth(),
                    colors = ButtonDefaults.buttonColors(containerColor = C2Pink)
                ) {
                    Icon(Icons.Filled.LocationOn, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text("Track rider live")
                }
            }
        }
        item { Text("Items", fontSize = 19.sp, fontWeight = FontWeight.Bold) }
        items(data.items) { item ->
            Row(Modifier.fillMaxWidth().background(Color.White, RoundedCornerShape(8.dp)).padding(10.dp), verticalAlignment = Alignment.CenterVertically) {
                AyooRemoteImage(item.imageUrl, "🛍️", Modifier.size(52.dp).clip(RoundedCornerShape(9.dp)), ContentScale.Crop)
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) { Text(item.name, fontWeight = FontWeight.SemiBold);item.configurationSummary?.let{Text(it,color=C2Gray,fontSize=11.sp)}; Text("${item.quantityDecimal ?: item.quantity.toDouble()} × ${c2Money(item.unitPrice)}", color = C2Gray, fontSize = 12.sp); if (!item.available) Text("Currently unavailable", color = C2Red, fontSize = 10.sp) }
                Text(c2Money(item.lineTotal), fontWeight = FontWeight.Bold)
            }
        }
        item {
            Card(colors = CardDefaults.cardColors(containerColor = C2Soft), shape = RoundedCornerShape(8.dp)) {
                Column(Modifier.fillMaxWidth().padding(14.dp)) {
                    C2Amount("Subtotal", data.items.sumOf { it.lineTotal })
                    if (data.tipAmount > 0) C2Amount("Rider tip", data.tipAmount)
                    C2Amount("Total", data.order.total, true)
                }
            }
        }
        error?.let { item { Text(it, color = C2Red, fontSize = 12.sp) } }
        item {
            OutlinedButton(
                onClick = { scope.launch { state.reorder(orderNo).onSuccess { state.navigate(Screen.Cart) }.onFailure { error = it.message } } },
                modifier = Modifier.fillMaxWidth()
            ) { Icon(Icons.Filled.Refresh, null); Spacer(Modifier.width(8.dp)); Text("Reorder available items") }
        }
        if (data.canEdit) item { Button(onClick = { showEdit = true }, modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = C2Pink)) { Text("Edit order") } }
        if (data.canCancel) item { OutlinedButton(onClick = { showCancel = true }, modifier = Modifier.fillMaxWidth()) { Text("Cancel order", color = C2Red) } }
        if (data.canCancel) item { Text("Forgot something? Add it through a new checkout from the same store. It will stay under this order. Existing items cannot be changed or removed.", color = C2Gray, fontSize = 11.sp) }
        else if (data.order.status !in listOf("Delivered", "Cancelled")) item { Text("Adding items and cancellation are locked because the vendor already started preparing.", color = C2Gray, fontSize = 11.sp) }
        if (data.canReview) item { Button(onClick = { showReview = true }, modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = C2Pink)) { Icon(Icons.Filled.Star, null); Spacer(Modifier.width(8.dp)); Text("Rate this order") } }
        if (data.reviewRating != null) item { Surface(shape = RoundedCornerShape(8.dp), color = Color(0xFFFFF5FC)) { Column(Modifier.fillMaxWidth().padding(14.dp)) { Text("Your rating: ${"★".repeat(data.reviewRating)}", fontWeight = FontWeight.Bold, color = C2Pink); if (!data.reviewComment.isNullOrBlank()) Text(data.reviewComment, color = C2Gray) } } }
        item { OutlinedButton(onClick = { showIssue = true }, modifier = Modifier.fillMaxWidth()) { Icon(Icons.Filled.ReportProblem, null, tint = C2Pink); Spacer(Modifier.width(8.dp)); Text(if (data.openIssues > 0) "Report another issue (${data.openIssues} submitted)" else "Report an order issue") } }
    }
}

@Composable
private fun OrderTimelineRow(label: String, time: String?, completed: Boolean, current: Boolean, showLine: Boolean) {
    Row(Modifier.fillMaxWidth()) {
        Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.width(28.dp)) {
            Surface(shape = CircleShape, color = when { current -> C2Pink; completed -> C2Green; else -> Color(0xFFE8E2E6) }, modifier = Modifier.size(if (current) 15.dp else 12.dp)) {}
            if (showLine) Box(Modifier.width(2.dp).height(31.dp).background(if (completed) C2Green.copy(alpha=.55f) else Color(0xFFE8E2E6)))
        }
        Column(Modifier.weight(1f).padding(start=7.dp, bottom=8.dp)) {
            Text(label, fontWeight = if (current) FontWeight.Bold else FontWeight.SemiBold, color = if (completed || current) C2Ink else C2Gray)
            time?.let { Text(it, color = C2Gray, fontSize = 10.sp) }
        }
    }
}

@Composable
private fun EditCustomerOrderDialog(data: CustomerOrderDetail, onDismiss: () -> Unit, onSave: (List<Pair<String,Int>>, Double) -> Unit) {
    val quantities = remember(data.order.id) { data.items.associate { it.productId.orEmpty() to it.quantity }.toMutableMap() }
    var revision by remember { mutableIntStateOf(0) }
    var tipText by remember(data.order.id) { mutableStateOf(if (data.tipAmount % 1.0 == 0.0) data.tipAmount.toInt().toString() else data.tipAmount.toString()) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Edit order") },
        text = {
            revision
            LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.height(390.dp)) {
                item { Text("You can edit quantities and rider tip only while the order is still Pending.", color=C2Gray, fontSize=11.sp) }
                items(data.items, key={it.productId ?: it.name}) { item ->
                    val key=item.productId.orEmpty(); val qty=quantities[key] ?: item.quantity
                    Row(Modifier.fillMaxWidth().background(C2Soft,RoundedCornerShape(8.dp)).padding(9.dp),verticalAlignment=Alignment.CenterVertically){
                        Column(Modifier.weight(1f)){Text(item.name,fontWeight=FontWeight.SemiBold);item.configurationSummary?.let{Text(it,color=C2Gray,fontSize=10.sp)};Text(c2Money(item.unitPrice),color=C2Gray,fontSize=11.sp)}
                        TextButton(onClick={if(qty>0){quantities[key]=qty-1;revision++}}){Text("−",fontSize=22.sp)}
                        Text(qty.toString(),fontWeight=FontWeight.Bold)
                        TextButton(onClick={if(qty<99){quantities[key]=qty+1;revision++}}){Text("+",fontSize=20.sp)}
                    }
                }
                item { OutlinedTextField(tipText,{tipText=it.filter{ch->ch.isDigit()||ch=='.'}.take(7)},label={Text("Rider tip (₱)")},singleLine=true,modifier=Modifier.fillMaxWidth()) }
            }
        },
        confirmButton = { Button(onClick={ val items=data.items.mapNotNull{ val id=it.productId ?: return@mapNotNull null; val q=quantities[id] ?: it.quantity; if(q>0) id to q else null }; if(items.isNotEmpty()) onSave(items,(tipText.toDoubleOrNull()?:0.0).coerceIn(0.0,5000.0)) },colors=ButtonDefaults.buttonColors(containerColor=C2Pink)){Text("Save changes")} },
        dismissButton = { TextButton(onClick=onDismiss){Text("Back")} }
    )
}

@Composable
private fun CancelOrderDialog(onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    var reason by remember { mutableStateOf("Changed my mind") }
    AlertDialog(onDismissRequest = onDismiss, title = { Text("Cancel this order?") }, text = { OutlinedTextField(reason, { reason = it }, label = { Text("Reason") }, minLines = 2) }, confirmButton = { Button(onClick = { onConfirm(reason) }, colors = ButtonDefaults.buttonColors(containerColor = C2Red)) { Text("Cancel order") } }, dismissButton = { TextButton(onClick = onDismiss) { Text("Keep order") } })
}

@Composable
private fun ReviewOrderDialog(onDismiss: () -> Unit, onSubmit: (Int, String) -> Unit) {
    var rating by remember { mutableIntStateOf(5) }; var comment by remember { mutableStateOf("") }
    AlertDialog(onDismissRequest = onDismiss, title = { Text("Rate your order") }, text = { Column(verticalArrangement = Arrangement.spacedBy(10.dp)) { Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center) { (1..5).forEach { n -> Text("★", fontSize = 32.sp, color = if (n <= rating) C2Pink else Color.LightGray, modifier = Modifier.clickable { rating = n }.padding(2.dp)) } }; OutlinedTextField(comment, { comment = it }, label = { Text("Review (optional)") }, minLines = 3) } }, confirmButton = { Button(onClick = { onSubmit(rating, comment) }, colors = ButtonDefaults.buttonColors(containerColor = C2Pink)) { Text("Submit") } }, dismissButton = { TextButton(onClick = onDismiss) { Text("Later") } })
}

@Composable
private fun IssueDialog(onDismiss: () -> Unit, onSubmit: (String, String) -> Unit) {
    var category by remember { mutableStateOf("Order issue") }; var message by remember { mutableStateOf("") }
    AlertDialog(onDismissRequest = onDismiss, title = { Text("Contact AYOO support") }, text = { Column(verticalArrangement = Arrangement.spacedBy(10.dp)) { OutlinedTextField(category, { category = it }, label = { Text("Issue type") }, singleLine = true); OutlinedTextField(message, { message = it }, label = { Text("What happened?") }, minLines = 4) } }, confirmButton = { Button(onClick = { if (message.isNotBlank()) onSubmit(category, message) }, colors = ButtonDefaults.buttonColors(containerColor = C2Pink)) { Text("Submit issue") } }, dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } })
}

@Composable
private fun NotReceivedDialog(onDismiss: () -> Unit, onSubmit: (String, String) -> Unit) {
    val reasons = listOf("Rider has not arrived", "Order is missing", "Wrong drop-off", "Other delivery problem")
    var reason by remember { mutableStateOf(reasons.first()) }
    var note by remember { mutableStateOf("") }
    AlertDialog(onDismissRequest = onDismiss, title = { Text("Order not received yet") }, text = { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { Text("This alerts AYOO support. It does not automatically cancel or refund the order.", color=C2Gray, fontSize=12.sp); reasons.forEach { item -> OutlinedButton(onClick={reason=item}, modifier=Modifier.fillMaxWidth(), colors=ButtonDefaults.outlinedButtonColors(containerColor=if(reason==item) Color(0xFFF4E8FC) else Color.Transparent)){Text((if(reason==item) "✓ " else "")+item)} }; OutlinedTextField(note,{note=it.take(1000)},label={Text("Details (optional)")},minLines=2,modifier=Modifier.fillMaxWidth()) } }, confirmButton = { Button(onClick={onSubmit(reason,note)},colors=ButtonDefaults.buttonColors(containerColor=C2Pink)){Text("Send Not yet report")} }, dismissButton = { TextButton(onClick=onDismiss){Text("Back")} })
}

@Composable
private fun C2Amount(label: String, amount: Double, bold: Boolean = false) { Row(Modifier.fillMaxWidth().padding(vertical = 4.dp)) { Text(label, modifier = Modifier.weight(1f), fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal); Text(c2Money(amount), fontWeight = if (bold) FontWeight.Bold else FontWeight.Normal) } }

@Composable
private fun C2Empty(title: String, subtitle: String) { Box(Modifier.fillMaxSize().padding(28.dp), contentAlignment = Alignment.Center) { Column(horizontalAlignment = Alignment.CenterHorizontally) { Text("AYOO", color = C2Pink, fontSize = 28.sp, fontWeight = FontWeight.Black); Spacer(Modifier.height(10.dp)); Text(title, fontWeight = FontWeight.Bold, fontSize = 19.sp); Text(subtitle, color = C2Gray) } } }

private fun c2Money(amount: Double): String { val nf = NumberFormat.getCurrencyInstance(Locale("en", "PH")); nf.maximumFractionDigits = if (amount % 1.0 == 0.0) 0 else 2; return nf.format(amount) }
