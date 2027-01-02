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
  ApiClient({String? baseUrl, http.Client? httpClient})
      : baseUrl = baseUrl ?? AppConfig.apiBase,
        _http = httpClient ?? http.Client();

  final String baseUrl;
  final http.Client _http;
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
        res = await _http.get(uri, headers: _headers).timeout(timeout);
      } else {
        res = await _http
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

  Future<Map<String, dynamic>> login(String username, String motDePasse, String deviceId) =>
      _send('POST', 'login', body: {
        'username': username,
        'mot_de_passe': motDePasse,
        'device_id': deviceId,
      });

  Future<Map<String, dynamic>> gares() => _send('GET', 'gares');

  Future<Map<String, dynamic>> choisirGare(String idengare, int idsousgare) =>
      _send('POST', 'gare', body: {'idengare': idengare, 'idsousgare': idsousgare});

  Future<Map<String, dynamic>> accueil() => _send('GET', 'accueil');

  Future<Map<String, dynamic>> deconnexion() => _send('POST', 'deconnexion');

  Future<Map<String, dynamic>> ticket(String code) => _send('GET', 'ticket', query: {'code': code});

  Future<Map<String, dynamic>> catalogue() => _send('GET', 'catalogue');

  Future<Map<String, dynamic>> quartiers(String ligne) => _send('GET', 'quartiers', query: {'ligne': ligne});

  Future<Map<String, dynamic>> client(String contact) => _send('GET', 'client', query: {'contact': contact});

  Future<Map<String, dynamic>> listes({String genre = ''}) =>
      _send('GET', 'listes', query: genre.isEmpty ? null : {'genre': genre});

  Future<Map<String, dynamic>> recu(String id) => _send('GET', 'recu', query: {'id': id});

  Future<Map<String, dynamic>> facturerTicket(Map<String, dynamic> body) =>
      _send('POST', 'facturer/ticket', body: body, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> facturerNonFacture(Map<String, dynamic> body) =>
      _send('POST', 'facturer/non-facture', body: body, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> facturerEnvoi(Map<String, dynamic> body) =>
      _send('POST', 'facturer/envoi', body: body, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> facturerAutre(Map<String, dynamic> body) =>
      _send('POST', 'facturer/autre', body: body, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> nonEnvoyes() => _send('GET', 'non-envoyes');

  Future<Map<String, dynamic>> envoiRecu(String code, {String ligne = ''}) =>
      _send('GET', 'envoi-recu', query: {'code': code, if (ligne.isNotEmpty) 'ligne': ligne});

  Future<Map<String, dynamic>> programmes(String ligne, String date) =>
      _send('GET', 'programmes', query: {'ligne': ligne, 'date': date});

  Future<Map<String, dynamic>> personnel(String type) => _send('GET', 'personnel', query: {'type': type});

  Future<Map<String, dynamic>> enregistrerEnvoi(Map<String, dynamic> body) =>
      _send('POST', 'envoi', body: body, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> creerBordereau(Map<String, dynamic> body) =>
      _send('POST', 'bordereau', body: body, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> bordereau(String id) => _send('GET', 'bordereau', query: {'id': id});

  Future<Map<String, dynamic>> bordereaux({String debut = '', String fin = ''}) => _send(
        'GET',
        'bordereaux',
        query: (debut.isEmpty || fin.isEmpty) ? null : {'debut': debut, 'fin': fin},
      );

  Future<Map<String, dynamic>> compte() => _send('GET', 'compte');

  Future<Map<String, dynamic>> arreterCompte() =>
      _send('POST', 'arret', body: const {}, timeout: const Duration(seconds: 30));

  Future<Map<String, dynamic>> rapportEpson(String compagnie) =>
      _send('GET', 'rapport-epson', query: {'compagnie': compagnie});
}
