import 'dart:convert';
import 'dart:math';

import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

class SecureStore {
  static const _s = FlutterSecureStorage(aOptions: AndroidOptions(encryptedSharedPreferences: true));

  static const _appareil = MethodChannel('rakieta.convoyeur/appareil');

  /// Identifiant stable : l'ANDROID_ID survit à une désinstallation.
  /// Repli sur un UUID local si l'identifiant système est absent.
  Future<String> deviceId() async {
    final systeme = await _androidId();
    if (systeme != null) {
      final id = 'cv-aid-$systeme';
      await _s.write(key: 'device_id', value: id);
      return id;
    }
    var id = await _s.read(key: 'device_id');
    if (id == null || id.isEmpty) {
      id = 'cv-${const Uuid().v4()}';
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

  /// Clé SQLCipher : perdue avec le stockage sécurisé, la base locale devient illisible.
  Future<String> cleBase() async {
    var k = await _s.read(key: 'db_key');
    if (k == null || k.isEmpty) {
      final r = Random.secure();
      k = base64Url.encode(List<int>.generate(32, (_) => r.nextInt(256)));
      await _s.write(key: 'db_key', value: k);
    }
    return k;
  }

  Future<String?> jeton() => _s.read(key: 'jeton');

  Future<void> enregistrerSession(String jeton, Map<String, dynamic> profil) async {
    await _s.write(key: 'jeton', value: jeton);
    await _s.write(key: 'profil', value: jsonEncode(profil));
  }

  Future<void> majJeton(String jeton) => _s.write(key: 'jeton', value: jeton);

  Future<Map<String, dynamic>?> profil() async {
    final p = await _s.read(key: 'profil');
    return p == null ? null : Map<String, dynamic>.from(jsonDecode(p) as Map);
  }

  Future<void> majProfil(Map<String, dynamic> profil) => _s.write(key: 'profil', value: jsonEncode(profil));

  Future<void> effacerSession() async {
    await _s.delete(key: 'jeton');
    await _s.delete(key: 'profil');
  }

  Future<Map<String, dynamic>?> imprimante() async {
    final brut = await _s.read(key: 'imprimante');
    if (brut == null || brut.isEmpty) return null;
    return Map<String, dynamic>.from(jsonDecode(brut) as Map);
  }

  Future<void> enregistrerImprimante(Map<String, dynamic> choix) =>
      _s.write(key: 'imprimante', value: jsonEncode(choix));
}
