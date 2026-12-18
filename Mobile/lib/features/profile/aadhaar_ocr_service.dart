import 'dart:io';

import 'package:google_mlkit_text_recognition/google_mlkit_text_recognition.dart';

import '../../core/network/api_client.dart';

class AadhaarExtractionResult {
  AadhaarExtractionResult({
    this.aadhaarNumber,
    this.fullName,
    this.dob,
    this.gender,
    this.address1,
    this.address2,
    this.city,
    this.state,
    this.postalCode,
    required this.source,
    this.confidence = 'medium',
    this.fallbackError,
  });

  final String? aadhaarNumber;
  final String? fullName;
  final String? dob; // YYYY-MM-DD
  final String? gender; // male | female | other
  final String? address1;
  final String? address2;
  final String? city;
  final String? state;
  final String? postalCode;
  final String source; // mlkit | vision_llm
  final String confidence;
  final String? fallbackError;

  bool get hasValidAadhaar =>
      aadhaarNumber != null &&
      aadhaarNumber!.length == 12 &&
      AadhaarOcrService.isValidVerhoeff(aadhaarNumber!);

  Map<String, dynamic> toMetadataJson() => {
    'source': source,
    'confidence': confidence,
    'aadhaar_number': aadhaarNumber,
    'full_name': fullName,
    'dob': dob,
    'gender': gender,
    'postal_code': postalCode,
    'state': state,
  };
}

class PanExtractionResult {
  PanExtractionResult({
    this.panNumber,
    this.fullName,
    this.dob,
    required this.source,
    this.confidence = 'medium',
    this.fallbackError,
  });

  final String? panNumber;
  final String? fullName;
  final String? dob;
  final String source; // mlkit | vision_llm
  final String confidence;
  final String? fallbackError;

  bool get hasValidPan =>
      panNumber != null && RegExp(r'^[A-Z]{5}[0-9]{4}[A-Z]$').hasMatch(panNumber!);
}

class AadhaarOcrService {
  static const List<List<int>> _d = [
    [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
    [1, 2, 3, 4, 0, 6, 7, 8, 9, 5],
    [2, 3, 4, 0, 1, 7, 8, 9, 5, 6],
    [3, 4, 0, 1, 2, 8, 9, 5, 6, 7],
    [4, 0, 1, 2, 3, 9, 5, 6, 7, 8],
    [5, 9, 8, 7, 6, 0, 4, 3, 2, 1],
    [6, 5, 9, 8, 7, 1, 0, 4, 3, 2],
    [7, 6, 5, 9, 8, 2, 1, 0, 4, 3],
    [8, 7, 6, 5, 9, 3, 2, 1, 0, 4],
    [9, 8, 7, 6, 5, 4, 3, 2, 1, 0],
  ];

  static const List<List<int>> _p = [
    [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
    [1, 5, 7, 6, 2, 8, 3, 0, 9, 4],
    [5, 8, 0, 3, 7, 9, 6, 1, 4, 2],
    [8, 9, 1, 6, 0, 4, 3, 5, 2, 7],
    [9, 4, 5, 3, 1, 2, 6, 8, 7, 0],
    [4, 2, 8, 6, 5, 7, 3, 9, 0, 1],
    [2, 7, 9, 3, 8, 0, 6, 4, 1, 5],
    [7, 0, 4, 6, 9, 1, 3, 2, 5, 8],
  ];

  static bool isValidVerhoeff(String num) {
    if (!RegExp(r'^[2-9]\d{11}$').hasMatch(num)) return false;
    var c = 0;
    final rev = num.split('').reversed.toList();
    for (var i = 0; i < rev.length; i++) {
      c = _d[c][_p[i % 8][int.parse(rev[i])]];
    }
    return c == 0;
  }

  static Future<AadhaarExtractionResult> extract({
    File? frontImage,
    File? backImage,
    required ApiClient api,
    List<String> knownStates = const [],
    void Function(String status)? onStatus,
  }) async {
    AadhaarExtractionResult local = AadhaarExtractionResult(
      source: 'mlkit',
      confidence: 'low',
    );
    if (frontImage != null || backImage != null) {
      onStatus?.call('Reading Aadhaar on device (OCR)...');
      local = await _extractWithMlKit(
        frontImage: frontImage,
        backImage: backImage,
        knownStates: knownStates,
      );
    }

    final needsBackAddress = backImage != null &&
        (local.postalCode == null ||
            local.address1 == null ||
            local.city == null ||
            local.state == null);
    final needsFrontIdentity = frontImage != null &&
        (!local.hasValidAadhaar || local.dob == null || local.fullName == null);

    if (!needsFrontIdentity && !needsBackAddress) {
      return local;
    }

    // Fallback to backend Vision LLM service when on-device OCR cannot read clearly
    onStatus?.call('On-device OCR incomplete. Reading with AI Vision...');
    try {
      final res = await api.multipartNamedFiles(
        '/hrms/profile/aadhaar-ocr',
        {},
        {
          'aadhaar_front': ?frontImage,
          'aadhaar_back': ?backImage,
        },
        timeout: const Duration(seconds: 120),
      );
      final data = (res['data'] as Map<String, dynamic>?) ?? {};
      final addr = (data['address'] as Map<String, dynamic>?) ?? {};
      final llmAadhaar = data['aadhaar_number']?.toString();

      return AadhaarExtractionResult(
        aadhaarNumber: (llmAadhaar != null && isValidVerhoeff(llmAadhaar))
            ? llmAadhaar
            : local.aadhaarNumber,
        fullName: data['full_name']?.toString() ?? local.fullName,
        dob: data['dob']?.toString() ?? local.dob,
        gender: data['gender']?.toString() ?? local.gender,
        address1: addr['address1']?.toString() ?? local.address1,
        address2: addr['address2']?.toString() ?? local.address2,
        city: addr['city']?.toString() ?? local.city,
        state: addr['state']?.toString() ?? local.state,
        postalCode: addr['postal_code']?.toString() ?? local.postalCode,
        source: (llmAadhaar != null && isValidVerhoeff(llmAadhaar))
            ? 'vision_llm'
            : local.source,
        confidence: data['confidence']?.toString() ?? local.confidence,
      );
    } catch (e) {
      return AadhaarExtractionResult(
        aadhaarNumber: local.aadhaarNumber,
        fullName: local.fullName,
        dob: local.dob,
        gender: local.gender,
        address1: local.address1,
        address2: local.address2,
        city: local.city,
        state: local.state,
        postalCode: local.postalCode,
        source: local.source,
        confidence: local.confidence,
        fallbackError: e.toString().replaceFirst('Exception: ', ''),
      );
    }
  }

  static Future<AadhaarExtractionResult> _extractWithMlKit({
    File? frontImage,
    File? backImage,
    List<String> knownStates = const [],
  }) async {
    final recognizer = TextRecognizer(script: TextRecognitionScript.latin);
    try {
      String frontText = '';
      if (frontImage != null) {
        final frontRec = await recognizer.processImage(
          InputImage.fromFile(frontImage),
        );
        frontText = frontRec.text;
      }

      var combinedText = frontText;
      String? backText;
      if (backImage != null) {
        final backRec = await recognizer.processImage(
          InputImage.fromFile(backImage),
        );
        backText = backRec.text;
        combinedText = frontText.isEmpty ? backText : '$frontText\n$backText';
      }

      // 1. Find 12-digit Aadhaar number (prefer Verhoeff-valid candidates across spaced/wrapped formats)
      String? aadhaarNumber;
      final candidates = <String>{};
      for (final m in RegExp(r'[2-9]\d{3}[\s\-]*\d{4}[\s\-]*\d{4}').allMatches(combinedText)) {
        final d = m.group(0)!.replaceAll(RegExp(r'\D'), '');
        if (d.length == 12) candidates.add(d);
      }
      // Also inspect each OCR line with non-digits removed (ignores 16-digit VIDs)
      for (final rawLine in combinedText.split('\n')) {
        final digitsOnly = rawLine.replaceAll(RegExp(r'\D'), '');
        if (digitsOnly.length == 12 && !digitsOnly.startsWith('0') && !digitsOnly.startsWith('1')) {
          candidates.add(digitsOnly);
        }
      }
      for (final c in candidates) {
        if (isValidVerhoeff(c)) {
          aadhaarNumber = c;
          break;
        }
      }

      // 2. Full Name from Aadhaar front (alphabetic line shortly before DOB/YOB)
      String? fullName;
      final frontLines = frontText
          .split('\n')
          .map((l) => l.trim())
          .where((l) => l.isNotEmpty)
          .toList();
      final dobLineIdx = frontLines.indexWhere((l) => RegExp(
            r'(DOB|Birth|Year\s*of\s*Birth|\d{2}[/\-]\d{2}[/\-]\d{4})',
            caseSensitive: false,
          ).hasMatch(l));
      final searchEnd = dobLineIdx > 0 ? dobLineIdx : frontLines.length;
      for (var i = searchEnd - 1; i >= 0; i--) {
        final cand = frontLines[i].replaceAll(RegExp(r'[^A-Za-z.\s]'), '').trim();
        final lower = cand.toLowerCase();
        if (cand.length < 3 ||
            lower.contains('government') ||
            lower.contains('india') ||
            lower.contains('unique') ||
            lower.contains('identification') ||
            lower.contains('aadhaar') ||
            lower.contains('father') ||
            lower.contains('husband') ||
            lower.contains('male') ||
            lower.contains('female')) {
          continue;
        }
        if (RegExp(r'^[A-Za-z]+(?:[\s.]+[A-Za-z]+)*$').hasMatch(cand)) {
          fullName = cand.replaceAll(RegExp(r'\s+'), ' ');
          break;
        }
      }

      // 3. DOB (DD/MM/YYYY or DD-MM-YYYY)
      String? dob;
      final dobMatch = RegExp(
        r'(?:DOB|Birth|Date\s*of\s*Birth)?[:\s]*(\d{2})[/\-](\d{2})[/\-](\d{4})',
        caseSensitive: false,
      ).firstMatch(frontText);
      if (dobMatch != null) {
        final d = int.tryParse(dobMatch.group(1)!);
        final m = int.tryParse(dobMatch.group(2)!);
        final y = int.tryParse(dobMatch.group(3)!);
        if (d != null &&
            m != null &&
            y != null &&
            m >= 1 &&
            m <= 12 &&
            d >= 1 &&
            d <= 31 &&
            y >= 1930 &&
            y <= DateTime.now().year) {
          dob =
              '${y.toString().padLeft(4, '0')}-${m.toString().padLeft(2, '0')}-${d.toString().padLeft(2, '0')}';
        }
      }

      // 3. Gender
      String? gender;
      final lowerFront = frontText.toLowerCase();
      if (lowerFront.contains('female')) {
        gender = 'female';
      } else if (lowerFront.contains('male')) {
        gender = 'male';
      } else if (lowerFront.contains('transgender')) {
        gender = 'other';
      }

      // 4. Address & PIN from back image
      String? postalCode;
      String? matchedState;
      String? address1;
      String? address2;
      if (backText != null && backText.trim().isNotEmpty) {
        final pinMatch = RegExp(r'\b[1-9]\d{5}\b').firstMatch(backText);
        postalCode = pinMatch?.group(0);

        final lowerBack = backText.toLowerCase();
        for (final st in knownStates) {
          if (lowerBack.contains(st.toLowerCase())) {
            matchedState = st;
            break;
          }
        }

        final addrIdx = lowerBack.indexOf('address');
        final addrSection =
            addrIdx >= 0 ? backText.substring(addrIdx + 7) : backText;
        final lines = addrSection
            .split('\n')
            .map((l) => l.replaceAll(RegExp(r'^[:\-\s]+'), '').trim())
            .where((l) =>
                l.length > 3 &&
                !RegExp(r'^\d{4}\s*\d{4}\s*\d{4}$').hasMatch(l) &&
                !l.toLowerCase().contains('unique identification') &&
                !l.toLowerCase().contains('uidai'))
            .toList();
        if (lines.isNotEmpty) address1 = lines.first;
        if (lines.length > 1) address2 = lines[1];
      }

      return AadhaarExtractionResult(
        aadhaarNumber: aadhaarNumber,
        fullName: fullName,
        dob: dob,
        gender: gender,
        address1: address1,
        address2: address2,
        state: matchedState,
        postalCode: postalCode,
        source: 'mlkit',
        confidence: aadhaarNumber != null ? 'high' : 'low',
      );
    } catch (_) {
      return AadhaarExtractionResult(source: 'mlkit', confidence: 'low');
    } finally {
      await recognizer.close();
    }
  }

  static Future<PanExtractionResult> extractPan({
    required File panImage,
    required ApiClient api,
    void Function(String status)? onStatus,
  }) async {
    onStatus?.call('Reading PAN on device (OCR)...');
    final local = await _extractPanWithMlKit(panImage);
    if (local.hasValidPan && local.fullName != null) {
      return local;
    }

    onStatus?.call('On-device OCR incomplete. Reading PAN with AI Vision...');
    try {
      final res = await api.multipartNamedFiles(
        '/hrms/profile/pan-ocr',
        {},
        {'pan_card': panImage},
        timeout: const Duration(seconds: 90),
      );
      final data = (res['data'] as Map<String, dynamic>?) ?? {};
      final llmPan = data['pan_number']
          ?.toString()
          .toUpperCase()
          .replaceAll(RegExp(r'[^A-Z0-9]'), '');
      final validLlmPan =
          (llmPan != null && RegExp(r'^[A-Z]{5}[0-9]{4}[A-Z]$').hasMatch(llmPan))
              ? llmPan
              : null;
      final resolvedPan = validLlmPan ?? local.panNumber;
      final resolvedName = data['full_name']?.toString() ?? local.fullName;
      final resolvedDob = data['dob']?.toString() ?? local.dob;

      return PanExtractionResult(
        panNumber: resolvedPan,
        fullName: resolvedName,
        dob: resolvedDob,
        source: validLlmPan != null ? 'vision_llm' : local.source,
        confidence: data['confidence']?.toString() ?? local.confidence,
        fallbackError: resolvedPan == null ? res['message']?.toString() : null,
      );
    } catch (e) {
      return PanExtractionResult(
        panNumber: local.panNumber,
        fullName: local.fullName,
        dob: local.dob,
        source: local.source,
        confidence: local.confidence,
        fallbackError: e.toString().replaceFirst('Exception: ', ''),
      );
    }
  }

  static Future<PanExtractionResult> _extractPanWithMlKit(File panImage) async {
    final recognizer = TextRecognizer(script: TextRecognitionScript.latin);
    try {
      final rec = await recognizer.processImage(InputImage.fromFile(panImage));
      final rawText = rec.text;
      final upper = rawText.toUpperCase();

      String? panNumber;
      final direct = RegExp(r'\b[A-Z]{5}[0-9]{4}[A-Z]\b').firstMatch(upper);
      if (direct != null) {
        panNumber = direct.group(0);
      } else {
        for (final line in upper.split('\n')) {
          final collapsed = line.replaceAll(RegExp(r'[^A-Z0-9]'), '');
          final m = RegExp(r'[A-Z]{5}[0-9]{4}[A-Z]').firstMatch(collapsed);
          if (m != null) {
            panNumber = m.group(0);
            break;
          }
        }
      }

      // Extract DOB (DD/MM/YYYY) if present
      String? dob;
      final dobMatch = RegExp(r'(\d{2})[/\-](\d{2})[/\-](\d{4})').firstMatch(rawText);
      if (dobMatch != null) {
        final d = int.tryParse(dobMatch.group(1)!);
        final m = int.tryParse(dobMatch.group(2)!);
        final y = int.tryParse(dobMatch.group(3)!);
        if (d != null && m != null && y != null && m >= 1 && m <= 12 && d >= 1 && d <= 31 && y >= 1930 && y <= DateTime.now().year) {
          dob = '${y.toString().padLeft(4, '0')}-${m.toString().padLeft(2, '0')}-${d.toString().padLeft(2, '0')}';
        }
      }

      // Extract holder Name from PAN lines (if clearly labeled or cleanly formatted)
      String? fullName;
      final lines = rawText
          .split('\n')
          .map((l) => l.trim())
          .where((l) => l.isNotEmpty)
          .toList();
      for (var i = 0; i < lines.length; i++) {
        final lower = lines[i].toLowerCase();
        if (lower == 'name' || lower.endsWith('/ name') || lower.endsWith('name:')) {
          if (i + 1 < lines.length) {
            final next = lines[i + 1].replaceAll(RegExp(r'[^A-Za-z.\s]'), '').trim();
            if (next.length >= 3 && !next.toLowerCase().contains('father')) {
              fullName = next.replaceAll(RegExp(r'\s+'), ' ');
              break;
            }
          }
        }
      }

      return PanExtractionResult(
        panNumber: panNumber,
        fullName: fullName,
        dob: dob,
        source: 'mlkit',
        confidence: panNumber != null ? 'high' : 'low',
      );
    } catch (_) {
      return PanExtractionResult(source: 'mlkit', confidence: 'low');
    } finally {
      await recognizer.close();
    }
  }
}
