import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';

import '../models/models.dart';
import '../services/api.dart';
import '../utils/format.dart';
import '../theme/brand.dart';
import '../widgets/common.dart';
import '../widgets/mode_picker.dart';
import 'receipt_screen.dart';

/// Suivi d'un envoi. Tant qu'il n'est pas payé : paiement dans l'app (mobile money, carte)
/// ou code de paiement à montrer à un agent. Ensuite : suivi du retrait / du versement.
class TransferScreen extends StatefulWidget {
  final String uuid;
  final Transfer? initial;

  const TransferScreen({super.key, required this.uuid, this.initial});

  @override
  State<TransferScreen> createState() => _TransferScreenState();
}

class _TransferScreenState extends State<TransferScreen> {
  Transfer? _t;
  String? _error;
  bool _busy = false;
  List<TransferMode> _payinModes = [];
  Timer? _poll;
  int _pollCount = 0;

  @override
  void initState() {
    super.initState();
    _t = widget.initial;
    if (_t == null) _reload();
    _loadPayinModes();
    if (_t?.payinPending == true) _startPolling();
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _reload() async {
    try {
      final t = await Api.instance.transfer(widget.uuid);
      if (!mounted) return;
      final wasPending = _t?.payinPending == true;
      setState(() {
        _t = t;
        _error = null;
      });
      if (wasPending && t.status == TransferStatus.pending) {
        showInfo(context, 'Paiement reçu ! Le bénéficiaire est prévenu.');
      }
      if (!t.payinPending) {
        _poll?.cancel();
      } else if (_poll == null || !_poll!.isActive) {
        _startPolling();
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  /// Moyens de paiement in-app proposés dans MON pays (Wave, Orange Money, carte…).
  Future<void> _loadPayinModes() async {
    final countryId = Api.instance.me?.countryId;
    if (countryId == null) return;
    try {
      final modes = await Api.instance.modes(countryId);
      if (mounted) setState(() => _payinModes = modes.payin);
    } catch (_) {
      // Sans modes : seul le paiement en agence est proposé.
    }
  }

  /// Après une demande de paiement : on vérifie toutes les 5 s pendant 3 min (le webhook peut tarder).
  void _startPolling() {
    _poll?.cancel();
    _pollCount = 0;
    _poll = Timer.periodic(const Duration(seconds: 5), (timer) {
      if (++_pollCount > 36 || !mounted) {
        timer.cancel();
        return;
      }
      _reload();
    });
  }

  Future<void> _openPaymentPage(String url) async {
    final ok = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!ok && mounted) showError(context, "Impossible d'ouvrir la page de paiement.");
  }

  Future<void> _payInApp() async {
    final t = _t;
    if (t == null || _payinModes.isEmpty) return;
    final choice = await showModalBottomSheet<({TransferMode mode, String phone})>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _PayInAppSheet(modes: _payinModes, total: Fmt.money(t.total, t.currency)),
    );
    if (choice == null || !mounted) return;

    setState(() => _busy = true);
    try {
      final res = await Api.instance.payTransfer(t.uuid, choice.mode.id, phone: choice.phone);
      if (!mounted) return;
      setState(() => _t = res.transfer);
      if (res.transfer.status != TransferStatus.awaitingPayment) {
        showInfo(context, res.message);
        return;
      }
      if (res.transfer.payinUrl != null) {
        await _openPaymentPage(res.transfer.payinUrl!);
      } else if (res.message.isNotEmpty) {
        showInfo(context, res.message);
      }
      _startPolling();
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _cancel() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Annuler cet envoi ?'),
        content: const Text("Vous n'avez encore rien payé : l'envoi sera simplement supprimé."),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Non')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text("Oui, annuler")),
        ],
      ),
    );
    if (ok != true) return;
    setState(() => _busy = true);
    try {
      final t = await Api.instance.cancelTransfer(widget.uuid);
      if (!mounted) return;
      setState(() => _t = t);
      showInfo(context, 'Envoi annulé.');
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _receipt(String kind) {
    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => ReceiptScreen(uuid: widget.uuid, kind: kind, reference: _t?.reference)),
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = _t;
    return Scaffold(
      appBar: AppBar(title: const Text('Mon envoi')),
      body: t == null
          ? Center(child: _error != null ? Text(_error!) : const CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _reload,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                children: [
                  if (t.payinPending)
                    _PayinPendingCard(
                      t: t,
                      onOpen: t.payinUrl != null ? () => _openPaymentPage(t.payinUrl!) : null,
                      onCheck: _reload,
                    )
                  else if (t.status == TransferStatus.awaitingPayment && _payinModes.isNotEmpty) ...[
                    PrimaryButton(
                      label: 'Payer maintenant · ${Fmt.money(t.total, t.currency)}',
                      icon: Icons.phone_android,
                      busy: _busy,
                      onPressed: _payInApp,
                    ),
                    const SizedBox(height: 6),
                    Text(
                      _payinModes.map((m) => m.label).join(' · '),
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.onSurfaceVariant),
                    ),
                    const SizedBox(height: 14),
                    const Row(children: [
                      Expanded(child: Divider()),
                      Padding(padding: EdgeInsets.symmetric(horizontal: 8), child: Text('ou en agence')),
                      Expanded(child: Divider()),
                    ]),
                  ],
                  if (t.status == TransferStatus.awaitingPayment) _PaymentCodeCard(t: t) else _StatusCard(t: t),
                  const SizedBox(height: 12),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        children: [
                          InfoRow('Bénéficiaire', t.recipientName),
                          InfoRow('Téléphone', t.recipientPhone),
                          InfoRow('Pays', t.destination ?? '—'),
                          if (t.payoutMode != null) InfoRow('Reçoit par', t.payoutMode!.label),
                          if (t.isMobileMoney && t.payoutAccount != null) InfoRow('Numéro ${t.payoutMode!.label}', t.payoutAccount!),
                          const Divider(),
                          InfoRow('Montant envoyé', Fmt.money(t.amount, t.currency)),
                          InfoRow('Frais', Fmt.money(t.fee, t.currency)),
                          InfoRow('Total', Fmt.money(t.total, t.currency), strong: true),
                          if (t.withdrawFee > 0) ...[
                            InfoRow('Frais de retrait', '− ${Fmt.money(t.withdrawFee, t.currency)}'),
                            InfoRow('Reçu par le bénéficiaire', Fmt.money(t.receiveAmount, t.currency)),
                          ],
                          const Divider(),
                          InfoRow('Référence', t.reference),
                          InfoRow('Créé le', Fmt.dateTime(t.createdAt)),
                          if (t.fundedAt != null) InfoRow('Payé le', Fmt.dateTime(t.fundedAt)),
                          if (t.paidAt != null) InfoRow(t.isMobileMoney ? 'Versé le' : 'Retiré le', Fmt.dateTime(t.paidAt)),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  if (t.hasDepositReceipt)
                    OutlinedButton.icon(
                      icon: const Icon(Icons.receipt_long),
                      label: const Text("Reçu d'envoi"),
                      onPressed: () => _receipt('deposit'),
                    ),
                  if (t.hasWithdrawalReceipt)
                    OutlinedButton.icon(
                      icon: const Icon(Icons.receipt),
                      label: const Text('Reçu de retrait'),
                      onPressed: () => _receipt('withdrawal'),
                    ),
                  // Pas d'annulation pendant la validation d'un paiement in-app.
                  if (t.status == TransferStatus.awaitingPayment && !t.payinPending) ...[
                    const SizedBox(height: 8),
                    TextButton.icon(
                      onPressed: _busy ? null : _cancel,
                      icon: const Icon(Icons.close),
                      label: const Text('Annuler cet envoi'),
                      style: TextButton.styleFrom(foregroundColor: Theme.of(context).colorScheme.error),
                    ),
                  ],
                ],
              ),
            ),
    );
  }
}

class _PaymentCodeCard extends StatelessWidget {
  final Transfer t;

  const _PaymentCodeCard({required this.t});

  @override
  Widget build(BuildContext context) {
    final code = t.paymentCode ?? '';
    return Container(
      margin: const EdgeInsets.symmetric(vertical: 6),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [Brand.navy, Brand.navyDark], begin: Alignment.topLeft, end: Alignment.bottomRight),
        borderRadius: BorderRadius.circular(20),
        boxShadow: [BoxShadow(color: Brand.navy.withAlpha(60), blurRadius: 16, offset: const Offset(0, 6))],
      ),
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            Text('CODE DE PAIEMENT',
                style: TextStyle(color: Colors.white.withAlpha(200), fontWeight: FontWeight.w700, letterSpacing: 1.5, fontSize: 12)),
            const SizedBox(height: 8),
            GestureDetector(
              onLongPress: () {
                Clipboard.setData(ClipboardData(text: code));
                showInfo(context, 'Code copié');
              },
              child: Text(
                code.split('').join(' '),
                style: const TextStyle(fontSize: 40, fontWeight: FontWeight.w800, letterSpacing: 2, color: Colors.white),
              ),
            ),
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
              decoration: BoxDecoration(color: Brand.orange, borderRadius: BorderRadius.circular(30)),
              child: Text('À payer en agence : ${Fmt.money(t.total, t.currency)}',
                  style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: Colors.white)),
            ),
            const SizedBox(height: 12),
            Text(
              "Montrez ce code à un agent NISI'S Transfert et payez en espèces"
              '${t.expiresAt != null ? ' avant le ${Fmt.dateTime(t.expiresAt)}' : ''}.',
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.white.withAlpha(230)),
            ),
            const SizedBox(height: 4),
            Text('Munissez-vous de votre pièce d\'identité.',
                textAlign: TextAlign.center, style: TextStyle(fontSize: 13, color: Colors.white.withAlpha(190))),
          ],
        ),
      ),
    );
  }
}

class _StatusCard extends StatelessWidget {
  final Transfer t;

  const _StatusCard({required this.t});

  @override
  Widget build(BuildContext context) {
    var info = statusInfo(t.status);
    final label = t.payoutMode?.label ?? 'mobile money';
    if (t.isMobileMoney && t.status == TransferStatus.pending) {
      info = switch (t.payoutStatus) {
        'failed' => (
            label: 'Versement en attente',
            hint: "Le versement sur $label n'a pas abouti. NISI'S Transfert s'en occupe : le bénéficiaire sera servi sur $label ou en agence.",
            color: Colors.orange.shade800,
            icon: Icons.report_problem_outlined,
          ),
        _ => (
            label: 'Versement en cours',
            hint: "L'argent est en cours d'envoi sur le compte $label du bénéficiaire.",
            color: Colors.blue.shade700,
            icon: Icons.sync,
          ),
      };
    } else if (t.isMobileMoney && t.status == TransferStatus.completed) {
      info = (label: 'Versé', hint: "L'argent est arrivé sur le compte $label du bénéficiaire.", color: Colors.green.shade700, icon: Icons.check_circle);
    }
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            Icon(info.icon, size: 48, color: info.color),
            const SizedBox(height: 8),
            Text(info.label, style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold, color: info.color)),
            const SizedBox(height: 6),
            Text(info.hint, textAlign: TextAlign.center),
          ],
        ),
      ),
    );
  }
}

/// Paiement in-app demandé, en attente de validation par le client (USSD, page Wave, carte…).
class _PayinPendingCard extends StatelessWidget {
  final Transfer t;
  final VoidCallback? onOpen;
  final VoidCallback onCheck;

  const _PayinPendingCard({required this.t, required this.onOpen, required this.onCheck});

  @override
  Widget build(BuildContext context) {
    return Card(
      color: Colors.blue.shade50,
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            const SizedBox(width: 36, height: 36, child: CircularProgressIndicator(strokeWidth: 3)),
            const SizedBox(height: 12),
            Text('Paiement en attente', style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold, color: Colors.blue.shade800)),
            const SizedBox(height: 6),
            Text(
              onOpen != null
                  ? 'Finalisez le paiement de ${Fmt.money(t.total, t.currency)} sur la page de paiement.'
                  : 'Validez le paiement de ${Fmt.money(t.total, t.currency)} sur votre téléphone (notification ou code USSD).',
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              alignment: WrapAlignment.center,
              children: [
                if (onOpen != null)
                  FilledButton.icon(onPressed: onOpen, icon: const Icon(Icons.open_in_new), label: const Text('Ouvrir la page')),
                OutlinedButton.icon(onPressed: onCheck, icon: const Icon(Icons.refresh), label: const Text('Vérifier')),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Choix du moyen de paiement in-app + numéro à débiter.
class _PayInAppSheet extends StatefulWidget {
  final List<TransferMode> modes;
  final String total;

  const _PayInAppSheet({required this.modes, required this.total});

  @override
  State<_PayInAppSheet> createState() => _PayInAppSheetState();
}

class _PayInAppSheetState extends State<_PayInAppSheet> {
  late TransferMode _mode = widget.modes.first;
  final _phone = TextEditingController(text: Api.instance.me?.phone ?? '');

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final code = Api.instance.me?.phoneCode;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Payer ${widget.total}', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 12),
            ModePicker(
              modes: widget.modes,
              selectedId: _mode.id,
              hint: (m) => m.kind == ModeKind.card ? 'Visa / Mastercard' : 'Depuis votre compte ${m.label}',
              onSelected: (m) => setState(() => _mode = m),
            ),
            if (_mode.kind == ModeKind.mobileMoney) ...[
              const SizedBox(height: 4),
              TextField(
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(
                  labelText: 'Numéro ${_mode.label} à débiter',
                  prefixText: code != null ? '+${code.replaceAll('+', '')} ' : null,
                ),
              ),
            ],
            const SizedBox(height: 16),
            PrimaryButton(
              label: 'Payer',
              icon: Icons.lock,
              onPressed: () => Navigator.pop(context, (mode: _mode, phone: _phone.text)),
            ),
            const SizedBox(height: 8),
            const Text('Paiement sécurisé par nos partenaires Bictorys et FeexPay.',
                textAlign: TextAlign.center, style: TextStyle(fontSize: 12)),
          ],
        ),
      ),
    );
  }
}
