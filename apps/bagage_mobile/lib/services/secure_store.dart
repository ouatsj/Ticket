import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

class SecureStore {
  SecureStore({FlutterSecureStorage? storage})
      : _s = storage ?? const FlutterSecureStorage(aOptions: AndroidOptions(encryptedSharedPreferences: true));

  final FlutterSecureStorage _s;

  static const _appareil = MethodChannel('rakieta.bagage/appareil');

  /// Identifiant stable : l'ANDROID_ID survit à une désinstallation.
  /// Préfixe `bg-` pour ne pas confondre avec un terminal convoyeur.
  Future<String> deviceId() async {
    final systeme = await _androidId();
    if (systeme != null) {
      final id = 'bg-aid-$systeme';
      await _s.write(key: 'device_id', value: id);
      return id;
    }
    var id = await _s.read(key: 'device_id');
    if (id == null || id.isEmpty) {
      id = 'bg-${const Uuid().v4()}';
      await _s.write(key: 'device_id', value: id);
    }
    return id;
  }

  Future<String?> _androidId() async {
    try {
      final brut = await _appareil.invokeMethod<String>('androidId');
      final id = (brut ?? '').trim().toLowerCase();
      if (id.isEmpty || id == '9774d56d682e549c' || id == 'unknown') return null;
      return id;
    } catch (_) {
      return null;
    }
  }

  Future<String?> jeton() => _s.read(key: 'jeton');

  Future<void> enregistrerSession(String jeton, Map<String, dynamic> profil) async {
    await _s.write(key: 'jeton', value: jeton);
    await _s.write(key: 'profil', value: jsonEncode(profil));
  }

  Future<Map<String, dynamic>?> profil() async {
    final p = await _s.read(key: 'profil');
    return p == null ? null : Map<String, dynamic>.from(jsonDecode(p) as Map);
  }

  Future<void> effacerSession() async {
    await _s.delete(key: 'jeton');
    await _s.delete(key: 'profil');
  }
}
