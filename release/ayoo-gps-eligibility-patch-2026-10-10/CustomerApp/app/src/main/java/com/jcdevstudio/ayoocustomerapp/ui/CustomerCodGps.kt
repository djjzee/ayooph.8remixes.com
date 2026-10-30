package com.jcdevstudio.ayoocustomerapp.ui

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Looper
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.core.content.ContextCompat
import com.jcdevstudio.ayoocustomerapp.core.network.AyooApiClient
import com.jcdevstudio.ayoocustomerapp.core.network.CustomerGpsSnapshot
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import kotlin.coroutines.resume

internal suspend fun resolveCustomerGps(context: Context): CustomerGpsSnapshot? {
    if (ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED && ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_COARSE_LOCATION) != PackageManager.PERMISSION_GRANTED) return null
    val manager = context.getSystemService(Context.LOCATION_SERVICE) as LocationManager
    val providers = listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER).filter { runCatching { manager.isProviderEnabled(it) }.getOrDefault(false) }
    if (providers.isEmpty()) return null
    fun snapshot(location: Location) = CustomerGpsSnapshot(location.latitude, location.longitude, location.time / 1000, location.accuracy)
    val cached = providers.mapNotNull { runCatching { manager.getLastKnownLocation(it) }.getOrNull() }.maxByOrNull { it.time }
    if (cached != null && System.currentTimeMillis() - cached.time <= 60_000) return snapshot(cached)
    return withTimeoutOrNull(15_000) {
        suspendCancellableCoroutine { continuation ->
            val listener = object : LocationListener {
                override fun onLocationChanged(location: Location) {
                    if (continuation.isActive) { manager.removeUpdates(this); continuation.resume(snapshot(location)) }
                }
            }
            continuation.invokeOnCancellation { runCatching { manager.removeUpdates(listener) } }
            try { providers.forEach { manager.requestLocationUpdates(it, 0, 0f, listener, Looper.getMainLooper()) } }
            catch (_: SecurityException) { runCatching { manager.removeUpdates(listener) }; if (continuation.isActive) continuation.resume(null) }
        }
    }
}

internal class CustomerCodState {
    var eligible by mutableStateOf(false)
    var checking by mutableStateOf(false)
    var message by mutableStateOf("")
    var refresh: () -> Unit = {}
}

@Composable
internal fun rememberCustomerCodState(): CustomerCodState {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val state = remember { CustomerCodState() }
    fun refreshGps() {
        state.eligible=false; state.checking=true
        scope.launch {
            try {
                AyooApiClient.customerGps=resolveCustomerGps(context)
                state.eligible=AyooApiClient.checkCodEligibility()
                state.message=""
            } catch (_: Exception) { state.message="" }
            finally { state.checking=false }
        }
    }
    val permissions=rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { result ->
        if(result.values.any { it }) refreshGps() else { state.eligible=false; state.message="" }
    }
    state.refresh={
        if(ContextCompat.checkSelfPermission(context,Manifest.permission.ACCESS_FINE_LOCATION)==PackageManager.PERMISSION_GRANTED || ContextCompat.checkSelfPermission(context,Manifest.permission.ACCESS_COARSE_LOCATION)==PackageManager.PERMISSION_GRANTED) refreshGps()
        else permissions.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION,Manifest.permission.ACCESS_COARSE_LOCATION))
    }
    return state
}

@Composable
internal fun CustomerCodGpsControls(state: CustomerCodState) {
    Column {
        if (state.message.isNotBlank()) Text(state.message)
        OutlinedButton(onClick=state.refresh,enabled=!state.checking,modifier=Modifier.fillMaxWidth()) { Text(if(state.checking) "Checking GPS…" else "Check GPS for COD") }
    }
}
