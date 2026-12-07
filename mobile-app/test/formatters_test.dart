import 'package:flutter_test/flutter_test.dart';

import 'package:agenda_surat_mobile/core/utils/formatters.dart';

void main() {
  test('formatTanggal memakai nama bulan bahasa Indonesia', () {
    expect(formatTanggal(DateTime(2026, 12, 7)), '7 Desember 2026');
    expect(formatTanggal(null), '—');
  });

  test('formatTanggalLengkap menyertakan nama hari', () {
    expect(
      formatTanggalLengkap(DateTime(2026, 12, 7)),
      'Senin, 7 Desember 2026',
    );
  });

  test('toApiDate memakai format YYYY-MM-DD', () {
    expect(toApiDate(DateTime(2026, 1, 5)), '2026-01-05');
  });

  test('toApiTime memakai format HH:MM', () {
    expect(toApiTime(8, 5), '08:05');
  });

  test('formatAngka memakai titik sebagai pemisah ribuan', () {
    expect(formatAngka(12345), '12.345');
    expect(formatAngka(0), '0');
    expect(formatAngka(null), '—');
  });

  test('initialsOf mengambil dua huruf awal nama', () {
    expect(initialsOf('Budi Santoso'), 'BS');
    expect(initialsOf('Siti'), 'S');
    expect(initialsOf('   '), '?');
  });

  test('formatBulanSingkat mengembalikan nama bulan singkat', () {
    expect(formatBulanSingkat(1), 'Jan');
    expect(formatBulanSingkat(8), 'Agu');
    expect(formatBulanSingkat(13), '—');
  });

  test('greetingForHour mengikuti jam perangkat', () {
    expect(greetingForHour(7), 'Selamat pagi');
    expect(greetingForHour(13), 'Selamat siang');
    expect(greetingForHour(17), 'Selamat sore');
    expect(greetingForHour(21), 'Selamat malam');
  });
}
