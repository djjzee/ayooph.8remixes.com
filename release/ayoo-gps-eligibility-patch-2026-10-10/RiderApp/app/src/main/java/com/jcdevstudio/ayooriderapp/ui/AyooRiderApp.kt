package com.jcdevstudio.ayooriderapp.ui

import android.Manifest
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Looper
import android.graphics.Bitmap
import android.net.Uri
import android.provider.Settings
import android.util.Base64
import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import com.jcdevstudio.ayooriderapp.R
import com.jcdevstudio.ayooriderapp.core.image.ImageUploadOptimizer
import com.jcdevstudio.ayooriderapp.core.config.AppEnvironment
import com.jcdevstudio.ayooriderapp.BuildConfig
import com.jcdevstudio.ayooriderapp.core.location.RiderLocationSyncState
import com.jcdevstudio.ayooriderapp.core.location.rememberRiderLocationSync
import com.jcdevstudio.ayooriderapp.core.network.RiderApiClient
import com.jcdevstudio.ayooriderapp.core.network.RiderOrderMessage
import com.jcdevstudio.ayooriderapp.core.network.ProfilePhotoClient
import com.jcdevstudio.ayooriderapp.data.session.RiderSessionManager
import com.jcdevstudio.ayooriderapp.model.RiderDashboard
import com.jcdevstudio.ayooriderapp.model.RiderFinanceData
import com.jcdevstudio.ayooriderapp.model.RiderOrder
import com.jcdevstudio.ayooriderapp.model.RiderPabiliJob
import com.jcdevstudio.ayooriderapp.model.RiderPharmacyJob
import com.google.android.gms.maps.model.LatLng
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import kotlinx.coroutines.withContext
import java.io.ByteArrayOutputStream
import java.net.URLEncoder
import java.nio.charset.StandardCharsets
import java.util.Locale
import kotlin.coroutines.resume

private val AyooPink = Color(0xFFFF0AAF)
private val AyooPinkDeep = Color(0xFFE5009A)
private val AyooPinkSoft = Color(0xFFFFEAF7)
private val AyooPurple = Color(0xFF7624D8)
private val AyooPurpleDark = Color(0xFF3E155E)
private val AyooGreen = Color(0xFF148A54)
private val AyooOrange = Color(0xFFF78A20)
private val AyooDark = Color(0xFF211927)
private val AyooMuted = Color(0xFF776E7B)
private val AyooOutline = Color(0xFFE2D7E0)
private val AyooBackground = Color(0xFFFFF8FC)

private enum class RiderTab(val label: String) {
    HOME("Home"),
    AVAILABLE("Jobs"),
    ACTIVE("Active"),
    EARNINGS("Earnings"),
    ACCOUNT("Account")
}

@Composable
fun AyooRiderApp(darkMode: Boolean, onDarkModeChanged: (Boolean) -> Unit) {
    val context = LocalContext.current
    val session = remember { RiderSessionManager(context) }
    var showingSplash by remember { mutableStateOf(true) }
    var loggedIn by remember { mutableStateOf(session.isLoggedIn) }
    val lifecycleOwner=LocalLifecycleOwner.current
    val presenceScope=rememberCoroutineScope()
    var appVisible by remember { mutableStateOf(lifecycleOwner.lifecycle.currentState.isAtLeast(Lifecycle.State.STARTED)) }

    DisposableEffect(lifecycleOwner,loggedIn) {
        val observer=LifecycleEventObserver { _,event ->
            when(event){
                Lifecycle.Event.ON_START -> appVisible=true
                Lifecycle.Event.ON_STOP -> {
                    appVisible=false
                    session.token?.takeIf { loggedIn }?.let { token ->
                        presenceScope.launch { runCatching { RiderApiClient.updateAppPresence(token,false) } }
                    }
                }
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    LaunchedEffect(loggedIn,appVisible) {
        val token=session.token
        if(loggedIn&&appVisible&&!token.isNullOrBlank()){
            while(true){
                runCatching { RiderApiClient.updateAppPresence(token,true) }
                delay(10_000)
            }
        }
    }

    LaunchedEffect(Unit) {
        delay(850)
        showingSplash = false
    }

    when {
        showingSplash -> RiderSplash()
        !loggedIn -> RiderLogin(session) { loggedIn = true }
        else -> RiderMain(session, darkMode, onDarkModeChanged) { loggedIn = false }
    }
}

@Composable
private fun RiderSplash() {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(
                Brush.verticalGradient(
                    listOf(AyooPink, AyooPinkDeep, AyooPurple)
                )
            ),
        contentAlignment = Alignment.Center
    ) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Surface(
                shape = RoundedCornerShape(34.dp),
                color = Color.White,
                shadowElevation = 16.dp
            ) {
                Image(
                    painter = painterResource(R.drawable.ayoo_launcher_art),
                    contentDescription = "AYOO Rider",
                    modifier = Modifier.size(154.dp).padding(7.dp).clip(RoundedCornerShape(8.dp)),
                    contentScale = ContentScale.Crop
                )
            }
            Spacer(Modifier.height(18.dp))
            Text("AYOO RIDER", color = Color.White, fontSize = 22.sp, fontWeight = FontWeight.Black)
            Text("Deliver more. Worry less.", color = Color.White.copy(alpha = .84f), fontSize = 13.sp)
            Spacer(Modifier.height(20.dp))
            CircularProgressIndicator(color = Color.White, modifier = Modifier.size(26.dp), strokeWidth = 3.dp)
        }
    }
}

@Composable
private fun RiderLogin(session: RiderSessionManager, onLoggedIn: () -> Unit) {
    var registerMode by remember { mutableStateOf(false) }
    if (registerMode) {
        RiderRegister(onBack = { registerMode = false })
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
            .background(AyooBackground)
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(300.dp)
                .background(
                    Brush.linearGradient(
                        listOf(AyooPink, AyooPinkDeep, AyooPurple)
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
                contentDescription = "AYOO Rider logo",
                modifier = Modifier
                    .size(132.dp)
                    .clip(RoundedCornerShape(8.dp)),
                contentScale = ContentScale.Crop
            )
            Spacer(Modifier.height(11.dp))
            Text("AYOO Rider", color = Color.White, fontSize = 31.sp, fontWeight = FontWeight.Black)
            Text("Rider Partner Portal", color = Color.White.copy(alpha = .86f), fontSize = 13.sp, fontWeight = FontWeight.Medium)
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
                        placeholder = { Text("rider@example.com") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(10.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = AyooPink,
                            unfocusedBorderColor = AyooOutline,
                            focusedLabelColor = AyooPinkDeep,
                            unfocusedLabelColor = AyooMuted,
                            cursorColor = AyooPinkDeep,
                            focusedTextColor = AyooDark,
                            unfocusedTextColor = AyooDark,
                            focusedPlaceholderColor = AyooMuted.copy(alpha = .65f),
                            unfocusedPlaceholderColor = AyooMuted.copy(alpha = .65f)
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
                            focusedBorderColor = AyooPurple,
                            unfocusedBorderColor = AyooOutline,
                            focusedLabelColor = AyooPurple,
                            unfocusedLabelColor = AyooMuted,
                            cursorColor = AyooPurple,
                            focusedTextColor = AyooDark,
                            unfocusedTextColor = AyooDark,
                            focusedPlaceholderColor = AyooMuted.copy(alpha = .65f),
                            unfocusedPlaceholderColor = AyooMuted.copy(alpha = .65f)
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
                                error = "Enter your rider email/phone and password."
                                return@Button
                            }
                            loading = true
                            scope.launch {
                                try {
                                    val result = RiderApiClient.login(identifier.trim(), password)
                                    session.save(result)
                                    error = null
                                    onLoggedIn()
                                } catch (e: Exception) {
                                    error = riderFriendlyError(e)
                                } finally {
                                    loading = false
                                }
                            }
                        },
                        enabled = !loading,
                        modifier = Modifier.fillMaxWidth().height(54.dp),
                        shape = RoundedCornerShape(10.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = AyooPinkDeep)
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
                                    val result = RiderApiClient.loginWithGoogle(ayooGoogleIdToken(context))
                                    session.save(result)
                                    error = null
                                    onLoggedIn()
                                } catch (e: Exception) {
                                    error = riderFriendlyError(e)
                                } finally {
                                    loading = false
                                }
                            }
                        },
                        enabled = !loading,
                        modifier = Modifier.fillMaxWidth().height(52.dp),
                        shape = RoundedCornerShape(10.dp)
                    ) { Text("Continue with Google", fontWeight = FontWeight.Bold, color = AyooDark) }
                    HorizontalDivider(color = Color(0xFFF0E7EE))
                    TextButton(
                        onClick = { registerMode = true },
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("New rider? Register for approval", color = AyooPurple, fontWeight = FontWeight.Bold)
                    }

                    if (!AppEnvironment.isProduction) {
                        OutlinedButton(
                            onClick = {
                                identifier = "rider.demo@ayoo.local"
                                password = "AyooDemo123!"
                                error = null
                            },
                            modifier = Modifier.fillMaxWidth(),
                            border = BorderStroke(1.dp, AyooOutline),
                            shape = RoundedCornerShape(10.dp)
                        ) {
                            Text("Use local demo rider", color = AyooPurpleDark)
                        }
                        Text(
                            "Local test only • ayoo.test / ayoodb",
                            fontSize = 11.sp,
                            color = AyooMuted
                        )
                    }
                }
            }
            Spacer(Modifier.height(16.dp))
        }
    }
}


private fun riderFriendlyError(error: Exception): String {
    val raw = error.message.orEmpty()
    return when {
        raw.contains("failed to connect", ignoreCase = true) ||
            raw.contains("timed out", ignoreCase = true) ||
            raw.contains("timeout", ignoreCase = true) ||
            raw.contains("unable to resolve host", ignoreCase = true) ||
            raw.contains("connection refused", ignoreCase = true) ->
            "Can't reach the AYOO live server. Check your internet connection and make sure ayooph.8remixes.com is online, then try again."
        raw.isBlank() -> "Unable to log in right now. Please try again."
        else -> raw
    }
}

internal suspend fun resolveRiderRegistrationLocation(context: Context): Pair<Double, Double>? {
    val fine = ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
    if (!fine) throw IllegalStateException("Allow Precise Location to verify Rider eligibility.")

    val manager = context.getSystemService(Context.LOCATION_SERVICE) as LocationManager
    val providers = buildList {
        if (runCatching { manager.isProviderEnabled(LocationManager.GPS_PROVIDER) }.getOrDefault(false)) add(LocationManager.GPS_PROVIDER)
        if (runCatching { manager.isProviderEnabled(LocationManager.NETWORK_PROVIDER) }.getOrDefault(false)) add(LocationManager.NETWORK_PROVIDER)
    }
    if (providers.isEmpty()) throw IllegalStateException("Turn on Location/GPS to verify your AYOO service city.")

    val last = providers.mapNotNull { provider ->
        try { manager.getLastKnownLocation(provider) } catch (_: SecurityException) { null }
    }.maxByOrNull { it.time }

    if (last != null && System.currentTimeMillis() - last.time in 0..30_000L) {
        return last.latitude to last.longitude
    }

    val fresh = withTimeoutOrNull(15_000L) {
        suspendCancellableCoroutine<Pair<Double, Double>?> { continuation ->
            val listener = object : LocationListener {
                override fun onLocationChanged(location: Location) {
                    if (continuation.isActive) {
                        runCatching { manager.removeUpdates(this) }
                        continuation.resume(location.latitude to location.longitude)
                    }
                }
            }
            continuation.invokeOnCancellation { runCatching { manager.removeUpdates(listener) } }
            try {
                providers.forEach { provider ->
                    manager.requestLocationUpdates(provider, 0L, 0f, listener, Looper.getMainLooper())
                }
            } catch (_: SecurityException) {
                runCatching { manager.removeUpdates(listener) }
                if (continuation.isActive) continuation.resume(null)
            }
        }
    }
    return fresh
}

@Composable
private fun RiderRegister(onBack: () -> Unit) {
    val draft = rememberRegistrationDraft()
    val scope = rememberCoroutineScope()
    var firstName by rememberDraftState(draft, "firstName", "")
    var lastName by rememberDraftState(draft, "lastName", "")
    var middleName by rememberDraftState(draft, "middleName", "")
    val name = listOf(firstName.trim(), middleName.trim(), lastName.trim()).filter { it.isNotBlank() }.joinToString(" ")

    var email by rememberDraftState(draft, "email", "")
    var phone by rememberDraftState(draft, "phone", "")
    var vehiclePlate by rememberDraftState(draft, "vehiclePlate", "")
    var password by rememberDraftState(draft, "password", "")
    val passwordStrength = riderPasswordStrength(password)
    var confirmPassword by rememberDraftState(draft, "confirmPassword", "")
    var step by rememberDraftState(draft, "step", 0)
    var loading by remember { mutableStateOf(false) }
    var preparingPhotos by remember { mutableStateOf<Set<String>>(emptySet()) }
    var uploadProgress by remember { mutableStateOf(0f) }
    var address by rememberDraftState(draft, "address", "")
    var latitude by rememberDraftState<Double?>(draft, "latitude", null)
    var longitude by rememberDraftState<Double?>(draft, "longitude", null)
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }
    var documents by rememberDraftState<Map<String, ByteArray>>(draft, "documents", emptyMap())
    val groups = listOf(
        listOf("profile_image" to "Your picture", "or_image" to "Official Receipt (OR)", "cr_image" to "Certificate of Registration (CR)"),
        listOf("license_front_image" to "Driver’s license · front", "license_back_image" to "Driver’s license · back", "license_selfie_image" to "Selfie with your license"),
        listOf("motor_front_image" to "Motorcycle · front", "motor_back_image" to "Motorcycle · back", "motor_side_image" to "Motorcycle · side")
    )
    val titles = listOf("Details", "Verification", "Driver’s license", "Motorcycle")
    val listState = androidx.compose.foundation.lazy.rememberLazyListState()
    // Keep the address map and its selection alive when moving between steps.
    val picker = rememberRiderAddressPicker(if(address.isNotBlank() && latitude != null && longitude != null) RiderPickedAddress(address,latitude!!,longitude!!) else null) { value, lat, lng ->
        address = value; latitude = lat; longitude = lng; error = null
    }
    fun validate(): Boolean {
        error = when {
            step == 0 && (firstName.isBlank() || lastName.isBlank() || email.isBlank() || phone.isBlank() || vehiclePlate.isBlank()) -> "Complete your details."
            step == 0 && !android.util.Patterns.EMAIL_ADDRESS.matcher(email.trim()).matches() -> "Enter a valid email address."
            step == 0 && name.length > 120 -> "Your combined name must be 120 characters or shorter."
            step == 0 && !Regex("9[0-9]{9}").matches(phone) -> "Enter 10 mobile digits starting with 9."
            step == 0 && password.length < 8 -> "Password must be at least 8 characters."
            step == 0 && password != confirmPassword -> "Passwords do not match."
            step > 0 && groups[step - 1].any { !documents.containsKey(it.first) } -> "Add all three photos to continue."
            else -> null
        }
        return error == null
    }
    LazyColumn(state = listState, modifier = Modifier.fillMaxSize(), contentPadding = androidx.compose.foundation.layout.PaddingValues(24.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        item {
            TextButton(onClick = onBack, enabled = !loading) { Text("← Back to login") }
            Text("Rider registration", fontSize = 28.sp, fontWeight = FontWeight.Bold, color = AyooDark)
        }
        if(success != null) {
            item { Text("Application submitted. Please wait for admin approval.", color = AyooGreen) }
            item { Button(onClick = onBack, modifier = Modifier.fillMaxWidth()) { Text("Back to login") } }
            return@LazyColumn
        }
        item {
            Text("${step + 1} / 4 · ${titles[step]}", fontSize = 18.sp, fontWeight = FontWeight.Bold)
            androidx.compose.material3.LinearProgressIndicator(progress = (step + 1) / 4f, modifier = Modifier.fillMaxWidth().padding(top = 12.dp), color = AyooPink)
        }
        if(step == 0) {
            item { OutlinedTextField(firstName, {firstName=it.take(50)}, label={Text("Firstname")}, modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { OutlinedTextField(lastName, {lastName=it.take(50)}, label={Text("Lastname")}, modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { OutlinedTextField(middleName, {middleName=it.take(50)}, label={Text("Middlename (optional)")}, modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { OutlinedTextField(email, {email=it}, label={Text("Email")}, keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Email), modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { OutlinedTextField(phone, {phone=normalizeRiderMobile(it)}, label={Text("Mobile number")}, prefix={Text("+63 ")}, supportingText={Text("10 digits starting with 9")}, keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Phone), modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { OutlinedTextField(vehiclePlate, {vehiclePlate=it.uppercase(java.util.Locale.ROOT).filter { char -> char in 'A'..'Z' || char in '0'..'9' }.take(6)}, label={Text("Plate number")}, modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { OutlinedTextField(password, {password=it}, label={Text("Password")}, visualTransformation=PasswordVisualTransformation(), modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item {
                val strengthColor = when(passwordStrength) { 4 -> AyooGreen; 3 -> Color(0xFF45804E); 2 -> Color(0xFFD78B16); else -> Color(0xFFC53E45) }
                androidx.compose.material3.LinearProgressIndicator(progress=passwordStrength / 4f, modifier=Modifier.fillMaxWidth(), color=strengthColor)
                Text(listOf("Use at least 8 characters", "Weak", "Fair", "Good", "Strong")[passwordStrength], color=strengthColor, fontSize=12.sp)
            }
            item { OutlinedTextField(confirmPassword, {confirmPassword=it}, label={Text("Confirm password")}, visualTransformation=PasswordVisualTransformation(), modifier=Modifier.fillMaxWidth(), singleLine=true, enabled=!loading) }
            item { androidx.compose.ui.viewinterop.AndroidView(factory={picker}, modifier=Modifier.fillMaxWidth().height(440.dp)) }
        } else {
            groups[step - 1].forEach { (key, title) ->
                item(key = key) { RiderRegistrationDocumentPicker(title, "", documents.containsKey(key), enabled = !loading, onProcessingChanged = { preparing -> preparingPhotos = if (preparing) preparingPhotos + key else preparingPhotos - key }) { documents = documents + (key to it); error=null } }
            }
        }
        error?.let { item { Text(it, color=MaterialTheme.colorScheme.error) } }
        if(loading && step == 3) {
            item {
                Text(if(uploadProgress >= 1f) "Processing application…" else "Uploading ${(uploadProgress * 100).toInt()}%")
                androidx.compose.material3.LinearProgressIndicator(progress=uploadProgress, modifier=Modifier.fillMaxWidth().padding(top=12.dp), color=AyooPink)
            }
        }
        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement=Arrangement.spacedBy(12.dp)) {
                if(step > 0) OutlinedButton(onClick={step--;error=null;scope.launch { listState.scrollToItem(0) }}, enabled=!loading, modifier=Modifier.weight(1f).height(56.dp)) { Text("Back") }
                Button(enabled=!loading && preparingPhotos.isEmpty(), modifier=Modifier.weight(1f).height(56.dp), colors=ButtonDefaults.buttonColors(containerColor=AyooPink), onClick={
                    if(validate()) {
                        loading=true
                        scope.launch {
                            try {
                                if(step == 0) {
                                    val picked = picker.confirmAddress()
                                    address = picked.address; latitude = picked.latitude; longitude = picked.longitude
                                }
                                if(step == 3) {
                                    if(step == 3) {
                                        if(groups.flatten().any { !documents.containsKey(it.first) })throw IllegalStateException("Add all nine photos.")
                                        uploadProgress=0f
                                        success=RiderApiClient.register(name,email.trim(),"+63$phone",password,"Motorcycle",vehiclePlate.trim(),documents,latitude!!,longitude!!,"",address) { progress ->
                                            scope.launch { uploadProgress=progress }
                                        }
                                        draft.clear()
                                        picker.evaluateJavascript("localStorage.removeItem('ayoo.rider.address.v1')", null)
                                    }
                                }
                                if(step < 3)step++
                                listState.scrollToItem(0)
                            }catch(e:Exception){error=e.message ?: "Unable to submit application."}
                            finally{loading=false}
                        }
                    }
                }) { Text(if(loading) "Please wait…" else if(step == 3) "Submit for approval" else "Next →") }
            }
        }
    }
}

@Composable
private fun RiderMain(
    session: RiderSessionManager,
    darkMode: Boolean,
    onDarkModeChanged: (Boolean) -> Unit,
    onLoggedOut: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var tab by remember { mutableStateOf(RiderTab.HOME) }
    var refreshTick by remember { mutableStateOf(0) }
    var navProfilePhoto by remember { mutableStateOf<String?>(null) }
    val riderPreferences = remember { context.getSharedPreferences("ayoo_rider_preferences", Context.MODE_PRIVATE) }
    var autoAcceptEnabled by remember { mutableStateOf(riderPreferences.getBoolean("auto_accept_ready_orders", false)) }
    var defaultNavigation by remember { mutableStateOf(riderPreferences.getString("default_navigation", "ayoo") ?: "ayoo") }
    val locationSync = rememberRiderLocationSync(session, refreshTick)

    LaunchedEffect(refreshTick) {
        val token = session.token
        if (!token.isNullOrBlank()) {
            try {
                navProfilePhoto = RiderApiClient.loadProfile(token).profilePhoto
            } catch (_: Exception) {
                // keep fallback icon if loading fails temporarily
            }
        }
    }

    LaunchedEffect(locationSync.serviceAreaAvailable, locationSync.serviceAreaCity) {
        val token = session.token
        val status = session.rider()?.onlineStatus ?: "offline"
        if (!token.isNullOrBlank() && locationSync.serviceAreaAvailable == false && status == "online") {
            try {
                val updated = RiderApiClient.setOnlineStatus(token, "offline")
                session.updateOnlineStatus(updated)
                refreshTick++
            } catch (_: Exception) { }
        }
    }

    LaunchedEffect(locationSync.permissionGranted, locationSync.gpsEnabled) {
        val token = session.token
        val status = session.rider()?.onlineStatus ?: "offline"
        if (!token.isNullOrBlank() && status == "online" && (!locationSync.permissionGranted || !locationSync.gpsEnabled)) {
            try {
                session.updateOnlineStatus(RiderApiClient.setOnlineStatus(token, "offline"))
                refreshTick++
            } catch (_: Exception) { }
        }
    }

    Scaffold(
        bottomBar = {
            Column {
                HorizontalDivider(color = if (darkMode) Color(0xFF28313A) else Color(0xFFF2DDEA))
                NavigationBar(containerColor = if (darkMode) Color(0xFF10171D) else Color(0xFFFFF1FA)) {
                    RiderTab.entries.forEach { item ->
                        val selected = tab == item
                        NavigationBarItem(
                            selected = selected,
                            onClick = { tab = item },
                            icon = {
                                if (item == RiderTab.ACCOUNT && !navProfilePhoto.isNullOrBlank()) {
                                    AyooProfilePhoto(navProfilePhoto, 31.dp)
                                } else {
                                    val iconRes = when (item) {
                                        RiderTab.HOME -> if (selected) R.drawable.ayoo_rider_nav_home_active else R.drawable.ayoo_rider_nav_home
                                        RiderTab.AVAILABLE -> if (selected) R.drawable.ayoo_rider_nav_jobs_active else R.drawable.ayoo_rider_nav_jobs
                                        RiderTab.ACTIVE -> if (selected) R.drawable.ayoo_rider_nav_active_active else R.drawable.ayoo_rider_nav_active
                                        RiderTab.EARNINGS -> if (selected) R.drawable.ayoo_rider_nav_earnings_active else R.drawable.ayoo_rider_nav_earnings
                                        RiderTab.ACCOUNT -> if (selected) R.drawable.ayoo_rider_nav_account_active else R.drawable.ayoo_rider_nav_account
                                    }
                                    Image(
                                        painter = painterResource(iconRes),
                                        contentDescription = item.label,
                                        modifier = Modifier.size(31.dp),
                                        contentScale = ContentScale.Fit
                                    )
                                }
                            },
                            label = {
                                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                                    Text(item.label, fontSize = 10.sp, maxLines = 1)
                                    Spacer(Modifier.height(4.dp))
                                    Box(
                                        Modifier
                                            .size(width = 27.dp, height = 3.dp)
                                            .clip(RoundedCornerShape(2.dp))
                                            .background(if (selected) AyooPink else Color.Transparent)
                                    )
                                }
                            },
                            colors = NavigationBarItemDefaults.colors(
                                indicatorColor = Color.Transparent,
                                selectedTextColor = AyooPink,
                                unselectedTextColor = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        )
                    }
                }
            }
        }
    ) { padding ->
        Box(Modifier.fillMaxSize().padding(padding)) {
            when (tab) {
                RiderTab.HOME -> RiderMapHomeScreen(
                    session = session,
                    refreshTick = refreshTick,
                    locationSync = locationSync,
                    onRefresh = { refreshTick++ },
                    onOpenJobs = { tab = RiderTab.AVAILABLE },
                    darkMode = darkMode,
                    autoAcceptEnabled = autoAcceptEnabled,
                    defaultNavigation = defaultNavigation
                )
                RiderTab.AVAILABLE -> AvailableOrdersScreen(session, refreshTick, locationSync) {
                    refreshTick++
                    tab = RiderTab.ACTIVE
                }
                RiderTab.ACTIVE -> ActiveDeliveryScreen(session, refreshTick) { refreshTick++ }
                RiderTab.EARNINGS -> EarningsScreen(session, refreshTick)
                RiderTab.ACCOUNT -> RiderAccountScreen(
                    session = session,
                    onProfileChanged = { refreshTick++ },
                    darkMode = darkMode,
                    onDarkModeChanged = onDarkModeChanged,
                    autoAcceptEnabled = autoAcceptEnabled,
                    onAutoAcceptChanged = { enabled ->
                        autoAcceptEnabled = enabled
                        riderPreferences.edit().putBoolean("auto_accept_ready_orders", enabled).apply()
                    },
                    defaultNavigation = defaultNavigation,
                    onDefaultNavigationChanged = { navigation ->
                        defaultNavigation = navigation
                        riderPreferences.edit().putString("default_navigation", navigation).apply()
                    },
                    onLoggedOut = onLoggedOut
                )
            }
        }
    }

    if (session.rider()?.onlineStatus in listOf("online", "busy") && (!locationSync.permissionGranted || !locationSync.gpsEnabled)) {
        val permissionMissing = !locationSync.permissionGranted
        AlertDialog(
            onDismissRequest = {},
            title = { Text(if (permissionMissing) "Location permission required" else "Turn on Location/GPS") },
            text = {
                Text(
                    if (permissionMissing)
                        "AYOO Rider needs location access while the rider app is in use. Grant location permission to continue."
                    else
                        "Rider location must stay enabled while using AYOO Rider so deliveries and customer tracking remain accurate."
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        val intent = if (permissionMissing) {
                            Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${context.packageName}"))
                        } else {
                            Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)
                        }
                        runCatching { context.startActivity(intent) }
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) { Text(if (permissionMissing) "Open app settings" else "Turn on GPS") }
            },
            dismissButton = {
                TextButton(
                    onClick = {
                        scope.launch {
                            try { session.token?.let { RiderApiClient.logout(it) } } catch (_: Exception) { } finally {
                                session.clear()
                                onLoggedOut()
                            }
                        }
                    }
                ) { Text("Log out") }
            }
        )
    }


}

@Composable
private fun RiderHomeScreen(
    session: RiderSessionManager,
    refreshTick: Int,
    locationSync: RiderLocationSyncState,
    onRefresh: () -> Unit,
    onOpenJobs: () -> Unit,
    onOpenActive: () -> Unit
) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var dashboard by remember { mutableStateOf<RiderDashboard?>(null) }
    var loading by remember { mutableStateOf(true) }
    var toggling by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    fun refresh() {
        val token = session.token ?: return
        loading = true
        scope.launch {
            try {
                dashboard = RiderApiClient.loadDashboard(token)
                dashboard?.rider?.onlineStatus?.let(session::updateOnlineStatus)
                error = null
            } catch (e: Exception) {
                error = e.message
            } finally {
                loading = false
            }
        }
    }

    LaunchedEffect(refreshTick) { refresh() }

    val data = dashboard
    LazyColumn(
        modifier = Modifier.fillMaxSize().padding(horizontal = 18.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Spacer(Modifier.height(18.dp))
            Text("AYOO Rider", fontSize = 29.sp, fontWeight = FontWeight.Black)
            Text("Hi, ${data?.rider?.name ?: session.rider()?.name ?: "Rider"}", color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        item {
            val status = data?.rider?.onlineStatus ?: session.rider()?.onlineStatus ?: "offline"
            val isOnline = status == "online" || status == "busy"
            Card(
                colors = CardDefaults.cardColors(containerColor = if (isOnline) Color(0xFFE7F8EF) else Color(0xFFF3F3F3)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Column(Modifier.fillMaxWidth().padding(18.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text(if (status == "busy") "🟠 BUSY" else if (isOnline) "🟢 ONLINE" else "⚫ OFFLINE", fontWeight = FontWeight.Black, fontSize = 20.sp)
                    Text(
                        if (status == "busy") "You have an active delivery."
                        else if (isOnline) "You can receive available deliveries."
                        else "Go online to accept delivery jobs."
                    )
                    when {
                        locationSync.serviceAreaAvailable == true && !locationSync.serviceAreaCity.isNullOrBlank() ->
                            Text("AYOO service city: ${locationSync.serviceAreaCity}", fontSize = 12.sp, color = AyooGreen, fontWeight = FontWeight.Bold)
                        locationSync.serviceAreaAvailable == false ->
                            Text("Outside active AYOO Rider service cities", fontSize = 12.sp, color = MaterialTheme.colorScheme.error, fontWeight = FontWeight.Bold)
                        locationSync.latitude != null ->
                            Text("Checking AYOO service city...", fontSize = 12.sp, color = AyooMuted)
                    }
                    if (!locationSync.permissionGranted || !locationSync.gpsEnabled) {
                        TextButton(onClick = {
                            val intent = if (!locationSync.permissionGranted) Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${context.packageName}")) else Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)
                            runCatching { context.startActivity(intent) }
                        }) { Text("Enable GPS for bookings") }
                    }
                    Button(
                        onClick = {
                            if (status == "busy") return@Button
                            val next = if (isOnline) "offline" else "online"
                            toggling = true
                            scope.launch {
                                try {
                                    var onlinePoint: Pair<Double, Double>? = null
                                    if (next == "online") {
                                        if (!locationSync.permissionGranted) throw IllegalStateException("Allow location access to go online.")
                                        val lastSync = locationSync.lastSyncedAtMillis
                                        if (!locationSync.serverAccepted || lastSync == null || System.currentTimeMillis() - lastSync > 60_000L) {
                                            throw IllegalStateException("Waiting for the server to confirm a fresh Precise GPS location.")
                                        }
                                        onlinePoint = resolveRiderRegistrationLocation(context)
                                            ?: throw IllegalStateException("Waiting for a fresh GPS location. Turn on GPS and try again.")
                                        val area = RiderApiClient.checkServiceArea(onlinePoint.first, onlinePoint.second)
                                        if (!area.available) throw IllegalStateException("You can go Online only while you are inside an active AYOO Rider service city.")
                                    }
                                    val updated = RiderApiClient.setOnlineStatus(session.token!!, next, onlinePoint?.first, onlinePoint?.second)
                                    session.updateOnlineStatus(updated)
                                    error = null
                                    onRefresh()
                                } catch (e: Exception) {
                                    error = e.message
                                } finally {
                                    toggling = false
                                }
                            }
                        },
                        enabled = !toggling && status != "busy" && (isOnline || locationSync.serviceAreaAvailable != false),
                        colors = ButtonDefaults.buttonColors(containerColor = if (isOnline) AyooDark else AyooGreen),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text(if (toggling) "Updating..." else if (isOnline) "Go offline" else "Go online")
                    }
                }
            }
        }
        error?.let { message ->
            item { ErrorCard(message) { refresh() } }
        }
        if (loading && data == null) {
            item { CenterLoading() }
        } else if (data != null) {
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatCard("Available", data.stats.availableOrders.toString(), Modifier.weight(1f))
                    StatCard("Active", data.stats.activeDeliveries.toString(), Modifier.weight(1f))
                }
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatCard("Today", data.stats.todayDeliveries.toString(), Modifier.weight(1f))
                    StatCard("Today earnings", peso(data.stats.todayEarnings), Modifier.weight(1f))
                }
            }
            item {
                Button(onClick = onOpenJobs, modifier = Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = AyooPink)) {
                    Text("View available deliveries (${data.stats.availableOrders})")
                }
            }
            if (data.stats.activeDeliveries > 0) {
                item {
                    OutlinedButton(onClick = onOpenActive, modifier = Modifier.fillMaxWidth()) {
                        Text("Open active delivery")
                    }
                }
            }
        }
        item { Spacer(Modifier.height(12.dp)) }
    }
}

@Composable
private fun AvailableOrdersScreen(
    session: RiderSessionManager,
    refreshTick: Int,
    locationSync: RiderLocationSyncState,
    onAccepted: () -> Unit
) {
    val scope = rememberCoroutineScope()
    var orders by remember { mutableStateOf<List<RiderOrder>>(emptyList()) }
    var pabiliJobs by remember { mutableStateOf<List<RiderPabiliJob>>(emptyList()) }
    var pharmacyJobs by remember { mutableStateOf<List<RiderPharmacyJob>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var acceptingId by remember { mutableStateOf<Long?>(null) }
    var decliningId by remember { mutableStateOf<Long?>(null) }
    var acceptingPharmacyId by remember { mutableStateOf<Long?>(null) }
    var decliningPharmacyId by remember { mutableStateOf<Long?>(null) }
    var navigationTarget by remember { mutableStateOf<NavigationTarget?>(null) }
    var previewOrder by remember { mutableStateOf<RiderOrder?>(null) }

    navigationTarget?.let { target ->
        NavigationChooserDialog(target = target, onDismiss = { navigationTarget = null })
    }
    previewOrder?.let { order ->
        val current = if (locationSync.latitude != null && locationSync.longitude != null) LatLng(locationSync.latitude, locationSync.longitude) else null
        RiderJobMapPreview(
            order = order,
            current = current,
            loading = acceptingId == order.id,
            title = "Delivery route preview",
            dismissLabel = "Close",
            onDismiss = { previewOrder = null },
            onAccept = {
                acceptingId = order.id
                scope.launch {
                    try { RiderApiClient.acceptOrder(session.token!!, order.id); session.updateOnlineStatus("busy"); previewOrder = null; error = null; onAccepted() }
                    catch (e: Exception) { error = e.message }
                    finally { acceptingId = null }
                }
            }
        )
    }

    suspend fun load() {
        val token = session.token ?: return
        try {
            orders = RiderApiClient.loadAvailableOrders(token)
            pabiliJobs = RiderApiClient.loadAvailablePabili(token)
            pharmacyJobs = RiderApiClient.loadAvailablePharmacy(token)
            error = null
        } catch (e: Exception) {
            error = e.message
        } finally {
            loading = false
        }
    }

    LaunchedEffect(refreshTick) { load() }
    LaunchedEffect(Unit) {
        while (true) {
            delay(5_000)
            load()
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().padding(horizontal = 16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Spacer(Modifier.height(18.dp))
            Text("Ready-for-pickup jobs", fontSize = 27.sp, fontWeight = FontWeight.Black)
            Text("Live vendor-ready orders. Review the pickup, drop-off, distance, and earnings before accepting.", color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        error?.let { message -> item { ErrorCard(message) { scope.launch { load() } } } }
        if (loading) item { CenterLoading() }
        if (!loading && orders.isEmpty() && pabiliJobs.isEmpty() && pharmacyJobs.isEmpty()) item { EmptyCard("No Ready for pickup jobs are available right now.") }
        items(orders, key = { it.id }) { order ->
            DeliveryCard(
                order = order,
                showItems = true,
                onNavigatePickup = { navigationTarget = order.pickupNavigationTarget() },
                onNavigateDelivery = { navigationTarget = order.customerNavigationTarget() }
            ) {
                OutlinedButton(
                    onClick = { previewOrder = order },
                    enabled = acceptingId == null,
                    modifier = Modifier.fillMaxWidth().height(50.dp)
                ) { Text("View pickup and drop-off on map", color = AyooPurple, fontWeight = FontWeight.Bold) }
                Spacer(Modifier.height(8.dp))
                Button(
                    onClick = {
                        acceptingId = order.id
                        scope.launch {
                            try {
                                RiderApiClient.acceptOrder(session.token!!, order.id)
                                session.updateOnlineStatus("busy")
                                error = null
                                onAccepted()
                            } catch (e: Exception) {
                                error = e.message
                                load()
                            } finally {
                                acceptingId = null
                            }
                        }
                    },
                    enabled = acceptingId == null,
                    modifier = Modifier.fillMaxWidth().height(52.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                ) { Text(if (acceptingId == order.id) "Accepting..." else "Accept delivery • Earn ${peso(order.riderEarning)}", fontWeight = FontWeight.Bold) }
            }
        }
        if (pabiliJobs.isNotEmpty()) {
            item { Text("Pabili jobs", fontSize = 19.sp, fontWeight = FontWeight.Black, color = AyooPink) }
            items(pabiliJobs, key = { "pabili-${it.id}" }) { job ->
                PabiliJobCard(job) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(
                            onClick = {
                                decliningId = -job.id
                                scope.launch {
                                    try { RiderApiClient.declinePabili(session.token!!, job.id); error = null; load() }
                                    catch (e: Exception) { error = e.message }
                                    finally { decliningId = null }
                                }
                            },
                            enabled = acceptingId == null && decliningId == null,
                            modifier = Modifier.weight(.36f)
                        ) { Text(if (decliningId == -job.id) "Skipping..." else "Skip") }
                        Button(
                            onClick = {
                                acceptingId = -job.id
                                scope.launch {
                                    try {
                                        RiderApiClient.acceptPabili(session.token!!, job.id)
                                        session.updateOnlineStatus("busy")
                                        error = null
                                        onAccepted()
                                    } catch (e: Exception) { error = e.message; load() }
                                    finally { acceptingId = null }
                                }
                            },
                            enabled = acceptingId == null && decliningId == null,
                            modifier = Modifier.weight(.64f),
                            colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                        ) { Text(if (acceptingId == -job.id) "Accepting..." else "Accept Pabili • ${peso(job.deliveryFee)}") }
                    }
                }
            }
        }
        if (pharmacyJobs.isNotEmpty()) {
            item { Text("Pharmacy deliveries", fontSize = 19.sp, fontWeight = FontWeight.Black, color = AyooPink) }
            items(pharmacyJobs, key = { "pharmacy-${it.id}" }) { job ->
                PharmacyJobCard(job) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(
                            onClick = {
                                decliningPharmacyId = job.id
                                scope.launch {
                                    try { RiderApiClient.declinePharmacy(session.token!!, job.id); error = null; load() }
                                    catch (e: Exception) { error = e.message }
                                    finally { decliningPharmacyId = null }
                                }
                            },
                            enabled = acceptingId == null && decliningId == null && acceptingPharmacyId == null && decliningPharmacyId == null,
                            modifier = Modifier.weight(.36f)
                        ) { Text(if (decliningPharmacyId == job.id) "Skipping..." else "Skip") }
                        Button(
                            onClick = {
                                acceptingPharmacyId = job.id
                                scope.launch {
                                    try {
                                        RiderApiClient.acceptPharmacy(session.token!!, job.id)
                                        session.updateOnlineStatus("busy")
                                        error = null
                                        onAccepted()
                                    } catch (e: Exception) { error = e.message; load() }
                                    finally { acceptingPharmacyId = null }
                                }
                            },
                            enabled = acceptingId == null && decliningId == null && acceptingPharmacyId == null && decliningPharmacyId == null,
                            modifier = Modifier.weight(.64f),
                            colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                        ) { Text(if (acceptingPharmacyId == job.id) "Accepting..." else "Accept Rx • ${peso(job.deliveryFee)}") }
                    }
                }
            }
        }
        item { Spacer(Modifier.height(12.dp)) }
    }
}

@Composable
private fun ActiveDeliveryScreen(
    session: RiderSessionManager,
    refreshTick: Int,
    onChanged: () -> Unit
) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var orders by remember { mutableStateOf<List<RiderOrder>>(emptyList()) }
    var pabiliJobs by remember { mutableStateOf<List<RiderPabiliJob>>(emptyList()) }
    var pharmacyJobs by remember { mutableStateOf<List<RiderPharmacyJob>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var actionLoading by remember { mutableStateOf(false) }
    var arrivedRecorded by remember { mutableStateOf(false) }
    var pabiliActualAmount by remember { mutableStateOf("") }
    var pabiliReceiptBase64 by remember { mutableStateOf<String?>(null) }
    var pabiliReceiptSelected by remember { mutableStateOf(false) }
    var chatOrder by remember { mutableStateOf<RiderOrder?>(null) }
    var navigationTarget by remember { mutableStateOf<NavigationTarget?>(null) }
    var cancelReasonOrder by remember { mutableStateOf<RiderOrder?>(null) }
    var pendingCallNumber by remember { mutableStateOf<String?>(null) }
    val callPermissionLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        val number = pendingCallNumber
        pendingCallNumber = null
        if (number != null) {
            if (granted) startDirectCall(context, number) else dialPhoneWithSim(context, number)
        }
    }
    val receiptPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            runCatching {
                val bytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() }
                    ?: throw IllegalStateException("Unable to read receipt image.")
                require(bytes.size <= 12 * 1024 * 1024) { "Receipt image must be 12 MB or smaller before optimization." }
                val webp: ByteArray = ImageUploadOptimizer.toWebp(bytes, maxSide = 2000, quality = 82)
                pabiliReceiptBase64 = Base64.encodeToString(webp, Base64.NO_WRAP)
                pabiliReceiptSelected = true
                error = null
            }.onFailure { error = it.message ?: "Unable to attach receipt." }
        }
    }

    suspend fun load() {
        try {
            orders = RiderApiClient.loadMyOrders(session.token!!)
            pabiliJobs = RiderApiClient.loadMyPabili(session.token!!)
            pharmacyJobs = RiderApiClient.loadMyPharmacy(session.token!!)
            error = null
        } catch (e: Exception) {
            error = e.message
        } finally {
            loading = false
        }
    }

    LaunchedEffect(refreshTick) { load() }
    LaunchedEffect(Unit) {
        while (true) {
            delay(5_000)
            load()
        }
    }

    val active = orders.firstOrNull { it.status in setOf("rider_assigned", "picked_up", "on_the_way") }
    val activePabili = pabiliJobs.firstOrNull { it.status in setOf("rider_assigned", "arrived_at_shop", "purchased", "on_the_way") }
    val activePharmacy = pharmacyJobs.firstOrNull { it.status in setOf("rider_assigned", "arrived_at_pharmacy", "picked_up", "on_the_way") }

    chatOrder?.let { order ->
        RiderOrderChatScreen(token = session.token!!, order = order, onBack = { chatOrder = null })
        return
    }
    navigationTarget?.let { target -> NavigationChooserDialog(target = target, onDismiss = { navigationTarget = null }) }
    cancelReasonOrder?.let { order ->
        RiderCancelReasonDialog(
            onDismiss = { cancelReasonOrder = null },
            onConfirm = { reason ->
                cancelReasonOrder = null
                actionLoading = true
                scope.launch {
                    try {
                        RiderApiClient.cancelAssignedOrder(session.token!!, order.id, reason)
                        session.updateOnlineStatus(RiderApiClient.loadDashboard(session.token!!).rider.onlineStatus)
                        error = null; arrivedRecorded = false; load(); onChanged()
                    } catch (e: Exception) { error = e.message } finally { actionLoading = false }
                }
            }
        )
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().padding(horizontal = 16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Spacer(Modifier.height(18.dp))
            Text("Active delivery", fontSize = 27.sp, fontWeight = FontWeight.Black)
        }
        error?.let { message -> item { ErrorCard(message) { scope.launch { load() } } } }
        if (loading) item { CenterLoading() }
        if (!loading && active == null && activePabili == null && activePharmacy == null) item { EmptyCard("You don't have an active delivery.") }
        active?.let { order ->
            item {
                DeliveryCard(
                    order = order,
                    showItems = true,
                    onNavigatePickup = { navigationTarget = order.pickupNavigationTarget() },
                    onNavigateDelivery = { navigationTarget = order.customerNavigationTarget() }
                ) {
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(onClick = { chatOrder = order }, modifier = Modifier.weight(1f)) {
                                Text("💬  Message")
                            }
                            OutlinedButton(
                                onClick = {
                                    order.customer.phone?.let { phone ->
                                        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CALL_PHONE) == PackageManager.PERMISSION_GRANTED) {
                                            startDirectCall(context, phone)
                                        } else {
                                            pendingCallNumber = phone
                                            callPermissionLauncher.launch(Manifest.permission.CALL_PHONE)
                                        }
                                    }
                                },
                                enabled = !order.customer.phone.isNullOrBlank(),
                                modifier = Modifier.weight(1f)
                            ) { Text("☎  Call") }
                        }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(
                                onClick = { navigationTarget = order.pickupNavigationTarget() },
                                modifier = Modifier.weight(1f)
                            ) { Text("Map to store") }
                            Button(
                                onClick = { navigationTarget = order.customerNavigationTarget() },
                                modifier = Modifier.weight(1f),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                            ) { Text("🧭  Customer") }
                        }

                        when (order.status) {
                            "rider_assigned" -> {
                                OutlinedButton(
                                    onClick = {
                                        actionLoading = true
                                        scope.launch {
                                            try {
                                                RiderApiClient.markArrivedAtStore(session.token!!, order.id)
                                                arrivedRecorded = true
                                                error = null
                                            } catch (e: Exception) { error = e.message } finally { actionLoading = false }
                                        }
                                    },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth()
                                ) { Text(if (arrivedRecorded) "✓ Arrived at store" else "I've arrived at store") }
                                if (arrivedRecorded) {
                                    Text("Waiting for the vendor to verify the handover and bag count.", color = AyooOrange, fontWeight = FontWeight.SemiBold)
                                    Button(
                                        onClick = { scope.launch { load(); onChanged() } },
                                        enabled = !actionLoading,
                                        modifier = Modifier.fillMaxWidth(),
                                        colors = ButtonDefaults.buttonColors(containerColor = AyooOrange)
                                    ) { Text("Refresh handover") }
                                }
                                TextButton(
                                    onClick = { cancelReasonOrder = order },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth()
                                ) { Text("Cancel delivery before pickup", color = MaterialTheme.colorScheme.error) }
                            }
                            "picked_up" -> Button(
                                onClick = {
                                    actionLoading = true
                                    scope.launch {
                                        try {
                                            RiderApiClient.updateOrderStatus(session.token!!, order.id, "on_the_way")
                                            error = null
                                            load(); onChanged()
                                        } catch (e: Exception) { error = e.message } finally { actionLoading = false }
                                    }
                                },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                            ) { Text("Start delivery • On the way") }
                            "on_the_way" -> Button(
                                onClick = {
                                    actionLoading = true
                                    scope.launch {
                                        try {
                                            RiderApiClient.updateOrderStatus(session.token!!, order.id, "delivered")
                                            session.updateOnlineStatus(RiderApiClient.loadDashboard(session.token!!).rider.onlineStatus)
                                            error = null
                                            load(); onChanged()
                                        } catch (e: Exception) { error = e.message } finally { actionLoading = false }
                                    }
                                },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooGreen)
                            ) { Text("Delivered") }
                        }
                    }
                }
            }
        }
        activePabili?.let { job ->
            item {
                PabiliJobCard(job) {
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(onClick = { openMapPoint(context, job.pickupLatitude, job.pickupLongitude, job.buyFrom) }, modifier = Modifier.weight(1f)) { Text("Map to shop") }
                            OutlinedButton(onClick = { openMapPoint(context, job.deliveryLatitude, job.deliveryLongitude, job.deliveryAddress) }, modifier = Modifier.weight(1f)) { Text("Map to customer") }
                        }
                        when (job.status) {
                            "rider_assigned" -> {
                                Button(
                                    onClick = { actionLoading = true; scope.launch { try { RiderApiClient.markPabiliArrived(session.token!!, job.id); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth(),
                                    colors = ButtonDefaults.buttonColors(containerColor = AyooOrange)
                                ) { Text("I've arrived at the shop") }
                                TextButton(
                                    onClick = { actionLoading = true; scope.launch { try { RiderApiClient.releasePabili(session.token!!, job.id); session.updateOnlineStatus(RiderApiClient.loadDashboard(session.token!!).rider.onlineStatus); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth()
                                ) { Text("Release Pabili before purchase") }
                            }
                            "arrived_at_shop" -> {
                                OutlinedTextField(
                                    value = pabiliActualAmount,
                                    onValueChange = { pabiliActualAmount = it.filter { ch -> ch.isDigit() || ch == '.' }; error = null },
                                    label = { Text("Actual receipt amount") },
                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                    modifier = Modifier.fillMaxWidth(),
                                    singleLine = true
                                )
                                OutlinedButton(onClick = { receiptPicker.launch("image/*") }, modifier = Modifier.fillMaxWidth()) { Text(if (pabiliReceiptSelected) "✓ Receipt selected" else "Upload actual store receipt") }
                                Button(
                                    onClick = {
                                        val amount = pabiliActualAmount.toDoubleOrNull()
                                        when {
                                            amount == null || amount <= 0 -> error = "Enter the actual amount on the receipt."
                                            pabiliReceiptBase64.isNullOrBlank() -> error = "Upload the actual store receipt."
                                            else -> {
                                                actionLoading = true
                                                scope.launch {
                                                    try {
                                                        RiderApiClient.confirmPabiliPurchase(session.token!!, job.id, amount, pabiliReceiptBase64!!)
                                                        pabiliActualAmount = ""; pabiliReceiptBase64 = null; pabiliReceiptSelected = false; error = null
                                                        load(); onChanged()
                                                    } catch (e: Exception) { error = e.message } finally { actionLoading = false }
                                                }
                                            }
                                        }
                                    },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth(),
                                    colors = ButtonDefaults.buttonColors(containerColor = AyooOrange)
                                ) { Text("Confirm items purchased") }
                            }
                            "purchased" -> Button(
                                onClick = { actionLoading = true; scope.launch { try { RiderApiClient.updatePabiliStatus(session.token!!, job.id, "on_the_way"); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                            ) { Text("Start delivery • On the way") }
                            "on_the_way" -> Button(
                                onClick = { actionLoading = true; scope.launch { try { RiderApiClient.updatePabiliStatus(session.token!!, job.id, "delivered"); session.updateOnlineStatus(RiderApiClient.loadDashboard(session.token!!).rider.onlineStatus); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooGreen)
                            ) { Text("Pabili delivered") }
                        }
                    }
                }
            }
        }
        activePharmacy?.let { job ->
            item {
                PharmacyJobCard(job) {
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(
                                onClick = {
                                    if (job.pharmacyLatitude != null && job.pharmacyLongitude != null) {
                                        openMapPoint(context, job.pharmacyLatitude, job.pharmacyLongitude, job.pharmacyName)
                                    } else {
                                        openMap(context, job.pharmacyAddress)
                                    }
                                },
                                modifier = Modifier.weight(1f)
                            ) { Text("Map to pharmacy") }
                            OutlinedButton(
                                onClick = { openMapPoint(context, job.deliveryLatitude, job.deliveryLongitude, job.deliveryAddress) },
                                modifier = Modifier.weight(1f)
                            ) { Text("Map to customer") }
                        }
                        when (job.status) {
                            "rider_assigned" -> {
                                Button(
                                    onClick = { actionLoading = true; scope.launch { try { RiderApiClient.markPharmacyArrived(session.token!!, job.id); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth(),
                                    colors = ButtonDefaults.buttonColors(containerColor = AyooOrange)
                                ) { Text("I've arrived at the pharmacy") }
                                TextButton(
                                    onClick = { actionLoading = true; scope.launch { try { RiderApiClient.releasePharmacy(session.token!!, job.id); session.updateOnlineStatus(RiderApiClient.loadDashboard(session.token!!).rider.onlineStatus); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                    enabled = !actionLoading,
                                    modifier = Modifier.fillMaxWidth()
                                ) { Text("Release pharmacy delivery before pickup") }
                            }
                            "arrived_at_pharmacy" -> Button(
                                onClick = { actionLoading = true; scope.launch { try { RiderApiClient.updatePharmacyStatus(session.token!!, job.id, "picked_up"); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooOrange)
                            ) { Text("Medicines picked up") }
                            "picked_up" -> Button(
                                onClick = { actionLoading = true; scope.launch { try { RiderApiClient.updatePharmacyStatus(session.token!!, job.id, "on_the_way"); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                            ) { Text("Start delivery • On the way") }
                            "on_the_way" -> Button(
                                onClick = { actionLoading = true; scope.launch { try { RiderApiClient.updatePharmacyStatus(session.token!!, job.id, "delivered"); session.updateOnlineStatus(RiderApiClient.loadDashboard(session.token!!).rider.onlineStatus); error = null; load(); onChanged() } catch (e: Exception) { error = e.message } finally { actionLoading = false } } },
                                enabled = !actionLoading,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooGreen)
                            ) { Text("Medicines delivered") }
                        }
                    }
                }
            }
        }
        item { Spacer(Modifier.height(12.dp)) }
    }
}

@Composable
private fun EarningsScreen(session: RiderSessionManager, refreshTick: Int) {
    val scope = rememberCoroutineScope()
    var finance by remember { mutableStateOf<RiderFinanceData?>(null) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }
    var remittanceAmount by remember { mutableStateOf("") }
    var remittanceNote by remember { mutableStateOf("") }
    var submitting by remember { mutableStateOf(false) }
    var payoutAmount by remember { mutableStateOf("") }
    var payoutNote by remember { mutableStateOf("") }
    var payoutSubmitting by remember { mutableStateOf(false) }

    suspend fun load() {
        try {
            finance = RiderApiClient.loadFinance(session.token!!)
            error = null
        } catch (e: Exception) {
            error = e.message
        } finally {
            loading = false
        }
    }
    LaunchedEffect(refreshTick) { load() }

    val data = finance
    LazyColumn(
        modifier = Modifier.fillMaxSize().padding(horizontal = 16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Spacer(Modifier.height(18.dp))
            Text("Earnings & COD", fontSize = 27.sp, fontWeight = FontWeight.Black)
            Text("Delivery earnings, performance and cash remittance.", color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        error?.let { message -> item { ErrorCard(message) { scope.launch { load() } } } }
        success?.let { message -> item { Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFE7F8EF))) { Text(message, Modifier.padding(14.dp), color = AyooGreen, fontWeight = FontWeight.Bold) } } }
        if (loading && data == null) item { CenterLoading() }
        data?.let { f ->
            val s = f.summary
            item {
                Card(colors = CardDefaults.cardColors(containerColor = AyooPinkSoft), shape = RoundedCornerShape(8.dp)) {
                    Column(Modifier.fillMaxWidth().padding(20.dp)) {
                        Text("Today's earnings", color = MaterialTheme.colorScheme.onSurfaceVariant)
                        Text(peso(s.todayEarnings), fontSize = 34.sp, fontWeight = FontWeight.Black, color = AyooPink)
                        Text("${s.totalDeliveries} total completed deliveries")
                    }
                }
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatCard("This week", peso(s.weekEarnings), Modifier.weight(1f))
                    StatCard("This month", peso(s.monthEarnings), Modifier.weight(1f))
                }
            }
            item { StatCard("All-time delivery earnings", peso(s.totalEarnings), Modifier.fillMaxWidth()) }
            item {
                Card(colors = CardDefaults.cardColors(containerColor = AyooPinkSoft), shape = RoundedCornerShape(8.dp)) {
                    Column(Modifier.fillMaxWidth().padding(18.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text("Earnings cashout", fontWeight = FontWeight.Bold)
                        Text(if (s.settlementPayoutMode) "Eligible verified settlements: ${peso(s.payoutAvailable)}" else "Available ${peso(s.payoutAvailable)} • no minimum cashout", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        if (s.payoutReserved > 0) Text("Pending / approved: ${peso(s.payoutReserved)}", fontSize = 12.sp, color = AyooOrange)
                        val savedGcash = listOfNotNull(f.gcashName?.takeIf { it.isNotBlank() }, f.gcashNumber?.takeIf { it.isNotBlank() }).joinToString(" • ")
                        if (s.settlementPayoutMode) {
                            Text("The server selects and totals eligible settlement rows; the app cannot override the amount.", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        } else if (savedGcash.isBlank()) {
                            Text("Save your GCash account first in Account → Cashout GCash.", fontSize = 12.sp, color = MaterialTheme.colorScheme.error)
                        } else {
                            Text("Cashout destination: $savedGcash", fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = AyooGreen)
                        }
                        if (!s.settlementPayoutMode) OutlinedTextField(payoutAmount, { payoutAmount = it.filter { ch -> ch.isDigit() || ch == '.' }; error = null; success = null }, label = { Text("Cashout amount") }, supportingText = { Text("You can cash out any amount from ₱1 up to your available earnings.") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                        OutlinedTextField(payoutNote, { payoutNote = it.take(300) }, label = { Text("Note (optional)") }, modifier = Modifier.fillMaxWidth())
                        Button(
                            enabled = !payoutSubmitting && s.payoutAvailable >= 1.0 && (s.settlementPayoutMode || savedGcash.isNotBlank()),
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(containerColor = AyooPink),
                            onClick = {
                                val amount = if (s.settlementPayoutMode) s.payoutAvailable else payoutAmount.toDoubleOrNull()
                                when {
                                    amount == null || amount < 1.0 -> error = "Enter a cashout amount of at least ₱1."
                                    amount > s.payoutAvailable -> error = "Amount is higher than your available earnings."
                                    !s.settlementPayoutMode && savedGcash.isBlank() -> error = "Save your GCash account in Account first."
                                    else -> {
                                        payoutSubmitting = true
                                        scope.launch {
                                            try {
                                                RiderApiClient.submitPayout(session.token!!, amount, payoutNote)
                                                payoutAmount = ""; payoutNote = ""; success = if (s.settlementPayoutMode) "Eligible settlement payout requested for admin review." else "Cashout request submitted to your saved GCash account."; load()
                                            } catch (e: Exception) { error = e.message ?: "Unable to request cashout." } finally { payoutSubmitting = false }
                                        }
                                    }
                                }
                            }
                        ) { Text(if (payoutSubmitting) "Submitting..." else if (s.settlementPayoutMode) "Request eligible payout" else "Cash out to GCash") }
                    }
                }
            }
            item {
                Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFFFF5DF)), shape = RoundedCornerShape(8.dp)) {
                    Column(Modifier.fillMaxWidth().padding(18.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text("COD cash on hand", fontWeight = FontWeight.Bold)
                        Text(peso(s.cashOnHand), fontSize = 30.sp, fontWeight = FontWeight.Black, color = AyooOrange)
                        Text("Collected ${peso(s.codCollected)} • Confirmed remitted ${peso(s.codRemitted)}", fontSize = 12.sp)
                        if (s.codPending > 0) Text("Pending admin confirmation: ${peso(s.codPending)}", fontSize = 12.sp, color = AyooOrange)
                        if (s.requestableRemittance > 0) {
                            HorizontalDivider()
                            Text("Submit COD remittance", fontWeight = FontWeight.Bold)
                            OutlinedTextField(
                                value = remittanceAmount,
                                onValueChange = { remittanceAmount = it.filter { ch -> ch.isDigit() || ch == '.' }; error = null; success = null },
                                label = { Text("Amount (max ${peso(s.requestableRemittance)})") },
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                singleLine = true,
                                modifier = Modifier.fillMaxWidth()
                            )
                            OutlinedTextField(
                                value = remittanceNote,
                                onValueChange = { remittanceNote = it.take(200) },
                                label = { Text("Reference / note (optional)") },
                                modifier = Modifier.fillMaxWidth()
                            )
                            Button(
                                onClick = {
                                    val amount = remittanceAmount.toDoubleOrNull()
                                    if (amount == null || amount <= 0) {
                                        error = "Enter a valid remittance amount."
                                    } else {
                                        submitting = true
                                        scope.launch {
                                            try {
                                                RiderApiClient.submitRemittance(session.token!!, amount, remittanceNote.trim())
                                                remittanceAmount = ""
                                                remittanceNote = ""
                                                success = "Remittance submitted. Wait for admin confirmation."
                                                load()
                                            } catch (e: Exception) { error = e.message } finally { submitting = false }
                                        }
                                    }
                                },
                                enabled = !submitting,
                                modifier = Modifier.fillMaxWidth(),
                                colors = ButtonDefaults.buttonColors(containerColor = AyooOrange)
                            ) { Text(if (submitting) "Submitting..." else "Submit remittance") }
                        }
                    }
                }
            }
            item {
                Text("Performance", fontSize = 18.sp, fontWeight = FontWeight.Bold)
                Spacer(Modifier.height(8.dp))
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatCard("Acceptance", String.format(Locale.US, "%.1f%%", s.acceptanceRate), Modifier.weight(1f))
                    StatCard("Accepted", s.acceptedJobs.toString(), Modifier.weight(1f))
                }
                Spacer(Modifier.height(8.dp))
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatCard("Skipped", s.declinedJobs.toString(), Modifier.weight(1f))
                    StatCard("Released", s.cancelledJobs.toString(), Modifier.weight(1f))
                }
            }
            item { Text("Completed delivery history", fontSize = 18.sp, fontWeight = FontWeight.Bold) }
            if (f.deliveries.isEmpty()) item { EmptyCard("No completed deliveries yet.") }
            items(f.deliveries, key = { it.orderNo }) { d ->
                Card(shape = RoundedCornerShape(10.dp)) {
                    Row(Modifier.fillMaxWidth().padding(14.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                        Column(Modifier.weight(1f)) {
                            Text(d.orderNo, fontWeight = FontWeight.Bold)
                            Text(d.storeName, fontSize = 13.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            Text(d.paymentMethod.uppercase(Locale.getDefault()) + if (d.codCollected > 0) " • COD ${peso(d.codCollected)}" else "", fontSize = 12.sp)
                        }
                        Text("+${peso(d.deliveryFee)}", fontWeight = FontWeight.Black, color = AyooGreen)
                    }
                }
            }
            if (f.payouts.isNotEmpty()) {
                item { Text("Earnings payout history", fontSize = 18.sp, fontWeight = FontWeight.Bold) }
                items(f.payouts, key = { "payout-${it.id}" }) { r ->
                    Card(shape = RoundedCornerShape(10.dp)) {
                        Row(Modifier.fillMaxWidth().padding(14.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                            Column(Modifier.weight(1f)) {
                                Text("${r.payoutMethod} • ${r.payoutAccount}", fontWeight = FontWeight.Bold)
                                Text(r.requestedAt, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                r.adminNote?.let { Text(it, fontSize = 12.sp) }
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text(peso(r.amount), fontWeight = FontWeight.Black)
                                Text(r.status.uppercase(Locale.getDefault()), fontSize = 11.sp, color = if (r.status == "paid") AyooGreen else if (r.status == "rejected") MaterialTheme.colorScheme.error else AyooOrange)
                            }
                        }
                    }
                }
            }
            if (f.remittances.isNotEmpty()) {
                item { Text("COD remittance history", fontSize = 18.sp, fontWeight = FontWeight.Bold) }
                items(f.remittances, key = { "remit-${it.id}" }) { r ->
                    Card(shape = RoundedCornerShape(10.dp)) {
                        Row(Modifier.fillMaxWidth().padding(14.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                            Column(Modifier.weight(1f)) {
                                Text("Remittance #${r.id}", fontWeight = FontWeight.Bold)
                                Text(r.submittedAt, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                r.adminNote?.let { Text(it, fontSize = 12.sp) }
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text(peso(r.amount), fontWeight = FontWeight.Black)
                                Text(r.status.uppercase(Locale.getDefault()), fontSize = 11.sp, color = if (r.status == "confirmed") AyooGreen else if (r.status == "rejected") MaterialTheme.colorScheme.error else AyooOrange)
                            }
                        }
                    }
                }
            }
        }
        item { Spacer(Modifier.height(12.dp)) }
    }
}

@Composable
private fun RiderAccountScreen(
    session: RiderSessionManager,
    onProfileChanged: () -> Unit,
    darkMode: Boolean,
    onDarkModeChanged: (Boolean) -> Unit,
    autoAcceptEnabled: Boolean,
    onAutoAcceptChanged: (Boolean) -> Unit,
    defaultNavigation: String,
    onDefaultNavigationChanged: (String) -> Unit,
    onLoggedOut: () -> Unit
) {
    val scope = rememberCoroutineScope()
    var name by remember { mutableStateOf(session.rider()?.name ?: "") }
    var email by remember { mutableStateOf(session.rider()?.email ?: "") }
    var phone by remember { mutableStateOf(session.rider()?.phone ?: "") }
    var vehicleType by remember { mutableStateOf(session.rider()?.vehicleType ?: "Motorcycle") }
    var vehiclePlate by remember { mutableStateOf(session.rider()?.vehiclePlate ?: "") }
    var gcashName by remember { mutableStateOf("") }
    var gcashNumber by remember { mutableStateOf("") }
    var onlineStatus by remember { mutableStateOf(session.rider()?.onlineStatus ?: "offline") }
    var profilePhoto by remember { mutableStateOf<String?>(null) }
    var loading by remember { mutableStateOf(true) }
    var saving by remember { mutableStateOf(false) }
    var photoBusy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var success by remember { mutableStateOf<String?>(null) }
    var showSettings by remember { mutableStateOf(false) }
    val context = LocalContext.current
    val photoPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            val token = session.token ?: return@rememberLauncherForActivityResult
            photoBusy = true; error = null
            scope.launch {
                try {
                    val bytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: throw IllegalStateException("Unable to read selected photo.")
                    val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
                    profilePhoto = ProfilePhotoClient.upload(token, bytes, mime)
                    success = "Profile photo updated."
                    onProfileChanged()
                } catch (e: Exception) { error = e.message ?: "Unable to upload profile photo." } finally { photoBusy = false }
            }
        }
    }

    BackHandler(showSettings) { showSettings = false }
    if (showSettings) {
        RiderSettingsScreen(
            darkMode = darkMode,
            onDarkModeChanged = onDarkModeChanged,
            autoAcceptEnabled = autoAcceptEnabled,
            onAutoAcceptChanged = onAutoAcceptChanged,
            defaultNavigation = defaultNavigation,
            onDefaultNavigationChanged = onDefaultNavigationChanged,
            onBack = { showSettings = false }
        )
        return
    }

    LaunchedEffect(Unit) {
        try {
            val profile = RiderApiClient.loadProfile(session.token!!)
            name = profile.name
            email = profile.email ?: ""
            phone = profile.phone ?: ""
            vehicleType = profile.vehicleType ?: "Motorcycle"
            vehiclePlate = profile.vehiclePlate ?: ""
            gcashName = profile.gcashName ?: ""
            gcashNumber = profile.gcashNumber ?: ""
            onlineStatus = profile.onlineStatus
            profilePhoto = profile.profilePhoto
            session.updateProfile(profile)
        } catch (e: Exception) {
            error = e.message
        } finally {
            loading = false
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().padding(horizontal = 20.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item { WalletLaunchButton(session.token) }
        item {
            Spacer(Modifier.height(10.dp))
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                AyooProfilePhoto(profilePhoto, 76.dp)
                Column(Modifier.weight(1f)) { Text("Rider profile", fontSize = 27.sp, fontWeight = FontWeight.Black); Text("Update your contact and vehicle details.", color = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
            OutlinedButton(onClick = { showSettings = true }, modifier = Modifier.fillMaxWidth().padding(top = 8.dp)) { Text("⚙  Settings") }
            OutlinedButton(onClick = { photoPicker.launch("image/*") }, enabled = !photoBusy, modifier = Modifier.fillMaxWidth().padding(top = 8.dp)) { Text(if (photoBusy) "Uploading..." else if (profilePhoto.isNullOrBlank()) "Add profile photo" else "Change profile photo") }
        }
        if (BuildConfig.DEBUG) {
            item {
                Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant)) {
                    Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text("Developer diagnostics", fontWeight = FontWeight.Bold)
                        Text("Environment: ${AppEnvironment.name}", fontSize = 12.sp)
                        Text("API host: ${runCatching { java.net.URL(AppEnvironment.apiBaseUrl).host }.getOrDefault(AppEnvironment.apiBaseUrl)}", fontSize = 12.sp)
                    }
                }
            }
        }
        if (loading) item { CenterLoading() }
        error?.let { message -> item { Text(message, color = MaterialTheme.colorScheme.error) } }
        success?.let { message -> item { Text(message, color = AyooGreen, fontWeight = FontWeight.Bold) } }
        item {
            Card(shape = RoundedCornerShape(10.dp)) {
                Column(Modifier.fillMaxWidth().padding(18.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Status: ${onlineStatus.uppercase(Locale.getDefault())}", fontWeight = FontWeight.Bold, color = if (onlineStatus == "online") AyooGreen else if (onlineStatus == "busy") AyooOrange else MaterialTheme.colorScheme.onSurface)
                    OutlinedTextField(value = name, onValueChange = { name = it; success = null }, label = { Text("Full name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = email, onValueChange = { email = it.trim(); success = null }, label = { Text("Email") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = phone, onValueChange = { phone = it; success = null }, label = { Text("Phone") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = vehicleType, onValueChange = { vehicleType = it; success = null }, label = { Text("Vehicle type") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = vehiclePlate, onValueChange = { vehiclePlate = it.uppercase(Locale.getDefault()); success = null }, label = { Text("Plate number") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    HorizontalDivider()
                    Text("Cashout GCash", fontWeight = FontWeight.Bold)
                    Text("Your saved GCash account is used automatically for every rider cashout request.", fontSize = 12.sp, color = AyooMuted)
                    OutlinedTextField(value = gcashName, onValueChange = { gcashName = it.take(120); success = null }, label = { Text("GCash account name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = gcashNumber, onValueChange = { gcashNumber = it.filter { ch -> ch.isDigit() || ch == '+' }.take(30); success = null }, label = { Text("GCash mobile number") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), singleLine = true, modifier = Modifier.fillMaxWidth())
                    Button(
                        onClick = {
                            if (name.trim().length < 2 || vehicleType.isBlank() || (email.isBlank() && phone.isBlank())) {
                                error = "Complete your name, contact and vehicle type."
                                return@Button
                            }
                            saving = true
                            error = null
                            scope.launch {
                                try {
                                    val profile = RiderApiClient.updateProfile(session.token!!, name.trim(), email.trim(), phone.trim(), vehicleType.trim(), vehiclePlate.trim(), gcashName.trim(), gcashNumber.trim())
                                    session.updateProfile(profile)
                                    onlineStatus = profile.onlineStatus
                                    success = "Profile saved."
                                } catch (e: Exception) { error = e.message } finally { saving = false }
                            }
                        },
                        enabled = !saving && !loading,
                        modifier = Modifier.fillMaxWidth(),
                        colors = ButtonDefaults.buttonColors(containerColor = AyooPink)
                    ) { Text(if (saving) "Saving..." else "Save profile") }
                }
            }
        }
        item {
            OutlinedButton(
                onClick = {
                    scope.launch {
                        try { session.token?.let { RiderApiClient.logout(it) } } catch (_: Exception) { } finally {
                            session.clear()
                            onLoggedOut()
                        }
                    }
                },
                modifier = Modifier.fillMaxWidth()
            ) { Text("Log out") }
        }
        item { Spacer(Modifier.height(16.dp)) }
    }
}

@Composable
private fun RiderSettingsScreen(
    darkMode: Boolean,
    onDarkModeChanged: (Boolean) -> Unit,
    autoAcceptEnabled: Boolean,
    onAutoAcceptChanged: (Boolean) -> Unit,
    defaultNavigation: String,
    onDefaultNavigationChanged: (String) -> Unit,
    onBack: () -> Unit
) {
    LazyColumn(
        modifier = Modifier.fillMaxSize().padding(horizontal = 20.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        item {
            Spacer(Modifier.height(12.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                TextButton(onClick = onBack) { Text("‹ Back", fontSize = 17.sp) }
                Text("Settings", fontSize = 28.sp, fontWeight = FontWeight.Black, modifier = Modifier.padding(start = 8.dp))
            }
        }
        item {
            Card(shape = RoundedCornerShape(16.dp)) {
                Row(Modifier.fillMaxWidth().padding(18.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text("Dark mode", fontWeight = FontWeight.Bold, fontSize = 17.sp)
                        Text(if (darkMode) "Dark app and map" else "Light app and map", color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 12.sp)
                    }
                    Switch(checked = darkMode, onCheckedChange = onDarkModeChanged)
                }
            }
        }
        item {
            Card(shape = RoundedCornerShape(16.dp)) {
                Row(Modifier.fillMaxWidth().padding(18.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text("Auto Accept", fontWeight = FontWeight.Bold, fontSize = 17.sp)
                        Text("Automatically accept the nearest ready pickup", color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 12.sp)
                    }
                    Switch(checked = autoAcceptEnabled, onCheckedChange = onAutoAcceptChanged)
                }
            }
        }
        item {
            Text("Default map", fontWeight = FontWeight.Black, fontSize = 18.sp)
            Text("The navigation icon opens this map automatically.", color = MaterialTheme.colorScheme.onSurfaceVariant, fontSize = 12.sp)
        }
        items(listOf("ayoo" to "AYOO in-app", "google" to "Google Maps", "waze" to "Waze")) { option ->
            Surface(
                modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).clickable { onDefaultNavigationChanged(option.first) },
                color = MaterialTheme.colorScheme.surfaceVariant,
                shape = RoundedCornerShape(14.dp)
            ) {
                Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 9.dp), verticalAlignment = Alignment.CenterVertically) {
                    RadioButton(selected = defaultNavigation == option.first, onClick = { onDefaultNavigationChanged(option.first) })
                    Text(option.second, fontWeight = if (defaultNavigation == option.first) FontWeight.Black else FontWeight.Medium, modifier = Modifier.padding(start = 8.dp))
                }
            }
        }
        item { Spacer(Modifier.height(24.dp)) }
    }
}

@Composable
private fun DeliveryCard(
    order: RiderOrder,
    showItems: Boolean,
    onNavigatePickup: (() -> Unit)? = null,
    onNavigateDelivery: (() -> Unit)? = null,
    actions: @Composable () -> Unit
) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(10.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(order.orderNo, fontWeight = FontWeight.Black, fontSize = 17.sp)
                    Text(order.statusLabel, color = AyooPink, fontWeight = FontWeight.Bold, fontSize = 13.sp)
                }
                Column(horizontalAlignment = Alignment.End) {
                    Text("Earn ${peso(order.riderEarning)}", fontWeight = FontWeight.Black, color = AyooGreen, fontSize = 17.sp)
                    if (order.tipAmount > 0) Text("+ ${peso(order.tipAmount)} tip", color = AyooPink, fontWeight = FontWeight.Bold, fontSize = 12.sp)
                }
            }
            HorizontalDivider()
            Text("🏪 Pickup", fontWeight = FontWeight.Bold)
            Text(order.store.name, fontWeight = FontWeight.SemiBold)
            Text(
                order.store.address.ifBlank { "Store address not set" },
                fontSize = 13.sp,
                color = if (onNavigatePickup != null) AyooPurple else MaterialTheme.colorScheme.onSurfaceVariant,
                fontWeight = if (onNavigatePickup != null) FontWeight.SemiBold else FontWeight.Normal,
                modifier = if (onNavigatePickup != null) Modifier.clickable(onClick = onNavigatePickup) else Modifier
            )
            order.riderToStoreKm?.let { Text("You → pickup: ${String.format(Locale.US, "%.1f", it)} km", color = AyooMuted, fontSize = 12.sp) }
            Text("📍 Deliver to", fontWeight = FontWeight.Bold)
            Text(order.customer.name, fontWeight = FontWeight.SemiBold)
            Text(
                order.deliveryAddress,
                fontSize = 13.sp,
                color = if (onNavigateDelivery != null) AyooPurple else MaterialTheme.colorScheme.onSurfaceVariant,
                fontWeight = if (onNavigateDelivery != null) FontWeight.SemiBold else FontWeight.Normal,
                modifier = if (onNavigateDelivery != null) Modifier.clickable(onClick = onNavigateDelivery) else Modifier
            )
            if (order.storeToCustomerKm != null || order.totalRouteKm != null) {
                Text(
                    buildString {
                        order.storeToCustomerKm?.let { append("Pickup → customer: ${String.format(Locale.US, "%.1f", it)} km") }
                        order.totalRouteKm?.let { if (isNotEmpty()) append("  •  "); append("Total ≈ ${String.format(Locale.US, "%.1f", it)} km") }
                    },
                    color = AyooMuted, fontSize = 12.sp
                )
            }
            Text(
                "${order.paymentMethod.uppercase(Locale.getDefault())} • Order total ${peso(order.total)}",
                fontSize = 13.sp,
                fontWeight = FontWeight.Bold
            )
            if (order.paymentMethod == "cod") {
                Surface(color = Color(0xFFFFF2D9), shape = RoundedCornerShape(10.dp)) {
                    Text("Collect ${peso(order.total)} from customer", modifier = Modifier.padding(10.dp), fontWeight = FontWeight.Bold)
                }
            }
            order.notes?.let { Text("Note: $it", fontSize = 13.sp) }
            if (showItems && order.items.isNotEmpty()) {
                HorizontalDivider()
                Text("Items", fontWeight = FontWeight.Bold)
                order.items.forEach { item ->
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text("${item.quantity}× ${item.name}", modifier = Modifier.weight(1f), fontSize = 13.sp)
                        Text(peso(item.lineTotal), fontSize = 13.sp)
                    }
                }
            }
            Spacer(Modifier.height(2.dp))
            actions()
        }
    }
}

@Composable
private fun PharmacyJobCard(job: RiderPharmacyJob, actions: @Composable () -> Unit) {
    Card(shape = RoundedCornerShape(10.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
        Column(Modifier.fillMaxWidth().padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column {
                    Text("💊 ${job.requestNo}", fontWeight = FontWeight.Black, fontSize = 17.sp)
                    Text(job.statusLabel, color = AyooPink, fontSize = 12.sp, fontWeight = FontWeight.Bold)
                }
                Text(peso(job.deliveryFee), color = AyooGreen, fontWeight = FontWeight.Black)
            }
            Text(job.pharmacyName, fontWeight = FontWeight.Bold)
            Text(job.pharmacyAddress, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
            HorizontalDivider()
            Text("Medicines", fontSize = 11.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(job.requestedItems, fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
            job.availabilityNotes?.let { Text("Pharmacy note: $it", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            job.customerNotes?.let { Text("Customer note: $it", fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            Text("Customer: ${job.customerName}${job.customerPhone?.let { " • $it" } ?: ""}", fontSize = 12.sp)
            Text("Deliver to: ${job.deliveryAddress}", fontSize = 12.sp)
            Text("Payment: ${job.paymentMethod.uppercase()} • Total ${peso(job.total)}", fontWeight = FontWeight.Bold, fontSize = 12.sp)
            actions()
        }
    }
}

@Composable
private fun PabiliJobCard(job: RiderPabiliJob, actions: @Composable () -> Unit) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(10.dp),
        colors = CardDefaults.cardColors(containerColor = Color(0xFFFFF5FB)),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text("PABILI • ${job.requestNo}", fontWeight = FontWeight.Black, fontSize = 17.sp, color = AyooPink)
                    Text(job.statusLabel, fontWeight = FontWeight.Bold, fontSize = 13.sp)
                }
                Text(peso(job.deliveryFee), fontWeight = FontWeight.Black, color = AyooGreen, fontSize = 18.sp)
            }
            HorizontalDivider()
            Text("🏬 Buy from", fontWeight = FontWeight.Bold)
            Text(job.buyFrom, fontWeight = FontWeight.SemiBold)
            Text("Shopping list", fontWeight = FontWeight.Bold)
            Text(job.itemList, fontSize = 13.sp)
            if (job.referenceImageUrl != null) Text("🖼 Customer attached a reference photo", color = AyooPink, fontSize = 12.sp, fontWeight = FontWeight.Bold)
            Text("📍 Deliver to", fontWeight = FontWeight.Bold)
            Text(job.customerName, fontWeight = FontWeight.SemiBold)
            Text(job.deliveryAddress, fontSize = 13.sp)
            job.customerPhone?.let { Text("Phone: $it", fontSize = 13.sp) }
            job.notes?.let { Text("Note: $it", fontSize = 13.sp) }
            Surface(color = Color(0xFFFFF2D9), shape = RoundedCornerShape(10.dp)) {
                Column(Modifier.fillMaxWidth().padding(10.dp)) {
                    Text("Estimated item budget: ${peso(job.estimatedBudget)}", fontWeight = FontWeight.Bold)
                    if (job.actualPurchaseAmount != null) Text("Actual purchase: ${peso(job.actualPurchaseAmount)}", fontWeight = FontWeight.Bold, color = AyooOrange)
                    Text("Current total: ${peso(job.total)} • ${job.paymentMethod.uppercase(Locale.getDefault())}", fontSize = 12.sp)
                    if (job.paymentMethod == "cod" && job.status == "on_the_way") Text("Collect ${peso(job.total)} from customer", fontWeight = FontWeight.Black, color = AyooOrange)
                    if (job.receiptImageUrl != null) Text("✓ Receipt uploaded", color = AyooGreen, fontSize = 12.sp)
                }
            }
            actions()
        }
    }
}

@Composable
private fun StatCard(title: String, value: String, modifier: Modifier = Modifier) {
    Card(modifier = modifier, shape = RoundedCornerShape(10.dp)) {
        Column(Modifier.fillMaxWidth().padding(14.dp)) {
            Text(title, fontSize = 12.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(value, fontSize = 21.sp, fontWeight = FontWeight.Black)
        }
    }
}

@Composable
private fun ErrorCard(message: String, onRetry: () -> Unit) {
    Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFFFEBEE)), shape = RoundedCornerShape(8.dp)) {
        Column(Modifier.fillMaxWidth().padding(14.dp)) {
            Text(message, color = MaterialTheme.colorScheme.error)
            TextButton(onClick = onRetry) { Text("Retry") }
        }
    }
}

@Composable
private fun EmptyCard(message: String) {
    Card(colors = CardDefaults.cardColors(containerColor = Color(0xFFF7F7F8)), shape = RoundedCornerShape(10.dp)) {
        Text(message, modifier = Modifier.fillMaxWidth().padding(18.dp), color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@Composable
private fun CenterLoading() {
    Box(Modifier.fillMaxWidth().padding(30.dp), contentAlignment = Alignment.Center) {
        CircularProgressIndicator(color = AyooPink)
    }
}

@Composable
private fun RiderOrderChatScreen(
    token: String,
    order: RiderOrder,
    onBack: () -> Unit
) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val messages = remember(order.id) { mutableStateListOf<RiderOrderMessage>() }
    val listState = rememberLazyListState()
    var text by remember(order.id) { mutableStateOf("") }
    var loading by remember(order.id) { mutableStateOf(true) }
    var sending by remember(order.id) { mutableStateOf(false) }
    var error by remember(order.id) { mutableStateOf<String?>(null) }
    BackHandler(onBack = onBack)

    fun replaceMessages(fresh: List<RiderOrderMessage>) {
        messages.clear(); messages.addAll(fresh)
    }
    fun sendImage(rawBytes: ByteArray) {
        if (sending) return
        sending = true
        scope.launch {
            runCatching {
                val webp = withContext(Dispatchers.Default) { ImageUploadOptimizer.toWebp(rawBytes, maxSide = 1600, quality = 78) }
                RiderApiClient.sendOrderImageMessage(token, order.id, webp, text.trim())
            }.onSuccess { fresh -> replaceMessages(fresh); text = ""; error = null }
                .onFailure { error = it.message ?: "Unable to send image." }
            sending = false
        }
    }
    val galleryLauncher = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) scope.launch {
            runCatching { withContext(Dispatchers.IO) { context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: error("Unable to read image.") } }
                .onSuccess(::sendImage).onFailure { error = it.message ?: "Unable to open image." }
        }
    }
    val cameraLauncher = rememberLauncherForActivityResult(ActivityResultContracts.TakePicturePreview()) { bitmap: Bitmap? ->
        if (bitmap != null) runCatching { ByteArrayOutputStream().also { bitmap.compress(Bitmap.CompressFormat.PNG, 100, it) }.toByteArray() }
            .onSuccess(::sendImage).onFailure { error = it.message ?: "Unable to prepare camera image." }
    }
    LaunchedEffect(order.id) {
        while (true) {
            runCatching { RiderApiClient.loadOrderMessages(token, order.id) }
                .onSuccess { fresh -> replaceMessages(fresh); error = null }
                .onFailure { error = it.message ?: "Unable to load messages." }
            loading = false
            delay(3_000)
        }
    }
    LaunchedEffect(messages.size) {
        if (messages.isNotEmpty()) listState.animateScrollToItem(messages.lastIndex)
    }

    Surface(Modifier.fillMaxSize(), color = Color(0xFFFAF8FC)) {
        Column(Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding().imePadding()) {
            Surface(color = Color.White, shadowElevation = 2.dp) {
                Row(Modifier.fillMaxWidth().padding(horizontal = 8.dp, vertical = 9.dp), verticalAlignment = Alignment.CenterVertically) {
                    TextButton(onClick = onBack) { Text("‹", fontSize = 32.sp, color = AyooPurple) }
                    Surface(shape = androidx.compose.foundation.shape.CircleShape, color = AyooPinkSoft, modifier = Modifier.size(42.dp)) {
                        Box(contentAlignment = Alignment.Center) { Text(order.customer.name.take(1).uppercase(), color = AyooPink, fontWeight = FontWeight.Black) }
                    }
                    Column(Modifier.weight(1f).padding(start = 10.dp)) {
                        Text(order.customer.name, fontWeight = FontWeight.Black, fontSize = 16.sp)
                        Text("Order ${order.orderNo} • Active now", color = AyooGreen, fontSize = 10.sp)
                    }
                }
            }
            if (loading) Box(Modifier.weight(1f).fillMaxWidth(), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = AyooPink) }
            else LazyColumn(
                state = listState,
                modifier = Modifier.weight(1f).fillMaxWidth().padding(horizontal = 12.dp),
                verticalArrangement = Arrangement.spacedBy(7.dp),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(vertical = 14.dp)
            ) {
                if (messages.isEmpty()) item { Text("Order updates and messages will appear here.", color = AyooMuted, fontSize = 12.sp) }
                items(messages, key = { it.id }) { message ->
                    val system = message.senderRole == "system"
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = if (system) Arrangement.Center else if (message.isMine) Arrangement.End else Arrangement.Start) {
                        Surface(
                            shape = RoundedCornerShape(if (message.isMine) 18.dp else 16.dp),
                            color = when { system -> Color(0xFFF1ECF8); message.isMine -> AyooPurple; else -> Color.White },
                            shadowElevation = if (message.isMine || system) 0.dp else 1.dp
                        ) {
                            Column(Modifier.fillMaxWidth(if (system) .86f else .78f).padding(horizontal = 12.dp, vertical = 9.dp)) {
                                if (!system && !message.isMine) Text(message.senderName, color = AyooPurple, fontSize = 10.sp, fontWeight = FontWeight.Bold)
                                message.imageUrl?.let { RiderRemoteImage(it, Modifier.fillMaxWidth().height(180.dp).clip(RoundedCornerShape(12.dp))) }
                                if (message.message.isNotBlank()) Text(message.message, color = if (message.isMine) Color.White else AyooDark, fontSize = 14.sp, textAlign = if (system) TextAlign.Center else TextAlign.Start)
                                Text(message.createdAt, color = if (message.isMine) Color.White.copy(alpha=.65f) else AyooMuted, fontSize = 8.sp, modifier = Modifier.align(Alignment.End))
                            }
                        }
                    }
                }
            }
            error?.let { Text(it, color = MaterialTheme.colorScheme.error, fontSize = 11.sp, modifier = Modifier.padding(horizontal = 14.dp, vertical = 3.dp)) }
            Surface(color = Color.White, shadowElevation = 6.dp) {
                Row(Modifier.fillMaxWidth().padding(7.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(2.dp)) {
                    TextButton(onClick = { cameraLauncher.launch(null) }, enabled = !sending) { Text("📷", fontSize = 20.sp) }
                    TextButton(onClick = { galleryLauncher.launch("image/*") }, enabled = !sending) { Text("🖼", fontSize = 20.sp) }
                    OutlinedTextField(value=text,onValueChange={text=it.take(1000)},placeholder={Text("Message...")},modifier=Modifier.weight(1f),maxLines=3,shape=RoundedCornerShape(22.dp))
                    Button(
                        onClick = {
                            val outgoing=text.trim(); if(outgoing.isNotEmpty()&&!sending){sending=true;scope.launch{runCatching{RiderApiClient.sendOrderMessage(token,order.id,outgoing)}.onSuccess{fresh->replaceMessages(fresh);text="";error=null}.onFailure{error=it.message?:"Unable to send message."};sending=false}}
                        },
                        enabled=text.isNotBlank()&&!sending,
                        colors=ButtonDefaults.buttonColors(containerColor=AyooPurple),
                        shape=RoundedCornerShape(20.dp)
                    ){Text("Send")}
                }
            }
        }
    }
}

private data class NavigationTarget(
    val title: String,
    val name: String,
    val address: String,
    val latitude: Double?,
    val longitude: Double?
)

private fun RiderOrder.pickupNavigationTarget() = NavigationTarget("Navigate to pickup", store.name, store.address, store.latitude, store.longitude)
private fun RiderOrder.customerNavigationTarget() = NavigationTarget("Navigate to customer", customer.name, deliveryAddress, deliveryLatitude, deliveryLongitude)

@Composable
private fun NavigationChooserDialog(target: NavigationTarget, onDismiss: () -> Unit) {
    val context = LocalContext.current
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(target.title) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(target.name, fontWeight = FontWeight.Bold)
                Text(target.address, color = AyooMuted, fontSize = 12.sp)
                Text("Choose navigation app:", fontWeight = FontWeight.SemiBold)
                Button(onClick={if(!openGoogleMapsNavigation(context,target.latitude,target.longitude,target.address))Toast.makeText(context,"Google Maps is not installed.",Toast.LENGTH_SHORT).show() else onDismiss()},modifier=Modifier.fillMaxWidth(),colors=ButtonDefaults.buttonColors(containerColor=AyooPink)){Text("Google Maps")}
                OutlinedButton(onClick={if(!openWazeNavigation(context,target.latitude,target.longitude,target.address))Toast.makeText(context,"Waze is not installed.",Toast.LENGTH_SHORT).show() else onDismiss()},modifier=Modifier.fillMaxWidth()){Text("Waze")}
            }
        }, confirmButton = {}, dismissButton = { TextButton(onClick=onDismiss){Text("Cancel")} }
    )
}

@Composable
private fun RiderCancelReasonDialog(onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    val reasons = listOf("Motorcycle/vehicle problem", "Emergency", "Heavy traffic / road blocked", "Store delay is too long", "Unsafe or inaccessible route", "Wrong pickup information", "Other")
    var selected by remember { mutableStateOf(reasons.first()) }
    var other by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Why are you cancelling?") },
        text = { Column(verticalArrangement=Arrangement.spacedBy(5.dp)) { Text("Cancelling an accepted job lowers your acceptance rate.",color=AyooMuted,fontSize=12.sp); reasons.forEach { reason -> Surface(modifier=Modifier.fillMaxWidth().clickable{selected=reason},shape=RoundedCornerShape(8.dp),color=if(selected==reason)AyooPinkSoft else Color.Transparent){Text((if(selected==reason)"✓ " else "")+reason,modifier=Modifier.padding(10.dp),fontWeight=if(selected==reason)FontWeight.Bold else FontWeight.Normal)} }; if(selected=="Other")OutlinedTextField(other,{other=it.take(180)},label={Text("Reason")},modifier=Modifier.fillMaxWidth()) } },
        confirmButton={Button(onClick={val r=if(selected=="Other")other.trim() else selected;if(r.isNotBlank())onConfirm(r)},colors=ButtonDefaults.buttonColors(containerColor=MaterialTheme.colorScheme.error)){Text("Cancel delivery")}},
        dismissButton={TextButton(onClick=onDismiss){Text("Keep delivery")}}
    )
}

private fun startDirectCall(context: android.content.Context, phone: String) {
    if (phone.isBlank()) return
    val intent = Intent(Intent.ACTION_CALL, Uri.parse("tel:${Uri.encode(phone)}"))
    runCatching { context.startActivity(intent) }.onFailure { dialPhoneWithSim(context, phone) }
}

private fun dialPhoneWithSim(context: android.content.Context, phone: String) {
    if (phone.isBlank()) return
    val intent = Intent(Intent.ACTION_DIAL, Uri.parse("tel:${Uri.encode(phone)}"))
    runCatching { context.startActivity(intent) }
}

private fun openGoogleMapsNavigation(
    context: android.content.Context,
    latitude: Double?,
    longitude: Double?,
    address: String
): Boolean {
    val destination = if (latitude != null && longitude != null) "$latitude,$longitude" else Uri.encode(address)
    val intent = Intent(Intent.ACTION_VIEW, Uri.parse("google.navigation:q=$destination&mode=d")).apply {
        setPackage("com.google.android.apps.maps")
    }
    return runCatching { context.startActivity(intent); true }.getOrDefault(false)
}

private fun openWazeNavigation(
    context: android.content.Context,
    latitude: Double?,
    longitude: Double?,
    address: String
): Boolean {
    val uri = if (latitude != null && longitude != null) {
        Uri.parse("https://waze.com/ul?ll=$latitude,$longitude&navigate=yes")
    } else {
        Uri.parse("https://waze.com/ul?q=${Uri.encode(address)}&navigate=yes")
    }
    val intent = Intent(Intent.ACTION_VIEW, uri).apply { setPackage("com.waze") }
    return runCatching { context.startActivity(intent); true }.getOrDefault(false)
}

private fun peso(value: Double): String = "₱" + String.format(Locale.US, "%,.2f", value)

private fun openMap(context: android.content.Context, address: String) {
    if (address.isBlank()) return
    val encoded = URLEncoder.encode(address, StandardCharsets.UTF_8.name())
    val intent = Intent(Intent.ACTION_VIEW, Uri.parse("https://www.google.com/maps/search/?api=1&query=$encoded"))
    context.startActivity(intent)
}

private fun openMapPoint(context: android.content.Context, latitude: Double, longitude: Double, label: String) {
    val encodedLabel = Uri.encode(label.ifBlank { "AYOO location" })
    val intent = Intent(Intent.ACTION_VIEW, Uri.parse("geo:$latitude,$longitude?q=$latitude,$longitude($encodedLabel)"))
    runCatching { context.startActivity(intent) }.onFailure { openMap(context, label) }
}
