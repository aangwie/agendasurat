/// Format tanggal, jam, dan angka dalam gaya Indonesia tanpa paket tambahan.
library;

import 'package:flutter/material.dart' show TimeOfDay;

const List<String> _bulanPanjang = <String>[
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

const List<String> _bulanSingkat = <String>[
  'Jan',
  'Feb',
  'Mar',
  'Apr',
  'Mei',
  'Jun',
  'Jul',
  'Agu',
  'Sep',
  'Okt',
  'Nov',
  'Des',
];

const List<String> _hariPanjang = <String>[
  'Senin',
  'Selasa',
  'Rabu',
  'Kamis',
  'Jumat',
  'Sabtu',
  'Minggu',
];

/// Ubah "2026-12-07" menjadi DateTime (null bila tidak valid).
DateTime? parseTanggal(String? value) {
  if (value == null || value.trim().isEmpty) {
    return null;
  }
  return DateTime.tryParse(value);
}

/// "7 Desember 2026".
String formatTanggal(DateTime? date) {
  if (date == null) {
    return '—';
  }
  return '${date.day} ${_bulanPanjang[date.month - 1]} ${date.year}';
}

/// "7 Des 2026".
String formatTanggalSingkat(DateTime? date) {
  if (date == null) {
    return '—';
  }
  return '${date.day} ${_bulanSingkat[date.month - 1]} ${date.year}';
}

/// "Senin".
String formatHari(DateTime? date) {
  if (date == null) {
    return '—';
  }
  return _hariPanjang[date.weekday - 1];
}

/// Nama bulan singkat, mis. 8 => "Agu".
String formatBulanSingkat(int month) {
  if (month < 1 || month > 12) {
    return '—';
  }
  return _bulanSingkat[month - 1];
}

/// Nama bulan lengkap, mis. 8 => "Agustus".
String formatBulanPanjang(int month) {
  if (month < 1 || month > 12) {
    return '—';
  }
  return _bulanPanjang[month - 1];
}

/// "Senin, 7 Desember 2026".
String formatTanggalLengkap(DateTime? date) {
  if (date == null) {
    return '—';
  }
  return '${formatHari(date)}, ${formatTanggal(date)}';
}

/// "07 Des 2026 • 09.15" dari nilai ISO 8601.
String formatTanggalJam(String? iso) {
  final date = parseTanggal(iso)?.toLocal();
  if (date == null) {
    return '—';
  }
  final jam = date.hour.toString().padLeft(2, '0');
  final menit = date.minute.toString().padLeft(2, '0');
  return '${formatTanggalSingkat(date)} • $jam.$menit';
}

/// Tanggal untuk dikirim ke API ("2026-12-07").
String toApiDate(DateTime date) {
  final bulan = date.month.toString().padLeft(2, '0');
  final hari = date.day.toString().padLeft(2, '0');
  return '${date.year}-$bulan-$hari';
}

/// Jam untuk dikirim ke API ("08:30").
String toApiTime(int hour, int minute) {
  return '${hour.toString().padLeft(2, '0')}:${minute.toString().padLeft(2, '0')}';
}

/// "08:30" menjadi TimeOfDay.
TimeOfDay? parseJam(String? value) {
  if (value == null) {
    return null;
  }
  final parts = value.split(':');
  if (parts.length < 2) {
    return null;
  }
  final hour = int.tryParse(parts[0]);
  final minute = int.tryParse(parts[1]);
  if (hour == null || minute == null) {
    return null;
  }
  return TimeOfDay(hour: hour, minute: minute);
}

/// "08:30" atau "—".
String formatJam(String? value) {
  if (value == null || value.trim().isEmpty) {
    return '—';
  }
  return value.length >= 5 ? value.substring(0, 5) : value;
}

/// 12345 menjadi "12.345".
String formatAngka(int? value) {
  if (value == null) {
    return '—';
  }
  final negative = value < 0;
  final digits = value.abs().toString();
  final buffer = StringBuffer();

  for (var index = 0; index < digits.length; index++) {
    if (index > 0 && (digits.length - index) % 3 == 0) {
      buffer.write('.');
    }
    buffer.write(digits[index]);
  }

  return negative ? '-${buffer.toString()}' : buffer.toString();
}

/// Inisial dua huruf dari nama, mis. "Budi Santoso" => "BS".
String initialsOf(String name) {
  final words = name
      .trim()
      .split(RegExp(r'\s+'))
      .where((word) => word.isNotEmpty)
      .take(2)
      .toList();

  if (words.isEmpty) {
    return '?';
  }

  return words.map((word) => word.substring(0, 1).toUpperCase()).join();
}

/// Sapaan sesuai jam perangkat.
String greetingForHour(int hour) {
  if (hour < 11) {
    return 'Selamat pagi';
  }
  if (hour < 15) {
    return 'Selamat siang';
  }
  if (hour < 18) {
    return 'Selamat sore';
  }
  return 'Selamat malam';
}

/// Ringkas teks panjang untuk kartu daftar.
String ringkas(String value, {int max = 120}) {
  final text = value.trim();
  if (text.length <= max) {
    return text;
  }
  return '${text.substring(0, max).trimRight()}…';
}
