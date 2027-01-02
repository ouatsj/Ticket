import 'dart:convert';

import 'package:intl/intl.dart';
import 'package:path/path.dart' as p;
import 'package:sqflite_sqlcipher/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../models.dart';

/// Base SQLCipher du terminal : départ chargé et ventes en attente d'envoi.
class LocalDb {
  Database? _db;

  Future<void> ouvrir(String cle) async {
    if (_db != null) return;
    final dir = await getDatabasesPath();
    _db = await openDatabase(
      p.join(dir, 'convoyeur.db'),
      password: cle,
      version: 1,
      onCreate: (db, _) async {
        await db.execute('''
          CREATE TABLE chargements (
            id_chargement INTEGER PRIMARY KEY,
            code_progr TEXT NOT NULL,
            paquet TEXT NOT NULL,
            charge_le TEXT NOT NULL,
            statut TEXT NOT NULL DEFAULT 'ouvert',
            id_arret INTEGER
          )''');
        await db.execute('''
          CREATE TABLE ventes (
            uuid TEXT PRIMARY KEY,
            numero TEXT NOT NULL UNIQUE,
            id_chargement INTEGER NOT NULL,
            destination TEXT NOT NULL,
            libelle TEXT NOT NULL,
            type TEXT NOT NULL,
            prix REAL NOT NULL,
            vendu_le TEXT NOT NULL,
            reimpressions INTEGER NOT NULL DEFAULT 0,
            synchro INTEGER NOT NULL DEFAULT 0,
            motif TEXT
          )''');
        await db.execute('CREATE INDEX idx_ventes_ch ON ventes (id_chargement, synchro)');
        await db.execute('CREATE TABLE compteurs (jour TEXT PRIMARY KEY, dernier INTEGER NOT NULL)');
      },
    );
  }

  Database get db => _db!;

  Future<Chargement?> chargementOuvert() async {
    final rows = await db.query('chargements', where: "statut = 'ouvert'", orderBy: 'id_chargement DESC', limit: 1);
    return rows.isEmpty ? null : Chargement.fromRow(rows.first);
  }

  Future<void> enregistrerChargement(Map<String, dynamic> paquet) async {
    await db.transaction((tx) async {
      await tx.update('chargements', {'statut': 'arrete'}, where: "statut = 'ouvert'");
      await tx.insert(
        'chargements',
        {
          'id_chargement': paquet['id_chargement'],
          'code_progr': paquet['code_progr'],
          'paquet': jsonEncode(paquet),
          'charge_le': DateTime.now().toIso8601String(),
          'statut': 'ouvert',
        },
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
    });
  }

  Future<void> cloreChargement(int idChargement, int? idArret) => db.update(
        'chargements',
        {'statut': 'arrete', 'id_arret': idArret},
        where: 'id_chargement = ?',
        whereArgs: [idChargement],
      );

  /// Numéro M + AAMMJJ + code terminal + compteur du jour, enregistré dans la même transaction que la vente.
  Future<Vente> vendre(Chargement ch, Destination d, String codeTerminal) async {
    final now = DateTime.now();
    final jour = DateFormat('yyMMdd').format(now);
    late Vente v;
    await db.transaction((tx) async {
      final rows = await tx.query('compteurs', where: 'jour = ?', whereArgs: [jour]);
      final n = (rows.isEmpty ? 0 : rows.first['dernier'] as int) + 1;
      if (n > 9999) {
        throw StateError('Compteur journalier épuisé (9999 tickets).');
      }
      await tx.insert('compteurs', {'jour': jour, 'dernier': n}, conflictAlgorithm: ConflictAlgorithm.replace);
      v = Vente(
        uuid: const Uuid().v4(),
        numero: 'M$jour$codeTerminal${n.toString().padLeft(4, '0')}',
        idChargement: ch.idChargement,
        destination: d.valeur,
        libelle: d.libelle,
        type: d.type,
        prix: d.prix,
        venduLe: now,
      );
      await tx.insert('ventes', v.toRow());
    });
    return v;
  }

  Future<List<Vente>> ventes(int idChargement) async {
    final rows = await db.query('ventes', where: 'id_chargement = ?', whereArgs: [idChargement], orderBy: 'vendu_le, numero');
    return rows.map(Vente.fromRow).toList();
  }

  Future<Vente?> derniereVente(int idChargement) async {
    final rows = await db.query('ventes',
        where: 'id_chargement = ?', whereArgs: [idChargement], orderBy: 'vendu_le DESC, numero DESC', limit: 1);
    return rows.isEmpty ? null : Vente.fromRow(rows.first);
  }

  Future<void> noterReimpression(String uuid) =>
      db.rawUpdate('UPDATE ventes SET reimpressions = reimpressions + 1 WHERE uuid = ?', [uuid]);

  Future<List<Vente>> aEnvoyer(int idChargement) async {
    final rows = await db.query('ventes',
        where: 'id_chargement = ? AND synchro = 0', whereArgs: [idChargement], orderBy: 'vendu_le, numero');
    return rows.map(Vente.fromRow).toList();
  }

  Future<int> nbAEnvoyer(int idChargement) async {
    final r = await db.rawQuery('SELECT COUNT(*) AS n FROM ventes WHERE id_chargement = ? AND synchro = 0', [idChargement]);
    return (r.first['n'] as int?) ?? 0;
  }

  Future<void> marquer(String uuid, int synchro, String? motif) =>
      db.update('ventes', {'synchro': synchro, 'motif': motif}, where: 'uuid = ?', whereArgs: [uuid]);

  /// Ventes encore à envoyer, tous départs confondus (départs précédents compris).
  Future<List<int>> chargementsAvecVentesEnAttente() async {
    final r = await db.rawQuery('SELECT DISTINCT id_chargement FROM ventes WHERE synchro = 0');
    return r.map((e) => e['id_chargement'] as int).toList();
  }

  Future<Chargement?> chargement(int idChargement) async {
    final rows = await db.query('chargements', where: 'id_chargement = ?', whereArgs: [idChargement]);
    return rows.isEmpty ? null : Chargement.fromRow(rows.first);
  }
}
