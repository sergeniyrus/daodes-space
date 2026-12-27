package space.daodes.chat.callui

import android.content.Context
import android.os.Build
import android.provider.Settings
import android.content.Intent
import android.net.Uri
import androidx.core.app.NotificationManagerCompat
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition

class DaodesCallUiModule : Module() {
  override fun definition() = ModuleDefinition {
    Name("DaodesCallUi")

    Function("ensureCallChannel") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.ensureChannel(context)
      true
    }

    Function("showIncomingCall") { callId: String, chatId: String, callType: String, callerName: String ->
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.showIncomingCall(context, callId, chatId, callType, callerName)
      true
    }

    Function("dismissIncomingCall") { callId: String ->
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.dismissIncomingCall(context, callId)
      true
    }

    Function("startRingtone") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.startRingtone(context)
      true
    }

    Function("stopRingtone") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.stopRingtone()
      true
    }

    Function("startRingback") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.startRingback(context)
      true
    }

    Function("stopRingback") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      CallUiNotifications.stopRingback()
      true
    }

    Function("canUseFullScreenIntent") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      if (Build.VERSION.SDK_INT >= 34) {
        context.getSystemService(Context.NOTIFICATION_SERVICE)
          .let { it as android.app.NotificationManager }
          .canUseFullScreenIntent()
      } else {
        true
      }
    }

    Function("openFullScreenIntentSettings") {
      val context = appContext.reactContext ?: throw IllegalStateException("React context is unavailable")
      if (Build.VERSION.SDK_INT < 34) return@Function true
      val activity = appContext.currentActivity ?: return@Function false
      val intent = Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT).apply {
        data = Uri.parse("package:${context.packageName}")
      }
      activity.startActivity(intent)
      true
    }
  }
}
