package space.daodes.chat.callui

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.net.Uri

class CallActionReceiver : BroadcastReceiver() {
  override fun onReceive(context: Context, intent: Intent) {
    val callId = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_ID).orEmpty()
    val chatId = intent.getStringExtra(CallUiNotifications.EXTRA_CHAT_ID).orEmpty()
    val callType = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_TYPE) ?: "audio"
    if (callId.isBlank() || chatId.isBlank()) return

    CallUiNotifications.stopRingtone()
    CallUiNotifications.dismissIncomingCall(context, callId)

    val action = if (intent.action == CallUiNotifications.ACTION_ANSWER) "answer" else "reject"
    val deepLink = Uri.Builder()
      .scheme("daodeschat")
      .authority("call")
      .appendQueryParameter("action", action)
      .appendQueryParameter("call_id", callId)
      .appendQueryParameter("chat_id", chatId)
      .appendQueryParameter("call_type", callType)
      .build()

    val launch = context.packageManager.getLaunchIntentForPackage(context.packageName) ?: return
    launch.action = Intent.ACTION_VIEW
    launch.data = deepLink
    launch.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP)
    context.startActivity(launch)
  }
}
