package space.daodes.chat.callui

import android.app.Activity
import android.content.Intent
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.view.Gravity
import android.view.WindowManager
import android.widget.Button
import android.widget.LinearLayout
import android.widget.TextView

class IncomingCallActivity : Activity() {
  private var callId: String = ""
  private var chatId: String = ""
  private var callType: String = "audio"

  override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
      setShowWhenLocked(true)
      setTurnScreenOn(true)
    } else {
      window.addFlags(
        WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED or
          WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON or
          WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON
      )
    }

    callId = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_ID).orEmpty()
    chatId = intent.getStringExtra(CallUiNotifications.EXTRA_CHAT_ID).orEmpty()
    callType = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_TYPE) ?: "audio"

    CallUiNotifications.startRingtone(this)
    render()
  }

  private fun render() {
    val root = LinearLayout(this).apply {
      orientation = LinearLayout.VERTICAL
      gravity = Gravity.CENTER
      setPadding(32, 48, 32, 48)
      setBackgroundColor(Color.rgb(8, 13, 24))
    }

    val title = TextView(this).apply {
      text = if (callType == "video") "Входящий видеозвонок" else "Входящий аудиозвонок"
      textSize = 27f
      setTextColor(Color.WHITE)
      gravity = Gravity.CENTER
    }
    val subtitle = TextView(this).apply {
      text = "Контакт DESChat"
      textSize = 18f
      setTextColor(Color.LTGRAY)
      gravity = Gravity.CENTER
      setPadding(0, 18, 0, 64)
    }
    val actions = LinearLayout(this).apply {
      orientation = LinearLayout.HORIZONTAL
      gravity = Gravity.CENTER
    }
    val reject = Button(this).apply {
      text = "Отклонить"
      setTextColor(Color.WHITE)
      setBackgroundColor(Color.rgb(145, 39, 52))
      setOnClickListener { dispatchAction(CallUiNotifications.ACTION_REJECT) }
    }
    val answer = Button(this).apply {
      text = "Принять"
      setTextColor(Color.WHITE)
      setBackgroundColor(Color.rgb(35, 112, 82))
      setOnClickListener { dispatchAction(CallUiNotifications.ACTION_ANSWER) }
    }
    actions.addView(reject, LinearLayout.LayoutParams(0, -2, 1f).apply { marginEnd = 12 })
    actions.addView(answer, LinearLayout.LayoutParams(0, -2, 1f).apply { marginStart = 12 })
    root.addView(title)
    root.addView(subtitle)
    root.addView(actions)
    setContentView(root)
  }

  private fun dispatchAction(action: String) {
    val broadcast = Intent(this, CallActionReceiver::class.java).apply {
      this.action = action
      putExtra(CallUiNotifications.EXTRA_CALL_ID, callId)
      putExtra(CallUiNotifications.EXTRA_CHAT_ID, chatId)
      putExtra(CallUiNotifications.EXTRA_CALL_TYPE, callType)
    }
    sendBroadcast(broadcast)
    finish()
  }

  override fun onNewIntent(intent: Intent) {
    super.onNewIntent(intent)
    setIntent(intent)
  }
}
