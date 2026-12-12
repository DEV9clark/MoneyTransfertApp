import 'dart:async';

import 'package:flutter/material.dart';

import '../models/models.dart';
import '../services/api.dart';
import '../utils/format.dart';
import '../widgets/common.dart';
import '../widgets/mode_picker.dart';
import 'transfer_screen.dart';

/// Préparation d'un envoi en un seul écran : à qui, comment il reçoit, combien.
class SendScreen extends StatefulWidget {
  const SendScreen({super.key});

  @override
  State<SendScreen> createState() => _SendScreenState();
}

class _SendScreenState extends State<SendScreen> {
  final _api = Api.instance;
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _amount = TextEditingController();
  final _account = TextEditingController();

  // Modes de réception du pays du bénéficiaire (NISI'S Direct, Wave, Orange Money…)
  List<TransferMode> _modes = [];
  TransferMode? _mode;
  bool _loadingModes = false;
  RecipientPreference? _pref;
  Timer? _prefDebounce;

  List<Country> _countries = [];
  List<Beneficiary> _recent = [];
  int? _countryId;

  Quote? _quote;
  String? _quoteError;
  bool _quoting = false;
  Timer? _debounce;

  bool _loading = true;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    _amount.addListener(_onAmountChanged);
    _phone.addListener(_onPhoneChanged);
    _load();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _prefDebounce?.cancel();
    _name.dispose();
    _phone.dispose();
    _amount.dispose();
    _account.dispose();
    super.dispose();
  }

  /// Charge les modes du pays choisi et pré-sélectionne la préférence du bénéficiaire, sinon le premier.
  Future<void> _loadModes() async {
    final countryId = _countryId;
    if (countryId == null) return;
    setState(() => _loadingModes = true);
    try {
      final modes = await _api.modes(countryId);
      if (!mounted || countryId != _countryId) return;
      setState(() {
        _modes = modes.payout;
        _mode = _modes.where((m) => m.id == _pref?.mode?.id).firstOrNull
            ?? _modes.where((m) => m.id == _mode?.id).firstOrNull
            ?? (_modes.isNotEmpty ? _modes.first : null);
      });
      _requote();
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _loadingModes = false);
    }
  }

  void _onCountryChanged(int? id) {
    setState(() {
      _countryId = id;
      _pref = null;
      _modes = [];
      _mode = null;
    });
    _loadModes();
    _onPhoneChanged();
  }

  /// Le bénéficiaire a peut-être un compte NISI'S avec un mode de réception préféré.
  void _onPhoneChanged() {
    _prefDebounce?.cancel();
    final digits = _phone.text.replaceAll(RegExp(r'\D'), '');
    final countryId = _countryId;
    if (digits.length < 7 || countryId == null) {
      if (_pref != null) setState(() => _pref = null);
      return;
    }
    _prefDebounce = Timer(const Duration(milliseconds: 600), () async {
      try {
        final pref = await _api.recipientPreference(countryId, digits);
        if (!mounted || countryId != _countryId) return;
        setState(() {
          _pref = pref;
          final match = _modes.where((m) => m.id == pref.mode?.id).firstOrNull;
          if (match != null) _mode = match;
        });
        _requote();
      } catch (_) {
        // Simple confort : on ignore les erreurs de cette vérification.
      }
    });
  }

  Future<void> _load() async {
    try {
      final results = await Future.wait([_api.countries(), _api.beneficiaries()]);
      if (!mounted) return;
      setState(() {
        // Seuls les pays actifs sont proposés comme destination.
        _countries = (results[0] as List<Country>).where((c) => c.active).toList();
        _recent = (results[1] as List<Beneficiary>)
            .where((b) => _countries.any((c) => c.id == b.countryId))
            .toList();
        final mine = _api.me?.countryId;
        _countryId = _countries.any((c) => c.id == mine) ? mine : (_countries.isNotEmpty ? _countries.first.id : null);
      });
      await _loadModes();
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Country? get _country {
    for (final c in _countries) {
      if (c.id == _countryId) return c;
    }
    return null;
  }

  void _pick(Beneficiary b) {
    final changedCountry = b.countryId != null && b.countryId != _countryId;
    setState(() {
      _name.text = b.name;
      if (b.countryId != null) _countryId = b.countryId;
      if (changedCountry) _modes = [];
    });
    if (changedCountry) _loadModes();
    _phone.text = b.phone; // déclenche la recherche de sa préférence
  }

  /// Le numéro du compte mobile money est celui enregistré par le bénéficiaire (non affiché).
  bool get _usesRecipientNumber =>
      _mode != null && _pref?.mode?.id == _mode!.id && _pref!.usesOtherNumber && _account.text.trim().isEmpty;

  /// Le corridor ou le mode a changé : les frais changent aussi.
  void _requote() {
    final amount = Fmt.parseAmount(_amount.text);
    if (amount != null && amount > 0) _fetchQuote(amount);
  }

  void _onAmountChanged() {
    _debounce?.cancel();
    final amount = Fmt.parseAmount(_amount.text);
    if (amount == null || amount <= 0) {
      setState(() {
        _quote = null;
        _quoteError = null;
      });
      return;
    }
    _debounce = Timer(const Duration(milliseconds: 400), () => _fetchQuote(amount));
  }

  Future<void> _fetchQuote(double amount) async {
    setState(() => _quoting = true);
    try {
      final q = await _api.quote(amount, destinationCountryId: _countryId, payoutModeId: _mode?.id);
      if (!mounted || Fmt.parseAmount(_amount.text) != amount) return;
      setState(() {
        _quote = q;
        _quoteError = null;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _quote = null;
          _quoteError = e.toString();
        });
      }
    } finally {
      if (mounted) setState(() => _quoting = false);
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final amount = Fmt.parseAmount(_amount.text)!;
    final q = _quote;
    if (q == null) {
      await _fetchQuote(amount);
      if (_quote == null) return;
    }
    if (!mounted) return;

    final quote = _quote!;
    final ok = await showModalBottomSheet<bool>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => Padding(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('Vérifiez votre envoi', style: Theme.of(ctx).textTheme.titleLarge),
            const SizedBox(height: 12),
            InfoRow('À', _name.text.trim()),
            InfoRow('Téléphone', '${_country?.dialCode ?? ''} ${_phone.text.trim()}'),
            InfoRow('Pays', _country?.name ?? ''),
            if (_mode != null) InfoRow('Reçoit par', _mode!.label),
            if (_mode?.needsAccount == true)
              InfoRow('Numéro ${_mode!.label}', _usesRecipientNumber
                  ? 'Numéro enregistré par le bénéficiaire'
                  : (_account.text.trim().isNotEmpty ? _account.text.trim() : _phone.text.trim())),
            const Divider(),
            InfoRow('Montant envoyé', Fmt.money(quote.amount, quote.currency)),
            InfoRow('Frais', Fmt.money(quote.fee, quote.currency)),
            InfoRow('Total à payer', Fmt.money(quote.total, quote.currency), strong: true),
            if (quote.withdrawFee > 0)
              InfoRow('Le bénéficiaire reçoit', Fmt.money(quote.receiveAmount, quote.currency)),
            const SizedBox(height: 16),
            PrimaryButton(label: 'Confirmer', icon: Icons.check, onPressed: () => Navigator.pop(ctx, true)),
          ],
        ),
      ),
    );
    if (ok != true || !mounted) return;

    setState(() => _submitting = true);
    try {
      final t = await _api.createTransfer(
        amount: amount,
        destinationCountryId: _countryId!,
        recipientName: _name.text,
        recipientPhone: _phone.text,
        payoutModeId: _mode?.id,
        payoutAccount: _mode?.needsAccount == true ? _account.text : null,
      );
      if (!mounted) return;
      Navigator.pushReplacement(context, MaterialPageRoute(builder: (_) => TransferScreen(uuid: t.uuid, initial: t)));
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Nouvel envoi')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (_recent.isNotEmpty) ...[
                    const Text('Envoyer à nouveau', style: TextStyle(fontWeight: FontWeight.w600)),
                    const SizedBox(height: 8),
                    SizedBox(
                      height: 40,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        itemCount: _recent.length,
                        separatorBuilder: (context, index) => const SizedBox(width: 8),
                        itemBuilder: (_, i) => ActionChip(
                          avatar: const Icon(Icons.person, size: 18),
                          label: Text(_recent[i].name),
                          onPressed: () => _pick(_recent[i]),
                        ),
                      ),
                    ),
                    const SizedBox(height: 20),
                  ],
                  const Text('Bénéficiaire', style: TextStyle(fontWeight: FontWeight.w600)),
                  const SizedBox(height: 8),
                  CountryField(
                    countries: _countries,
                    value: _countryId,
                    label: 'Pays du bénéficiaire',
                    onChanged: _onCountryChanged,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _name,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(
                      labelText: 'Nom complet',
                      helperText: "Comme sur sa pièce d'identité",
                    ),
                    validator: (v) => (v ?? '').trim().length < 2 ? 'Nom requis' : null,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _phone,
                    keyboardType: TextInputType.phone,
                    decoration: InputDecoration(
                      labelText: 'Téléphone',
                      helperText: 'Il sera prévenu par SMS',
                      prefixText: _country != null ? '${_country!.dialCode} ' : null,
                    ),
                    validator: (v) {
                      final d = (v ?? '').replaceAll(RegExp(r'\D'), '');
                      return d.length < 7 || d.length > 15 ? 'Numéro invalide' : null;
                    },
                  ),
                  const SizedBox(height: 24),
                  const Text('Comment reçoit-il l\'argent ?', style: TextStyle(fontWeight: FontWeight.w600)),
                  const SizedBox(height: 8),
                  if (_loadingModes)
                    const LinearProgressIndicator()
                  else if (_modes.isEmpty)
                    const Text('Aucun mode de réception disponible pour ce pays.')
                  else
                    ModePicker(
                      modes: _modes,
                      selectedId: _mode?.id,
                      recommendedId: _pref?.mode?.id,
                      onSelected: (m) {
                        setState(() => _mode = m);
                        _requote();
                      },
                    ),
                  if (_mode?.needsAccount == true) ...[
                    const SizedBox(height: 4),
                    TextFormField(
                      controller: _account,
                      keyboardType: TextInputType.phone,
                      decoration: InputDecoration(
                        labelText: 'Numéro ${_mode!.label} (facultatif)',
                        prefixText: _country != null ? '${_country!.dialCode} ' : null,
                        helperText: _pref?.mode?.id == _mode!.id && _pref!.usesOtherNumber
                            ? 'Vide : le numéro ${_mode!.label} enregistré par le bénéficiaire'
                            : 'Vide : son numéro de téléphone ci-dessus',
                      ),
                      validator: (v) {
                        final d = (v ?? '').replaceAll(RegExp(r'\D'), '');
                        return d.isNotEmpty && (d.length < 7 || d.length > 15) ? 'Numéro invalide' : null;
                      },
                    ),
                  ],
                  const SizedBox(height: 24),
                  const Text('Montant', style: TextStyle(fontWeight: FontWeight.w600)),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _amount,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    style: const TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
                    decoration: InputDecoration(labelText: 'Montant à envoyer', suffixText: _quote?.currency ?? 'XOF'),
                    validator: (v) {
                      final a = Fmt.parseAmount(v ?? '');
                      if (a == null || a <= 0) return 'Montant invalide';
                      return _quoteError;
                    },
                  ),
                  const SizedBox(height: 12),
                  if (_quoting) const LinearProgressIndicator(),
                  if (_quoteError != null)
                    Text(_quoteError!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                  if (_quote != null && !_quoting)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                        child: Column(
                          children: [
                            InfoRow('Frais', Fmt.money(_quote!.fee, _quote!.currency)),
                            InfoRow('Total à payer', Fmt.money(_quote!.total, _quote!.currency), strong: true),
                            if (_quote!.withdrawFee > 0) ...[
                              InfoRow('Frais de retrait', '− ${Fmt.money(_quote!.withdrawFee, _quote!.currency)}'),
                              InfoRow('Le bénéficiaire reçoit', Fmt.money(_quote!.receiveAmount, _quote!.currency)),
                            ],
                          ],
                        ),
                      ),
                    ),
                  const SizedBox(height: 28),
                  PrimaryButton(label: "Préparer l'envoi", onPressed: _submit, busy: _submitting),
                  const SizedBox(height: 12),
                  const Text(
                    "Payez ensuite dans l'application (mobile money, carte) ou en espèces chez un agent. Le bénéficiaire est servi dès votre paiement.",
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 13),
                  ),
                ],
              ),
            ),
    );
  }
}
