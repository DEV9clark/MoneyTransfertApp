import 'package:flutter/material.dart';

import '../config.dart';
import '../models/models.dart';
import '../services/api.dart';
import '../theme/brand.dart';
import '../widgets/common.dart';
import 'auth_screens.dart';

/// Écran d'entrée : le client saisit seulement son numéro.
/// L'app choisit ensuite d'elle-même entre « code PIN » (compte existant) et « inscription ».
class WelcomeScreen extends StatefulWidget {
  final String? message;

  const WelcomeScreen({super.key, this.message});

  @override
  State<WelcomeScreen> createState() => _WelcomeScreenState();
}

class _WelcomeScreenState extends State<WelcomeScreen> {
  final _formKey = GlobalKey<FormState>();
  final _phone = TextEditingController();
  List<Country> _countries = [];
  int? _countryId;
  bool _loading = true;
  bool _busy = false;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _load();
    if (widget.message != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) showInfo(context, widget.message!);
      });
    }
  }

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      final countries = await Api.instance.countries();
      if (!mounted) return;
      setState(() {
        _countries = countries;
        _countryId ??= countries
            .where((c) => c.code == AppConfig.defaultCountryCode)
            .map((c) => c.id)
            .firstOrNull ?? (countries.isNotEmpty ? countries.first.id : null);
      });
    } catch (e) {
      if (mounted) setState(() => _loadError = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Country get _country => _countries.firstWhere((c) => c.id == _countryId);

  Future<void> _continue() async {
    if (!_formKey.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => _busy = true);
    try {
      final flow = AuthFlow(country: _country, phone: _phone.text.trim());
      final registered = await Api.instance.isRegistered(flow.country.id, flow.phone);
      if (!mounted) return;
      if (registered) {
        Navigator.push(context, MaterialPageRoute(builder: (_) => PinLoginScreen(flow: flow)));
      } else {
        final debug = await Api.instance.requestOtp(flow.country.id, flow.phone, 'register');
        if (!mounted) return;
        Navigator.push(
          context,
          MaterialPageRoute(
            settings: const RouteSettings(name: OtpScreen.routeName),
            builder: (_) => OtpScreen(flow: flow.copyWith(purpose: 'register'), debugCode: debug),
          ),
        );
      }
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    if (_loading) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_loadError != null) {
      return Scaffold(body: SafeArea(child: _ErrorRetry(message: _loadError!, onRetry: _load)));
    }

    return Scaffold(
      backgroundColor: Brand.background,
      body: SingleChildScrollView(
        child: Column(
          children: [
            const _BrandHeader(),
            Transform.translate(
              offset: const Offset(0, -40),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: Card(
                  elevation: 3,
                  shadowColor: Brand.navy.withAlpha(40),
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
                    child: Form(
                      key: _formKey,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Row(
                            children: [
                              Container(width: 4, height: 22, decoration: BoxDecoration(color: Brand.orange, borderRadius: BorderRadius.circular(2))),
                              const SizedBox(width: 10),
                              Text('Connexion', style: theme.textTheme.titleLarge?.copyWith(color: Brand.navy, fontWeight: FontWeight.w800)),
                            ],
                          ),
                          const SizedBox(height: 6),
                          Text('Saisissez votre numéro : nous vous guidons ensuite.', style: theme.textTheme.bodyMedium?.copyWith(color: Colors.black54)),
                          const SizedBox(height: 20),
                          CountryField(
                            countries: _countries,
                            value: _countryId,
                            onChanged: (v) => setState(() => _countryId = v),
                          ),
                          const SizedBox(height: 14),
                          TextFormField(
                            controller: _phone,
                            keyboardType: TextInputType.phone,
                            autofillHints: const [AutofillHints.telephoneNumber],
                            style: const TextStyle(fontSize: 20, letterSpacing: 1, fontWeight: FontWeight.w600),
                            decoration: InputDecoration(
                              labelText: 'Numéro de téléphone',
                              prefixIcon: const Icon(Icons.phone_iphone, color: Brand.navy),
                              prefixText: _countryId != null ? '${_country.dialCode} ' : null,
                            ),
                            validator: (v) {
                              final digits = (v ?? '').replaceAll(RegExp(r'\D'), '');
                              return digits.length < 7 ? 'Numéro invalide' : null;
                            },
                            onFieldSubmitted: (_) => _continue(),
                          ),
                          const SizedBox(height: 22),
                          PrimaryButton(label: 'Continuer', onPressed: _continue, busy: _busy),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
            const Padding(
              padding: EdgeInsets.fromLTRB(28, 0, 28, 28),
              child: Column(
                children: [
                  _Step(icon: Icons.edit_note, text: 'Préparez votre envoi dans l\'application'),
                  _Step(icon: Icons.storefront, text: 'Payez en espèces chez un agent NISI\'S'),
                  _Step(icon: Icons.sms_outlined, text: 'Le bénéficiaire reçoit son code par SMS'),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Bandeau bleu NISI'S avec le logo.
class _BrandHeader extends StatelessWidget {
  const _BrandHeader();

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    return Container(
      width: double.infinity,
      padding: EdgeInsets.fromLTRB(24, top + 28, 24, 64),
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          colors: [Brand.navy, Brand.navyDark],
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
        ),
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(36)),
      ),
      child: Column(
        children: [
          Container(
            padding: const EdgeInsets.all(6),
            decoration: BoxDecoration(
              color: Colors.white,
              shape: BoxShape.circle,
              boxShadow: [BoxShadow(color: Colors.black.withAlpha(60), blurRadius: 18, offset: const Offset(0, 6))],
            ),
            child: const BrandLogo(size: 128),
          ),
          const SizedBox(height: 18),
          const Text(
            'Envoyez de l\'argent en toute confiance',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 6),
          Text(
            'Préparez votre envoi ici, payez en agence.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white.withAlpha(210), fontSize: 14),
          ),
        ],
      ),
    );
  }
}

class _Step extends StatelessWidget {
  final IconData icon;
  final String text;

  const _Step({required this.icon, required this.text});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(7),
            decoration: BoxDecoration(color: Brand.orange.withAlpha(30), shape: BoxShape.circle),
            child: Icon(icon, size: 18, color: Brand.orange),
          ),
          const SizedBox(width: 12),
          Expanded(child: Text(text, style: const TextStyle(color: Brand.navyDark, fontSize: 14))),
        ],
      ),
    );
  }
}

class _ErrorRetry extends StatelessWidget {
  final String message;
  final VoidCallback onRetry;

  const _ErrorRetry({required this.message, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.wifi_off, size: 48),
            const SizedBox(height: 12),
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            FilledButton(onPressed: onRetry, child: const Text('Réessayer')),
          ],
        ),
      ),
    );
  }
}
