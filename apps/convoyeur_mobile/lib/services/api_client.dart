import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import '../config.dart';

class ApiException implements Exception {
  ApiException(this.status, this.code, this.message, [this.data = const {}]);

  final int status;
  final String code;
  final String message;
  final Map<String, dynamic> data;

  bool get reseau => status == 0;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({String? baseUrl}) : baseUrl = baseUrl ?? AppConfig.apiBase;

  final String baseUrl;
  String? jeton;

  Map<String, String> get _headers => {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        if (jeton != null) 'Authorization': 'Bearer $jeton',
      };

  Future<Map<String, dynamic>> _send(String method, String path,
      {Object? body, Map<String, String>? query, Duration timeout = const Duration(seconds: 20)}) async {
    final uri = Uri.parse('$baseUrl/$path').replace(queryParameters: query);
    try {
      final http.Response res;
      if (method == 'GET') {
        res = await http.get(uri, headers: _headers).timeout(timeout);
      } else {
        res = await http
            .post(uri, headers: _headers, body: body == null ? null : jsonEncode(body))
            .timeout(timeout);
      }
      return _decode(res);
    } on SocketException {
      throw ApiException(0, 'reseau', 'Pas de réseau : vérifiez la connexion internet.');
    } on TimeoutException {
      throw ApiException(0, 'reseau', 'Le serveur ne répond pas : réessayez.');
    } on http.ClientException {
      throw ApiException(0, 'reseau', 'Connexion au serveur impossible.');
    }
  }

  Map<String, dynamic> _decode(http.Response res) {
    Map<String, dynamic> body;
    try {
      body = res.body.isEmpty ? <String, dynamic>{} : Map<String, dynamic>.from(jsonDecode(res.body) as Map);
    } catch (_) {
      throw ApiException(res.statusCode, 'format', 'Réponse inattendue du serveur (HTTP ${res.statusCode}).');
    }
    if (res.statusCode >= 400 || body['ok'] == false) {
      throw ApiException(
        res.statusCode,
        '${body['code'] ?? 'erreur'}',
        '${body['message'] ?? 'Erreur HTTP ${res.statusCode}'}',
        body,
      );
    }
    return body;
  }

  Future<Map<String, dynamic>> declarer(String deviceId) =>
      _send('POST', 'declarer', body: {'device_id': deviceId});

  Future<Map<String, dynamic>> login(String telephone, String motDePasse, String deviceId) =>
      _send('POST', 'login', body: {'telephone': telephone, 'mot_de_passe': motDePasse, 'device_id': deviceId});

  Future<Map<String, dynamic>> changerMotDePasse(String ancien, String nouveau, String confirmation) =>
      _send('POST', 'mot-de-passe', body: {'ancien': ancien, 'nouveau': nouveau, 'confirmation': confirmation});

  Future<Map<String, dynamic>> refresh() => _send('POST', 'refresh');

  Future<Map<String, dynamic>> deconnexion() => _send('POST', 'deconnexion');

  Future<Map<String, dynamic>> statut() => _send('GET', 'statut');

  Future<Map<String, dynamic>> departs() => _send('GET', 'departs');

  Future<Map<String, dynamic>> chargerDepart(String codeProgr) =>
      _send('POST', 'depart/${Uri.encodeComponent(codeProgr)}', timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> envoyerVentes(List<Map<String, dynamic>> ventes) =>
      _send('POST', 'ventes', body: {'ventes': ventes}, timeout: const Duration(seconds: 60));

  Future<Map<String, dynamic>> recapArret(int idChargement) =>
      _send('GET', 'arret/recap', query: {'id_chargement': '$idChargement'});

  Future<Map<String, dynamic>> arret(int idChargement, int nonSynchronises) =>
      _send('POST', 'arret', body: {'id_chargement': idChargement, 'non_synchronises': nonSynchronises});
}
