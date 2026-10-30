package com.jcdevstudio.ayoovendorapp.core.notification

import android.content.Context
import android.media.AudioAttributes
import android.media.MediaPlayer
import android.net.Uri
import com.jcdevstudio.ayoovendorapp.R

object VendorNotificationSound {
    private const val PREFS = "ayoo_vendor_notification_sound"
    private const val KEY_ENABLED = "enabled"
    private const val KEY_MODE = "mode"
    private const val KEY_CUSTOM_URI = "custom_uri"
    private const val KEY_CUSTOM_NAME = "custom_name"
    const val MODE_DEFAULT = "default"
    const val MODE_CUSTOM = "custom"

    private fun preferences(context: Context) =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

    fun isEnabled(context: Context): Boolean = preferences(context).getBoolean(KEY_ENABLED, true)

    fun mode(context: Context): String =
        preferences(context).getString(KEY_MODE, MODE_DEFAULT)
            ?.takeIf { it == MODE_CUSTOM } ?: MODE_DEFAULT

    fun customName(context: Context): String =
        preferences(context).getString(KEY_CUSTOM_NAME, "").orEmpty()

    fun setEnabled(context: Context, enabled: Boolean) {
        preferences(context).edit().putBoolean(KEY_ENABLED, enabled).apply()
    }

    fun useDefault(context: Context) {
        preferences(context).edit().putString(KEY_MODE, MODE_DEFAULT).apply()
    }

    fun useCustom(context: Context, uri: Uri, displayName: String) {
        preferences(context).edit()
            .putString(KEY_MODE, MODE_CUSTOM)
            .putString(KEY_CUSTOM_URI, uri.toString())
            .putString(KEY_CUSTOM_NAME, displayName)
            .putBoolean(KEY_ENABLED, true)
            .apply()
    }

    fun hasCustomSound(context: Context): Boolean =
        !preferences(context).getString(KEY_CUSTOM_URI, null).isNullOrBlank()

    fun selectCustom(context: Context): Boolean {
        if (!hasCustomSound(context)) return false
        preferences(context).edit().putString(KEY_MODE, MODE_CUSTOM).apply()
        return true
    }

    fun play(context: Context, forcePreview: Boolean = false) {
        if (!forcePreview && !isEnabled(context)) return
        val appContext = context.applicationContext
        if (mode(appContext) == MODE_CUSTOM && playCustom(appContext)) return
        playDefault(appContext)
    }

    private fun playDefault(context: Context) {
        try {
            MediaPlayer.create(context, R.raw.ayoo_notification)?.apply {
                setOnCompletionListener { completed -> completed.release() }
                setOnErrorListener { player, _, _ -> player.release(); true }
                start()
            }
        } catch (_: Exception) {
            // A notification must never interrupt order polling.
        }
    }

    private fun playCustom(context: Context): Boolean {
        val value = preferences(context).getString(KEY_CUSTOM_URI, null) ?: return false
        return try {
            MediaPlayer().apply {
                setAudioAttributes(
                    AudioAttributes.Builder()
                        .setUsage(AudioAttributes.USAGE_NOTIFICATION)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                        .build()
                )
                setDataSource(context, Uri.parse(value))
                setOnPreparedListener { it.start() }
                setOnCompletionListener { it.release() }
                setOnErrorListener { player, _, _ -> player.release(); playDefault(context); true }
                prepareAsync()
            }
            true
        } catch (_: Exception) {
            useDefault(context)
            false
        }
    }
}
