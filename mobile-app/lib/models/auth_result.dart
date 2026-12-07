import '../core/utils/json_utils.dart';
import 'institution.dart';
import 'user.dart';

/// Hasil login dari server (token + profil).
class AuthResult {
  const AuthResult({
    required this.token,
    required this.user,
    this.expiresAt,
    this.institution,
  });

  factory AuthResult.fromJson(Map<String, dynamic> json) {
    return AuthResult(
      token: asStringOr(json['token'], ''),
      expiresAt: asString(json['expires_at']),
      user: User.fromJson(asMap(json['user'])),
      institution: json['institution'] is Map<String, dynamic>
          ? Institution.fromJson(asMap(json['institution']))
          : null,
    );
  }

  final String token;
  final String? expiresAt;
  final User user;
  final Institution? institution;
}

/// Profil terbaru dari `/auth/me`.
class SessionSnapshot {
  const SessionSnapshot({required this.user, this.institution});

  factory SessionSnapshot.fromJson(Map<String, dynamic> json) {
    return SessionSnapshot(
      user: User.fromJson(asMap(json['user'])),
      institution: json['institution'] is Map<String, dynamic>
          ? Institution.fromJson(asMap(json['institution']))
          : null,
    );
  }

  final User user;
  final Institution? institution;
}
