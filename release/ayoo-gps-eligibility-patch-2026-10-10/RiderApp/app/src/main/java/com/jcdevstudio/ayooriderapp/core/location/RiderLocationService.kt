package com.jcdevstudio.ayooriderapp.core.location

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import androidx.core.content.ContextCompat
import com.jcdevstudio.ayooriderapp.core.network.RiderApiClient
import com.jcdevstudio.ayooriderapp.data.session.RiderSessionManager
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch

/** Keeps authenticated Rider GPS uploads alive while Online/Busy. */
class RiderLocationService : Service(), LocationListener {
    private val serviceScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private lateinit var locationManager: LocationManager
    private lateinit var session: RiderSessionManager

    override fun onCreate() {
        super.onCreate()
        session = RiderSessionManager(applicationContext)
        locationManager = getSystemService(Context.LOCATION_SERVICE) as LocationManager
        createChannel()
        val notification = NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.ic_menu_mylocation)
            .setContentTitle("AYOO Rider is online")
            .setContentText("Sharing your live location for delivery eligibility")
            .setOngoing(true)
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .build()
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            startForeground(NOTIFICATION_ID, notification, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION)
        } else {
            startForeground(NOTIFICATION_ID, notification)
        }
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACTION_STOP || !canTrack()) {
            markOfflineAndStop()
            return START_NOT_STICKY
        }
        startUpdates()
        return START_NOT_STICKY
    }

    private fun canTrack(): Boolean {
        val fine = ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
        val enabled = runCatching {
            locationManager.isProviderEnabled(LocationManager.GPS_PROVIDER) ||
                locationManager.isProviderEnabled(LocationManager.NETWORK_PROVIDER)
        }.getOrDefault(false)
        return fine && enabled && !session.token.isNullOrBlank()
    }

    private fun startUpdates() {
        runCatching { locationManager.removeUpdates(this) }
        try {
            if (locationManager.isProviderEnabled(LocationManager.GPS_PROVIDER)) {
                locationManager.requestLocationUpdates(LocationManager.GPS_PROVIDER, 15_000L, 0f, this)
            }
            if (locationManager.isProviderEnabled(LocationManager.NETWORK_PROVIDER)) {
                locationManager.requestLocationUpdates(LocationManager.NETWORK_PROVIDER, 15_000L, 0f, this)
            }
        } catch (_: SecurityException) {
            markOfflineAndStop()
        }
    }

    override fun onLocationChanged(location: Location) {
        val token = session.token ?: return
        serviceScope.launch {
            runCatching { RiderApiClient.updateLocation(token, location.latitude, location.longitude) }
                .onSuccess { result ->
                    session.updateOnlineStatus(result.onlineStatus)
                    if (result.onlineStatus == "offline") stopSelf()
                }
        }
    }

    override fun onProviderDisabled(provider: String) {
        if (!canTrack()) markOfflineAndStop()
    }

    private fun markOfflineAndStop() {
        val token = session.token
        session.updateOnlineStatus("offline")
        if (token.isNullOrBlank()) {
            stopSelf()
        } else {
            serviceScope.launch {
                runCatching { RiderApiClient.setOnlineStatus(token, "offline") }
                stopSelf()
            }
        }
    }

    private fun createChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(CHANNEL_ID, "Rider live location", NotificationManager.IMPORTANCE_LOW)
            channel.description = "Required while an AYOO Rider is online"
            getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
        }
    }

    override fun onDestroy() {
        runCatching { locationManager.removeUpdates(this) }
        serviceScope.cancel()
        super.onDestroy()
    }

    override fun onTaskRemoved(rootIntent: Intent?) {
        markOfflineAndStop()
        super.onTaskRemoved(rootIntent)
    }

    override fun onBind(intent: Intent?): IBinder? = null

    companion object {
        private const val CHANNEL_ID = "ayoo_rider_live_location"
        private const val NOTIFICATION_ID = 2101
        private const val ACTION_STOP = "com.jcdevstudio.ayooriderapp.STOP_LOCATION"

        fun setRunning(context: Context, running: Boolean) {
            val intent = Intent(context, RiderLocationService::class.java)
            if (running) ContextCompat.startForegroundService(context, intent)
            else context.stopService(intent)
        }
    }
}
