double _d(dynamic v) => v is num ? v.toDouble() : double.tryParse('${v ?? ''}') ?? 0;

int? _i(dynamic v) => v is int ? v : int.tryParse('${v ?? ''}');

DateTime? _dt(dynamic v) => v == null ? null : DateTime.tryParse(v.toString());

class Country {
  final int id;
  final String name;
  final String code;
  final String? phoneCode;
  /// Pays ouvert aux envois et à l'inscription (Paramètres > Pays du back-office).
  final bool active;

  const Country({required this.id, required this.name, required this.code, this.phoneCode, this.active = true});

  String get dialCode => phoneCode == null ? '' : '+${phoneCode!.replaceAll('+', '')}';

  factory Country.fromJson(Map<String, dynamic> j) => Country(
        id: _i(j['id']) ?? 0,
        name: '${j['name'] ?? ''}',
        code: '${j['code'] ?? ''}',
        phoneCode: j['phone_code']?.toString(),
        active: j['is_active'] == null || j['is_active'] == true || j['is_active'] == 1,
      );
}

/// Type d'un mode de transfert.
enum ModeKind { cashPickup, mobileMoney, card }

ModeKind _kind(String s) => switch (s) {
      'mobile_money' => ModeKind.mobileMoney,
      'card' => ModeKind.card,
      _ => ModeKind.cashPickup,
    };

/// Un mode proposé dans un pays : retrait en agence NISI'S, Wave, Orange Money, Free Money…
class TransferMode {
  final int id;
  final String code;
  final String label;
  final ModeKind kind;
  final String provider;
  final bool needsAccount;

  const TransferMode({
    required this.id,
    required this.code,
    required this.label,
    required this.kind,
    required this.provider,
    required this.needsAccount,
  });

  factory TransferMode.fromJson(Map<String, dynamic> j) => TransferMode(
        id: _i(j['id']) ?? 0,
        code: '${j['code'] ?? ''}',
        label: '${j['label'] ?? ''}',
        kind: _kind('${j['kind'] ?? ''}'),
        provider: '${j['provider'] ?? ''}',
        needsAccount: j['needs_account'] == true,
      );

  static TransferMode? maybe(dynamic j) => j is Map<String, dynamic> ? TransferMode.fromJson(j) : null;
}

/// Modes d'un pays : réception (bénéficiaire) et paiement dans l'app (expéditeur).
class CountryModes {
  final List<TransferMode> payout;
  final List<TransferMode> payin;

  const CountryModes({required this.payout, required this.payin});

  factory CountryModes.fromJson(Map<String, dynamic> j) => CountryModes(
        payout: ((j['payout'] as List?) ?? const []).map((e) => TransferMode.fromJson(e as Map<String, dynamic>)).toList(),
        payin: ((j['payin'] as List?) ?? const []).map((e) => TransferMode.fromJson(e as Map<String, dynamic>)).toList(),
      );
}

class ClientProfile {
  final String uuid;
  final String name;
  final String phone;
  final int? countryId;
  final String? phoneCode;
  /// Mode de réception préféré (proposé par défaut quand on m'envoie de l'argent).
  final TransferMode? payoutMode;
  final String? payoutAccount;

  const ClientProfile({
    required this.uuid,
    required this.name,
    required this.phone,
    this.countryId,
    this.phoneCode,
    this.payoutMode,
    this.payoutAccount,
  });

  String get firstName => name.trim().split(RegExp(r'\s+')).first;

  factory ClientProfile.fromJson(Map<String, dynamic> j) => ClientProfile(
        uuid: '${j['uuid'] ?? ''}',
        name: '${j['name'] ?? ''}',
        phone: '${j['phone'] ?? ''}',
        countryId: _i(j['country_id']),
        phoneCode: j['phone_code']?.toString(),
        payoutMode: TransferMode.maybe(j['payout_mode']),
        payoutAccount: j['payout_account']?.toString(),
      );
}

/// Préférence de réception d'un bénéficiaire qui a un compte NISI'S.
class RecipientPreference {
  final TransferMode? mode;
  final bool usesOtherNumber;

  const RecipientPreference({this.mode, this.usesOtherNumber = false});

  factory RecipientPreference.fromJson(Map<String, dynamic> j) => RecipientPreference(
        mode: j['has_preference'] == true ? TransferMode.maybe(j['payout_mode']) : null,
        usesOtherNumber: j['uses_other_number'] == true,
      );
}

/// Devis d'un envoi sur un corridor (pays de l'expéditeur → pays du bénéficiaire).
class Quote {
  final double amount;
  final double fee;
  final double total;
  final String currency;
  /// Frais de retrait (facultatifs), déduits du montant reçu par le bénéficiaire.
  final double withdrawFee;
  final double receiveAmount;

  const Quote({
    required this.amount,
    required this.fee,
    required this.total,
    required this.currency,
    this.withdrawFee = 0,
    double? receiveAmount,
  }) : receiveAmount = receiveAmount ?? amount;

  factory Quote.fromJson(Map<String, dynamic> j) => Quote(
        amount: _d(j['amount']),
        fee: _d(j['fee']),
        total: _d(j['total']),
        currency: '${j['currency'] ?? 'XOF'}',
        withdrawFee: _d(j['withdraw_fee']),
        receiveAmount: j['receive_amount'] == null ? null : _d(j['receive_amount']),
      );
}

class Beneficiary {
  final String name;
  final String phone;
  final int? countryId;
  final String? country;

  const Beneficiary({required this.name, required this.phone, this.countryId, this.country});

  factory Beneficiary.fromJson(Map<String, dynamic> j) => Beneficiary(
        name: '${j['name'] ?? ''}',
        phone: '${j['phone'] ?? ''}',
        countryId: _i(j['country_id']),
        country: j['country']?.toString(),
      );
}

/// Statuts d'un transfert vus par le client.
enum TransferStatus { awaitingPayment, pending, completed, cancelled, expired, unknown }

TransferStatus _status(String s) => switch (s) {
      'awaiting_payment' => TransferStatus.awaitingPayment,
      'pending' => TransferStatus.pending,
      'completed' => TransferStatus.completed,
      'cancelled' => TransferStatus.cancelled,
      'expired' => TransferStatus.expired,
      _ => TransferStatus.unknown,
    };

class Transfer {
  final String uuid;
  final String reference;
  final String? paymentCode;
  final TransferStatus status;
  final double amount;
  final double fee;
  final double total;
  final String currency;
  final String recipientName;
  final String recipientPhone;
  final String? destination;
  final int? destinationCountryId;
  final DateTime? createdAt;
  final DateTime? expiresAt;
  final DateTime? fundedAt;
  final DateTime? paidAt;
  final bool hasDepositReceipt;
  final bool hasWithdrawalReceipt;
  /// Mode de réception du bénéficiaire et suivi du versement (mobile money).
  final TransferMode? payoutMode;
  final String? payoutAccount;
  final String? payoutStatus; // null | processing | succeeded | failed
  /// Paiement dans l'app : null | pending | succeeded | failed
  final String? payinStatus;
  final String? payinUrl;
  /// Frais de retrait déduits du montant envoyé ; montant réellement reçu par le bénéficiaire.
  final double withdrawFee;
  final double? receiveAmountRaw;

  const Transfer({
    required this.uuid,
    required this.reference,
    required this.paymentCode,
    required this.status,
    required this.amount,
    required this.fee,
    required this.total,
    required this.currency,
    required this.recipientName,
    required this.recipientPhone,
    this.destination,
    this.destinationCountryId,
    this.createdAt,
    this.expiresAt,
    this.fundedAt,
    this.paidAt,
    this.hasDepositReceipt = false,
    this.hasWithdrawalReceipt = false,
    this.payoutMode,
    this.payoutAccount,
    this.payoutStatus,
    this.payinStatus,
    this.payinUrl,
    this.withdrawFee = 0,
    this.receiveAmountRaw,
  });

  double get receiveAmount => receiveAmountRaw ?? amount - withdrawFee;

  bool get isMobileMoney => payoutMode?.needsAccount == true;
  bool get payinPending => status == TransferStatus.awaitingPayment && payinStatus == 'pending';

  factory Transfer.fromJson(Map<String, dynamic> j) => Transfer(
        uuid: '${j['uuid'] ?? ''}',
        reference: '${j['reference'] ?? ''}',
        paymentCode: j['payment_code']?.toString(),
        status: _status('${j['status'] ?? ''}'),
        amount: _d(j['amount']),
        fee: _d(j['fee']),
        total: _d(j['total']),
        currency: '${j['currency'] ?? 'XOF'}',
        recipientName: '${j['recipient_name'] ?? ''}',
        recipientPhone: '${j['recipient_phone'] ?? ''}',
        destination: j['destination']?.toString(),
        destinationCountryId: _i(j['destination_country_id']),
        createdAt: _dt(j['created_at']),
        expiresAt: _dt(j['expires_at']),
        fundedAt: _dt(j['funded_at']),
        paidAt: _dt(j['paid_at']),
        hasDepositReceipt: j['has_deposit_receipt'] == true,
        hasWithdrawalReceipt: j['has_withdrawal_receipt'] == true,
        payoutMode: TransferMode.maybe(j['payout_mode']),
        payoutAccount: j['payout_account']?.toString(),
        payoutStatus: j['payout_status']?.toString(),
        payinStatus: j['payin_status']?.toString(),
        payinUrl: j['payin_url']?.toString(),
        withdrawFee: _d(j['withdraw_fee']),
        receiveAmountRaw: j['receive_amount'] == null ? null : _d(j['receive_amount']),
      );
}
