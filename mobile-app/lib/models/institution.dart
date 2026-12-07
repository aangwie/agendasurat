import '../core/utils/json_utils.dart';

/// Profil instansi (kop aplikasi) dari menu Profil Instansi web.
class Institution {
  const Institution({
    required this.name,
    required this.government,
    this.address,
    this.website,
    this.email,
    this.logoUrl,
  });

  factory Institution.fromJson(Map<String, dynamic> json) {
    return Institution(
      name: asStringOr(json['name'], 'Agenda Surat'),
      government: asStringOr(json['government'], 'Pemerintah Daerah'),
      address: asString(json['address']),
      website: asString(json['website']),
      email: asString(json['email']),
      logoUrl: asString(json['logo_url']),
    );
  }

  final String name;
  final String government;
  final String? address;
  final String? website;
  final String? email;

  /// Path relatif, mis. `/storage/logo.png`.
  final String? logoUrl;

  Map<String, dynamic> toJson() {
    return <String, dynamic>{
      'name': name,
      'government': government,
      'address': address,
      'website': website,
      'email': email,
      'logo_url': logoUrl,
    };
  }
}
