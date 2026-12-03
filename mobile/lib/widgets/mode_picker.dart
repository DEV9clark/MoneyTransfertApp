import 'package:flutter/material.dart';

import '../models/models.dart';
import '../theme/brand.dart';

/// Logo du mode : logo NISI'S pour le retrait en agence, logo officiel de l'opérateur
/// (assets/operators/<code>.png) sinon ; icône générique tant que le fichier n'existe pas.
class ModeLogo extends StatelessWidget {
  final TransferMode mode;
  final double size;
  final bool selected;

  const ModeLogo({super.key, required this.mode, this.size = 40, this.selected = false});

  @override
  Widget build(BuildContext context) {
    final fallback = CircleAvatar(
      radius: size / 2,
      backgroundColor: selected ? Brand.orange : Brand.navy.withAlpha(25),
      child: Icon(modeIcon(mode), color: selected ? Colors.white : Brand.navy, size: size * 0.55),
    );
    final path = mode.provider == 'nisis' ? Brand.logo : 'assets/operators/${mode.code}.png';

    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(size * 0.25),
        border: Border.all(color: selected ? Brand.orange : Colors.black12),
      ),
      clipBehavior: Clip.antiAlias,
      child: Image.asset(
        path,
        fit: BoxFit.contain,
        filterQuality: FilterQuality.medium,
        semanticLabel: mode.label,
        errorBuilder: (_, __, ___) => fallback,
      ),
    );
  }
}

IconData modeIcon(TransferMode m) => switch (m.kind) {
      ModeKind.cashPickup => Icons.storefront,
      ModeKind.mobileMoney => Icons.phone_android,
      ModeKind.card => Icons.credit_card,
    };

String modeHint(TransferMode m) => switch (m.kind) {
      ModeKind.cashPickup => 'Retrait en espèces avec un code reçu par SMS',
      ModeKind.mobileMoney => 'Versé directement sur le compte ${m.label}',
      ModeKind.card => 'Paiement par carte Visa / Mastercard',
    };

/// Liste de modes sous forme de cartes sélectionnables (une seule choisie).
class ModePicker extends StatelessWidget {
  final List<TransferMode> modes;
  final int? selectedId;
  final ValueChanged<TransferMode> onSelected;
  final String Function(TransferMode)? hint;
  /// Mode recommandé (préférence du bénéficiaire) : affiché avec une étiquette.
  final int? recommendedId;

  const ModePicker({
    super.key,
    required this.modes,
    required this.selectedId,
    required this.onSelected,
    this.hint,
    this.recommendedId,
  });

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Column(
      children: modes.map((m) {
        final selected = m.id == selectedId;
        return Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Material(
            color: selected ? Brand.orange.withAlpha(20) : scheme.surface,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(14),
              side: BorderSide(color: selected ? Brand.orange : scheme.outlineVariant, width: selected ? 2 : 1),
            ),
            child: InkWell(
              borderRadius: BorderRadius.circular(14),
              onTap: () => onSelected(m),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                child: Row(
                  children: [
                    ModeLogo(mode: m, size: 40, selected: selected),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Flexible(
                                child: Text(m.label,
                                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                                    overflow: TextOverflow.ellipsis),
                              ),
                              if (m.id == recommendedId) ...[
                                const SizedBox(width: 6),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                  decoration: BoxDecoration(color: Brand.navy, borderRadius: BorderRadius.circular(20)),
                                  child: const Text('Son choix', style: TextStyle(color: Colors.white, fontSize: 11)),
                                ),
                              ],
                            ],
                          ),
                          const SizedBox(height: 2),
                          Text((hint ?? modeHint)(m), style: TextStyle(fontSize: 12, color: scheme.onSurfaceVariant)),
                        ],
                      ),
                    ),
                    Icon(selected ? Icons.radio_button_checked : Icons.radio_button_off,
                        color: selected ? Brand.orange : scheme.outline),
                  ],
                ),
              ),
            ),
          ),
        );
      }).toList(),
    );
  }
}
