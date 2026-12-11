import 'package:file_picker/file_picker.dart';

/// Pilih satu berkas dari perangkat dan kembalikan path lokalnya.
///
/// [extensions] membatasi jenis berkas (mis. `pdf`, `jpg`). Bila `null`,
/// semua jenis berkas dapat dipilih.
Future<String?> pickFilePath({
  List<String>? extensions,
  String dialogTitle = 'Pilih berkas',
}) async {
  try {
    final file = await FilePicker.pickFile(
      dialogTitle: dialogTitle,
      type: extensions == null ? FileType.any : FileType.custom,
      allowedExtensions: extensions,
    );

    return file?.path;
  } catch (_) {
    return null;
  }
}
