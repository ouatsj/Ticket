package com.rakietabus.convoyeur_mobile

import android.Manifest
import android.app.ActivityManager
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.Settings
import android.view.View
import android.view.WindowManager
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.File

class MainActivity : FlutterActivity() {
    private var attentePermissionImprimante: MethodChannel.Result? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        masquerBarres()
        verrouillerSiPossible()
    }

    override fun onWindowFocusChanged(hasFocus: Boolean) {
        super.onWindowFocusChanged(hasFocus)
        if (hasFocus) masquerBarres()
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "rakieta.convoyeur/appareil")
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "androidId" -> result.success(
                        Settings.Secure.getString(contentResolver, Settings.Secure.ANDROID_ID)
                    )
                    "fabricant" -> result.success(Build.MANUFACTURER ?: "")
                    "autoriserImprimante" -> autoriserImprimante(result)
                    "installerApk" -> installerApk(call.argument<String>("chemin"), result)
                    "libererEcran" -> {
                        libererEcran()
                        result.success(true)
                    }
                    "reprendreEcran" -> {
                        verrouillerSiPossible()
                        result.success(true)
                    }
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
                "Autorisez l'installation d'applications pour Rakieta Convoyeur, puis relancez la mise à jour.",
                null
            )
            return
        }
        try {
            // L'épinglage d'écran empêche d'ouvrir l'installateur.
            libererEcran()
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

    private fun masquerBarres() {
        @Suppress("DEPRECATION")
        window.decorView.systemUiVisibility = (
            View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY
                or View.SYSTEM_UI_FLAG_FULLSCREEN
                or View.SYSTEM_UI_FLAG_HIDE_NAVIGATION
                or View.SYSTEM_UI_FLAG_LAYOUT_STABLE
                or View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN
                or View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION
            )
    }

    private fun permissionsImprimante(): Array<String> {
        val liste = mutableListOf(
            Manifest.permission.ACCESS_FINE_LOCATION,
            Manifest.permission.ACCESS_COARSE_LOCATION,
        )
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            liste.add(Manifest.permission.BLUETOOTH_SCAN)
            liste.add(Manifest.permission.BLUETOOTH_CONNECT)
        }
        return liste.toTypedArray()
    }

    private fun autoriserImprimante(result: MethodChannel.Result) {
        libererEcran()
        val manque = permissionsImprimante().filter {
            ContextCompat.checkSelfPermission(this, it) != PackageManager.PERMISSION_GRANTED
        }
        if (manque.isEmpty()) {
            result.success(true)
            return
        }
        attentePermissionImprimante?.success(false)
        attentePermissionImprimante = result
        ActivityCompat.requestPermissions(this, manque.toTypedArray(), DEMANDE_IMPRIMANTE)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode != DEMANDE_IMPRIMANTE) return
        val ok = grantResults.isNotEmpty() && grantResults.all { it == PackageManager.PERMISSION_GRANTED }
        attentePermissionImprimante?.success(ok)
        attentePermissionImprimante = null
    }

    private fun libererEcran() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.LOLLIPOP) return
        try {
            stopLockTask()
        } catch (_: Exception) {
        }
    }

    /** Épinglage d'écran. Sans propriétaire d'appareil, Android demande une confirmation. */
    private fun verrouillerSiPossible() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.LOLLIPOP) return
        val am = getSystemService(ACTIVITY_SERVICE) as ActivityManager
        if (am.lockTaskModeState != ActivityManager.LOCK_TASK_MODE_NONE) return
        try {
            startLockTask()
        } catch (_: Exception) {
        }
    }

    companion object {
        private const val DEMANDE_IMPRIMANTE = 4102
    }
}
