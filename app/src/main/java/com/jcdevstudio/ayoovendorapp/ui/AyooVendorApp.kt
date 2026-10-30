package com.jcdevstudio.ayoovendorapp.ui

import android.graphics.BitmapFactory
import android.content.Intent
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.BasicTextField

import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.MoreVert
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Scaffold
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
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.jcdevstudio.ayoovendorapp.R
import com.jcdevstudio.ayoovendorapp.core.image.ImageUploadOptimizer
import com.jcdevstudio.ayoovendorapp.core.config.AppEnvironment
import com.jcdevstudio.ayoovendorapp.core.network.VendorApiClient
import com.jcdevstudio.ayoovendorapp.core.network.VendorStaffAccount
import com.jcdevstudio.ayoovendorapp.core.notification.VendorNotificationSound
import com.jcdevstudio.ayoovendorapp.data.session.VendorSessionManager
import com.jcdevstudio.ayoovendorapp.model.VendorDashboard
import com.jcdevstudio.ayoovendorapp.model.VendorMarketplaceStore
import com.jcdevstudio.ayoovendorapp.model.VendorMarketplaceHome
import com.jcdevstudio.ayoovendorapp.model.VendorOrder
import com.jcdevstudio.ayoovendorapp.model.VendorProduct
import com.jcdevstudio.ayoovendorapp.model.VendorProductCategory
import com.jcdevstudio.ayoovendorapp.model.VendorStoreProfile
import com.google.android.gms.maps.CameraUpdateFactory
import com.google.android.gms.maps.MapView
import com.google.android.gms.maps.MapsInitializer
import com.google.android.gms.maps.model.LatLng
import com.google.android.gms.maps.model.Marker
import com.google.android.gms.maps.model.MarkerOptions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.text.NumberFormat
import java.util.Locale

private val AyooPink = Color(0xFFFF00B7)
private val AyooPinkSoft = Color(0xFFFFE3F4)
private val SoftGray = Color(0xFFF5F4F7)
private val MidGray = Color(0xFF77737D)
private val Ink = Color(0xFF28242C)
private val SuccessGreen = Color(0xFF1F9D55)
private val WarningOrange = Color(0xFFF59E0B)


@Composable
internal fun StorePinMap(
    latitude: Double?,
    longitude: Double?,
    searchAddress: String,
    onPinChanged: (Double, Double) -> Unit,
    modifier: Modifier = Modifier
) {
    val context = LocalContext.current
    val startLat = latitude ?: 12.8797
    val startLng = longitude ?: 121.7740
    val startZoom = if (latitude != null && longitude != null) 18f else 6f

    var mapViewRef by remember { mutableStateOf<MapView?>(null) }
    var googleMapRef by remember { mutableStateOf<com.google.android.gms.maps.GoogleMap?>(null) }
    var markerRef by remember { mutableStateOf<Marker?>(null) }

    fun placeMarker(map: com.google.android.gms.maps.GoogleMap, point: LatLng, center: Boolean, notify: Boolean) {
        val marker = markerRef ?: map.addMarker(MarkerOptions().position(point).draggable(true).title("Store location")).also { markerRef = it }
        marker?.position = point
        if (center) map.animateCamera(CameraUpdateFactory.newLatLngZoom(point,18f))
        if (notify) onPinChanged(point.latitude, point.longitude)
    }

    Box(modifier = modifier) {
        AndroidView(
            modifier = Modifier.fillMaxSize(),
            factory = { ctx ->
                MapsInitializer.initialize(ctx)
                MapView(ctx).apply {
                    onCreate(null)
                    mapViewRef = this
                    getMapAsync { map ->
                        googleMapRef=map
                        map.uiSettings.isMapToolbarEnabled=false
                        map.uiSettings.isCompassEnabled=false
                        map.uiSettings.isZoomControlsEnabled=false
                        map.moveCamera(CameraUpdateFactory.newLatLngZoom(LatLng(startLat,startLng),startZoom))
                        if(latitude!=null&&longitude!=null)placeMarker(map,LatLng(latitude,longitude),false,false)
                        map.setOnMapClickListener { placeMarker(map,it,false,true) }
                        map.setOnMarkerDragListener(object:com.google.android.gms.maps.GoogleMap.OnMarkerDragListener {
                            override fun onMarkerDragStart(marker: Marker)=Unit
                            override fun onMarkerDrag(marker: Marker)=Unit
                            override fun onMarkerDragEnd(marker: Marker){onPinChanged(marker.position.latitude,marker.position.longitude)}
                        })
                    }
                    onResume()
                }
            },
            update = {
                if (latitude != null && longitude != null) {
                    val current = markerRef?.position
                    if (current == null || current.latitude != latitude || current.longitude != longitude) {
                        googleMapRef?.let { map -> placeMarker(map,LatLng(latitude,longitude),true,false) }
                    }
                }
            }
        )

        Column(
            modifier = Modifier
                .align(Alignment.CenterEnd)
                .padding(end = 14.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Button(
                onClick = { googleMapRef?.animateCamera(CameraUpdateFactory.zoomIn()) },
                modifier = Modifier.size(52.dp),
                contentPadding = PaddingValues(0.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Color.White, contentColor = Color.Black),
                elevation = ButtonDefaults.buttonElevation(defaultElevation = 6.dp)
            ) { Text("+", fontSize = 28.sp, fontWeight = FontWeight.Bold) }
            Button(
                onClick = { googleMapRef?.animateCamera(CameraUpdateFactory.zoomOut()) },
                modifier = Modifier.size(52.dp),
                contentPadding = PaddingValues(0.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Color.White, contentColor = Color.Black),
                elevation = ButtonDefaults.buttonElevation(defaultElevation = 6.dp)
            ) { Text("−", fontSize = 28.sp, fontWeight = FontWeight.Bold) }
        }
    }

    DisposableEffect(Unit) {
        onDispose {
            mapViewRef?.onPause()
            mapViewRef?.onDestroy()
            mapViewRef = null
            googleMapRef = null
            markerRef = null
        }
    }
}

@Composable
private fun StorePinPickerDialog(address: String, initialLatitude: Double?, initialLongitude: Double?, onDismiss: () -> Unit, onConfirm: suspend (Double,Double,String) -> Unit) {
    SyncedAddressDialog(address,initialLatitude,initialLongitude,onDismiss,onConfirm)
}

private enum class VendorTab(val label: String) {
    ORDERS("Orders"),
    PHARMACY("Rx"),
    POSTS("Posts"),
    MENU("Menu"),
    EARNINGS("Sales"),
    ACCOUNT("Settings")
}

@Composable
fun AyooVendorApp() {
    val context = LocalContext.current
    val session = remember { VendorSessionManager(context) }
    var showingSplash by remember { mutableStateOf(true) }
    var loggedIn by remember { mutableStateOf(session.isLoggedIn) }
    var credentialRevision by remember { mutableStateOf(0) }

    LaunchedEffect(Unit) {
        delay(850)
        showingSplash = false
    }

    when {
        showingSplash -> VendorSplash()
        !loggedIn -> VendorLogin(
            session = session,
            onLoggedIn = { loggedIn = true }
        )
        credentialRevision >= 0 && session.vendor()?.mustChangePassword == true -> VendorForcedPassword(session, onChanged = {
            session.passwordChanged(); credentialRevision++
        }, onLoggedOut = { session.clear(); loggedIn = false })
        else -> VendorMain(
            session = session,
            onLoggedOut = { loggedIn = false }
        )
    }
}

@Composable
private fun VendorForcedPassword(session: VendorSessionManager, onChanged: () -> Unit, onLoggedOut: () -> Unit) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var current by remember { mutableStateOf("") }
    var next by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    Column(Modifier.fillMaxSize().padding(24.dp), verticalArrangement = Arrangement.Center) {
        Text("Set your own password", style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.Bold)
        Text("Your CEO or Manager provided a temporary password. Change it to continue.")
        Spacer(Modifier.height(18.dp))
        OutlinedTextField(current, { current = it }, label = { Text("Temporary password") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
        OutlinedTextField(next, { next = it }, label = { Text("New password (10+ characters)") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
        error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
        Button(enabled = !busy, onClick = {
            busy = true
            scope.launch {
                try {
                    VendorApiClient.accountAction(session.token ?: "", "change_password", org.json.JSONObject().put("current_password", current).put("new_password", next))
                    onChanged()
                } catch (e: Exception) { error = e.message } finally { busy = false }
            }
        }, modifier = Modifier.fillMaxWidth()) { Text("Change password") }
        TextButton(onClick = onLoggedOut) { Text("Sign out") }
    }
}

@Composable
private fun VendorSplash() {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(AyooPink),
        contentAlignment = Alignment.Center
    ) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Image(
                painter = painterResource(R.drawable.ayoo_launcher_art),
                contentDescription = "AYOO Vendor",
                modifier = Modifier.size(220.dp),
                contentScale = ContentScale.Fit
            )
            Spacer(Modifier.height(18.dp))
            CircularProgressIndicator(color = Color.White, modifier = Modifier.size(28.dp))
        }
    }
}

@Composable
private fun VendorLogin(
    session: VendorSessionManager,
    onLoggedIn: () -> Unit
) {
    var registerMode by remember { mutableStateOf(false) }
    if (registerMode) {
        VendorRegister(onBack = { registerMode = false })
        return
    }

    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var identifier by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var loading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(SoftGray)
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(300.dp)
                .background(
                    Brush.linearGradient(
                        listOf(AyooPink, Color(0xFFE600A4), Color(0xFF7624D8))
                    )
                )
        )

        Column(
            modifier = Modifier
                .fillMaxSize()
                .statusBarsPadding()
                .navigationBarsPadding()
                .imePadding()
                .verticalScroll(rememberScrollState())
                .padding(horizontal = 22.dp, vertical = 18.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Spacer(Modifier.height(6.dp))
            Image(
                painter = painterResource(R.drawable.ayoo_launcher_art),
                contentDescription = "AYOO Vendor",
                modifier = Modifier
                    .size(132.dp)
                    .clip(RoundedCornerShape(8.dp)),
                contentScale = ContentScale.Fit
            )
            Spacer(Modifier.height(11.dp))
            Text("AYOO Vendor", color = Color.White, fontSize = 31.sp, fontWeight = FontWeight.Black)
            Text(
                "Vendor Partner Portal",
                color = Color.White.copy(alpha = .86f),
                fontSize = 13.sp,
                fontWeight = FontWeight.Medium
            )
            Spacer(Modifier.height(20.dp))

            Card(
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(8.dp),
                colors = CardDefaults.cardColors(containerColor = Color.White),
                elevation = CardDefaults.cardElevation(defaultElevation = 12.dp)
            ) {
                Column(
                    modifier = Modifier.padding(horizontal = 21.dp, vertical = 23.dp),
                    verticalArrangement = Arrangement.spacedBy(13.dp)
                ) {
                    OutlinedTextField(
                        value = identifier,
                        onValueChange = { identifier = it; error = null },
                        label = { Text("Email or phone") },
                        placeholder = { Text("vendor@example.com") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(10.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = AyooPink,
                            unfocusedBorderColor = Color(0xFFE2D7E0),
                            focusedLabelColor = Color(0xFFE600A4),
                            unfocusedLabelColor = MidGray,
                            cursorColor = Color(0xFFE600A4),
                            focusedTextColor = Ink,
                            unfocusedTextColor = Ink,
                            focusedPlaceholderColor = MidGray.copy(alpha = .65f),
                            unfocusedPlaceholderColor = MidGray.copy(alpha = .65f)
                        )
                    )
                    OutlinedTextField(
                        value = password,
                        onValueChange = { password = it; error = null },
                        label = { Text("Password") },
                        placeholder = { Text("Enter your password") },
                        visualTransformation = PasswordVisualTransformation(),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(10.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = Color(0xFF7624D8),
                            unfocusedBorderColor = Color(0xFFE2D7E0),
                            focusedLabelColor = Color(0xFF7624D8),
                            unfocusedLabelColor = MidGray,
                            cursorColor = Color(0xFF7624D8),
                            focusedTextColor = Ink,
                            unfocusedTextColor = Ink,
                            focusedPlaceholderColor = MidGray.copy(alpha = .65f),
                            unfocusedPlaceholderColor = MidGray.copy(alpha = .65f)
                        )
                    )
                    error?.let { message ->
                        Card(
                            colors = CardDefaults.cardColors(containerColor = Color(0xFFFFF0F2)),
                            shape = RoundedCornerShape(8.dp)
                        ) {
                            Text(
                                message,
                                modifier = Modifier.fillMaxWidth().padding(13.dp),
                                color = Color(0xFFB3261E),
                                fontSize = 12.sp,
                                lineHeight = 17.sp
                            )
                        }
                    }
                    Button(
                        onClick = {
                            if (identifier.isBlank() || password.isBlank()) {
                                error = "Enter your vendor email/phone and password."
                                return@Button
                            }
                            loading = true
                            scope.launch {
                                try {
                                    val result = VendorApiClient.login(identifier.trim(), password)
                                    session.save(result)
                                    error = null
                                    onLoggedIn()
                                } catch (e: Exception) {
                                    error = e.message ?: "Unable to log in."
                                } finally {
                                    loading = false
                                }
                            }
                        },
                        enabled = !loading,
                        modifier = Modifier.fillMaxWidth().height(54.dp),
                        shape = RoundedCornerShape(10.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFE600A4))
                    ) {
                        if (loading) {
                            CircularProgressIndicator(color = Color.White, modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
                        } else {
                            Text("Log in to AYOO", fontWeight = FontWeight.Bold, fontSize = 15.sp)
                        }
                    }
                    OutlinedButton(
                        onClick = {
                            loading = true
                            scope.launch {
                                try {
                                    val result = VendorApiClient.loginWithGoogle(ayooGoogleIdToken(context))
                                    session.save(result)
                                    error = null
                                    onLoggedIn()
                                } catch (e: Exception) {
                                    error = e.message ?: "Google sign-in could not be completed."
                                } finally {
                                    loading = false
                                }
                            }
                        },
                        enabled = !loading,
                        modifier = Modifier.fillMaxWidth().height(52.dp),
                        shape = RoundedCornerShape(10.dp)
                    ) { Text("Continue with Google", fontWeight = FontWeight.Bold, color = Ink) }
                    Divider(color = Color(0xFFF0E7EE))
                    TextButton(
                        onClick = { registerMode = true },
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("Register your business", color = Color(0xFF7624D8), fontWeight = FontWeight.Bold)
                    }
                }
            }
            Spacer(Modifier.height(16.dp))
        }
    }
}

@Composable
private fun VendorRegister(onBack: () -> Unit) {
    val draft = rememberRegistrationDraft()
    val scope = rememberCoroutineScope()
    var name by rememberDraftState(draft, "name", "")
    var email by rememberDraftState(draft, "email", "")
    var phone by rememberDraftState(draft, "phone", "")
    var password by rememberDraftState(draft, "password", "")
    var confirmPassword by rememberDraftState(draft, "confirmPassword", "")
    var businessName by rememberDraftState(draft, "businessName", "")
    var businessType by rememberDraftState(draft, "businessType", "food")
    var address by rememberDraftState(draft, "address", "")
    var latitude by rememberDraftState<Double?>(draft, "latitude", null)
    var longitude by rememberDraftState<Double?>(draft, "longitude", null)
    var showMapPicker by remember { mutableStateOf(false) }
    var loading by remember { mutableStateOf(false) }
    var serviceAreaChecking by remember { mutableStateOf(false) }
    var serviceAreaCity by remember { mutableStateOf<String?>(null) }
    var activeServiceCities by remember { mutableStateOf<List<String>>(emptyList()) }
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(Unit) {
        try { activeServiceCities = VendorApiClient.loadActiveServiceCities() } catch (_: Exception) { }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = androidx.compose.foundation.layout.PaddingValues(24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            TextButton(onClick = onBack) { Text("← Back to login") }
            Text("Register as Vendor", fontSize = 28.sp, fontWeight = FontWeight.Black)
            Text("Submit your business for AYOO admin approval.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            if (activeServiceCities.isNotEmpty()) {
                Text(
                    "AYOO vendor service areas: ${activeServiceCities.joinToString()}",
                    fontSize = 12.sp,
                    color = AyooPink,
                    fontWeight = FontWeight.SemiBold
                )
            }
        }
        if (success != null) {
            item {
                Card(colors = CardDefaults.cardColors(containerColor = AyooPinkSoft)) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text("Application submitted", fontWeight = FontWeight.Bold, color = SuccessGreen)
                        Text(success!!)
                        OutlinedButton(onClick = onBack, modifier = Modifier.fillMaxWidth()) { Text("Back to login") }
                    }
                }
            }
            return@LazyColumn
        }
        item { OutlinedTextField(name, { name = it; error = null }, label = { Text("Owner / contact name") }, modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item { OutlinedTextField(email, { email = it; error = null }, label = { Text("Email") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item { OutlinedTextField(phone, { phone = it; error = null }, label = { Text("Mobile number") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item { OutlinedTextField(businessName, { businessName = it; error = null }, label = { Text("Business / store name") }, modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item {
            Text("Business type", fontWeight = FontWeight.Bold)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("food", "mart").forEach { type ->
                    FilterChip(selected = businessType == type, onClick = { businessType = type }, label = { Text(type.replaceFirstChar { it.uppercase() }) })
                }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("pharmacy", "other").forEach { type ->
                    FilterChip(selected = businessType == type, onClick = { businessType = type }, label = { Text(type.replaceFirstChar { it.uppercase() }) })
                }
            }
        }
        item { SyncedAddressField(address,latitude,longitude) { value,lat,lng -> address=value;latitude=lat;longitude=lng;serviceAreaCity=null;error=null } }
        item { OutlinedTextField(password, { password = it; error = null }, label = { Text("Password") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item { OutlinedTextField(confirmPassword, { confirmPassword = it; error = null }, label = { Text("Confirm password") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth(), singleLine = true) }
        error?.let { item { ErrorCard(it) } }
        item {
            Button(
                enabled = !loading,
                onClick = {
                    when {
                        name.isBlank() || email.isBlank() || phone.isBlank() || businessName.isBlank() || address.isBlank() || password.isBlank() -> error = "Complete all required fields."
                        password.length < 8 -> error = "Password must be at least 8 characters."
                        password != confirmPassword -> error = "Passwords do not match."
                        latitude == null || longitude == null -> error = "Choose your exact store location on the map first."
                        else -> {
                            loading = true
                            scope.launch {
                                try {
                                    val area = VendorApiClient.checkServiceArea(latitude!!, longitude!!)
                                    if (!area.available) throw IllegalStateException(
                                        "This store pin is outside the active AYOO service cities. Choose a store location inside a city activated by AYOO Admin."
                                    )
                                    serviceAreaCity = area.cityName
                                    success = VendorApiClient.register(
                                        name.trim(), email.trim(), phone.trim(), password,
                                        businessName.trim(), businessType, address.trim(), latitude!!, longitude!!
                                    )
                                    draft.clear()
                                    error = null
                                } catch (e: Exception) {
                                    error = e.message ?: "Unable to submit application."
                                } finally { loading = false }
                            }
                        }
                    }
                },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
            ) { Text(if (loading) "Submitting..." else "Submit for approval") }
        }
        item { Text("You can log in only after an AYOO admin approves your application.", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant) }
    }

    if (showMapPicker) {
        StorePinPickerDialog(
            address = address,
            initialLatitude = latitude,
            initialLongitude = longitude,
            onDismiss = { showMapPicker = false },
            onConfirm = { lat, lng, selectedAddress ->
                address = selectedAddress
                latitude = lat
                longitude = lng
                serviceAreaCity = null
                error = null
                showMapPicker = false
                serviceAreaChecking = true
                scope.launch {
                    try {
                        val area = VendorApiClient.checkServiceArea(lat, lng)
                        if (area.available) {
                            serviceAreaCity = area.cityName
                            error = null
                        } else {
                            error = "This pin is outside the active AYOO service cities. Choose a location in a city activated by AYOO Admin."
                        }
                    } catch (e: Exception) {
                        error = e.message ?: "Unable to verify AYOO service area."
                    } finally {
                        serviceAreaChecking = false
                    }
                }
            }
        )
    }
}

@Composable
private fun VendorMain(
    session: VendorSessionManager,
    onLoggedOut: () -> Unit
) {
    var tab by remember { mutableStateOf(VendorTab.ORDERS) }
    var refreshTick by remember { mutableStateOf(0) }
    var navStoreLogo by remember { mutableStateOf<String?>(null) }
    val isPharmacy = (session.vendor()?.businessType ?: "").equals("pharmacy", ignoreCase = true)
    val visibleTabs = VendorTab.entries.filter { it != VendorTab.PHARMACY || isPharmacy }

    LaunchedEffect(refreshTick) {
        val token = session.token
        if (!token.isNullOrBlank()) {
            try {
                navStoreLogo = VendorApiClient.loadStoreProfile(token).logoUrl
            } catch (_: Exception) {
                // keep fallback icon if loading fails temporarily
            }
        }
    }

    Scaffold(
        bottomBar = {
            NavigationBar(containerColor = AyooPinkSoft) {
                visibleTabs.forEach { item ->
                    val selected = tab == item
                    NavigationBarItem(
                        selected = selected,
                        onClick = { tab = item },
                        icon = {
                            if (item == VendorTab.ACCOUNT && !navStoreLogo.isNullOrBlank()) {
                                AyooStoreLogo(navStoreLogo, 28.dp)
                            } else {
                                val iconRes = when (item) {
                                    VendorTab.ORDERS -> if (selected) R.drawable.ayoo_vendor_nav_orders_active else R.drawable.ayoo_vendor_nav_orders
                                    VendorTab.PHARMACY -> if (selected) R.drawable.ayoo_vendor_nav_rx_active else R.drawable.ayoo_vendor_nav_rx
                                    VendorTab.POSTS -> if (selected) R.drawable.ayoo_vendor_nav_posts_active else R.drawable.ayoo_vendor_nav_posts
                                    VendorTab.MENU -> if (selected) R.drawable.ayoo_vendor_nav_menu_active else R.drawable.ayoo_vendor_nav_menu
                                    VendorTab.EARNINGS -> if (selected) R.drawable.ayoo_vendor_nav_sales_active else R.drawable.ayoo_vendor_nav_sales
                                    VendorTab.ACCOUNT -> if (selected) R.drawable.ayoo_vendor_nav_account_active else R.drawable.ayoo_vendor_nav_account
                                }
                                Image(
                                    painter = painterResource(iconRes),
                                    contentDescription = item.label,
                                    modifier = Modifier.size(29.dp),
                                    contentScale = ContentScale.Fit
                                )
                            }
                        },
                        label = { Text(item.label, fontSize = 8.sp, maxLines = 1) },
                        colors = NavigationBarItemDefaults.colors(
                            indicatorColor = Color.Transparent,
                            selectedTextColor = AyooPink,
                            unselectedTextColor = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    )
                }
            }
        }
    ) { padding ->
        Box(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
        ) {
            when (tab) {
                VendorTab.ORDERS -> OrdersScreen(session, refreshTick) { refreshTick++ }
                VendorTab.PHARMACY -> VendorPharmacyScreen(session, refreshTick) { refreshTick++ }
                VendorTab.POSTS -> VendorSocialStage5Screen(session, refreshTick) { refreshTick++ }
                VendorTab.MENU -> MenuScreen(session, refreshTick) { refreshTick++ }
                VendorTab.EARNINGS -> EarningsScreen(session, refreshTick)
                VendorTab.ACCOUNT -> AccountScreen(session, refreshTick, onDataChanged = { refreshTick++ }, onLoggedOut = onLoggedOut)
            }
        }
    }
}

@Composable
private fun DashboardScreen(
    session: VendorSessionManager,
    refreshTick: Int,
    onOpenPosts: () -> Unit
) {
    val scope = rememberCoroutineScope()
    var home by remember { mutableStateOf<VendorMarketplaceHome?>(null) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var query by remember { mutableStateOf("") }
    var selectedCategory by remember { mutableStateOf("all") }
    var showAllStores by remember { mutableStateOf(false) }
    var showAllDeals by remember { mutableStateOf(false) }

    fun refresh() {
        loading = true
        scope.launch {
            try {
                home = VendorApiClient.loadMarketplaceHome()
                error = null
            } catch (e: Exception) {
                error = e.message ?: "Unable to load marketplace."
            } finally {
                loading = false
            }
        }
    }

    LaunchedEffect(refreshTick) { refresh() }

    val marketplace = home
    val normalizedQuery = query.trim().lowercase()
    val filteredStores = marketplace?.stores.orEmpty().filter { store ->
        val categoryMatch = when (selectedCategory.lowercase()) {
            "", "all" -> true
            "pabili" -> false
            else -> store.type.equals(selectedCategory, ignoreCase = true)
        }
        val searchMatch = normalizedQuery.isBlank() ||
            store.name.lowercase().contains(normalizedQuery) ||
            store.subtitle.lowercase().contains(normalizedQuery) ||
            store.address.lowercase().contains(normalizedQuery)
        categoryMatch && searchMatch
    }
    val visibleStores = if (showAllStores) filteredStores else filteredStores.take(5)
    val visibleDeals = if (showAllDeals) marketplace?.limitedDeals.orEmpty() else marketplace?.limitedDeals.orEmpty().take(6)

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(bottom = 24.dp)
    ) {
        item {
            Row(
                Modifier
                    .fillMaxWidth()
                    .statusBarsPadding()
                    .padding(20.dp, 14.dp, 20.dp, 6.dp)
                    .height(48.dp)
                    .clip(RoundedCornerShape(14.dp))
                    .background(SoftGray)
                    .padding(horizontal = 14.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Icon(Icons.Filled.Search, contentDescription = null, tint = AyooPink)
                Spacer(Modifier.width(10.dp))
                BasicTextField(
                    value = query,
                    onValueChange = { query = it },
                    singleLine = true,
                    modifier = Modifier.weight(1f),
                    textStyle = MaterialTheme.typography.bodyLarge.copy(color = Ink),
                    decorationBox = { inner ->
                        if (query.isEmpty()) Text("what are you looking for?", color = MidGray)
                        else inner()
                    }
                )
                Icon(Icons.Filled.MoreVert, contentDescription = null, tint = MidGray)
            }
        }

        item { VendorHomeSectionTitle("Shop categories") }
        item {
            val categories = marketplace?.categories.orEmpty().take(4)
            val compactItems = buildList {
                add(Triple("all", "All", Pair("🛍️", null as String?)))
                categories.forEach { category ->
                    add(Triple(category.key.lowercase(), category.label, Pair(category.fallback, category.iconUrl)))
                }
            }
            Row(
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                compactItems.forEach { item ->
                    VendorCategoryTile(
                        label = item.second,
                        fallback = item.third.first,
                        imageUrl = item.third.second,
                        selected = selectedCategory == item.first
                    ) { selectedCategory = item.first }
                }
            }
        }

        item {
            Column(Modifier.fillMaxWidth().padding(top = 10.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                Row(horizontalArrangement = Arrangement.spacedBy(28.dp)) {
                    Text("Home", color = AyooPink, fontWeight = FontWeight.Bold)
                    Text(
                        "For you",
                        fontWeight = FontWeight.SemiBold,
                        modifier = Modifier.clickable(onClick = onOpenPosts)
                    )
                }
                Spacer(Modifier.height(8.dp))
                Box(Modifier.width(58.dp).height(2.dp).background(AyooPink))
            }
        }

        item {
            val banner = marketplace?.bannerImageUrl
            val modifier = Modifier
                .fillMaxWidth()
                .padding(20.dp, 14.dp, 20.dp, 8.dp)
                .height(145.dp)
                .clip(RoundedCornerShape(14.dp))
            if (!banner.isNullOrBlank()) {
                VendorRemoteImage(banner, "AYOO", modifier, ContentScale.Crop)
            } else {
                Image(
                    painter = painterResource(R.drawable.ayoo_home_banner),
                    contentDescription = "AYOO promo",
                    modifier = modifier,
                    contentScale = ContentScale.Crop
                )
            }
        }

        item {
            VendorHomeSectionTitle(
                title = "Limited deals",
                action = if (marketplace?.limitedDeals.orEmpty().size > 6) {
                    if (showAllDeals) "Show less" else "See All"
                } else null
            ) { showAllDeals = !showAllDeals }
        }
        item {
            when {
                loading && marketplace == null -> CenterLoading()
                marketplace?.limitedDeals.orEmpty().isEmpty() -> Text(
                    "No active vendor promo deals right now.",
                    modifier = Modifier.padding(horizontal = 20.dp, vertical = 8.dp),
                    fontSize = 12.sp,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                else -> LazyRow(
                    contentPadding = PaddingValues(horizontal = 20.dp),
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    items(visibleDeals, key = { it.productId }) { deal ->
                        Card(
                            modifier = Modifier.width(138.dp),
                            shape = RoundedCornerShape(12.dp),
                            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
                        ) {
                            VendorRemoteImage(
                                deal.imageUrl,
                                "🏷️",
                                Modifier.fillMaxWidth().aspectRatio(1f),
                                ContentScale.Crop
                            )
                            Column(Modifier.padding(9.dp)) {
                                Text(
                                    deal.productName,
                                    fontWeight = FontWeight.Bold,
                                    fontSize = 12.sp,
                                    maxLines = 2,
                                    overflow = TextOverflow.Ellipsis
                                )
                                Text(
                                    peso(deal.promoPrice),
                                    color = AyooPink,
                                    fontWeight = FontWeight.Black,
                                    fontSize = 13.sp
                                )
                                Text(
                                    "From ${deal.vendorName}",
                                    fontSize = 10.sp,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis
                                )
                            }
                        }
                    }
                }
            }
        }

        item {
            VendorHomeSectionTitle(
                title = "Recommended",
                action = if (filteredStores.size > 5) {
                    if (showAllStores) "Show less" else "See All"
                } else null
            ) { showAllStores = !showAllStores }
        }

        if (error != null) {
            item {
                Box(Modifier.padding(horizontal = 20.dp, vertical = 6.dp)) {
                    ErrorCard(error!!)
                }
            }
        }

        if (!loading && visibleStores.isEmpty()) {
            item {
                Text(
                    if (selectedCategory == "pabili") "Pabili is a customer service category, so there are no vendor stores under it."
                    else "No matching vendors found.",
                    modifier = Modifier.padding(horizontal = 20.dp, vertical = 12.dp),
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    fontSize = 13.sp
                )
            }
        }

        items(visibleStores, key = { it.id }) { store ->
            VendorMarketplaceStoreCard(
                store = store,
                isOwnStore = store.id == session.vendor()?.vendorId
            )
        }
    }
}

@Composable
private fun VendorHomeSectionTitle(
    title: String,
    action: String? = null,
    onAction: () -> Unit = {}
) {
    Row(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(title, fontSize = 23.sp, fontWeight = FontWeight.Black, modifier = Modifier.weight(1f))
        if (!action.isNullOrBlank()) {
            Text(
                action,
                color = AyooPink,
                fontWeight = FontWeight.SemiBold,
                modifier = Modifier.clickable(onClick = onAction)
            )
        }
    }
}

@Composable
private fun VendorCategoryTile(
    label: String,
    fallback: String,
    imageUrl: String?,
    selected: Boolean,
    onClick: () -> Unit
) {
    Column(
        horizontalAlignment = Alignment.CenterHorizontally,
        modifier = Modifier.width(60.dp).clickable(onClick = onClick)
    ) {
        Card(
            modifier = Modifier.size(52.dp),
            shape = RoundedCornerShape(12.dp),
            colors = CardDefaults.cardColors(containerColor = if (selected) AyooPinkSoft else Color.White),
            elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
        ) {
            if (!imageUrl.isNullOrBlank()) {
                VendorRemoteImage(imageUrl, fallback, Modifier.fillMaxSize().padding(6.dp), ContentScale.Fit)
            } else {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    Text(fallback, fontSize = 23.sp)
                }
            }
        }
        Spacer(Modifier.height(5.dp))
        Text(
            label,
            fontSize = 10.sp,
            fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
            color = if (selected) AyooPink else Color.Unspecified,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun VendorMarketplaceStoreCard(
    store: VendorMarketplaceStore,
    isOwnStore: Boolean
) {
    Card(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 5.dp),
        shape = RoundedCornerShape(14.dp),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Row(
            modifier = Modifier.fillMaxWidth().padding(12.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            VendorRemoteImage(
                store.imageUrl,
                store.emoji,
                Modifier.size(72.dp).clip(RoundedCornerShape(14.dp)),
                ContentScale.Crop
            )
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        store.name,
                        fontWeight = FontWeight.Bold,
                        fontSize = 16.sp,
                        modifier = Modifier.weight(1f),
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    if (isOwnStore) Text("Your store", color = AyooPink, fontSize = 10.sp, fontWeight = FontWeight.Bold)
                }
                Text(
                    store.subtitle.ifBlank { store.type.replaceFirstChar { it.uppercase() } },
                    fontSize = 12.sp,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    "★ ${String.format(Locale.US, "%.1f", store.rating)}  •  ${store.deliveryMinutes}",
                    fontSize = 12.sp,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                if (store.address.isNotBlank()) {
                    Text(
                        store.address,
                        fontSize = 11.sp,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }
            Text(
                if (store.isOpen) "OPEN" else "CLOSED",
                color = if (store.isOpen) SuccessGreen else MaterialTheme.colorScheme.error,
                fontWeight = FontWeight.Bold,
                fontSize = 11.sp
            )
        }
    }
}


@Composable
private fun OrdersScreen(
    session: VendorSessionManager,
    refreshTick: Int,
    onDataChanged: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var orders by remember { mutableStateOf<List<VendorOrder>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var filter by remember { mutableStateOf("Active") }
    var updatingOrderId by remember { mutableStateOf<Long?>(null) }
    var incomingOrder by remember { mutableStateOf<VendorOrder?>(null) }
    var cancellingOrder by remember { mutableStateOf<VendorOrder?>(null) }
    var handoverOrder by remember { mutableStateOf<VendorOrder?>(null) }
    var seenPendingIds by remember { mutableStateOf<Set<Long>>(emptySet()) }

    suspend fun refreshNow(showSpinner: Boolean = false) {
        val token = session.token ?: return
        if (showSpinner) loading = true
        try {
            orders = VendorApiClient.loadOrders(token)
            val newest = orders.firstOrNull { it.status == "pending" && it.id !in seenPendingIds }
            if (newest != null && incomingOrder == null && cancellingOrder == null) {
                incomingOrder = newest
                VendorNotificationSound.play(context)
            }
            seenPendingIds = seenPendingIds + orders.filter { it.status == "pending" }.map { it.id }
            error = null
        } catch (e: Exception) {
            error = e.message
        } finally {
            loading = false
        }
    }

    LaunchedEffect(refreshTick) {
        refreshNow(true)
    }

    LaunchedEffect(Unit) {
        while (true) {
            delay(5_000)
            refreshNow(false)
        }
    }

    val filteredOrders = orders.filter { order ->
        when (filter) {
            "Pending" -> order.status == "pending"
            "Completed" -> order.status in setOf("delivered", "cancelled")
            "All" -> true
            else -> order.status !in setOf("delivered", "cancelled")
        }
    }

    fun updateOrder(order: VendorOrder, status: String, reason: String? = null) {
        val token = session.token ?: return
        updatingOrderId = order.id
        scope.launch {
            try {
                VendorApiClient.updateOrderStatus(token, order.id, status, reason)
                incomingOrder = null
                cancellingOrder = null
                refreshNow(false)
                error = null
                onDataChanged()
            } catch (e: Exception) { error = e.message }
            finally { updatingOrderId = null }
        }
    }

    incomingOrder?.let { order -> IncomingOrderDialog(order, updatingOrderId == order.id, { updateOrder(order, "accepted") }, { incomingOrder = null; cancellingOrder = order }) }
    cancellingOrder?.let { order -> StoreCancelReasonDialog(order.orderNo, updatingOrderId == order.id, { cancellingOrder = null }, { updateOrder(order, "cancelled", it) }) }
    handoverOrder?.let { order ->
        VendorHandoverDialog(order, updatingOrderId == order.id, { handoverOrder = null }) { bagCount ->
            val rider = order.assignedRider ?: return@VendorHandoverDialog
            val token = session.token ?: return@VendorHandoverDialog
            updatingOrderId = order.id
            scope.launch {
                try {
                    VendorApiClient.confirmOrderHandover(token, order.id, rider.id, bagCount)
                    handoverOrder = null
                    refreshNow(false)
                    error = null
                    onDataChanged()
                } catch (e: Exception) { error = e.message }
                finally { updatingOrderId = null }
            }
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(modifier = Modifier.weight(1f)) {
                    Text("Orders", fontSize = 26.sp, fontWeight = FontWeight.Black)
                    Text("New customer orders appear here automatically.", fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                TextButton(onClick = { scope.launch { refreshNow(true) } }) { Text("Refresh") }
            }
        }
        item {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("Active", "Pending", "Completed", "All").forEach { label ->
                    FilterChip(selected = filter == label, onClick = { filter = label }, label = { Text(label) })
                }
            }
        }
        if (loading && orders.isEmpty()) item { CenterLoading() }
        if (error != null) item { ErrorCard(error!!) }
        if (!loading && filteredOrders.isEmpty()) {
            item {
                Card(modifier = Modifier.fillMaxWidth()) {
                    Text("No $filter orders yet.", modifier = Modifier.padding(20.dp), color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
        items(filteredOrders, key = { it.id }) { order ->
            VendorOrderCard(
                order = order,
                updating = updatingOrderId == order.id,
                onStatus = { status ->
                    if (status == "cancelled") cancellingOrder = order else updateOrder(order, status)
                },
                onHandover = { handoverOrder = order }
            )
        }
    }
}

@Composable
private fun IncomingOrderDialog(order: VendorOrder, updating: Boolean, onAccept: () -> Unit, onDecline: () -> Unit) {
    AlertDialog(
        onDismissRequest = {},
        title = { Column { Text("Incoming order", color = AyooPink, fontSize = 12.sp, fontWeight = FontWeight.Bold); Text("Order #${order.orderNo}", fontWeight = FontWeight.Black); Text(peso(order.total), color = AyooPink, fontSize = 24.sp, fontWeight = FontWeight.Black) } },
        text = { Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(9.dp)) {
            Text(order.customer.name, fontWeight = FontWeight.Bold)
            Text("Mobile: ${order.customer.phone ?: "—"}\nEmail: ${order.customer.email ?: "—"}", fontSize = 12.sp, color = MidGray)
            order.items.forEach { item -> Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { VendorRemoteImage(item.imageUrl,"🍽️",Modifier.size(48.dp).clip(RoundedCornerShape(8.dp)),ContentScale.Crop); Spacer(Modifier.width(9.dp)); Column(Modifier.weight(1f)){Text(item.name,fontWeight=FontWeight.SemiBold,maxLines=2,overflow=TextOverflow.Ellipsis);Text("${item.quantity} piece${if(item.quantity==1) "" else "s"}",fontSize=11.sp,color=MidGray)};Text(peso(item.lineTotal),fontWeight=FontWeight.Bold) } }
        } },
        dismissButton = { OutlinedButton(onClick = onDecline, enabled = !updating, modifier = Modifier.height(52.dp)) { Text("Decline", color = MaterialTheme.colorScheme.error, fontWeight = FontWeight.Bold) } },
        confirmButton = { Button(onClick = onAccept, enabled = !updating && order.canPrepare, modifier = Modifier.height(52.dp), colors = ButtonDefaults.buttonColors(containerColor = SuccessGreen)) { Text(if(updating) "Please wait" else "Accept", fontWeight = FontWeight.Bold) } }
    )
}

@Composable
private fun StoreCancelReasonDialog(orderNo: String, updating: Boolean, onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    val reasons = listOf("Item is unavailable", "Store is too busy", "Store is closing", "Unable to prepare the order")
    var selected by remember(orderNo) { mutableStateOf(reasons.first()) }
    AlertDialog(onDismissRequest = onDismiss, title = { Text("Decline order #$orderNo") }, text = { Column { Text("Choose a reason. The customer will see it.", color = MidGray, fontSize = 12.sp); reasons.forEach { reason -> Row(Modifier.fillMaxWidth().clickable { selected = reason }.padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) { RadioButton(selected = selected == reason, onClick = { selected = reason }); Text(reason) } } } }, confirmButton = { Button(onClick = { onConfirm(selected) }, enabled = !updating, colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error)) { Text(if(updating) "Please wait" else "Confirm decline") } }, dismissButton = { TextButton(onClick = onDismiss, enabled = !updating) { Text("Keep order") } })
}

@Composable
private fun VendorOrderCard(
    order: VendorOrder,
    updating: Boolean,
    onStatus: (String) -> Unit,
    onHandover: () -> Unit
) {
    Card(modifier = Modifier.fillMaxWidth(), elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)) {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(order.orderNo, fontWeight = FontWeight.Bold, fontSize = 17.sp)
                    Text(order.customer.name, fontSize = 14.sp)
                }
                StatusPill(order.statusLabel, order.status)
            }
            Text((if(order.fulfillmentMethod=="pickup") "Customer pickup" else "Delivery")+" · "+(order.scheduledLabel ?: "ASAP"),fontSize=12.sp,color=AyooPink,fontWeight=FontWeight.SemiBold)
            Text(order.deliveryAddress, fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
            order.customer.phone?.let { Text("Mobile: $it", fontSize = 13.sp) }
            order.notes?.let { if (it.isNotBlank()) Text("Note: $it", fontSize = 13.sp) }
            Spacer(Modifier.height(2.dp))
            order.items.forEach { item ->
                Row(modifier = Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    VendorRemoteImage(
                        imageUrl = item.imageUrl,
                        fallback = "🛍️",
                        modifier = Modifier.size(48.dp).clip(RoundedCornerShape(8.dp)),
                        contentScale = ContentScale.Crop
                    )
                    Spacer(Modifier.width(9.dp))
                    Column(Modifier.weight(1f)) {
                        Text(item.name, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text("${item.quantity} × ${peso(item.unitPrice)}", fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    Text(peso(item.lineTotal), fontWeight = FontWeight.Medium)
                }
            }
            Row(modifier = Modifier.fillMaxWidth()) {
                Text("${order.paymentMethod.uppercase()} • ${order.paymentStatus}", modifier = Modifier.weight(1f), fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text("Total ${peso(order.total)}", fontWeight = FontWeight.Black, fontSize = 17.sp)
            }
            order.assignedRider?.let { rider ->
                Text("Assigned rider: ${rider.name}${rider.vehiclePlate?.let { " • $it" } ?: ""}", fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
            }

            if(!order.canPrepare) Text("Scheduled — preparation opens 45 minutes before the requested time.",fontSize=12.sp,color=MaterialTheme.colorScheme.onSurfaceVariant)
            when (order.status) {
                "pending" -> Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    OutlinedButton(onClick = { onStatus("cancelled") }, enabled = !updating, modifier = Modifier.weight(1f)) { Text("Decline") }
                    Button(onClick = { onStatus("accepted") }, enabled = !updating && order.canPrepare, modifier = Modifier.weight(1f), colors = ButtonDefaults.buttonColors(containerColor = SuccessGreen)) { Text(if (updating) "Please wait" else "Accept") }
                }
                "accepted" -> Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    OutlinedButton(onClick = { onStatus("cancelled") }, enabled = !updating, modifier = Modifier.weight(1f)) { Text("Cancel", color = MaterialTheme.colorScheme.error) }
                    Button(onClick = { onStatus("preparing") }, enabled = !updating && order.canPrepare, modifier = Modifier.weight(1f), colors = ButtonDefaults.buttonColors(containerColor = WarningOrange)) { Text(if (updating) "Updating..." else "Start preparing") }
                }
                "preparing" -> Button(onClick = { onStatus("ready_for_pickup") }, enabled = !updating && order.canPrepare, modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = SuccessGreen)) { Text(if (updating) "Updating..." else "Ready for pickup") }
                "ready_for_pickup" -> if(order.fulfillmentMethod=="pickup") Button(onClick={onStatus("delivered")},enabled=!updating && order.canPrepare,modifier=Modifier.fillMaxWidth(),colors=ButtonDefaults.buttonColors(containerColor=SuccessGreen)){Text(if(updating) "Updating..." else "Handed to customer")} else Text("Waiting for an AYOO rider to accept this delivery.", color = SuccessGreen, fontWeight = FontWeight.Medium)
                "rider_assigned" -> if (order.fulfillmentMethod == "delivery" && order.assignedRider != null) Button(onClick = onHandover, enabled = !updating, modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = SuccessGreen)) { Text(if (updating) "Confirming..." else "Handed to rider") }
            }
        }
    }
}

@Composable
private fun MenuScreen(
    session: VendorSessionManager,
    refreshTick: Int,
    onDataChanged: () -> Unit
) {
    val scope = rememberCoroutineScope()
    var products by remember { mutableStateOf<List<VendorProduct>>(emptyList()) }
    var categories by remember { mutableStateOf<List<VendorProductCategory>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var updatingId by remember { mutableStateOf<Long?>(null) }
    var editor by remember { mutableStateOf<VendorProduct?>(null) }
    var managingCategories by remember { mutableStateOf(false) }

    suspend fun refreshNow() {
        val token = session.token ?: return
        try {
            products = VendorApiClient.loadProducts(token)
            categories = VendorApiClient.loadProductCategories(token)
            error = null
        }
        catch (e: Exception) { error = e.message }
        finally { loading = false }
    }

    LaunchedEffect(refreshTick) { refreshNow() }

    if (managingCategories) {
        CategoryManagerScreen(
            session = session,
            categories = categories,
            onBack = { managingCategories = false },
            onCategoriesChanged = { categories = it }
        )
        return
    }

    editor?.let { product ->
        ProductEditorScreen(
            session = session,
            product = product,
            categories = categories,
            onBack = { editor = null },
            onSaved = { saved ->
                products = if (products.any { it.id == saved.id }) products.map { if (it.id == saved.id) saved else it } else products + saved
                editor = null
                scope.launch { refreshNow() }
                onDataChanged()
            },
            onDeleted = { id ->
                products = products.filterNot { it.id == id }
                editor = null
                scope.launch { refreshNow() }
                onDataChanged()
            }
        )
        return
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(modifier = Modifier.weight(1f)) {
                    Text("Menu & Products", fontSize = 26.sp, fontWeight = FontWeight.Black)
                    Text("Add products, prices, promos, stock and availability.", fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                TextButton(onClick = { scope.launch { loading = true; refreshNow() } }) { Text("Refresh") }
            }
        }
        item {
            Button(
                onClick = { editor = VendorProduct(0, "", "", "", 0.0, null, 0.0, null, null, true) },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
            ) { Text("+ Add product") }
        }
        item {
            OutlinedButton(onClick = { managingCategories = true }, modifier = Modifier.fillMaxWidth()) {
                Text("Manage categories (${categories.size})")
            }
        }
        if (loading && products.isEmpty()) item { CenterLoading() }
        error?.let { item { ErrorCard(it) } }
        if (!loading && products.isEmpty()) item { Card(Modifier.fillMaxWidth()) { Text("No products yet. Tap Add product.", Modifier.padding(20.dp)) } }
        items(products, key = { it.id }) { product ->
            Card(modifier = Modifier.fillMaxWidth()) {
                Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(7.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(product.name, fontWeight = FontWeight.Bold, fontSize = 17.sp)
                            Text(product.category.ifBlank { "Uncategorized" } + if (product.isPopular) " · Popular" else "", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        Switch(
                            checked = product.isAvailable,
                            enabled = updatingId != product.id,
                            onCheckedChange = { available ->
                                val token = session.token ?: return@Switch
                                updatingId = product.id
                                scope.launch {
                                    try {
                                        VendorApiClient.setProductAvailability(token, product.id, available)
                                        products = products.map { if (it.id == product.id) it.copy(isAvailable = available) else it }
                                        error = null; onDataChanged()
                                    } catch (e: Exception) { error = e.message }
                                    finally { updatingId = null }
                                }
                            }
                        )
                    }
                    Row(Modifier.fillMaxWidth()) {
                        Column(Modifier.weight(1f)) {
                            Text(if (product.promoPrice != null) "Promo ${peso(product.effectivePrice)}" else peso(product.price), color = AyooPink, fontWeight = FontWeight.Black)
                            if (product.promoPrice != null) Text("Regular ${peso(product.price)}", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        Text(
                            when { product.stockQuantity == null -> "Stock: Unlimited"; product.stockQuantity == 0 -> "SOLD OUT"; else -> "Stock: ${product.stockQuantity}" },
                            color = if (product.stockQuantity == 0) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant,
                            fontWeight = if (product.stockQuantity == 0) FontWeight.Bold else FontWeight.Normal, fontSize = 13.sp
                        )
                    }
                    if (!product.imageUrl.isNullOrBlank()) {
                        VendorRemoteImage(
                            imageUrl = product.imageUrl,
                            fallback = "Product",
                            modifier = Modifier.size(92.dp).clip(RoundedCornerShape(8.dp)),
                            contentScale = ContentScale.Crop
                        )
                        Text("Square WebP thumbnail", color = SuccessGreen, fontSize = 12.sp)
                    }
                    OutlinedButton(onClick = { editor = product }, modifier = Modifier.fillMaxWidth()) { Text("Edit product") }
                }
            }
        }
    }
}

@Composable
private fun CategoryManagerScreen(
    session: VendorSessionManager,
    categories: List<VendorProductCategory>,
    onBack: () -> Unit,
    onCategoriesChanged: (List<VendorProductCategory>) -> Unit
) {
    val scope = rememberCoroutineScope()
    var newName by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var deletingId by remember { mutableStateOf<Long?>(null) }
    var error by remember { mutableStateOf<String?>(null) }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = androidx.compose.foundation.layout.PaddingValues(20.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            TextButton(onClick = onBack, enabled = !busy && deletingId == null) { Text("← Back to menu") }
            Text("Product categories", fontSize = 26.sp, fontWeight = FontWeight.Black)
            Text("Create your own sections, e.g. Bundle, Chicken, Drinks, Rice Meals.", fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        item {
            OutlinedTextField(
                value = newName,
                onValueChange = { newName = it; error = null },
                label = { Text("New category title") },
                placeholder = { Text("e.g. Drinks") },
                modifier = Modifier.fillMaxWidth(),
                singleLine = true
            )
        }
        item {
            Button(
                enabled = !busy && newName.isNotBlank(),
                onClick = {
                    val token = session.token ?: return@Button
                    val title = newName.trim()
                    if (title.length > 100) { error = "Category title must be 100 characters or less."; return@Button }
                    busy = true
                    scope.launch {
                        try {
                            val saved = VendorApiClient.addProductCategory(token, title)
                            if (categories.none { it.name.equals(saved.name, ignoreCase = true) }) {
                                onCategoriesChanged(categories + saved)
                            }
                            newName = ""
                            error = null
                        } catch (e: Exception) {
                            error = e.message ?: "Unable to add category."
                        } finally { busy = false }
                    }
                },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
            ) { Text(if (busy) "Adding..." else "+ Add category") }
        }
        error?.let { item { ErrorCard(it) } }
        if (categories.isEmpty()) {
            item { Card(Modifier.fillMaxWidth()) { Text("No categories yet.", Modifier.padding(18.dp)) } }
        } else {
            items(categories, key = { it.id }) { category ->
                Card(Modifier.fillMaxWidth()) {
                    Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(category.name, fontWeight = FontWeight.Bold)
                            Text("${category.productCount} product${if (category.productCount == 1) "" else "s"}", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        TextButton(
                            enabled = deletingId == null && category.productCount == 0,
                            onClick = {
                                val token = session.token ?: return@TextButton
                                deletingId = category.id
                                scope.launch {
                                    try {
                                        VendorApiClient.deleteProductCategory(token, category.id)
                                        onCategoriesChanged(categories.filterNot { it.id == category.id })
                                        error = null
                                    } catch (e: Exception) {
                                        error = e.message ?: "Unable to delete category."
                                    } finally { deletingId = null }
                                }
                            }
                        ) { Text(if (deletingId == category.id) "Deleting..." else "Delete") }
                    }
                }
            }
        }
    }
}

@Composable
private fun ProductEditorScreen(
    session: VendorSessionManager,
    product: VendorProduct,
    categories: List<VendorProductCategory>,
    onBack: () -> Unit,
    onSaved: (VendorProduct) -> Unit,
    onDeleted: (Long) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var name by remember(product.id) { mutableStateOf(product.name) }
    var description by remember(product.id) { mutableStateOf(product.description) }
    var category by remember(product.id) { mutableStateOf(product.category) }
    var price by remember(product.id) { mutableStateOf(if (product.price > 0) product.price.toString() else "") }
    var promo by remember(product.id) { mutableStateOf(product.promoPrice?.toString().orEmpty()) }
    var stock by remember(product.id) { mutableStateOf(product.stockQuantity?.toString().orEmpty()) }
    var available by remember(product.id) { mutableStateOf(product.isAvailable) }
    var popular by remember(product.id) { mutableStateOf(product.isPopular) }
    val canUseLimitedDeals = (session.vendor()?.businessType ?: "").equals("food", ignoreCase = true)
    var limitedDeal by remember(product.id) { mutableStateOf(product.isLimitedDeal && canUseLimitedDeals) }
    var imageBytes by remember(product.id) { mutableStateOf<ByteArray?>(null) }
    var imageMime by remember(product.id) { mutableStateOf("image/webp") }
    var pendingCrop by remember(product.id) { mutableStateOf<ByteArray?>(null) }
    var imagePreview by remember(product.id) { mutableStateOf<ImageBitmap?>(null) }
    var imageLabel by remember(product.id) { mutableStateOf(if (product.imageUrl.isNullOrBlank()) "No image selected" else "Current square thumbnail") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    val imagePicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
        if (uri != null) {
            scope.launch {
                try {
                    val bytes = withContext(Dispatchers.IO) { context.contentResolver.openInputStream(uri)?.use { it.readBytes() } }
                    if (bytes == null) error = "Unable to read selected image."
                    else if (bytes.size > 15 * 1024 * 1024) error = "Image must be 15 MB or smaller before optimization."
                    else {
                        pendingCrop = bytes
                        error = null
                    }
                } catch (e: Exception) { error = e.message ?: "Unable to read image." }
            }
        }
    }

    pendingCrop?.let { selected -> ImageCropDialog(selected, onDismiss={pendingCrop=null}, onConfirm={webp ->
        imageBytes=webp;imageMime="image/webp";imagePreview=BitmapFactory.decodeByteArray(webp,0,webp.size)?.asImageBitmap()
        imageLabel="Square thumbnail ready";pendingCrop=null
    }) }

    LazyColumn(Modifier.fillMaxSize(), contentPadding = androidx.compose.foundation.layout.PaddingValues(20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item { TextButton(onClick = onBack, enabled = !busy) { Text("← Back to menu") }; Text(if (product.id == 0L) "Add product" else "Edit product", fontSize = 26.sp, fontWeight = FontWeight.Black) }
        item { OutlinedTextField(name, { name = it; error = null }, label = { Text("Product name") }, modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item {
            Text("Product category", fontWeight = FontWeight.Bold)
            if (categories.isEmpty()) {
                Card(colors = CardDefaults.cardColors(containerColor = AyooPinkSoft)) {
                    Text("No categories yet. Go back and tap Manage categories first.", Modifier.padding(14.dp), fontSize = 13.sp)
                }
            } else {
                val choices = if (product.category.isNotBlank() && categories.none { it.name == product.category }) {
                    listOf(VendorProductCategory(-1, product.category)) + categories
                } else categories
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    choices.chunked(3).forEach { row ->
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            row.forEach { c ->
                                FilterChip(
                                    selected = category == c.name,
                                    onClick = { category = c.name; error = null },
                                    label = { Text(c.name, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                                    modifier = Modifier.weight(1f)
                                )
                            }
                            repeat(3 - row.size) { Spacer(Modifier.weight(1f)) }
                        }
                    }
                }
            }
        }
        item { OutlinedTextField(description, { description = it; error = null }, label = { Text("Description") }, modifier = Modifier.fillMaxWidth(), minLines = 3) }
        item { OutlinedTextField(price, { price = it; error = null }, label = { Text("Regular price") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item { OutlinedTextField(promo, { promo = it; error = null }, label = { Text("Promo price (optional)") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth(), singleLine = true) }
        item {
            OutlinedTextField(stock, { stock = it.filter { ch -> ch.isDigit() }; error = null }, label = { Text("Stock quantity") }, supportingText = { Text("Leave blank for unlimited stock. 0 = sold out.") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), modifier = Modifier.fillMaxWidth(), singleLine = true)
        }
        item { Card { Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Text("Available for ordering", fontWeight = FontWeight.Bold); Text("Turn off to hide/sold out the item.", fontSize = 12.sp) }; Switch(checked = available, onCheckedChange = { available = it }) } } }
        item {
            Card {
                Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text("Limited Deal", fontWeight = FontWeight.Bold)
                        Text(
                            if (canUseLimitedDeals) "Show this promo product thumbnail in Customer Home → Limited Deals. This is separate from your product category."
                            else "Limited Deals is available to Food vendors only.",
                            fontSize = 12.sp,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                    Switch(
                        checked = limitedDeal,
                        onCheckedChange = { limitedDeal = it; error = null },
                        enabled = canUseLimitedDeals
                    )
                }
            }
        }
        item {
            Card {
                Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text("Popular", fontWeight = FontWeight.Bold)
                            Text("Show in the Popular thumbnail section. Also stays in its menu category.", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        Switch(checked = popular, onCheckedChange = { popular = it }, enabled = !busy)
                    }
                    Text("Product thumbnail", fontWeight = FontWeight.Bold)
                    if (imagePreview != null) {
                        Image(
                            bitmap = imagePreview!!,
                            contentDescription = "Selected product thumbnail",
                            modifier = Modifier.size(160.dp).clip(RoundedCornerShape(8.dp)),
                            contentScale = ContentScale.Crop
                        )
                    } else if (!product.imageUrl.isNullOrBlank()) {
                        VendorRemoteImage(
                            imageUrl = product.imageUrl,
                            fallback = "Product",
                            modifier = Modifier.size(160.dp).clip(RoundedCornerShape(8.dp)),
                            contentScale = ContentScale.Crop
                        )
                    }
                    Text(imageLabel, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Text("Choose your square crop before uploading.", fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    OutlinedButton(onClick = { imagePicker.launch("image/*") }, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Choose product photo") }
                }
            }
        }
        error?.let { item { ErrorCard(it) } }
        item {
            Button(
                enabled = !busy, modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                onClick = {
                    val regular = price.toDoubleOrNull(); val promoValue = promo.toDoubleOrNull(); val stockValue = stock.toIntOrNull()
                    when {
                        name.isBlank() -> error = "Product name is required."
                        categories.isEmpty() -> error = "Add a product category first."
                        category.isBlank() -> error = "Select a product category."
                        regular == null || regular <= 0 -> error = "Enter a valid regular price."
                        promo.isNotBlank() && (promoValue == null || promoValue <= 0 || promoValue >= regular) -> error = "Promo price must be lower than regular price."
                        limitedDeal && (promoValue == null || promoValue <= 0 || promoValue >= regular) -> error = "Limited Deals require a promo price lower than the regular price."
                        stock.isNotBlank() && stockValue == null -> error = "Enter a valid stock quantity."
                        else -> {
                            val token = session.token ?: return@Button
                            busy = true
                            scope.launch {
                                try {
                                    var saved = VendorApiClient.saveProduct(token, product.copy(name = name.trim(), description = description.trim(), category = category.trim(), price = regular, promoPrice = promoValue, effectivePrice = promoValue ?: regular, stockQuantity = if (stock.isBlank()) null else stockValue, isAvailable = available && (stockValue == null || stockValue > 0), isLimitedDeal = canUseLimitedDeals && limitedDeal, isPopular = popular))
                                    val bytes = imageBytes
                                    if (bytes != null) {
                                        val imageUrl = VendorApiClient.uploadProductImage(token, saved.id, bytes, imageMime)
                                        if (imageUrl.isNotBlank()) saved = saved.copy(imageUrl = imageUrl)
                                    }
                                    error = null; onSaved(saved)
                                } catch (e: Exception) { error = e.message ?: "Unable to save product." }
                                finally { busy = false }
                            }
                        }
                    }
                }
            ) { Text(if (busy) "Saving..." else "Save product") }
        }
        if (product.id > 0) item {
            OutlinedButton(
                enabled = !busy, modifier = Modifier.fillMaxWidth(),
                onClick = {
                    val token = session.token ?: return@OutlinedButton
                    busy = true
                    scope.launch {
                        try { VendorApiClient.deleteProduct(token, product.id); onDeleted(product.id) }
                        catch (e: Exception) { error = e.message ?: "Unable to delete product."; busy = false }
                    }
                }
            ) { Text("Delete product", color = MaterialTheme.colorScheme.error) }
        }
    }
}

@Composable
private fun EarningsScreen(session: VendorSessionManager, refreshTick: Int) {
    val scope = rememberCoroutineScope()
    var data by remember { mutableStateOf<com.jcdevstudio.ayoovendorapp.model.VendorEarnings?>(null) }
    var loading by remember { mutableStateOf(true) }
    var submitting by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }
    var payoutAmount by remember { mutableStateOf("") }
    var payoutMethod by remember { mutableStateOf("") }
    var payoutAccount by remember { mutableStateOf("") }
    var payoutNote by remember { mutableStateOf("") }
    var showRecentSales by remember { mutableStateOf(false) }

    fun refresh() {
        val token = session.token ?: return
        loading = true
        scope.launch {
            try { data = VendorApiClient.loadEarnings(token); error = null }
            catch (e: Exception) { error = e.message }
            finally { loading = false }
        }
    }
    LaunchedEffect(refreshTick) { refresh() }

    LazyColumn(Modifier.fillMaxSize(), contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item { Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Text("Store Earnings", fontSize = 26.sp, fontWeight = FontWeight.Black); Text("Net sales after AYOO commission. Delivery fees are excluded.", fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant) }; TextButton(onClick = { refresh() }) { Text("Refresh") } } }
        if (loading && data == null) item { CenterLoading() }
        error?.let { item { ErrorCard(it) } }
        success?.let { item { Text(it, color = SuccessGreen, fontWeight = FontWeight.Bold) } }
        data?.let { e ->
            item {
                Card(Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(containerColor = AyooPinkSoft)) {
                    Row(Modifier.fillMaxWidth().padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text("AYOO Pay balance", fontSize = 14.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            Text(peso(e.payoutAvailable), fontSize = 30.sp, fontWeight = FontWeight.Black, color = AyooPink)
                            Text("Settled store earnings available to withdraw", fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        TextButton(onClick = { /* payout form below */ }) { Text("Withdraw", color = AyooPink) }
                    }
                }
            }
            item {
                Card(Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(containerColor = AyooPinkSoft)) {
                    Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text("Withdraw from AYOO Pay", fontSize = 18.sp, fontWeight = FontWeight.Black)
                        Text("Minimum ${peso(e.minimumPayout)} • ${peso(e.payoutReserved)} currently pending/approved", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        OutlinedTextField(payoutAmount, { payoutAmount = it.filter { ch -> ch.isDigit() || ch == '.' }; error = null; success = null }, label = { Text("Amount") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.fillMaxWidth(), singleLine = true)
                        Text("Choose payout wallet", fontWeight = FontWeight.Bold)
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            listOf("GCash", "Maya", "GrabPay").forEach { method ->
                                OutlinedButton(onClick = { payoutMethod = method; error = null; success = null }, modifier = Modifier.weight(1f), colors = ButtonDefaults.outlinedButtonColors(contentColor = if (payoutMethod == method) AyooPink else MaterialTheme.colorScheme.onSurface)) { Text(method, fontSize = 11.sp) }
                            }
                        }
                        if (payoutMethod.isNotBlank()) Text("Enter the ${payoutMethod} account details where AYOO will send the withdrawal.", fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        OutlinedTextField(payoutAccount, { payoutAccount = it.take(190); error = null; success = null }, label = { Text("Account number / details") }, modifier = Modifier.fillMaxWidth(), singleLine = true)
                        OutlinedTextField(payoutNote, { payoutNote = it.take(300) }, label = { Text("Note (optional)") }, modifier = Modifier.fillMaxWidth())
                        Button(
                            enabled = !submitting && e.payoutAvailable >= e.minimumPayout,
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                            onClick = {
                                val amount = payoutAmount.toDoubleOrNull()
                                when {
                                    amount == null || amount <= 0 -> error = "Enter a valid payout amount."
                                    amount < e.minimumPayout -> error = "Minimum payout is ${peso(e.minimumPayout)}."
                                    amount > e.payoutAvailable -> error = "Amount is higher than your available payout."
                                    payoutMethod.isBlank() || payoutAccount.isBlank() -> error = "Enter payout method and account details."
                                    else -> {
                                        val token = session.token ?: return@Button
                                        submitting = true
                                        scope.launch {
                                            try {
                                                VendorApiClient.submitPayout(token, amount, payoutMethod, payoutAccount, payoutNote)
                                                payoutAmount = ""; payoutNote = ""; success = "Payout request submitted for admin review."; error = null
                                                data = VendorApiClient.loadEarnings(token)
                                            } catch (ex: Exception) { error = ex.message ?: "Unable to request payout." }
                                            finally { submitting = false }
                                        }
                                    }
                                }
                            }
                        ) { Text(if (submitting) "Sending..." else "Withdraw") }
                    }
                }
            }
            item { Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) { FilterChip(selected = !showRecentSales, onClick = { showRecentSales = false }, label = { Text("AYOO Pay") }); FilterChip(selected = showRecentSales, onClick = { showRecentSales = true }, label = { Text("Recent Sales") }) } }
            if (showRecentSales) {
                if (e.recent.isEmpty()) item { Card(Modifier.fillMaxWidth()) { Text("No delivered orders yet.", Modifier.padding(18.dp)) } }
                items(e.recent, key = { "sale-${it.id}-${it.orderNo}" }) { row -> Card(Modifier.fillMaxWidth()) { Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Text(row.orderNo, fontWeight = FontWeight.Bold); Text("${row.paymentMethod.uppercase()} • ${row.paymentStatus}", fontSize = 12.sp); Text(row.completedAt, fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant) }; Text(peso(row.amount), color = SuccessGreen, fontWeight = FontWeight.Black) } } }
            }
        }
    }
}

@Composable
private fun VendorPeoplePanel(session: VendorSessionManager) {
    val scope = rememberCoroutineScope()
    val role = session.vendor()?.accountRole ?: "ceo"
    var first by remember { mutableStateOf("") }
    var last by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var currentPassword by remember { mutableStateOf("") }
    var newPassword by remember { mutableStateOf("") }
    var addFirst by remember { mutableStateOf("") }
    var addLast by remember { mutableStateOf("") }
    var addEmail by remember { mutableStateOf("") }
    var addPhone by remember { mutableStateOf("") }
    var addPassword by remember { mutableStateOf("") }
    var resetUser by remember { mutableStateOf<Long?>(null) }
    var resetPassword by remember { mutableStateOf("") }
    var staff by remember { mutableStateOf<List<VendorStaffAccount>>(emptyList()) }
    var message by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }
    val token = session.token ?: ""
    fun reloadStaff() { if (role != "moderator") scope.launch { try { staff = VendorApiClient.listStaff(token) } catch (e: Exception) { message = e.message } } }
    LaunchedEffect(token) {
        try {
            val data = VendorApiClient.accountAction(token, "profile").getJSONObject("account")
            first = data.optString("first_name"); last = data.optString("last_name")
            email = data.optString("email"); phone = data.optString("phone")
            if (role != "moderator") staff = VendorApiClient.listStaff(token)
        } catch (e: Exception) { message = e.message }
    }
    Card { Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(9.dp)) {
        Text("${role.replaceFirstChar { it.uppercase() }} Account", fontWeight = FontWeight.Bold, fontSize = 20.sp)
        Text("Your own login details", color = MidGray)
        message?.let { Text(it, color = if (it.contains("saved", true) || it.contains("created", true) || it.contains("changed", true) || it.contains("set", true)) SuccessGreen else MaterialTheme.colorScheme.error) }
        OutlinedTextField(first, { first = it }, label = { Text("First name") }, modifier = Modifier.fillMaxWidth())
        OutlinedTextField(last, { last = it }, label = { Text("Last name") }, modifier = Modifier.fillMaxWidth())
        OutlinedTextField(email, { email = it }, label = { Text("Email") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), modifier = Modifier.fillMaxWidth())
        OutlinedTextField(phone, { phone = it }, label = { Text("Phone number") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), modifier = Modifier.fillMaxWidth())
        Button(enabled = !busy, onClick = { busy = true; scope.launch { try {
            val response = VendorApiClient.accountAction(token, "update_profile", org.json.JSONObject().put("first_name", first).put("last_name", last).put("email", email).put("phone", phone))
            session.updateIdentity("$first $last", email, phone); message = response.optString("message", "Account details saved.")
        } catch (e: Exception) { message = e.message } finally { busy = false } } }, modifier = Modifier.fillMaxWidth()) { Text("Save account details") }
        Divider()
        Text("Change password", fontWeight = FontWeight.Bold)
        OutlinedTextField(currentPassword, { currentPassword = it }, label = { Text("Current password") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
        OutlinedTextField(newPassword, { newPassword = it }, label = { Text("New password (10+ characters)") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
        OutlinedButton(enabled = !busy, onClick = { busy = true; scope.launch { try {
            val response = VendorApiClient.accountAction(token, "change_password", org.json.JSONObject().put("current_password", currentPassword).put("new_password", newPassword))
            currentPassword = ""; newPassword = ""; message = response.optString("message", "Password changed.")
        } catch (e: Exception) { message = e.message } finally { busy = false } } }, modifier = Modifier.fillMaxWidth()) { Text("Change password") }
        if (role == "ceo" || role == "manager") {
            Divider()
            val createRole = if (role == "ceo") "manager" else "moderator"
            Text("Add ${createRole.replaceFirstChar { it.uppercase() }} Account", fontWeight = FontWeight.Bold)
            Text("This person will use their own login and change the temporary password on first sign in.", color = MidGray, fontSize = 12.sp)
            OutlinedTextField(addFirst, { addFirst = it }, label = { Text("First name") }, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(addLast, { addLast = it }, label = { Text("Last name") }, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(addEmail, { addEmail = it }, label = { Text("Email") }, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(addPhone, { addPhone = it }, label = { Text("Phone number") }, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(addPassword, { addPassword = it }, label = { Text("Temporary password") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
            Button(enabled = !busy, onClick = { busy = true; scope.launch { try {
                val response = VendorApiClient.accountAction(token, "create", org.json.JSONObject().put("role", createRole).put("first_name", addFirst).put("last_name", addLast).put("email", addEmail).put("phone", addPhone).put("password", addPassword))
                addFirst = ""; addLast = ""; addEmail = ""; addPhone = ""; addPassword = ""
                message = response.optString("message", "Account created."); reloadStaff()
            } catch (e: Exception) { message = e.message } finally { busy = false } } }, modifier = Modifier.fillMaxWidth()) { Text("Create ${createRole.replaceFirstChar { it.uppercase() }}") }
            staff.forEach { person ->
                Divider()
                Text("${person.name} · ${person.role.replaceFirstChar { it.uppercase() }}", fontWeight = FontWeight.SemiBold)
                Text("${person.email} · ${person.phone}", color = MidGray, fontSize = 12.sp)
                if (person.mustChangePassword) Text("Password change required", color = WarningOrange, fontSize = 12.sp)
                if (role == "ceo") {
                    if (resetUser != person.userId) TextButton(onClick = { resetUser = person.userId; resetPassword = "" }) { Text("Set temporary password") }
                    else {
                        OutlinedTextField(resetPassword, { resetPassword = it }, label = { Text("New temporary password") }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
                        Button(enabled = !busy, onClick = { busy = true; scope.launch { try {
                            val response = VendorApiClient.accountAction(token, "reset_password", org.json.JSONObject().put("user_id", person.userId).put("password", resetPassword))
                            message = response.optString("message", "Temporary password set."); resetUser = null; reloadStaff()
                        } catch (e: Exception) { message = e.message } finally { busy = false } } }) { Text("Reset password") }
                    }
                }
            }
        }
    } }
}

@Composable
private fun VendorHandoverDialog(order: VendorOrder, updating: Boolean, onDismiss: () -> Unit, onConfirm: (Int) -> Unit) {
    var bags by remember(order.id) { mutableStateOf(order.totalItems.coerceIn(1, 99).toString()) }
    val bagCount = bags.toIntOrNull()
    AlertDialog(
        onDismissRequest = { if (!updating) onDismiss() },
        title = { Text("Confirm rider handover") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text("Order ${order.orderNo}", fontWeight = FontWeight.Bold)
                Text("Verify ${order.assignedRider?.name ?: "the assigned rider"}${order.assignedRider?.vehiclePlate?.let { " • $it" } ?: ""} before releasing the order.")
                Text("${order.totalItems} item${if (order.totalItems == 1) "" else "s"} in this order", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                OutlinedTextField(value = bags, onValueChange = { bags = it.filter(Char::isDigit).take(2) }, label = { Text("Bag count (1–99)") }, singleLine = true)
            }
        },
        confirmButton = { Button(onClick = { bagCount?.let(onConfirm) }, enabled = !updating && bagCount in 1..99) { Text(if (updating) "Confirming..." else "Confirm handover") } },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !updating) { Text("Cancel") } }
    )
}

@Composable
private fun SettingsDestination(title: String, description: String, icon: String, onClick: () -> Unit) {
    Card(onClick = onClick, modifier = Modifier.fillMaxWidth(), elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)) {
        Row(Modifier.fillMaxWidth().padding(18.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(14.dp)) {
            Text(icon, fontSize = 28.sp)
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                Text(title, fontWeight = FontWeight.Bold, fontSize = 17.sp)
                Text(description, fontSize = 12.sp, color = MidGray)
            }
            Text("›", fontSize = 26.sp, color = MidGray)
        }
    }
}

@Composable
private fun NotificationSoundSettings() {
    val context = LocalContext.current
    var enabled by remember { mutableStateOf(VendorNotificationSound.isEnabled(context)) }
    var mode by remember { mutableStateOf(VendorNotificationSound.mode(context)) }
    var customName by remember { mutableStateOf(VendorNotificationSound.customName(context)) }
    var message by remember { mutableStateOf<String?>(null) }
    val soundPicker = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) {
            try {
                context.contentResolver.takePersistableUriPermission(uri, Intent.FLAG_GRANT_READ_URI_PERMISSION)
            } catch (_: Exception) {
                // Some document providers already grant long-lived read access.
            }
            val name = uri.lastPathSegment?.substringAfterLast('/')?.takeIf { it.isNotBlank() } ?: "Custom sound"
            VendorNotificationSound.useCustom(context, uri, name)
            enabled = true
            mode = VendorNotificationSound.MODE_CUSTOM
            customName = name
            message = "Custom sound saved on this device."
            VendorNotificationSound.play(context, forcePreview = true)
        }
    }

    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Card(colors = CardDefaults.cardColors(containerColor = AyooPinkSoft)) {
            Row(
                Modifier.fillMaxWidth().padding(16.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                Text(if (enabled) "🔔" else "🔕", fontSize = 28.sp)
                Column(Modifier.weight(1f)) {
                    Text("New order sound", fontWeight = FontWeight.Black, fontSize = 18.sp)
                    Text("On by default for incoming bookings.", fontSize = 12.sp, color = MidGray)
                }
                Switch(
                    checked = enabled,
                    onCheckedChange = {
                        enabled = it
                        VendorNotificationSound.setEnabled(context, it)
                        message = if (it) "Order sound enabled." else "Order sound muted."
                    }
                )
            }
        }

        Card {
            Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Choose notification sound", fontWeight = FontWeight.Black, fontSize = 17.sp)
                Row(
                    Modifier.fillMaxWidth().clickable {
                        VendorNotificationSound.useDefault(context)
                        mode = VendorNotificationSound.MODE_DEFAULT
                        message = "AYOO default sound selected."
                    }.padding(vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    RadioButton(
                        selected = mode == VendorNotificationSound.MODE_DEFAULT,
                        onClick = {
                            VendorNotificationSound.useDefault(context)
                            mode = VendorNotificationSound.MODE_DEFAULT
                            message = "AYOO default sound selected."
                        }
                    )
                    Column {
                        Text("Default AYOO sound", fontWeight = FontWeight.Bold)
                        Text("Permanent built-in sound; it cannot be removed.", fontSize = 11.sp, color = MidGray)
                    }
                }
                Row(
                    Modifier.fillMaxWidth().clickable(enabled = VendorNotificationSound.hasCustomSound(context)) {
                        if (VendorNotificationSound.selectCustom(context)) {
                            mode = VendorNotificationSound.MODE_CUSTOM
                            message = "Custom sound selected."
                        }
                    }.padding(vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    RadioButton(
                        selected = mode == VendorNotificationSound.MODE_CUSTOM,
                        onClick = null,
                        enabled = VendorNotificationSound.hasCustomSound(context)
                    )
                    Column {
                        Text("My custom sound", fontWeight = FontWeight.Bold)
                        Text(customName.ifBlank { "Choose an audio file first." }, fontSize = 11.sp, color = MidGray)
                    }
                }
                OutlinedButton(onClick = { soundPicker.launch(arrayOf("audio/*")) }, modifier = Modifier.fillMaxWidth()) {
                    Text("Choose custom audio")
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        onClick = {
                            VendorNotificationSound.useDefault(context)
                            mode = VendorNotificationSound.MODE_DEFAULT
                            enabled = true
                            VendorNotificationSound.setEnabled(context, true)
                            VendorNotificationSound.play(context, forcePreview = true)
                        },
                        modifier = Modifier.weight(1f)
                    ) { Text("AYOO default") }
                    Button(
                        onClick = { VendorNotificationSound.play(context, forcePreview = true) },
                        modifier = Modifier.weight(1f),
                        colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                    ) { Text("Preview") }
                }
            }
        }
        message?.let { Text(it, color = SuccessGreen, fontWeight = FontWeight.SemiBold) }
    }
}

@Composable
private fun AccountScreen(
    session: VendorSessionManager,
    refreshTick: Int,
    onDataChanged: () -> Unit,
    onLoggedOut: () -> Unit
) {
    val scope = rememberCoroutineScope()
    val vendor = session.vendor()
    var dashboard by remember { mutableStateOf<VendorDashboard?>(null) }
    var profile by remember { mutableStateOf<VendorStoreProfile?>(null) }
    var businessName by remember { mutableStateOf("") }
    var businessType by remember { mutableStateOf("food") }
    var address by remember { mutableStateOf("") }
    var latitude by remember { mutableStateOf<Double?>(null) }
    var longitude by remember { mutableStateOf<Double?>(null) }
    var showMapPicker by remember { mutableStateOf(false) }
    var subtitle by remember { mutableStateOf("") }
    var opening by remember { mutableStateOf("") }
    var closing by remember { mutableStateOf("") }
    var minimum by remember { mutableStateOf("0") }
    var prep by remember { mutableStateOf("20") }
    var loading by remember { mutableStateOf(true) }
    var dashboardLoading by remember { mutableStateOf(true) }
    var saving by remember { mutableStateOf(false) }
    var toggling by remember { mutableStateOf(false) }
    var serviceAreaChecking by remember { mutableStateOf(false) }
    var serviceAreaCity by remember { mutableStateOf<String?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }
    var settingsSection by remember { mutableStateOf("home") }
    val context = LocalContext.current

    var brandingKind by remember { mutableStateOf("banner") }
    var brandingCrop by remember { mutableStateOf<ByteArray?>(null) }
    var brandingBusy by remember { mutableStateOf(false) }
    val brandingPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if(uri!=null) scope.launch { try {
            val bytes=withContext(Dispatchers.IO){context.contentResolver.openInputStream(uri)?.use{it.readBytes()}}
            if(bytes==null||bytes.size>15*1024*1024) throw IllegalStateException("Choose an image smaller than 15 MB.")
            brandingCrop=bytes
        }catch(e:Exception){error=e.message} }
    }
    brandingCrop?.let { bytes -> ImageCropDialog(bytes,if(brandingKind=="banner")3f else if(brandingKind=="poster")16f/9f else 1f,onDismiss={brandingCrop=null},onConfirm={webp ->
        brandingCrop=null;brandingBusy=true
        scope.launch {try{val token=session.token ?: throw IllegalStateException("Please sign in.");val url=VendorApiClient.uploadStoreBranding(token,brandingKind,webp)
            profile=when(brandingKind){"banner"->profile?.copy(bannerUrl=url);"poster"->profile?.copy(posterUrl=url);else->profile?.copy(logoUrl=url)}
            success="Store image updated.";onDataChanged()
        }catch(e:Exception){error=e.message}finally{brandingBusy=false}}
    }) }

    fun applyProfile(p: VendorStoreProfile) {
        profile = p
        businessName = p.businessName
        businessType = p.businessType
        address = p.address
        latitude = p.latitude
        longitude = p.longitude
        subtitle = p.subtitle
        opening = p.openingTime.orEmpty()
        closing = p.closingTime.orEmpty()
        minimum = p.minimumOrder.toString()
        prep = p.preparationMinutes.toString()
    }

    fun refreshDashboard() {
        val token = session.token ?: return
        dashboardLoading = true
        scope.launch {
            try {
                dashboard = VendorApiClient.loadDashboard(token)
                error = null
            } catch (e: Exception) {
                error = e.message ?: "Unable to load store activity."
            } finally {
                dashboardLoading = false
            }
        }
    }

    LaunchedEffect(Unit) {
        val token = session.token
        if (token != null) {
            try {
                val loadedProfile = VendorApiClient.loadStoreProfile(token)
                applyProfile(loadedProfile)
                val lat = loadedProfile.latitude
                val lng = loadedProfile.longitude
                if (lat != null && lng != null) {
                    try {
                        val area = VendorApiClient.checkServiceArea(lat, lng)
                        serviceAreaCity = area.cityName
                        if (!area.available) {
                            error = "Your current store pin is outside the active AYOO service cities. Update the store map pin before accepting new service-area orders."
                        } else {
                            error = null
                        }
                    } catch (_: Exception) { error = null }
                } else {
                    error = null
                }
            } catch (e: Exception) {
                error = e.message
            } finally {
                loading = false
            }
        } else {
            loading = false
        }
    }

    LaunchedEffect(refreshTick) { refreshDashboard() }

    LazyColumn(
        Modifier.fillMaxSize(),
        contentPadding = PaddingValues(20.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            if (settingsSection == "home") {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text("Manage your store", fontSize = 26.sp, fontWeight = FontWeight.Black)
                    Text("Choose what you want to update.", color = MidGray)
                }
            } else {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    TextButton(onClick = { settingsSection = "home" }) { Text("← All settings") }
                    Text(
                        when (settingsSection) {
                            "account" -> "Account settings"
                            "notification" -> "Notification sound"
                            else -> "Store settings"
                        },
                        fontSize = 26.sp,
                        fontWeight = FontWeight.Black
                    )
                }
            }
        }
        if (settingsSection == "home") {
            item { SettingsDestination("Account settings", "Your name, contact details, password and staff accounts", "👤") { settingsSection = "account" } }
            item { SettingsDestination("Store settings", "Store details, images, hours and order settings", "🏪") { settingsSection = "store" } }
            item { SettingsDestination("Store location", "Map pin", "📍") { showMapPicker = true } }
            item { SettingsDestination("Notification sound", "Default AYOO sound, mute or choose custom audio", "🔔") { settingsSection = "notification" } }
            item { WalletLaunchButton(session.token) }
        }
        if (settingsSection == "account") item { VendorPeoplePanel(session) }
        if (settingsSection == "notification") item { NotificationSoundSettings() }
        if (settingsSection == "store") {
            error?.let { item { ErrorCard(it) } }
            success?.let { item { Text(it, color = SuccessGreen, fontWeight = FontWeight.Bold) } }
        }
        if (settingsSection == "store") {
        item {
            Card { Column(Modifier.fillMaxWidth().padding(14.dp),verticalArrangement=Arrangement.spacedBy(10.dp)) {
                Text("Store images",fontWeight=FontWeight.Bold)
                Text("Front-page poster · 1600 × 900 (16:9)",fontWeight=FontWeight.SemiBold)
                Text("Shown on home-page vendor cards. Tap it to open your store.",fontSize=12.sp,color=MaterialTheme.colorScheme.onSurfaceVariant)
                if(!profile?.posterUrl.isNullOrBlank()) VendorRemoteImage(profile?.posterUrl,"Front-page poster",Modifier.fillMaxWidth().aspectRatio(16f/9f).clip(RoundedCornerShape(12.dp)),ContentScale.Fit)
                else Card(Modifier.fillMaxWidth().aspectRatio(16f/9f)) { Box(Modifier.fillMaxSize(),contentAlignment=Alignment.Center){Text("Upload front-page poster here")} }
                Button(enabled=!brandingBusy&&!loading,onClick={brandingKind="poster";brandingPicker.launch("image/*")},modifier=Modifier.fillMaxWidth()){Text("Upload front-page poster")}
                Text("Store-page banner · 1800 × 600 (3:1)",fontWeight=FontWeight.SemiBold)
                Text("Shown only inside your store page, above the products.",fontSize=12.sp,color=MaterialTheme.colorScheme.onSurfaceVariant)
                if(!profile?.bannerUrl.isNullOrBlank()) VendorRemoteImage(profile?.bannerUrl,"Store banner",Modifier.fillMaxWidth().aspectRatio(3f).clip(RoundedCornerShape(12.dp)),ContentScale.Fit)
                else Card(Modifier.fillMaxWidth().aspectRatio(3f)) { Box(Modifier.fillMaxSize(),contentAlignment=Alignment.Center){Text("Upload store banner here")} }
                Text("Store logo · 720 × 720",fontWeight=FontWeight.SemiBold)
                Text("The same logo is used in the vendor app, website and customer store page.",fontSize=12.sp,color=MaterialTheme.colorScheme.onSurfaceVariant)
                AyooStoreLogo(profile?.logoUrl ?: dashboard?.logoUrl, 88.dp)
                Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(enabled=!brandingBusy&&!loading,onClick={brandingKind="logo";brandingPicker.launch("image/*")}){Text("Upload store logo")}
                    Button(enabled=!brandingBusy&&!loading,onClick={brandingKind="banner";brandingPicker.launch("image/*")}){Text("Upload banner")}
                }
                if(brandingBusy) CircularProgressIndicator(Modifier.size(24.dp))
            } }
        }
        item {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                AyooStoreLogo(profile?.logoUrl ?: dashboard?.logoUrl, 76.dp)
                Column(Modifier.weight(1f)) {
                    Text("Store profile", fontSize = 22.sp, fontWeight = FontWeight.Black)
                    Text(vendor?.businessName.orEmpty(), fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }

        item {
            Text("Store status", fontSize = 20.sp, fontWeight = FontWeight.Black)
        }
        item {
            Card(colors = CardDefaults.cardColors(containerColor = AyooPinkSoft)) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(16.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    AyooStoreLogo(profile?.logoUrl ?: dashboard?.logoUrl, 58.dp)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(
                            dashboard?.businessName ?: businessName.ifBlank { vendor?.businessName.orEmpty() },
                            fontWeight = FontWeight.Bold,
                            fontSize = 18.sp
                        )
                        Text(
                            if (dashboardLoading && dashboard == null) "Loading store status..."
                            else if (dashboard?.isOpen ?: profile?.isOpen ?: vendor?.isOpen ?: true) "Customers can order from your store."
                            else "Your store is hidden from new orders.",
                            fontSize = 12.sp,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                    Column(horizontalAlignment = Alignment.End) {
                        val isOpen = dashboard?.isOpen ?: profile?.isOpen ?: vendor?.isOpen ?: true
                        Text(
                            if (isOpen) "OPEN" else "CLOSED",
                            color = if (isOpen) SuccessGreen else MaterialTheme.colorScheme.error,
                            fontWeight = FontWeight.Bold
                        )
                        Switch(
                            checked = isOpen,
                            enabled = !toggling && !dashboardLoading,
                            onCheckedChange = { newValue ->
                                val token = session.token ?: return@Switch
                                toggling = true
                                scope.launch {
                                    try {
                                        VendorApiClient.setStoreOpen(token, newValue)
                                        session.updateOpenStatus(newValue)
                                        dashboard = dashboard?.copy(isOpen = newValue)
                                        profile = profile?.copy(isOpen = newValue)
                                        error = null
                                        success = if (newValue) "Store is now open." else "Store is now closed."
                                        onDataChanged()
                                    } catch (e: Exception) {
                                        error = e.message
                                    } finally {
                                        toggling = false
                                    }
                                }
                            }
                        )
                    }
                }
            }
        }

        item { Text("Store activity", fontSize = 20.sp, fontWeight = FontWeight.Black) }
        if (dashboardLoading && dashboard == null) {
            item { CenterLoading() }
        }
        dashboard?.let { d ->
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
                    StatCard("Pending", d.stats.pendingOrders.toString(), Modifier.weight(1f))
                    StatCard("Active", d.stats.activeOrders.toString(), Modifier.weight(1f))
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
                    StatCard("Today orders", d.stats.todayOrders.toString(), Modifier.weight(1f))
                    StatCard("Today sales", peso(d.stats.todaySales), Modifier.weight(1f))
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
                    StatCard("All orders", d.stats.totalOrders.toString(), Modifier.weight(1f))
                    StatCard("Products", "${d.stats.availableProducts}/${d.stats.totalProducts}", Modifier.weight(1f))
                }
            }
        }

        item { Text("Store settings", fontSize = 20.sp, fontWeight = FontWeight.Black) }
        if (loading) item { CenterLoading() }
        if (!loading) {
            item {
                OutlinedTextField(
                    businessName,
                    { businessName = it; success = null },
                    label = { Text("Store name") },
                    modifier = Modifier.fillMaxWidth(),
                    singleLine = true
                )
            }
            item {
                Text("Business type", fontWeight = FontWeight.Bold)
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    listOf("food", "mart", "pharmacy", "other").forEach { type ->
                        FilterChip(
                            selected = businessType == type,
                            onClick = { businessType = type },
                            label = { Text(type.replaceFirstChar { it.uppercase() }) }
                        )
                    }
                }
            }
            item {
                OutlinedTextField(
                    subtitle,
                    { subtitle = it; success = null },
                    label = { Text("Store subtitle / description") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        opening,
                        { opening = it; success = null },
                        label = { Text("Open HH:MM") },
                        placeholder = { Text("09:00") },
                        modifier = Modifier.weight(1f),
                        singleLine = true
                    )
                    OutlinedTextField(
                        closing,
                        { closing = it; success = null },
                        label = { Text("Close HH:MM") },
                        placeholder = { Text("21:00") },
                        modifier = Modifier.weight(1f),
                        singleLine = true
                    )
                }
            }
            item {
                OutlinedTextField(
                    minimum,
                    { minimum = it; success = null },
                    label = { Text("Minimum order") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    modifier = Modifier.fillMaxWidth(),
                    singleLine = true
                )
            }
            item {
                OutlinedTextField(
                    prep,
                    { prep = it.filter { ch -> ch.isDigit() }; success = null },
                    label = { Text("Preparation time (minutes)") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                    modifier = Modifier.fillMaxWidth(),
                    singleLine = true
                )
            }

            item {
                Button(
                    enabled = !saving,
                    modifier = Modifier.fillMaxWidth(),
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                    onClick = {
                        val min = minimum.toDoubleOrNull()
                        val minutes = prep.toIntOrNull()
                        val timeRegex = Regex("""^(?:[01]\d|2[0-3]):[0-5]\d$""")
                        when {
                            businessName.isBlank() -> error = "Store name is required."
                            address.isBlank() || latitude == null || longitude == null -> error = "Set your map pin first."
                            min == null || min < 0 -> error = "Enter a valid minimum order."
                            minutes == null || minutes !in 1..240 -> error = "Preparation time must be 1 to 240 minutes."
                            opening.isNotBlank() && !timeRegex.matches(opening) -> error = "Opening time must use HH:MM."
                            closing.isNotBlank() && !timeRegex.matches(closing) -> error = "Closing time must use HH:MM."
                            else -> {
                                val token = session.token ?: return@Button
                                saving = true
                                scope.launch {
                                    try {
                                        val area = VendorApiClient.checkServiceArea(latitude!!, longitude!!)
                                        if (!area.available) throw IllegalStateException(
                                            "This store pin is outside the active AYOO service cities. Choose a location inside a city activated by AYOO Admin."
                                        )
                                        serviceAreaCity = area.cityName
                                        val current = profile ?: VendorStoreProfile(
                                            businessName,
                                            businessType,
                                            address,
                                            subtitle,
                                            null,
                                            null,
                                            min,
                                            minutes,
                                            latitude,
                                            longitude,
                                            dashboard?.isOpen ?: true
                                        )
                                        val updated = current.copy(
                                            businessName = businessName.trim(),
                                            businessType = businessType,
                                            address = address.trim(),
                                            subtitle = subtitle.trim(),
                                            openingTime = opening.ifBlank { null },
                                            closingTime = closing.ifBlank { null },
                                            minimumOrder = min,
                                            preparationMinutes = minutes,
                                            latitude = latitude,
                                            longitude = longitude
                                        )
                                        VendorApiClient.saveStoreProfile(token, updated)
                                        applyProfile(updated)
                                        dashboard = dashboard?.copy(
                                            businessName = updated.businessName,
                                            businessType = updated.businessType,
                                            address = updated.address,
                                            latitude = updated.latitude,
                                            longitude = updated.longitude,
                                            subtitle = updated.subtitle,
                                            openingTime = updated.openingTime,
                                            closingTime = updated.closingTime,
                                            minimumOrder = updated.minimumOrder,
                                            preparationMinutes = updated.preparationMinutes
                                        )
                                        error = null
                                        success = "Store settings saved."
                                        onDataChanged()
                                    } catch (e: Exception) {
                                        error = e.message ?: "Unable to save store settings."
                                    } finally {
                                        saving = false
                                    }
                                }
                            }
                        }
                    }
                ) {
                    Text(if (saving) "Saving..." else "Save store settings")
                }
            }
        }

        }
        if (settingsSection == "home") item {
            OutlinedButton(
                onClick = {
                    val token = session.token
                    scope.launch {
                        try {
                            if (!token.isNullOrBlank()) VendorApiClient.logout(token)
                        } catch (_: Exception) {
                        } finally {
                            session.clear()
                            onLoggedOut()
                        }
                    }
                },
                modifier = Modifier.fillMaxWidth()
            ) {
                Text("Log out")
            }
        }
    }

    if (showMapPicker) {
        StorePinPickerDialog(
            address = address,
            initialLatitude = latitude,
            initialLongitude = longitude,
            onDismiss = { showMapPicker = false },
            onConfirm = { lat, lng, selectedAddress ->
                serviceAreaChecking = true
                try {
                    val area = VendorApiClient.checkServiceArea(lat, lng)
                    if (!area.available) throw IllegalStateException("This pin is outside the active AYOO service cities.")
                    val token = session.token ?: throw IllegalStateException("Please sign in again.")
                    VendorApiClient.setStoreLocation(token, selectedAddress.trim(), lat, lng)
                    address = selectedAddress.trim(); latitude = lat; longitude = lng
                    profile = profile?.copy(address = address, latitude = lat, longitude = lng)
                    dashboard = dashboard?.copy(address = address, latitude = lat, longitude = lng)
                    serviceAreaCity = area.cityName; error = null; success = "Location saved."
                    showMapPicker = false
                    onDataChanged()
                } finally {
                    serviceAreaChecking = false
                }
            }
        )
    }
}


@Composable
private fun StatCard(label: String, value: String, modifier: Modifier = Modifier) {
    Card(modifier = modifier, elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)) {
        Column(modifier = Modifier.padding(14.dp)) {
            Text(label, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(value, fontWeight = FontWeight.Black, fontSize = 21.sp)
        }
    }
}

@Composable
private fun StatusPill(label: String, status: String) {
    val color = when (status) {
        "pending" -> WarningOrange
        "accepted", "preparing" -> AyooPink
        "ready_for_pickup", "delivered" -> SuccessGreen
        "cancelled" -> MaterialTheme.colorScheme.error
        else -> MaterialTheme.colorScheme.primary
    }
    Box(
        modifier = Modifier
            .background(color.copy(alpha = 0.12f), RoundedCornerShape(99.dp))
            .padding(horizontal = 10.dp, vertical = 5.dp)
    ) {
        Text(label, color = color, fontSize = 12.sp, fontWeight = FontWeight.Bold)
    }
}

@Composable
private fun ErrorCard(message: String) {
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer)) {
        Text(
            message,
            modifier = Modifier.padding(12.dp),
            color = MaterialTheme.colorScheme.onErrorContainer,
            fontSize = 13.sp
        )
    }
}

@Composable
private fun CenterLoading() {
    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center) {
        CircularProgressIndicator(color = AyooPink, modifier = Modifier.size(28.dp))
    }
}



private fun peso(value: Double): String {
    val format = NumberFormat.getCurrencyInstance(Locale("en", "PH"))
    format.maximumFractionDigits = if (value % 1.0 == 0.0) 0 else 2
    return format.format(value)
}
