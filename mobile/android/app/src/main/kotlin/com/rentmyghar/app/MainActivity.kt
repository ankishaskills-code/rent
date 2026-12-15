package com.rentmyghar.app

import android.os.Process
import android.provider.Settings
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import kotlin.concurrent.thread

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // Lets the login screen copy this app's own recent log lines (Android only shows an app its own log),
        // so a failed phone login can be reported with Firebase's real reason.
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "rentmyghar/diagnostics").setMethodCallHandler { call, result ->
            if (call.method != "recentLog") return@setMethodCallHandler result.notImplemented()
            thread {
                val text = try {
                    val p = ProcessBuilder("logcat", "-d", "-v", "time", "-t", "3000", "--pid=${Process.myPid()}")
                        .redirectErrorStream(true).start()
                    p.inputStream.bufferedReader().readText().also { p.waitFor() }
                } catch (e: Exception) {
                    "Could not read the log: $e"
                }
                runOnUiThread { result.success(text) }
            }
        }
    
        // Android ID: stays the same when a new SIM is put in, so free listings are counted per phone.
        // (Not the IMEI — apps can't read that.) The server only stores a keyed hash of it.
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "rentmyghar/device").setMethodCallHandler { call, result ->
            if (call.method != "androidId") return@setMethodCallHandler result.notImplemented()
            result.success(try { Settings.Secure.getString(contentResolver, Settings.Secure.ANDROID_ID) } catch (e: Exception) { null })
        }
    }
}
