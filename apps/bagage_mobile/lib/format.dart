import 'package:intl/intl.dart';

final _fcfa = NumberFormat.decimalPattern('fr_FR');

String fcfa(num n) => '${_fcfa.format(n.round())} F';
