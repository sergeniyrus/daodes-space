package space.daodes.chat.callui

import android.app.Activity
import android.content.Intent
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.view.Gravity
import android.view.WindowManager
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import java.lang.ref.WeakReference

class IncomingCallActivity : Activity() {
  companion object {
    private var activeActivity: WeakReference<IncomingCallActivity>? = null

    fun dismiss(callId: String) {
      val activity = activeActivity?.get() ?: return
      if (activity.callId == callId) {
        activity.runOnUiThread {
          if (!activity.isFinishing) activity.finish()
        }
      }
    }
  }

  private val handler = Handler(Looper.getMainLooper())
  private val timeoutRunnable = Runnable { if (!isFinishing) finish() }
  private var callId: String = ""
  private var chatId: String = ""
  private var callType: String = "audio"
  private var callerName: String = "Контакт DESChat"

  override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
      setShowWhenLocked(true)
      setTurnScreenOn(true)
    } else {
      window.addFlags(
        WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED or
          WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON
      )
    }
    window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
    window.statusBarColor = Color.rgb(8, 13, 24)
    window.navigationBarColor = Color.rgb(8, 13, 24)

    callId = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_ID).orEmpty()
    chatId = intent.getStringExtra(CallUiNotifications.EXTRA_CHAT_ID).orEmpty()
    callType = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_TYPE) ?: "audio"
    callerName = intent.getStringExtra(CallUiNotifications.EXTRA_CALLER_NAME)
      ?.takeIf { it.isNotBlank() } ?: "Контакт DESChat"

    activeActivity = WeakReference(this)
    handler.postDelayed(timeoutRunnable, 65_000L)
    CallUiNotifications.startRingtone(this)
    render()
  }

  private fun render() {
    val root = LinearLayout(this).apply {
      orientation = LinearLayout.VERTICAL
      gravity = Gravity.CENTER_HORIZONTAL
      setPadding(dp(28), dp(48), dp(28), dp(40))
      background = GradientDrawable(
        GradientDrawable.Orientation.TOP_BOTTOM,
        intArrayOf(Color.rgb(13, 25, 45), Color.rgb(5, 9, 18))
      )
    }

    val brand = TextView(this).apply {
      text = "DAODES  ·  DESChat"
      textSize = 13f
      letterSpacing = 0.16f
      setTextColor(Color.rgb(130, 157, 193))
      gravity = Gravity.CENTER
    }
    val spacerTop = LinearLayout(this).apply {}
    val avatar = TextView(this).apply {
      text = callerName.trim().firstOrNull()?.uppercase() ?: "D"
      textSize = 52f
      setTextColor(Color.WHITE)
      gravity = Gravity.CENTER
      background = GradientDrawable(
        GradientDrawable.Orientation.TL_BR,
        intArrayOf(Color.rgb(39, 105, 166), Color.rgb(30, 65, 119))
      ).apply { shape = GradientDrawable.OVAL }
      elevation = dp(8).toFloat()
    }
    val name = TextView(this).apply {
      text = callerName
      textSize = 29f
      setTextColor(Color.WHITE)
      gravity = Gravity.CENTER
      setPadding(0, dp(28), 0, dp(8))
      typeface = android.graphics.Typeface.create("sans-serif-medium", android.graphics.Typeface.NORMAL)
    }
    val subtitle = TextView(this).apply {
      text = if (callType == "video") "Входящий видеозвонок" else "Входящий аудиозвонок"
      textSize = 16f
      setTextColor(Color.rgb(166, 185, 210))
      gravity = Gravity.CENTER
    }
    val encrypted = TextView(this).apply {
      text = "Защищённый звонок"
      textSize = 13f
      setTextColor(Color.rgb(112, 137, 171))
      gravity = Gravity.CENTER
      setPadding(0, dp(12), 0, 0)
    }

    val actions = LinearLayout(this).apply {
      orientation = LinearLayout.HORIZONTAL
      gravity = Gravity.CENTER
    }
    val reject = actionButton(R.drawable.ic_call_decline, "Отклонить", Color.rgb(190, 54, 68))
    val answer = actionButton(R.drawable.ic_call_answer, "Ответить", Color.rgb(34, 157, 105))
    actions.addView(reject, LinearLayout.LayoutParams(0, dp(104), 1f))
    actions.addView(answer, LinearLayout.LayoutParams(0, dp(104), 1f))

    root.addView(brand, LinearLayout.LayoutParams(-1, dp(28)))
    root.addView(spacerTop, LinearLayout.LayoutParams(1, 0, 1f))
    root.addView(avatar, LinearLayout.LayoutParams(dp(124), dp(124)))
    root.addView(name, LinearLayout.LayoutParams(-1, -2))
    root.addView(subtitle, LinearLayout.LayoutParams(-1, -2))
    root.addView(encrypted, LinearLayout.LayoutParams(-1, -2))
    root.addView(LinearLayout(this), LinearLayout.LayoutParams(1, 0, 1f))
    root.addView(actions, LinearLayout.LayoutParams(-1, dp(112)))
    setContentView(root)
  }

  private fun actionButton(iconRes: Int, label: String, color: Int): LinearLayout {
    val column = LinearLayout(this).apply {
      orientation = LinearLayout.VERTICAL
      gravity = Gravity.CENTER
    }
    val circle = ImageView(this).apply {
      setImageResource(iconRes)
      setColorFilter(Color.WHITE)
      contentDescription = label
      scaleType = ImageView.ScaleType.CENTER_INSIDE
      setPadding(dp(20), dp(20), dp(20), dp(20))
      background = GradientDrawable().apply {
        shape = GradientDrawable.OVAL
        setColor(color)
      }
      elevation = dp(5).toFloat()
      setOnClickListener {
        dispatchAction(if (label == "Ответить") CallUiNotifications.ACTION_ANSWER else CallUiNotifications.ACTION_REJECT)
      }
    }
    val caption = TextView(this).apply {
      text = label
      textSize = 13f
      setTextColor(Color.rgb(218, 227, 240))
      gravity = Gravity.CENTER
      setPadding(0, dp(10), 0, 0)
    }
    column.addView(circle, LinearLayout.LayoutParams(dp(68), dp(68)))
    column.addView(caption, LinearLayout.LayoutParams(-1, -2))
    return column
  }

  private fun dispatchAction(action: String) {
    CallUiNotifications.stopRingtone()
    val broadcast = Intent(this, CallActionReceiver::class.java).apply {
      this.action = action
      putExtra(CallUiNotifications.EXTRA_CALL_ID, callId)
      putExtra(CallUiNotifications.EXTRA_CHAT_ID, chatId)
      putExtra(CallUiNotifications.EXTRA_CALL_TYPE, callType)
    }
    sendBroadcast(broadcast)
    finish()
  }

  private fun dp(value: Int): Int = (value * resources.displayMetrics.density).toInt()

  override fun onDestroy() {
    handler.removeCallbacks(timeoutRunnable)
    if (activeActivity?.get() === this) activeActivity = null
    super.onDestroy()
  }

  override fun onNewIntent(intent: Intent) {
    super.onNewIntent(intent)
    setIntent(intent)
    callId = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_ID).orEmpty()
    chatId = intent.getStringExtra(CallUiNotifications.EXTRA_CHAT_ID).orEmpty()
    callType = intent.getStringExtra(CallUiNotifications.EXTRA_CALL_TYPE) ?: "audio"
    callerName = intent.getStringExtra(CallUiNotifications.EXTRA_CALLER_NAME)
      ?.takeIf { it.isNotBlank() } ?: "Контакт DESChat"
    activeActivity = WeakReference(this)
    handler.removeCallbacks(timeoutRunnable)
    handler.postDelayed(timeoutRunnable, 65_000L)
    render()
  }
}
