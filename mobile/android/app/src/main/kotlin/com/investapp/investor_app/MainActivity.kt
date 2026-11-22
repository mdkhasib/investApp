package com.investapp.investor_app

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // The website writes the server address into the APK it serves; Dart reads it from this file.
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "investor/apk").setMethodCallHandler { call, result ->
            if (call.method == "apkPath") {
                result.success(applicationInfo.sourceDir)
            } else {
                result.notImplemented()
            }
        }
    }
}
