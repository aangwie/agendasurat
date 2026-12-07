import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';

/// Akun pengguna yang sedang masuk.
class User {
  const User({
    required this.id,
    required this.name,
    required this.initials,
    required this.email,
    required this.bidangLabel,
    required this.isAdmin,
    required this.canManageIncomingLetters,
    this.alias,
    this.phone,
    this.kodeBidang,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    final name = asStringOr(json['name'], 'Pengguna');

    return User(
      id: asIntOr(json['id'], 0),
      name: name,
      alias: asString(json['alias']),
      initials: asStringOr(json['initials'], initialsOf(name)),
      email: asStringOr(json['email'], ''),
      phone: asString(json['phone']),
      kodeBidang: asString(json['kode_bidang']),
      bidangLabel: asStringOr(json['bidang_label'], name),
      isAdmin: asBool(json['is_admin']),
      canManageIncomingLetters: asBool(json['can_manage_incoming_letters']),
    );
  }

  final int id;
  final String name;
  final String? alias;
  final String initials;
  final String email;
  final String? phone;
  final String? kodeBidang;
  final String bidangLabel;
  final bool isAdmin;
  final bool canManageIncomingLetters;

  Map<String, dynamic> toJson() {
    return <String, dynamic>{
      'id': id,
      'name': name,
      'alias': alias,
      'initials': initials,
      'email': email,
      'phone': phone,
      'kode_bidang': kodeBidang,
      'bidang_label': bidangLabel,
      'is_admin': isAdmin,
      'can_manage_incoming_letters': canManageIncomingLetters,
    };
  }
}
