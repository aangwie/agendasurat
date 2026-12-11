import '../core/utils/json_utils.dart';

/// Profil instansi (kop aplikasi) dari menu Profil Instansi web.
class Institution {
  const Institution({
    required this.name,
    required this.government,
    this.institutionName,
    this.governmentName,
    this.address,
    this.website,
    this.email,
    this.logoUrl,
  });

  factory Institution.fromJson(Map<String, dynamic> json) {
    final name = asStringOr(json['name'], 'Agenda Surat');
    final government = asStringOr(json['government'], 'Pemerintah Daerah');

    return Institution(
      name: name,
      government: government,
      institutionName: asStringOr(json['institution_name'], name),
      governmentName: asStringOr(json['government_name'], government),
      address: asString(json['address']),
      website: asString(json['website']),
      email: asString(json['email']),
      logoUrl: asString(json['logo_url']),
    );
  }

  final String name;
  final String government;
  final String? institutionName;
  final String? governmentName;
  final String? address;
  final String? website;
  final String? email;

  /// Path relatif, mis. `/storage/logo.png`.
  final String? logoUrl;

  bool get hasLogo => logoUrl != null && logoUrl!.isNotEmpty;

  Map<String, dynamic> toJson() {
    return <String, dynamic>{
      'name': name,
      'government': government,
      'institution_name': institutionName,
      'government_name': governmentName,
      'address': address,
      'website': website,
      'email': email,
      'logo_url': logoUrl,
    };
  }
}
