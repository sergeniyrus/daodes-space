package space.daodes.chat.callui

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.MediaPlayer
import android.media.ToneGenerator
import android.media.RingtoneManager
import android.net.Uri
import android.os.Build
import android.os.PowerManager
import android.os.Bundle
import android.provider.Settings
import android.telecom.TelecomManager
import android.app.Person

internal object CallUiNotifications {
  const val CHANNEL_ID = "calls_v2"
  private const val FALLBACK_CHANNEL_ID = "calls_fallback_v1"
  const val ACTION_ANSWER = "space.daodes.chat.callui.ANSWER"
  const val ACTION_REJECT = "space.daodes.chat.callui.REJECT"
  const val EXTRA_CALL_ID = "call_id"
  const val EXTRA_CHAT_ID = "chat_id"
  const val EXTRA_CALL_TYPE = "call_type"
  const val EXTRA_CALLER_NAME = "caller_name"

  private var ringtonePlayer: MediaPlayer? = null
  private var ringbackGenerator: ToneGenerator? = null

  fun notificationId(callId: String): Int = callId.hashCode().and(Int.MAX_VALUE).coerceAtLeast(1)

  fun ensureChannel(context: Context) {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
    val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
    if (manager.getNotificationChannel(CHANNEL_ID) != null) return

    val channel = NotificationChannel(
      CHANNEL_ID,
      "Входящие звонки",
      NotificationManager.IMPORTANCE_HIGH
    ).apply {
      description = "Входящие аудио- и видеозвонки DESChat"
      enableVibration(true)
      vibrationPattern = longArrayOf(0, 300, 150, 300, 150, 500)
      lockscreenVisibility = Notification.VISIBILITY_PUBLIC
      setShowBadge(false)
      setSound(null, null)
    }
    manager.createNotificationChannel(channel)

    if (manager.getNotificationChannel(FALLBACK_CHANNEL_ID) == null) {
      val fallback = NotificationChannel(
        FALLBACK_CHANNEL_ID,
        "Звонки DESChat · резервный звук",
        NotificationManager.IMPORTANCE_HIGH
      ).apply {
        description = "Резервный звуковой сигнал входящего вызова"
        enableVibration(true)
        vibrationPattern = longArrayOf(0, 300, 150, 300, 150, 500)
        lockscreenVisibility = Notification.VISIBILITY_PUBLIC
        val ringtone = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
          ?: Settings.System.DEFAULT_RINGTONE_URI
        setSound(
          ringtone,
          AudioAttributes.Builder()
            .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
            .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
            .build()
        )
      }
      manager.createNotificationChannel(fallback)
    }
  }

  fun showIncomingCall(context: Context, callId: String, chatId: String, callType: String, callerName: String) {
    ensureChannel(context)
    val serviceIntent = Intent(context, CallRingingService::class.java).apply {
      putExtra(EXTRA_CALL_ID, callId)
      putExtra(EXTRA_CHAT_ID, chatId)
      putExtra(EXTRA_CALL_TYPE, callType)
      putExtra(EXTRA_CALLER_NAME, callerName)
    }
    try {
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
        context.startForegroundService(serviceIntent)
      } else {
        context.startService(serviceIntent)
      }
    } catch (_: Exception) {
      val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
      showFallbackIncomingCall(context, callId, chatId, callType, callerName)
    }
  }

  fun showFallbackIncomingCall(context: Context, callId: String, chatId: String, callType: String, callerName: String) {
    ensureChannel(context)
    val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
    manager.notify(
      notificationId(callId),
      buildIncomingCallNotification(context, callId, chatId, callType, callerName, FALLBACK_CHANNEL_ID)
    )
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) startRingtone(context)
  }

  fun buildIncomingCallNotification(
    context: Context,
    callId: String,
    chatId: String,
    callType: String,
    callerName: String = "Контакт DESChat",
    channelId: String = CHANNEL_ID
  ): Notification {
    ensureChannel(context)
    val notificationId = notificationId(callId)

    val activityIntent = Intent(context, IncomingCallActivity::class.java).apply {
      putExtra(EXTRA_CALL_ID, callId)
      putExtra(EXTRA_CHAT_ID, chatId)
      putExtra(EXTRA_CALL_TYPE, callType)
      putExtra(EXTRA_CALLER_NAME, callerName)
      flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP
    }
    val fullScreenIntent = PendingIntent.getActivity(
      context,
      notificationId,
      activityIntent,
      PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
    )

    val answerIntent = actionPendingIntent(context, ACTION_ANSWER, callId, chatId, callType, notificationId + 1)
    val rejectIntent = actionPendingIntent(context, ACTION_REJECT, callId, chatId, callType, notificationId + 2)

    val title = if (callType == "video") "Входящий видеозвонок" else "Входящий аудиозвонок"
    val builder = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
      Notification.Builder(context, channelId)
    } else {
      Notification.Builder(context)
    }.apply {
      setSmallIcon(R.drawable.ic_call_notification)
      setContentTitle(title)
      setContentText("$callerName звонит вам в DESChat")
      setCategory(Notification.CATEGORY_CALL)
      setPriority(Notification.PRIORITY_MAX)
      setVisibility(Notification.VISIBILITY_PUBLIC)
      setOngoing(true)
      setAutoCancel(false)
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) setTimeoutAfter(65_000L)
      setContentIntent(fullScreenIntent)
      setFullScreenIntent(fullScreenIntent, true)
    }

    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
      val caller = Person.Builder().setName(callerName.ifBlank { "Контакт DESChat" }).setImportant(true).build()
      builder.setStyle(Notification.CallStyle.forIncomingCall(caller, rejectIntent, answerIntent))
    } else {
      builder.addAction(android.R.drawable.ic_menu_close_clear_cancel, "Отклонить", rejectIntent)
      builder.addAction(android.R.drawable.sym_action_call, "Принять", answerIntent)
    }

    return builder.build()
  }

  private fun actionPendingIntent(
    context: Context,
    action: String,
    callId: String,
    chatId: String,
    callType: String,
    requestCode: Int
  ): PendingIntent {
    val intent = Intent(context, CallActionReceiver::class.java).apply {
      this.action = action
      putExtra(EXTRA_CALL_ID, callId)
      putExtra(EXTRA_CHAT_ID, chatId)
      putExtra(EXTRA_CALL_TYPE, callType)
    }
    return PendingIntent.getBroadcast(
      context,
      requestCode,
      intent,
      PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
    )
  }

  fun dismissIncomingCall(context: Context, callId: String) {
    stopRingtone()
    stopRingback()
    val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
    manager.cancel(notificationId(callId))
    context.stopService(Intent(context, CallRingingService::class.java))
    IncomingCallActivity.dismiss(callId)
  }

  fun startRingback(context: Context) {
    stopRingback()
    val audioManager = context.getSystemService(Context.AUDIO_SERVICE) as AudioManager
    audioManager.mode = AudioManager.MODE_IN_COMMUNICATION
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
      val earpiece = audioManager.availableCommunicationDevices.firstOrNull {
        it.type == android.media.AudioDeviceInfo.TYPE_BUILTIN_EARPIECE
      }
      if (earpiece != null) audioManager.setCommunicationDevice(earpiece)
    } else {
      @Suppress("DEPRECATION")
      run { audioManager.isSpeakerphoneOn = false }
    }
    val generator = ToneGenerator(AudioManager.STREAM_VOICE_CALL, 65)
    ringbackGenerator = generator
    generator.startTone(ToneGenerator.TONE_SUP_RINGTONE)
  }

  fun stopRingback() {
    val generator = ringbackGenerator ?: return
    ringbackGenerator = null
    try { generator.stopTone() } catch (_: Exception) { }
    try { generator.release() } catch (_: Exception) { }
  }

  fun startRingtone(context: Context) {
    if (ringtonePlayer != null) return
    stopRingtone()
    val uri: Uri = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
      ?: Settings.System.DEFAULT_RINGTONE_URI
    val player = MediaPlayer()
    try {
      player.setWakeMode(context.applicationContext, PowerManager.PARTIAL_WAKE_LOCK)
      player.setAudioAttributes(
        AudioAttributes.Builder()
          .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
          .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
          .build()
      )
      player.isLooping = true
      player.setDataSource(context.applicationContext, uri)
      player.setOnPreparedListener { mediaPlayer ->
        try {
          mediaPlayer.start()
        } catch (_: IllegalStateException) {
          stopRingtone()
        }
      }
      player.setOnErrorListener { _, _, _ ->
        stopRingtone()
        true
      }
      ringtonePlayer = player
      player.prepareAsync()
    } catch (_: Exception) {
      try { player.release() } catch (_: Exception) { }
      ringtonePlayer = null
    }
  }

  fun stopRingtone() {
    val player = ringtonePlayer ?: return
    ringtonePlayer = null
    try {
      if (player.isPlaying) player.stop()
    } catch (_: Exception) { }
    try { player.reset(); player.release() } catch (_: Exception) { }
  }
}
