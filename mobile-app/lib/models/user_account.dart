import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Akun pengguna (bidang) pada menu Pengguna web.
class UserAccount {
  const UserAccount({
    required this.id,
    required this.name,
    required this.initials,
    required this.email,
    required this.isAdmin,
    required this.bidangLabel,
    this.alias,
    this.kodeBidang,
    this.phone,
  });

  factory UserAccount.fromJson(Map<String, dynamic> json) {
    final name = asStringOr(json['name'], 'Pengguna');

    return UserAccount(
      id: asIntOr(json['id'], 0),
      name: name,
      alias: asString(json['alias']),
      initials: asStringOr(json['initials'], initialsOf(name)),
      kodeBidang: asString(json['kode_bidang']),
      bidangLabel: asStringOr(json['bidang_label'], name),
      email: asStringOr(json['email'], ''),
      phone: asString(json['phone']),
      isAdmin: asBool(json['is_admin']),
    );
  }

  final int id;
  final String name;
  final String? alias;
  final String initials;
  final String? kodeBidang;
  final String bidangLabel;
  final String email;
  final String? phone;
  final bool isAdmin;
}

/// Satu halaman daftar akun pengguna.
class UserAccountPage {
  const UserAccountPage({
    required this.items,
    required this.meta,
    required this.total,
    required this.adminCount,
  });

  factory UserAccountPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);

    return UserAccountPage(
      items: asMapList(json['data']).map(UserAccount.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      total: asIntOr(filters['total'], 0),
      adminCount: asIntOr(filters['admin_count'], 0),
    );
  }

  final List<UserAccount> items;
  final PageMeta meta;
  final int total;
  final int adminCount;
}
