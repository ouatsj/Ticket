import 'package:flutter/material.dart';

class TypesBagage extends StatelessWidget {
  const TypesBagage({
    super.key,
    required this.types,
    required this.choisis,
    required this.onChanged,
  });

  final List<String> types;
  final Set<String> choisis;
  final VoidCallback onChanged;

  static const libelles = {
    'Colis': 'Colis',
    'Carton': 'Carton',
    'Sac': 'Sac',
    'Moto': 'Moto',
    'Velo': 'Vélo',
    'Demenagement': 'Déménagement',
  };

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 8,
      runSpacing: 4,
      children: [
        for (final t in types)
          FilterChip(
            label: Text(libelles[t] ?? t),
            selected: choisis.contains(t),
            onSelected: (v) {
              if (v) {
                choisis.add(t);
              } else {
                choisis.remove(t);
              }
              onChanged();
            },
          ),
      ],
    );
  }
}
