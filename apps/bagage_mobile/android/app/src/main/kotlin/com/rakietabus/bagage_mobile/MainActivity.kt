package com.rakietabus.bagage_mobile

import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.view.WindowManager
import androidx.core.content.FileProvider
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.File

class MainActivity : FlutterActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "rakieta.bagage/appareil")
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "androidId" -> result.success(
                        Settings.Secure.getString(contentResolver, Settings.Secure.ANDROID_ID)
                    )
                    "installerApk" -> installerApk(call.argument<String>("chemin"), result)
                    else -> result.notImplemented()
                }
            }
    }

    private fun installerApk(chemin: String?, result: MethodChannel.Result) {
        if (chemin.isNullOrBlank()) {
            result.error("fichier", "Fichier de mise à jour introuvable.", null)
            return
        }
        val fichier = File(chemin)
        if (!fichier.isFile) {
            result.error("fichier", "Fichier de mise à jour introuvable.", null)
            return
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && !packageManager.canRequestPackageInstalls()) {
            try {
                startActivity(
                    Intent(
                        Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                        Uri.parse("package:$packageName")
                    )
                )
            } catch (_: Exception) {
            }
            result.error(
                "permission",
                "Autorisez l'installation d'applications pour Rakieta Bagage, puis relancez la mise à jour.",
                null
            )
            return
        }
        try {
            val uri = FileProvider.getUriForFile(this, "$packageName.fileprovider", fichier)
            val intent = Intent(Intent.ACTION_VIEW).apply {
                setDataAndType(uri, "application/vnd.android.package-archive")
                addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            }
            startActivity(intent)
            result.success(true)
        } catch (e: Exception) {
            result.error("install", e.message ?: "Installation impossible.", null)
        }
    }
}
