import 'package:flutter/material.dart';

import '../models/models.dart';
import '../services/api.dart';
import '../widgets/common.dart';
import '../widgets/mode_picker.dart';

/// « Où voulez-vous recevoir votre argent ? » : mode de réception préféré du client.
/// Proposé après l'inscription (onboarding) et accessible depuis le menu de l'accueil.
/// Quand quelqu'un lui envoie de l'argent, ce mode est choisi par défaut.
class PayoutPreferenceScreen extends StatefulWidget {
  /// Après l'inscription : bouton « Plus tard » et retour à l'accueil à la fin.
  final bool onboarding;
  final VoidCallback? onDone;

  const PayoutPreferenceScreen({super.key, this.onboarding = false, this.onDone});

  @override
  State<PayoutPreferenceScreen> createState() => _PayoutPreferenceScreenState();
}

class _PayoutPreferenceScreenState extends State<PayoutPreferenceScreen> {
  final _api = Api.instance;
  final _formKey = GlobalKey<FormState>();
  final _account = TextEditingController();

  List<TransferMode> _modes = [];
  TransferMode? _selected;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _account.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final me = _api.me;
    if (me?.countryId == null) {
      setState(() {
        _loading = false;
        _error = 'Pays inconnu : reconnectez-vous.';
      });
      return;
    }
    try {
      final modes = await _api.modes(me!.countryId!, refresh: true);
      if (!mounted) return;
      setState(() {
        _modes = modes.payout;
        _selected = _modes.where((m) => m.id == me.payoutMode?.id).firstOrNull ?? (_modes.isNotEmpty ? _modes.first : null);
        _account.text = me.payoutAccount ?? me.phone;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _finish() {
    if (widget.onDone != null) {
      widget.onDone!();
    } else {
      Navigator.pop(context, true);
    }
  }

  Future<void> _save() async {
    final mode = _selected;
    if (mode == null) return;
    if (mode.needsAccount && !_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    try {
      await _api.updatePayoutPreference(mode.id, account: mode.needsAccount ? _account.text : null);
      if (!mounted) return;
      showInfo(context, 'Mode de réception enregistré : ${mode.label}');
      _finish();
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final me = _api.me;
    final mode = _selected;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Recevoir mon argent'),
        automaticallyImplyLeading: !widget.onboarding,
        actions: [
          if (widget.onboarding) TextButton(onPressed: _finish, child: const Text('Plus tard')),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(_error!, textAlign: TextAlign.center)))
              : Form(
                  key: _formKey,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      Text('Où voulez-vous recevoir l\'argent qu\'on vous envoie ?',
                          style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 6),
                      const Text(
                        "Ce choix sera proposé automatiquement à ceux qui vous envoient de l'argent. Vous pouvez le changer à tout moment.",
                        style: TextStyle(fontSize: 13),
                      ),
                      const SizedBox(height: 16),
                      if (_modes.isEmpty)
                        const Text('Aucun mode de réception disponible dans votre pays pour le moment.')
                      else
                        ModePicker(modes: _modes, selectedId: mode?.id, onSelected: (m) => setState(() => _selected = m)),
                      if (mode != null && mode.needsAccount) ...[
                        const SizedBox(height: 8),
                        TextFormField(
                          controller: _account,
                          keyboardType: TextInputType.phone,
                          decoration: InputDecoration(
                            labelText: 'Numéro ${mode.label}',
                            prefixText: me?.phoneCode != null ? '+${me!.phoneCode!.replaceAll('+', '')} ' : null,
                            helperText: 'Le numéro de votre compte ${mode.label}',
                          ),
                          validator: (v) {
                            final d = (v ?? '').replaceAll(RegExp(r'\D'), '');
                            return d.length < 7 || d.length > 15 ? 'Numéro invalide' : null;
                          },
                        ),
                      ],
                      const SizedBox(height: 24),
                      PrimaryButton(label: 'Enregistrer', icon: Icons.check, busy: _saving, onPressed: mode == null ? null : _save),
                    ],
                  ),
                ),
    );
  }
}
