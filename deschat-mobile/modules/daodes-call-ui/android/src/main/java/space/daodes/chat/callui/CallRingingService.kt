package space.daodes.chat.callui

import android.app.Service
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.Handler
import android.os.IBinder
import android.os.Looper

class CallRingingService : Service() {
  private val handler = Handler(Looper.getMainLooper())
  private val stopRunnable = Runnable { stopSelf() }

  override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
    val callId = intent?.getStringExtra(CallUiNotifications.EXTRA_CALL_ID).orEmpty()
    val chatId = intent?.getStringExtra(CallUiNotifications.EXTRA_CHAT_ID).orEmpty()
    val callType = intent?.getStringExtra(CallUiNotifications.EXTRA_CALL_TYPE) ?: "audio"
    val callerName = intent?.getStringExtra(CallUiNotifications.EXTRA_CALLER_NAME) ?: "Контакт DESChat"
    if (callId.isBlank() || chatId.isBlank()) {
      stopSelf(startId)
      return START_NOT_STICKY
    }

    val notification = CallUiNotifications.buildIncomingCallNotification(this, callId, chatId, callType, callerName)
    try {
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        startForeground(
          CallUiNotifications.notificationId(callId),
          notification,
          ServiceInfo.FOREGROUND_SERVICE_TYPE_MEDIA_PLAYBACK
        )
      } else {
        startForeground(CallUiNotifications.notificationId(callId), notification)
      }
      CallUiNotifications.startRingtone(this)
    } catch (_: Exception) {
      CallUiNotifications.showFallbackIncomingCall(this, callId, chatId, callType, callerName)
      stopSelf(startId)
      return START_NOT_STICKY
    }

    handler.removeCallbacks(stopRunnable)
    handler.postDelayed(stopRunnable, 65_000L)
    return START_NOT_STICKY
  }

  override fun onDestroy() {
    handler.removeCallbacks(stopRunnable)
    CallUiNotifications.stopRingtone()
    CallUiNotifications.stopRingback()
    super.onDestroy()
  }

  override fun onBind(intent: Intent?): IBinder? = null
}
