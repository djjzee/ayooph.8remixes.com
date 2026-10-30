package com.jcdevstudio.ayooriderapp.ui

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.provider.Settings
import android.widget.Toast
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.foundation.background
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.gestures.detectVerticalDragGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.luminance
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.google.android.gms.maps.CameraUpdateFactory
import com.google.android.gms.maps.GoogleMap
import com.google.android.gms.maps.MapView
import com.google.android.gms.maps.model.MapStyleOptions
import com.google.android.gms.maps.model.BitmapDescriptorFactory
import com.google.android.gms.maps.model.LatLng
import com.google.android.gms.maps.model.LatLngBounds
import com.google.android.gms.maps.model.MarkerOptions
import com.google.android.gms.maps.model.PolylineOptions
import com.jcdevstudio.ayooriderapp.core.location.RiderLocationSyncState
import com.jcdevstudio.ayooriderapp.core.network.RiderApiClient
import com.jcdevstudio.ayooriderapp.data.session.RiderSessionManager
import com.jcdevstudio.ayooriderapp.model.RiderDashboard
import com.jcdevstudio.ayooriderapp.model.RiderOrder
import com.google.android.libraries.navigation.NavigationApi
import com.google.android.libraries.navigation.NavigationView
import com.google.android.libraries.navigation.Navigator
import com.google.android.libraries.navigation.RoutingOptions
import com.google.android.libraries.navigation.Waypoint
import com.jcdevstudio.ayooriderapp.R
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.BufferedReader
import java.io.InputStreamReader
import java.net.HttpURLConnection
import java.net.URL
import java.util.Locale

private val RiderPink = Color(0xFFFF0AAF)
private val RiderPinkDeep = Color(0xFFE5009A)
private val RiderPinkSoft = Color(0xFFFFEAF7)
private val RiderPurple = Color(0xFF7624D8)
private val RiderInk = Color(0xFF211927)
private val RiderMuted = Color(0xFF776E7B)
private val RiderGreen = Color(0xFF168B56)
private val RiderOutline = Color(0xFFE7DBE4)

@Composable
internal fun RiderMapHomeScreen(
    session: RiderSessionManager,
    refreshTick: Int,
    locationSync: RiderLocationSyncState,
    onRefresh: () -> Unit,
    onOpenJobs: () -> Unit,
    darkMode: Boolean,
    autoAcceptEnabled: Boolean,
    defaultNavigation: String
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val activity = remember(context) { context.findActivity() }
    val navigationView = remember {
        NavigationView(context).apply {
            onCreate(Bundle())
            onStart()
            onResume()
        }
    }
    var map by remember { mutableStateOf<GoogleMap?>(null) }
    var homeNavigator by remember { mutableStateOf<Navigator?>(null) }
    var guidanceActive by remember { mutableStateOf(false) }
    var guidanceStarting by remember { mutableStateOf(false) }
    var dashboard by remember { mutableStateOf<RiderDashboard?>(null) }
    var availableOrders by remember { mutableStateOf<List<RiderOrder>>(emptyList()) }
    var activeOrder by remember { mutableStateOf<RiderOrder?>(null) }
    var incomingOrder by remember { mutableStateOf<RiderOrder?>(null) }
    var ignoredOrderIds by remember { mutableStateOf<Set<Long>>(emptySet()) }
    var routePoints by remember { mutableStateOf<List<LatLng>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var actionLoading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var sheetExpanded by remember { mutableStateOf(true) }
    var sheetDragDistance by remember { mutableStateOf(0f) }
    var arrivedOrderId by remember { mutableStateOf<Long?>(null) }
    var showCancelDialog by remember { mutableStateOf(false) }
    var autoAcceptingId by remember { mutableStateOf<Long?>(null) }
    var alternateMapLayer by remember { mutableStateOf(false) }

    suspend fun refreshData(showLoader: Boolean = false) {
        val token = session.token ?: return
        if (showLoader) loading = true
        try {
            val loadedDashboard = RiderApiClient.loadDashboard(token)
            dashboard = loadedDashboard
            session.updateOnlineStatus(loadedDashboard.rider.onlineStatus)
            val mine = RiderApiClient.loadMyOrders(token)
            activeOrder = mine.firstOrNull { it.status in setOf("rider_assigned", "picked_up", "on_the_way") }
            availableOrders = if (loadedDashboard.rider.onlineStatus == "online" && activeOrder == null) {
                RiderApiClient.loadAvailableOrders(token).sortedWith(compareBy(nullsLast()) { it.riderToStoreKm })
            } else emptyList()
            if (autoAcceptEnabled && activeOrder == null && autoAcceptingId == null) {
                val nearest = availableOrders.firstOrNull { !it.previouslyCancelledByRider }
                if (nearest != null) {
                    autoAcceptingId = nearest.id
                    try {
                        RiderApiClient.acceptOrder(token, nearest.id)
                        val updatedDashboard = RiderApiClient.loadDashboard(token)
                        dashboard = updatedDashboard
                        session.updateOnlineStatus(updatedDashboard.rider.onlineStatus)
                        activeOrder = RiderApiClient.loadMyOrders(token).firstOrNull { it.status in setOf("rider_assigned", "picked_up", "on_the_way") }
                        availableOrders = emptyList()
                        incomingOrder = null
                        sheetExpanded = true
                    } finally {
                        autoAcceptingId = null
                    }
                }
            } else if (!autoAcceptEnabled) {
                if (incomingOrder == null || availableOrders.none { it.id == incomingOrder?.id }) {
                    incomingOrder = availableOrders.firstOrNull {
                        it.id !in ignoredOrderIds && !it.previouslyCancelledByRider
                    }
                }
            } else {
                incomingOrder = null
            }
            error = null
        } catch (e: Exception) {
            error = e.message ?: "Unable to refresh rider jobs."
        } finally {
            loading = false
        }
    }

    LaunchedEffect(refreshTick) {
        refreshData(true)
        while (true) {
            delay(10_000)
            refreshData(false)
        }
    }

    DisposableEffect(navigationView) {
        onDispose {
            homeNavigator?.stopGuidance()
            homeNavigator?.clearDestinations()
            navigationView.onPause()
            navigationView.onStop()
            navigationView.onDestroy()
        }
    }

    val status = dashboard?.rider?.onlineStatus ?: session.rider()?.onlineStatus ?: "offline"
    val isOnline = status == "online" || status == "busy"
    val current = if (locationSync.latitude != null && locationSync.longitude != null) LatLng(locationSync.latitude, locationSync.longitude) else null
    val mapOrder = activeOrder ?: incomingOrder
    val pickup = mapOrder?.store?.let { store -> if (store.latitude != null && store.longitude != null) LatLng(store.latitude, store.longitude) else null }
    val dropoff = mapOrder?.let { order -> if (order.deliveryLatitude != null && order.deliveryLongitude != null) LatLng(order.deliveryLatitude, order.deliveryLongitude) else null }
    val target = activeOrder?.let { order -> if (order.status == "rider_assigned") pickup else dropoff }

    LaunchedEffect(map, darkMode) {
        map?.setMapStyle(if (darkMode) MapStyleOptions.loadRawResourceStyle(context, R.raw.map_style_dark) else null)
    }

    LaunchedEffect(current, pickup, dropoff, mapOrder?.id, activeOrder?.status, guidanceActive, guidanceStarting) {
        if (guidanceActive || guidanceStarting) {
            routePoints = emptyList()
            return@LaunchedEffect
        }
        routePoints = when {
            activeOrder != null && current != null && target != null -> loadRiderRoadRoute(current, target)
            incomingOrder != null && current != null && pickup != null && dropoff != null -> {
                val first = loadRiderRoadRoute(current, pickup)
                val second = loadRiderRoadRoute(pickup, dropoff)
                first + second.drop(1)
            }
            else -> emptyList()
        }
    }

    LaunchedEffect(map, current, pickup, dropoff, routePoints, activeOrder?.status, guidanceActive, guidanceStarting) {
        if (guidanceActive || guidanceStarting) return@LaunchedEffect
        val googleMap = map ?: return@LaunchedEffect
        googleMap.clear()
        current?.let { googleMap.addMarker(MarkerOptions().position(it).title("You").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_AZURE))) }
        pickup?.let { googleMap.addMarker(MarkerOptions().position(it).title(mapOrder?.store?.name ?: "Pickup").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_ROSE))) }
        dropoff?.let { googleMap.addMarker(MarkerOptions().position(it).title("Customer").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_VIOLET))) }
        if (routePoints.size > 1) googleMap.addPolyline(PolylineOptions().addAll(routePoints).color(android.graphics.Color.rgb(66, 133, 244)).width(13f))
        val points = listOfNotNull(current, pickup, dropoff)
        if (points.size > 1) {
            val bounds = LatLngBounds.builder().apply { points.forEach(::include) }.build()
            runCatching { googleMap.animateCamera(CameraUpdateFactory.newLatLngBounds(bounds, 130)) }
        } else if (current != null) {
            googleMap.animateCamera(CameraUpdateFactory.newLatLngZoom(current, 16f))
        }
    }

    fun navigateTo(order: RiderOrder, useWaze: Boolean) {
        val toPickup = order.status == "rider_assigned"
        val lat = if (toPickup) order.store.latitude else order.deliveryLatitude
        val lng = if (toPickup) order.store.longitude else order.deliveryLongitude
        val address = if (toPickup) order.store.address else order.deliveryAddress
        val opened = if (useWaze) openRiderWaze(context, lat, lng, address) else openRiderGoogleMaps(context, lat, lng, address)
        if (!opened) Toast.makeText(context, if (useWaze) "Waze is not installed." else "Google Maps is not installed.", Toast.LENGTH_SHORT).show()
    }

    fun stopHomeGuidance() {
        homeNavigator?.stopGuidance()
        homeNavigator?.clearDestinations()
        guidanceStarting = false
        guidanceActive = false
    }

    fun startHomeGuidance(order: RiderOrder) {
        val hostActivity = activity
        if (hostActivity == null) {
            error = "Turn-by-turn navigation is unavailable on this screen."
            return
        }
        val toPickup = order.status == "rider_assigned"
        val latitude = if (toPickup) order.store.latitude else order.deliveryLatitude
        val longitude = if (toPickup) order.store.longitude else order.deliveryLongitude
        val title = if (toPickup) "Pickup: ${order.store.name}" else "Drop-off: ${order.customer.name.ifBlank { "Customer" }}"
        if (latitude == null || longitude == null) {
            error = "Destination location is unavailable."
            return
        }

        guidanceStarting = true
        routePoints = emptyList()
        map?.clear()
        error = null
        NavigationApi.getNavigator(hostActivity, object : NavigationApi.NavigatorListener {
            override fun onNavigatorReady(navigator: Navigator) {
                homeNavigator = navigator
                navigator.setTaskRemovedBehavior(Navigator.TaskRemovedBehavior.QUIT_SERVICE)
                navigationView.getMapAsync { ready ->
                    map = ready
                    ready.clear()
                    ready.uiSettings.isMapToolbarEnabled = false
                    ready.uiSettings.isCompassEnabled = true
                    ready.followMyLocation(GoogleMap.CameraPerspective.TILTED)
                }
                val waypoint = Waypoint.builder()
                    .setLatLng(latitude, longitude)
                    .setTitle(title)
                    .setVehicleStopover(true)
                    .build()
                val routing = RoutingOptions().apply {
                    travelMode(RoutingOptions.TravelMode.TWO_WHEELER)
                }
                navigator.setDestination(waypoint, routing).setOnResultListener { routeStatus ->
                    if (routeStatus == Navigator.RouteStatus.OK) {
                        navigator.setAudioGuidance(Navigator.AudioGuidance.VOICE_ALERTS_AND_GUIDANCE)
                        navigator.startGuidance()
                        guidanceActive = true
                        guidanceStarting = false
                        sheetExpanded = true
                    } else {
                        guidanceStarting = false
                        error = "Unable to start navigation: ${routeStatus.name.replace('_', ' ').lowercase()}."
                    }
                }
            }

            override fun onError(errorCode: Int) {
                guidanceStarting = false
                error = when (errorCode) {
                    NavigationApi.ErrorCode.NOT_AUTHORIZED -> "Navigation API key is not authorized for this Rider app."
                    NavigationApi.ErrorCode.TERMS_NOT_ACCEPTED -> "Accept Google Navigation terms to continue."
                    NavigationApi.ErrorCode.NETWORK_ERROR -> "Navigation needs an internet connection."
                    NavigationApi.ErrorCode.LOCATION_PERMISSION_MISSING -> "Location permission is required."
                    else -> "Navigation could not start (error $errorCode)."
                }
            }
        })
    }

    fun openDefaultNavigation(order: RiderOrder) {
        when (defaultNavigation) {
            "google" -> navigateTo(order, false)
            "waze" -> navigateTo(order, true)
            else -> startHomeGuidance(order)
        }
    }

    fun toggleOnlineStatus() {
        actionLoading = true
        scope.launch {
            try {
                val next = if (status == "offline") "online" else "offline"
                val point = current
                if (next == "online" && point == null) throw IllegalStateException("Waiting for your current GPS location.")
                val lastSync = locationSync.lastSyncedAtMillis
                if (next == "online" && (!locationSync.permissionGranted || !locationSync.serverAccepted || lastSync == null || System.currentTimeMillis() - lastSync > 60_000L)) {
                    throw IllegalStateException("Waiting for the server to confirm a fresh Precise GPS location.")
                }
                session.updateOnlineStatus(RiderApiClient.setOnlineStatus(session.token!!, next, point?.latitude, point?.longitude))
                refreshData(false)
                onRefresh()
            } catch (e: Exception) {
                error = e.message
            } finally {
                actionLoading = false
            }
        }
    }

    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        AndroidView(
            factory = {
                navigationView.apply {
                    getMapAsync { ready ->
                        map = ready
                        ready.uiSettings.isMapToolbarEnabled = false
                        ready.uiSettings.isCompassEnabled = true
                    }
                }
            },
            modifier = Modifier.fillMaxSize()
        )

        val sheetHeight by animateDpAsState(
            if (sheetExpanded) if (activeOrder != null) 312.dp else 250.dp else 88.dp,
            label = "rider-sheet"
        )
        Column(
            modifier = Modifier.align(Alignment.BottomEnd).padding(end = 14.dp, bottom = sheetHeight + 20.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            RiderMapFloatingButton(darkMode = darkMode, onClick = {
                current?.let { point -> map?.animateCamera(CameraUpdateFactory.newLatLngZoom(point, 17f)) }
            }) { RiderCrosshairIcon(RiderPinkDeep) }
            RiderMapFloatingButton(darkMode = darkMode, onClick = {
                alternateMapLayer = !alternateMapLayer
                map?.mapType = if (alternateMapLayer) GoogleMap.MAP_TYPE_HYBRID else GoogleMap.MAP_TYPE_NORMAL
            }) { RiderLayersIcon(if (darkMode) Color(0xFFD89BFF) else Color(0xFF8B3A9C)) }
        }
        Surface(
            modifier = Modifier.align(Alignment.BottomCenter).fillMaxWidth().height(sheetHeight)
                .pointerInput(Unit) {
                    detectVerticalDragGestures(
                        onDragStart = { sheetDragDistance = 0f },
                        onVerticalDrag = { _, drag -> sheetDragDistance += drag },
                        onDragEnd = {
                            if (sheetDragDistance > 40f) sheetExpanded = false
                            if (sheetDragDistance < -40f) sheetExpanded = true
                            sheetDragDistance = 0f
                        }
                    )
                },
            shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp),
            color = if (darkMode) Color(0xFF10171D) else Color.White,
            shadowElevation = if (darkMode) 0.dp else 14.dp
        ) {
            Column(Modifier.fillMaxSize().padding(horizontal = 20.dp)) {
                Box(Modifier.fillMaxWidth().height(28.dp).clickable { sheetExpanded = !sheetExpanded }, contentAlignment = Alignment.Center) {
                    Box(Modifier.size(width = 45.dp, height = 5.dp).clip(CircleShape).background(if (darkMode) Color(0xFF596170) else Color(0xFFD0D0D5)))
                }
                if (activeOrder == null) {
                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        Text(if (isOnline) "You're online" else "You're offline", Modifier.weight(1f), fontWeight = FontWeight.Black, fontSize = 18.sp)
                        Surface(
                            modifier = Modifier.size(40.dp).clickable(enabled = !actionLoading) { toggleOnlineStatus() },
                            shape = CircleShape,
                            color = if (isOnline) RiderGreen else MaterialTheme.colorScheme.surfaceVariant
                        ) {
                            Box(contentAlignment = Alignment.Center) {
                                RiderPowerIcon(if (isOnline) Color.White else MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                        }
                    }
                }
                if (!sheetExpanded) {
                    if (activeOrder == null) Text(if (isOnline) "Watching for ready pickup jobs" else "Tap power to go online", color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 12.sp)
                    return@Surface
                }
                Spacer(Modifier.height(if (activeOrder != null) 2.dp else 8.dp))
                error?.let { Text(it, color = Color(0xFFB3261E), fontSize = 12.sp, modifier = Modifier.padding(bottom = 8.dp)) }
                when {
                    loading -> Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = RiderPinkDeep) }
                    activeOrder != null -> ActiveFoodDeliveryPanel(
                        order = activeOrder!!,
                        arrived = arrivedOrderId == activeOrder!!.id,
                        loading = actionLoading,
                        isOnline = isOnline,
                        navigationActive = guidanceActive,
                        navigationStarting = guidanceStarting,
                        darkMode = darkMode,
                        onToggleOnline = { toggleOnlineStatus() },
                        onChooseNavigation = { activeOrder?.let(::openDefaultNavigation) },
                        onEndNavigation = { stopHomeGuidance() },
                        onCancel = { showCancelDialog = true },
                        onAction = {
                            val order = activeOrder ?: return@ActiveFoodDeliveryPanel
                            actionLoading = true
                            scope.launch {
                                try {
                                    stopHomeGuidance()
                                    when (order.status) {
                                        "rider_assigned" -> if (arrivedOrderId == order.id) Unit else { RiderApiClient.markArrivedAtStore(session.token!!, order.id); arrivedOrderId = order.id }
                                        "picked_up" -> RiderApiClient.updateOrderStatus(session.token!!, order.id, "on_the_way")
                                        "on_the_way" -> RiderApiClient.updateOrderStatus(session.token!!, order.id, "delivered")
                                    }
                                    refreshData(false); onRefresh()
                                } catch (e: Exception) { error = e.message } finally { actionLoading = false }
                            }
                        }
                    )
                    else -> {
                        Text(if (isOnline) "Ready-for-pickup jobs" else "Ready when you are", fontWeight = FontWeight.Bold, fontSize = 16.sp)
                        Text(if (isOnline) "Orders appear only after a vendor marks them Ready for pickup." else "Go online to receive jobs near your current location.", color = RiderMuted, fontSize = 12.sp)
                        Spacer(Modifier.height(8.dp))
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            RiderMetric("Ready jobs", availableOrders.size.toString(), Modifier.weight(1f))
                            RiderMetric("Today", dashboard?.stats?.todayDeliveries?.toString() ?: "0", Modifier.weight(1f))
                            RiderMetric("Earnings", pesoMap(dashboard?.stats?.todayEarnings ?: 0.0), Modifier.weight(1f))
                        }
                        Spacer(Modifier.height(12.dp))
                        OutlinedButton(onClick = onOpenJobs, modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(12.dp)) { Text("View all ready-for-pickup jobs", color = RiderPurple) }
                    }
                }
            }
        }
    }

    incomingOrder?.takeIf { activeOrder == null && isOnline }?.let { order ->
        RiderJobMapPreview(
            order = order,
            current = current,
            loading = actionLoading,
            title = "There’s an incoming booking",
            dismissLabel = "Ignore",
            onDismiss = { ignoredOrderIds = ignoredOrderIds + order.id; incomingOrder = null },
            onAccept = {
                actionLoading = true
                scope.launch { try { RiderApiClient.acceptOrder(session.token!!, order.id); incomingOrder = null; refreshData(false); sheetExpanded = true; onRefresh() } catch (e: Exception) { error = e.message } finally { actionLoading = false } }
            }
        )
    }

    if (showCancelDialog && activeOrder?.status == "rider_assigned") {
        val order = activeOrder!!
        RiderMapCancelDialog(
            loading = actionLoading,
            onDismiss = { if (!actionLoading) showCancelDialog = false },
            onConfirm = { reason ->
                actionLoading = true
                scope.launch {
                    try {
                        stopHomeGuidance()
                        RiderApiClient.cancelAssignedOrder(session.token!!, order.id, reason)
                        ignoredOrderIds = ignoredOrderIds + order.id
                        showCancelDialog = false
                        arrivedOrderId = null
                        refreshData(false)
                        onRefresh()
                    } catch (e: Exception) {
                        error = e.message ?: "Unable to cancel this delivery."
                    } finally {
                        actionLoading = false
                    }
                }
            }
        )
    }

    if (isOnline && (!locationSync.permissionGranted || !locationSync.gpsEnabled)) {
        val missingPermission = !locationSync.permissionGranted
        AlertDialog(
            onDismissRequest = {},
            title = { Text(if (missingPermission) "Location permission required" else "Turn on GPS") },
            text = { Text("AYOO Rider needs your live location for nearby bookings and delivery navigation.") },
            confirmButton = {
                Button(onClick = {
                    val intent = if (missingPermission) Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${context.packageName}")) else Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)
                    runCatching { context.startActivity(intent) }
                }, colors = ButtonDefaults.buttonColors(containerColor = RiderPinkDeep)) { Text("Open settings") }
            }
        )
    }
}

@Composable
private fun RiderPowerIcon(color: Color) {
    Canvas(Modifier.size(22.dp)) {
        val stroke = 2.7.dp.toPx()
        drawArc(
            color = color,
            startAngle = -42f,
            sweepAngle = 264f,
            useCenter = false,
            topLeft = androidx.compose.ui.geometry.Offset(stroke, stroke),
            size = androidx.compose.ui.geometry.Size(size.width - stroke * 2, size.height - stroke * 2),
            style = Stroke(width = stroke, cap = StrokeCap.Round)
        )
        drawLine(
            color = color,
            start = androidx.compose.ui.geometry.Offset(size.width / 2f, 0f),
            end = androidx.compose.ui.geometry.Offset(size.width / 2f, size.height * .48f),
            strokeWidth = stroke,
            cap = StrokeCap.Round
        )
    }
}

@Composable
private fun ActiveFoodDeliveryPanel(
    order: RiderOrder,
    arrived: Boolean,
    loading: Boolean,
    isOnline: Boolean,
    navigationActive: Boolean,
    navigationStarting: Boolean,
    darkMode: Boolean,
    onToggleOnline: () -> Unit,
    onChooseNavigation: () -> Unit,
    onEndNavigation: () -> Unit,
    onCancel: () -> Unit,
    onAction: () -> Unit
) {
    val goingToPickup = order.status == "rider_assigned"
    val circularButtonColor = if (darkMode) Color(0xFF111820) else Color.White
    val circularBorder = if (darkMode) Color(0xFF38404E) else Color(0xFFF0E8EE)
    Column(verticalArrangement = Arrangement.spacedBy(7.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Text(if (goingToPickup) "Go to pickup" else "Deliver to customer", color = MaterialTheme.colorScheme.onSurface, fontWeight = FontWeight.Black, fontSize = 20.sp)
            Text(pesoMap(order.riderEarning), color = RiderPinkDeep, fontWeight = FontWeight.Black, fontSize = 24.sp)
        }
        RiderActiveRouteRow(
            color = RiderPinkDeep,
            label = "Pickup",
            title = order.store.name,
            address = order.store.address,
            distance = "${formatRouteKm(order.riderToStoreKm)} from you",
            connectToNext = true
        )
        RiderActiveRouteRow(
            color = RiderPurple,
            label = "Drop-off",
            title = order.customer.name.ifBlank { "Customer" },
            address = order.deliveryAddress,
            distance = "${formatRouteKm(order.storeToCustomerKm)} from pickup",
            connectToNext = false
        )
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.Top) {
            RiderLabeledCircleAction(
                onClick = onToggleOnline,
                enabled = !loading,
                label = if (isOnline) "Go Offline" else "Go Online",
                background = circularButtonColor,
                borderColor = circularBorder
            ) {
                RiderPowerIcon(if (isOnline) Color(0xFF00C875) else MaterialTheme.colorScheme.onSurfaceVariant)
            }
            RiderLabeledCircleAction(
                onClick = if (navigationActive) onEndNavigation else onChooseNavigation,
                enabled = !navigationStarting,
                label = if (navigationActive) "Stop" else "Navigate",
                background = circularButtonColor,
                borderColor = circularBorder
            ) {
                if (navigationStarting) {
                    Text("…", color = RiderPinkDeep, fontWeight = FontWeight.Black, fontSize = 18.sp)
                } else if (navigationActive) {
                    Text("■", color = RiderPinkDeep, fontWeight = FontWeight.Black, fontSize = 15.sp)
                } else {
                    Image(
                        painter = painterResource(R.drawable.ayoo_navigation_icon),
                        contentDescription = "Navigate",
                        modifier = Modifier.size(31.dp)
                    )
                }
            }
            Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally) {
                Button(
                    onClick = onAction,
                    enabled = !loading,
                    modifier = Modifier.fillMaxWidth().height(58.dp),
                    shape = RoundedCornerShape(15.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = RiderPinkDeep,
                        contentColor = Color.White,
                        disabledContainerColor = RiderPinkDeep.copy(alpha = .55f),
                        disabledContentColor = Color.White.copy(alpha = .75f)
                    )
                ) {
                    Text(
                        if (loading) "Updating…" else when (order.status) {
                            "rider_assigned" -> if (arrived) "Refresh handover" else "Arrived"
                            "picked_up" -> "Start delivery"
                            "on_the_way" -> "Delivered"
                            else -> "Update"
                        }, fontWeight = FontWeight.Black, fontSize = 17.sp
                    )
                }
                Spacer(Modifier.height(19.dp))
            }
            if (order.status == "rider_assigned") {
                RiderLabeledCircleAction(
                    onClick = onCancel,
                    enabled = !loading,
                    label = "Cancel",
                    background = circularButtonColor,
                    borderColor = circularBorder
                ) {
                    Image(
                        painter = painterResource(R.drawable.cancel_delivery_icon),
                        contentDescription = "Cancel delivery",
                        modifier = Modifier.size(38.dp)
                    )
                }
            }
        }
    }
}

@Composable
private fun RiderLabeledCircleAction(
    onClick: () -> Unit,
    enabled: Boolean,
    label: String,
    background: Color,
    borderColor: Color,
    content: @Composable () -> Unit
) {
    Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.width(62.dp)) {
        Surface(
            modifier = Modifier.size(58.dp).clickable(enabled = enabled, onClick = onClick),
            shape = CircleShape,
            color = if (enabled) background else MaterialTheme.colorScheme.surfaceVariant,
            border = BorderStroke(1.dp, borderColor),
            shadowElevation = if (background.luminance() > .5f) 5.dp else 0.dp
        ) { Box(contentAlignment = Alignment.Center) { content() } }
        Spacer(Modifier.height(5.dp))
        Text(label, color = MaterialTheme.colorScheme.onSurfaceVariant, fontWeight = FontWeight.Bold, fontSize = 10.sp, maxLines = 1)
    }
}

@Composable
private fun RiderActiveRouteRow(color: Color, label: String, title: String, address: String, distance: String, connectToNext: Boolean) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
        Column(modifier = Modifier.width(18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            Box(Modifier.padding(top = 5.dp).size(16.dp).clip(CircleShape).background(color))
            if (connectToNext) {
                Canvas(Modifier.width(2.dp).height(42.dp)) {
                    drawLine(
                        brush = Brush.verticalGradient(listOf(RiderPinkDeep, RiderPurple)),
                        start = androidx.compose.ui.geometry.Offset(size.width / 2f, 2.dp.toPx()),
                        end = androidx.compose.ui.geometry.Offset(size.width / 2f, size.height),
                        strokeWidth = 2.dp.toPx(),
                        pathEffect = PathEffect.dashPathEffect(floatArrayOf(7f, 6f))
                    )
                }
            }
        }
        Column(Modifier.padding(start = 10.dp).weight(1f)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                Text(label, color = color, fontWeight = FontWeight.Black, fontSize = 13.sp)
                Text(distance, color = MaterialTheme.colorScheme.onSurfaceVariant, fontWeight = FontWeight.Medium, fontSize = 11.sp)
            }
            Text(title, color = MaterialTheme.colorScheme.onSurface, fontWeight = FontWeight.Black, fontSize = 15.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(address, color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 10.5.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}

@Composable
private fun RiderMapFloatingButton(darkMode: Boolean, onClick: () -> Unit, content: @Composable () -> Unit) {
    Surface(
        modifier = Modifier.size(54.dp).clickable(onClick = onClick),
        shape = CircleShape,
        color = if (darkMode) Color(0xFF111820) else Color.White,
        border = BorderStroke(1.dp, if (darkMode) Color(0xFF38404E) else Color(0xFFF0E8EE)),
        shadowElevation = if (darkMode) 0.dp else 7.dp
    ) { Box(contentAlignment = Alignment.Center) { content() } }
}

@Composable
private fun RiderCrosshairIcon(color: Color) {
    Canvas(Modifier.size(28.dp)) {
        val stroke = 2.5.dp.toPx()
        drawCircle(color, radius = size.minDimension * .28f, style = Stroke(stroke))
        drawCircle(color, radius = size.minDimension * .10f)
        drawLine(color, androidx.compose.ui.geometry.Offset(size.width / 2, 0f), androidx.compose.ui.geometry.Offset(size.width / 2, size.height * .22f), stroke, StrokeCap.Round)
        drawLine(color, androidx.compose.ui.geometry.Offset(size.width / 2, size.height * .78f), androidx.compose.ui.geometry.Offset(size.width / 2, size.height), stroke, StrokeCap.Round)
        drawLine(color, androidx.compose.ui.geometry.Offset(0f, size.height / 2), androidx.compose.ui.geometry.Offset(size.width * .22f, size.height / 2), stroke, StrokeCap.Round)
        drawLine(color, androidx.compose.ui.geometry.Offset(size.width * .78f, size.height / 2), androidx.compose.ui.geometry.Offset(size.width, size.height / 2), stroke, StrokeCap.Round)
    }
}

@Composable
private fun RiderLayersIcon(color: Color) {
    Canvas(Modifier.size(28.dp)) {
        fun diamond(centerY: Float) {
            val path = androidx.compose.ui.graphics.Path().apply {
                moveTo(size.width / 2, centerY - size.height * .17f)
                lineTo(size.width * .88f, centerY)
                lineTo(size.width / 2, centerY + size.height * .17f)
                lineTo(size.width * .12f, centerY)
                close()
            }
            drawPath(path, color = color, style = Stroke(2.2.dp.toPx(), cap = StrokeCap.Round))
        }
        diamond(size.height * .38f)
        diamond(size.height * .62f)
    }
}

@Composable
private fun RiderMapCancelDialog(
    loading: Boolean,
    onDismiss: () -> Unit,
    onConfirm: (String) -> Unit
) {
    val reasons = listOf(
        "Vehicle problem",
        "Personal emergency",
        "Pickup location is inaccessible",
        "Store delay is too long"
    )
    var selected by remember { mutableStateOf(reasons.first()) }
    AlertDialog(
        onDismissRequest = onDismiss,
        shape = RoundedCornerShape(22.dp),
        title = { Text("Cancel delivery?", fontWeight = FontWeight.Black) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(5.dp)) {
                Text("Select the reason for cancelling this delivery.", color = RiderMuted, fontSize = 12.sp)
                reasons.forEach { reason ->
                    Row(
                        modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).clickable { selected = reason }.padding(vertical = 7.dp, horizontal = 4.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        RadioButton(selected = selected == reason, onClick = { selected = reason })
                        Text(reason, modifier = Modifier.padding(start = 5.dp), fontWeight = if (selected == reason) FontWeight.Bold else FontWeight.Normal)
                    }
                }
            }
        },
        confirmButton = {
            Button(
                onClick = { onConfirm(selected) },
                enabled = !loading,
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFB3261E))
            ) { Text(if (loading) "Cancelling…" else "Confirm cancellation") }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !loading) { Text("Keep delivery") } }
    )
}

@Composable
private fun RiderRouteRow(color: Color, title: String, address: String, distance: String) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
        Box(Modifier.padding(top = 4.dp).size(13.dp).clip(CircleShape).background(color))
        Column(Modifier.padding(horizontal = 10.dp).weight(1f)) {
            Text(title, fontWeight = FontWeight.Black, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(address, color = RiderMuted, fontSize = 11.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        Text(distance, fontWeight = FontWeight.Bold, color = RiderMuted, fontSize = 12.sp)
    }
}

@Composable
private fun RiderMetric(label: String, value: String, modifier: Modifier = Modifier) {
    Card(modifier, shape = RoundedCornerShape(12.dp), colors = CardDefaults.cardColors(containerColor = Color(0xFFF8F4F7))) {
        Column(Modifier.fillMaxWidth().padding(11.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            Text(value, fontWeight = FontWeight.Black, color = RiderInk, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(label, fontSize = 10.sp, color = RiderMuted)
        }
    }
}

@Composable
internal fun RiderJobMapPreview(
    order: RiderOrder,
    current: LatLng?,
    loading: Boolean,
    title: String,
    dismissLabel: String,
    onDismiss: () -> Unit,
    onAccept: () -> Unit
) {
    val context = LocalContext.current
    val darkMap = MaterialTheme.colorScheme.background.luminance() < 0.5f
    val density = LocalDensity.current
    val mapBottomPadding = with(density) { 275.dp.roundToPx() }
    val mapView = remember(order.id) { MapView(context).apply { onCreate(Bundle()); onResume() } }
    var map by remember(order.id) { mutableStateOf<GoogleMap?>(null) }
    var route by remember(order.id, current) { mutableStateOf<List<LatLng>>(emptyList()) }
    val pickup = if (order.store.latitude != null && order.store.longitude != null) LatLng(order.store.latitude, order.store.longitude) else null
    val dropoff = if (order.deliveryLatitude != null && order.deliveryLongitude != null) LatLng(order.deliveryLatitude, order.deliveryLongitude) else null

    DisposableEffect(mapView) { onDispose { mapView.onPause(); mapView.onDestroy() } }
    LaunchedEffect(order.id, current, pickup, dropoff) {
        route = when {
            current != null && pickup != null && dropoff != null -> loadRiderRoadRoute(current, pickup) + loadRiderRoadRoute(pickup, dropoff).drop(1)
            pickup != null && dropoff != null -> loadRiderRoadRoute(pickup, dropoff)
            else -> listOfNotNull(current, pickup, dropoff)
        }
    }
    LaunchedEffect(map, current, pickup, dropoff, route) {
        val ready = map ?: return@LaunchedEffect
        ready.setMapStyle(if (darkMap) MapStyleOptions.loadRawResourceStyle(context, R.raw.map_style_dark) else null)
        ready.clear()
        ready.setPadding(0, 0, 0, mapBottomPadding)
        current?.let { ready.addMarker(MarkerOptions().position(it).title("Your current location").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_AZURE))) }
        pickup?.let { ready.addMarker(MarkerOptions().position(it).title(order.store.name).icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_ROSE))) }
        dropoff?.let { ready.addMarker(MarkerOptions().position(it).title("Drop-off").icon(BitmapDescriptorFactory.defaultMarker(BitmapDescriptorFactory.HUE_VIOLET))) }
        if (route.size > 1) ready.addPolyline(PolylineOptions().addAll(route).color(android.graphics.Color.rgb(66, 133, 244)).width(14f))
        val points = listOfNotNull(current, pickup, dropoff)
        if (points.size > 1) runCatching { ready.animateCamera(CameraUpdateFactory.newLatLngBounds(LatLngBounds.builder().apply { points.forEach(::include) }.build(), 150)) }
        else points.firstOrNull()?.let { ready.animateCamera(CameraUpdateFactory.newLatLngZoom(it, 15f)) }
    }

    Dialog(onDismissRequest = {}, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        Box(Modifier.fillMaxSize().background(Color(0xFFF2EDF2))) {
            AndroidView(factory = { mapView.apply { getMapAsync { ready -> map = ready; ready.uiSettings.isMapToolbarEnabled = false; ready.uiSettings.isCompassEnabled = true } } }, modifier = Modifier.fillMaxSize())
            Surface(modifier = Modifier.fillMaxWidth().statusBarsPadding().padding(14.dp), color = RiderInk.copy(alpha = .94f), shape = RoundedCornerShape(16.dp), shadowElevation = 8.dp) {
                Column(Modifier.padding(15.dp)) {
                    Text(title, color = Color.White, fontSize = 22.sp, fontWeight = FontWeight.Black)
                    Text("Review the full route before accepting", color = Color.White.copy(alpha = .72f), fontSize = 13.sp)
                }
            }
            Surface(modifier = Modifier.align(Alignment.BottomCenter).fillMaxWidth(), shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp), color = Color.White, shadowElevation = 18.dp) {
                Column(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 11.dp, bottom = 34.dp), verticalArrangement = Arrangement.spacedBy(7.dp)) {
                    Text("Food delivery • ${formatRouteKm(order.totalRouteKm)} total", color = RiderMuted, fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                    RiderCompactRouteRow(RiderPinkDeep, order.store.name, order.store.address, formatRouteKm(order.riderToStoreKm))
                    RiderCompactRouteRow(RiderPurple, order.customer.name.ifBlank { "Customer" }, order.deliveryAddress, formatRouteKm(order.storeToCustomerKm))
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Text("You earn", color = RiderMuted, fontSize = 14.sp)
                        Text(pesoMap(order.riderEarning), color = RiderPinkDeep, fontWeight = FontWeight.Black, fontSize = 22.sp)
                    }
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        OutlinedButton(onClick = onDismiss, enabled = !loading, modifier = Modifier.weight(1f).height(48.dp), shape = RoundedCornerShape(13.dp)) { Text(dismissLabel, fontSize = 15.sp, fontWeight = FontWeight.Bold) }
                        Button(onClick = onAccept, enabled = !loading, modifier = Modifier.weight(1f).height(48.dp), shape = RoundedCornerShape(13.dp), colors = ButtonDefaults.buttonColors(containerColor = RiderPinkDeep)) { Text(if (loading) "Accepting…" else "Accept", fontSize = 15.sp, fontWeight = FontWeight.Black) }
                    }
                }
            }
        }
    }
}

@Composable
private fun RiderCompactRouteRow(color: Color, title: String, address: String, distance: String) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(12.dp).clip(CircleShape).background(color))
        Column(Modifier.padding(horizontal = 10.dp).weight(1f)) {
            Text(title, fontWeight = FontWeight.Black, fontSize = 14.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(address, color = RiderMuted, fontSize = 10.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Text(distance, fontWeight = FontWeight.Bold, color = RiderMuted, fontSize = 11.sp)
    }
}

private suspend fun loadRiderRoadRoute(start: LatLng, end: LatLng): List<LatLng> = withContext(Dispatchers.IO) {
    runCatching {
        val url = URL("https://router.project-osrm.org/route/v1/driving/${start.longitude},${start.latitude};${end.longitude},${end.latitude}?overview=full&geometries=geojson&steps=true")
        val connection = (url.openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"; connectTimeout = 8_000; readTimeout = 12_000
            setRequestProperty("Accept", "application/json"); setRequestProperty("User-Agent", "AYOO-Rider/1.0")
        }
        val status = connection.responseCode
        val text = (if (status in 200..299) connection.inputStream else connection.errorStream)?.let { BufferedReader(InputStreamReader(it)).use(BufferedReader::readText) }.orEmpty()
        connection.disconnect()
        val coordinates = JSONObject(text).getJSONArray("routes").getJSONObject(0).getJSONObject("geometry").getJSONArray("coordinates")
        buildList { for (i in 0 until coordinates.length()) coordinates.getJSONArray(i).let { add(LatLng(it.getDouble(1), it.getDouble(0))) } }
    }.getOrElse { listOf(start, end) }
}

private fun openRiderGoogleMaps(context: Context, latitude: Double?, longitude: Double?, address: String): Boolean {
    val destination = if (latitude != null && longitude != null) "$latitude,$longitude" else Uri.encode(address)
    return runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("google.navigation:q=$destination&mode=d")).setPackage("com.google.android.apps.maps")); true }.getOrDefault(false)
}

private fun openRiderWaze(context: Context, latitude: Double?, longitude: Double?, address: String): Boolean {
    val uri = if (latitude != null && longitude != null) Uri.parse("https://waze.com/ul?ll=$latitude,$longitude&navigate=yes") else Uri.parse("https://waze.com/ul?q=${Uri.encode(address)}&navigate=yes")
    return runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, uri).setPackage("com.waze")); true }.getOrDefault(false)
}

private tailrec fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}

private fun formatRouteKm(value: Double?): String = value?.let { String.format(Locale.US, "%.1f km", it) } ?: "— km"
private fun pesoMap(value: Double): String = "₱" + String.format(Locale.US, "%,.2f", value)
