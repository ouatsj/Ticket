import 'dart:convert';
import 'dart:io';

import 'package:crypto/crypto.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:package_info_plus/package_info_plus.dart';
import 'package:path_provider/path_provider.dart';

import '../config.dart';

/// Détecte une version plus récente, télécharge l'APK et ouvre l'installateur Android.
class UpdateService {
  static const _canal = MethodChannel('rakieta.convoyeur/appareil');

  bool _ouvert = false;
  DateTime? _dernierControle;

  Future<void> verifier(BuildContext context, {bool signalerAJour = false, bool forcer = false}) async {
    if (_ouvert) return;
    final maintenant = DateTime.now();
    if (!forcer &&
        !signalerAJour &&
        _dernierControle != null &&
        maintenant.difference(_dernierControle!) < const Duration(minutes: 10)) {
      return;
    }
    _dernierControle = maintenant;

    try {
      final info = await PackageInfo.fromPlatform();
      final actuel = int.tryParse(info.buildNumber) ?? 0;
      final uri = Uri.parse(AppConfig.updateUrl)
          .replace(queryParameters: {'v': '${maintenant.millisecondsSinceEpoch}'});
      final res = await http.get(uri, headers: const {
        'Cache-Control': 'no-cache, no-store, must-revalidate',
        'Pragma': 'no-cache',
        'Accept': 'application/json',
      }).timeout(const Duration(seconds: 12));
      if (res.statusCode != 200) {
        if (signalerAJour && context.mounted) {
          _message(context, 'Impossible de vérifier la mise à jour.');
        }
        return;
      }
      final data = Map<String, dynamic>.from(jsonDecode(res.body) as Map);
      final distant = int.tryParse('${data['versionCode'] ?? 0}') ?? 0;
      final apk = '${data['apkUrl'] ?? ''}';
      if (distant <= actuel || apk.isEmpty) {
        if (signalerAJour && context.mounted) {
          _message(context, 'Application à jour (${info.version}).');
        }
        return;
      }
      if (!context.mounted) return;
      _ouvert = true;
      final installer = await showDialog<bool>(
        context: context,
        barrierDismissible: false,
        builder: (ctx) => AlertDialog(
          title: const Text('Mise à jour disponible'),
          content: Text(
            'Version ${data['versionName']} disponible (installée : ${info.version}).\n\n'
            '${data['notes'] ?? 'Faites votre arrêt de compte avant d\'installer.'}',
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Plus tard')),
            FilledButton(
              style: FilledButton.styleFrom(minimumSize: const Size(140, 44)),
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Installer'),
            ),
          ],
        ),
      );
      if (installer == true && context.mounted) {
        await _telechargerEtInstaller(context, apk, '${data['sha256'] ?? ''}');
      }
    } catch (_) {
      if (signalerAJour && context.mounted) {
        _message(context, 'Vérification impossible (réseau).');
      }
    } finally {
      _ouvert = false;
    }
  }

  Future<void> _telechargerEtInstaller(BuildContext context, String apkUrl, String shaAttendu) async {
    final progression = ValueNotifier<double?>(null);
    showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => AlertDialog(
        title: const Text('Téléchargement'),
        content: ValueListenableBuilder<double?>(
          valueListenable: progression,
          builder: (_, valeur, __) => Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              LinearProgressIndicator(value: valeur),
              const SizedBox(height: 12),
              Text(valeur == null ? 'Connexion au serveur…' : '${(valeur * 100).round()} %'),
            ],
          ),
        ),
      ),
    );

    try {
      final fichier = await _telecharger(apkUrl, progression);
      if (shaAttendu.isNotEmpty) {
        final digest = sha256.convert(await fichier.readAsBytes()).toString();
        if (digest.toLowerCase() != shaAttendu.toLowerCase()) {
          throw Exception('Le fichier téléchargé est incomplet. Réessayez.');
        }
      }
      if (context.mounted) Navigator.of(context, rootNavigator: true).pop();
      await _canal.invokeMethod('installerApk', {'chemin': fichier.path});
    } on PlatformException catch (e) {
      if (context.mounted) {
        Navigator.of(context, rootNavigator: true).pop();
        _message(context, e.message ?? 'Installation impossible.');
      }
    } catch (e) {
      if (context.mounted) {
        Navigator.of(context, rootNavigator: true).pop();
        _message(context, '$e');
      }
    } finally {
      progression.dispose();
    }
  }

  Future<File> _telecharger(String url, ValueNotifier<double?> progression) async {
    final client = http.Client();
    try {
      final reponse = await client.send(http.Request('GET', Uri.parse(url))).timeout(const Duration(minutes: 3));
      if (reponse.statusCode != 200) {
        throw Exception('Téléchargement refusé (${reponse.statusCode}).');
      }
      final dossier = Directory('${(await getTemporaryDirectory()).path}/updates');
      if (!await dossier.exists()) await dossier.create(recursive: true);
      final fichier = File('${dossier.path}/rakieta-convoyeur.apk');
      final sortie = fichier.openWrite();
      final total = reponse.contentLength ?? 0;
      var recu = 0;
      await for (final bloc in reponse.stream) {
        sortie.add(bloc);
        recu += bloc.length;
        if (total > 0) progression.value = recu / total;
      }
      await sortie.close();
      if (recu < 1000) throw Exception('Fichier de mise à jour vide.');
      return fichier;
    } finally {
      client.close();
    }
  }

  void _message(BuildContext context, String texte) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(texte)));
  }
}
