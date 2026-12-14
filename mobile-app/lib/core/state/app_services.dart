import '../api/api_client.dart';
import '../notifications/agenda_notification_center.dart';
import '../notifications/notification_service.dart';
import '../../models/numbered_letter.dart';
import '../../repositories/agenda_repository.dart';
import '../../repositories/auth_repository.dart';
import '../../repositories/classification_repository.dart';
import '../../repositories/dashboard_repository.dart';
import '../../repositories/jadwal_repository.dart';
import '../../repositories/kode_wilayah_repository.dart';
import '../../repositories/letter_number_request_repository.dart';
import '../../repositories/letter_repository.dart';
import '../../repositories/pegawai_repository.dart';
import '../../repositories/profile_repository.dart';
import '../../repositories/user_repository.dart';
import 'app_version_controller.dart';
import 'session_controller.dart';

/// Kumpulan layanan (repository) yang dipakai seluruh layar.
class AppServices {
  AppServices({
    required this.apiClient,
    required this.session,
    required this.auth,
    required this.notifications,
    required this.version,
  }) {
    dashboard = DashboardRepository(apiClient);
    meta = MetaRepository(apiClient);
    incoming = IncomingLetterRepository(apiClient);
    outgoing = NumberedLetterRepository(apiClient, LetterModule.outgoing);
    task = NumberedLetterRepository(apiClient, LetterModule.task);
    skKadis = NumberedLetterRepository(apiClient, LetterModule.skKadis);
    letterRequests = LetterNumberRequestRepository(apiClient);
    agenda = AgendaRepository(apiClient);
    agendaNotifications = AgendaNotificationCenter(
      session: session,
      agenda: agenda,
      notifications: notifications,
    );
    jadwal = JadwalRepository(apiClient);
    classification = ClassificationRepository(apiClient);
    kodeWilayah = KodeWilayahRepository(apiClient);
    profile = ProfileRepository(apiClient);
    pegawai = PegawaiRepository(apiClient);
    users = UserRepository(apiClient);
  }

  final ApiClient apiClient;
  final SessionController session;
  final AuthRepository auth;
  final NotificationService notifications;
  final AppVersionController version;

  late final DashboardRepository dashboard;
  late final MetaRepository meta;
  late final IncomingLetterRepository incoming;
  late final NumberedLetterRepository outgoing;
  late final NumberedLetterRepository task;
  late final NumberedLetterRepository skKadis;
  late final LetterNumberRequestRepository letterRequests;
  late final AgendaRepository agenda;
  late final AgendaNotificationCenter agendaNotifications;
  late final JadwalRepository jadwal;
  late final ClassificationRepository classification;
  late final KodeWilayahRepository kodeWilayah;
  late final ProfileRepository profile;
  late final PegawaiRepository pegawai;
  late final UserRepository users;

  /// Repository surat bernomor sesuai modul.
  NumberedLetterRepository numbered(LetterModule module) {
    switch (module) {
      case LetterModule.outgoing:
        return outgoing;
      case LetterModule.task:
        return task;
      case LetterModule.skKadis:
        return skKadis;
    }
  }
}
