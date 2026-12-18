import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/app_config.dart';
import '../../core/network/api_client.dart';
import '../../shared/utils/formatters.dart';
import 'aadhaar_ocr_service.dart';

class CompleteProfileScreen extends StatefulWidget {
  const CompleteProfileScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<CompleteProfileScreen> createState() => _CompleteProfileScreenState();
}

class _CompleteProfileScreenState extends State<CompleteProfileScreen> {
  final _picker = ImagePicker();
  bool _loading = true;
  bool _saving = false;
  bool _ocrRunning = false;
  String _ocrStatus = '';
  bool _panOcrRunning = false;
  String _panOcrStatus = '';
  String? _aadhaarMismatchAlert;
  String? _error;

  Map<String, dynamic> _profile = {};
  Map<String, dynamic> _options = {};

  bool get _isLocked => _profile['is_locked'] == true;
  String get _profileStatus =>
      (_profile['profile_status'] ?? 'pending').toString();

  // Basic Details
  File? _avatarFile;
  final _firstNameCtrl = TextEditingController();
  final _lastNameCtrl = TextEditingController();
  final _dobCtrl = TextEditingController();
  final _officialEmailCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  String _gender = 'male';
  String _maritalStatus = '';

  // Aadhaar (Photo + OCR only — no manual typing)
  String? _aadhaarNumber;
  File? _aadhaarFrontFile;
  File? _aadhaarBackFile;
  Map<String, dynamic>? _aadhaarOcrMeta;
  String? _aadhaarExtractedName;
  String? _aadhaarExtractedDobIso;
  String? _panExtractedName;
  String? _panExtractedDobIso;

  // Dependant Children
  final List<Map<String, TextEditingController>> _children = [];
  final List<String> _childGenders = [];

  // Bank Details + Proof Photo
  String _paymentMode = 'bank';
  final _accHolderCtrl = TextEditingController();
  final _bankNameCtrl = TextEditingController();
  final _bankAccCtrl = TextEditingController();
  final _bankAccConfirmCtrl = TextEditingController();
  final _ifscCtrl = TextEditingController();
  String _accountType = 'savings';
  File? _bankProofFile;

  // Statutory & PAN + PAN Card Photo
  final _panCtrl = TextEditingController();
  final _uanCtrl = TextEditingController();
  final _esicCtrl = TextEditingController();
  String _ptStateCode = 'WB';
  String _taxRegime = 'new';
  bool _panLinkedAadhaar = false;
  bool _epfEnabled = true;
  bool _esicEnabled = false;
  bool _ptEnabled = true;
  bool _lwfEnabled = false;
  File? _panCardFile;

  // Personal Contact & Demographics
  final _personalEmailCtrl = TextEditingController();
  final _personalPhoneCtrl = TextEditingController();
  String _bloodGroup = '';
  final _nationalityCtrl = TextEditingController(text: 'Indian');

  // Addresses
  final _presAddr1Ctrl = TextEditingController();
  final _presAddr2Ctrl = TextEditingController();
  final _presCityCtrl = TextEditingController();
  String _presState = '';
  final _presPinCtrl = TextEditingController();
  final _presCountryCtrl = TextEditingController(text: 'India');

  final _permAddr1Ctrl = TextEditingController();
  final _permAddr2Ctrl = TextEditingController();
  final _permCityCtrl = TextEditingController();
  String _permState = '';
  final _permPinCtrl = TextEditingController();
  final _permCountryCtrl = TextEditingController(text: 'India');

  // Family & Mandatory Emergency Contact
  final _spouseNameCtrl = TextEditingController();
  final _spouseDobCtrl = TextEditingController();
  final _spouseOccCtrl = TextEditingController();
  final _spousePhoneCtrl = TextEditingController();
  final _fatherNameCtrl = TextEditingController();
  final _fatherDobCtrl = TextEditingController();
  final _motherNameCtrl = TextEditingController();
  final _motherDobCtrl = TextEditingController();
  final _emgPersonCtrl = TextEditingController();
  final _emgRelationCtrl = TextEditingController();
  final _emgPhoneCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _loadProfile();
  }

  @override
  void dispose() {
    for (final c in [
      _firstNameCtrl,
      _lastNameCtrl,
      _dobCtrl,
      _officialEmailCtrl,
      _phoneCtrl,
      _accHolderCtrl,
      _bankNameCtrl,
      _bankAccCtrl,
      _bankAccConfirmCtrl,
      _ifscCtrl,
      _panCtrl,
      _uanCtrl,
      _esicCtrl,
      _personalEmailCtrl,
      _personalPhoneCtrl,
      _nationalityCtrl,
      _presAddr1Ctrl,
      _presAddr2Ctrl,
      _presCityCtrl,
      _presPinCtrl,
      _presCountryCtrl,
      _permAddr1Ctrl,
      _permAddr2Ctrl,
      _permCityCtrl,
      _permPinCtrl,
      _permCountryCtrl,
      _spouseNameCtrl,
      _spouseDobCtrl,
      _spouseOccCtrl,
      _spousePhoneCtrl,
      _fatherNameCtrl,
      _fatherDobCtrl,
      _motherNameCtrl,
      _motherDobCtrl,
      _emgPersonCtrl,
      _emgRelationCtrl,
      _emgPhoneCtrl,
    ]) {
      c.dispose();
    }
    for (final row in _children) {
      for (final ctrl in row.values) {
        ctrl.dispose();
      }
    }
    super.dispose();
  }

  Future<void> _loadProfile() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await widget.api.getJson('/hrms/profile');
      if (!mounted) return;
      final prof = (res['profile'] as Map<String, dynamic>?) ?? {};
      final opts = (res['options'] as Map<String, dynamic>?) ?? {};
      setState(() {
        _profile = prof;
        _options = opts;
        _hydrateFromProfile(prof);
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _hydrateFromProfile(Map<String, dynamic> p) {
    _firstNameCtrl.text = (p['first_name'] ?? '').toString();
    _lastNameCtrl.text = (p['last_name'] ?? '').toString();
    _gender = (p['gender'] ?? 'male').toString();
    _maritalStatus = (p['marital_status'] ?? '').toString();
    _dobCtrl.text = formatIndianDate(p['dob'], fallback: '');
    _officialEmailCtrl.text = (p['official_email'] ?? '').toString();
    _phoneCtrl.text = (p['phone'] ?? '').toString();
    _aadhaarNumber = p['aadhaar_number']?.toString();
    final rawOcr = p['aadhaar_ocr_raw'];
    if (rawOcr is Map) {
      _aadhaarExtractedName = rawOcr['full_name']?.toString().trim();
      _aadhaarExtractedDobIso = rawOcr['dob']?.toString().trim();
    }

    _children.clear();
    _childGenders.clear();
    final kids = (p['children_details'] as List<dynamic>?) ?? [];
    for (final k in kids) {
      if (k is Map) {
        _children.add({
          'name': TextEditingController(text: (k['name'] ?? '').toString()),
          'dob': TextEditingController(
            text: formatIndianDate(k['dob'], fallback: ''),
          ),
          'birth_cert_no': TextEditingController(
            text: (k['birth_cert_no'] ?? '').toString(),
          ),
        });
        _childGenders.add((k['gender'] ?? 'male').toString());
      }
    }

    _paymentMode = (p['payment_mode'] ?? 'bank').toString();
    _accHolderCtrl.text = (p['account_holder_name'] ?? '').toString();
    _bankNameCtrl.text = (p['bank_name'] ?? '').toString();
    _bankAccCtrl.text = (p['bank_account_no'] ?? '').toString();
    _bankAccConfirmCtrl.text = (p['bank_account_no'] ?? '').toString();
    _ifscCtrl.text = (p['bank_ifsc'] ?? '').toString();
    _accountType = (p['account_type'] ?? 'savings').toString();

    _panCtrl.text = (p['pan_number'] ?? '').toString();
    _uanCtrl.text = (p['uan_number'] ?? '').toString();
    _esicCtrl.text = (p['esic_number'] ?? '').toString();
    _ptStateCode = (p['pt_state_code'] ?? 'WB').toString();
    _taxRegime = (p['tax_regime'] ?? 'new').toString();
    _panLinkedAadhaar = p['pan_linked_aadhaar'] == true;
    _epfEnabled = p['epf_enabled'] != false;
    _esicEnabled = p['esic_enabled'] == true;
    _ptEnabled = p['pt_enabled'] != false;
    _lwfEnabled = p['lwf_enabled'] == true;

    _personalEmailCtrl.text = (p['personal_email'] ?? '').toString();
    _personalPhoneCtrl.text = (p['personal_phone'] ?? '').toString();
    _bloodGroup = (p['blood_group'] ?? '').toString();
    _nationalityCtrl.text = (p['nationality'] ?? 'Indian').toString();

    final pres = (p['present_address'] as Map<String, dynamic>?) ?? {};
    _presAddr1Ctrl.text = (pres['address1'] ?? '').toString();
    _presAddr2Ctrl.text = (pres['address2'] ?? '').toString();
    _presCityCtrl.text = (pres['city'] ?? '').toString();
    _presState = (pres['state'] ?? '').toString();
    _presPinCtrl.text = (pres['postal_code'] ?? '').toString();
    _presCountryCtrl.text = (pres['country'] ?? 'India').toString();

    final perm = (p['permanent_address'] as Map<String, dynamic>?) ?? {};
    _permAddr1Ctrl.text = (perm['address1'] ?? '').toString();
    _permAddr2Ctrl.text = (perm['address2'] ?? '').toString();
    _permCityCtrl.text = (perm['city'] ?? '').toString();
    _permState = (perm['state'] ?? '').toString();
    _permPinCtrl.text = (perm['postal_code'] ?? '').toString();
    _permCountryCtrl.text = (perm['country'] ?? 'India').toString();

    final fam = (p['family_details'] as Map<String, dynamic>?) ?? {};
    _spouseNameCtrl.text = (fam['spouse_name'] ?? '').toString();
    _spouseDobCtrl.text = formatIndianDate(fam['spouse_dob'], fallback: '');
    _spouseOccCtrl.text = (fam['spouse_occupation'] ?? '').toString();
    _spousePhoneCtrl.text = (fam['spouse_phone'] ?? '').toString();
    _fatherNameCtrl.text = (fam['father_name'] ?? '').toString();
    _fatherDobCtrl.text = formatIndianDate(fam['father_dob'], fallback: '');
    _motherNameCtrl.text = (fam['mother_name'] ?? '').toString();
    _motherDobCtrl.text = formatIndianDate(fam['mother_dob'], fallback: '');

    _emgPersonCtrl.text = (p['emergency_contact_person'] ?? '').toString();
    _emgRelationCtrl.text = (p['emergency_contact_relation'] ?? '').toString();
    _emgPhoneCtrl.text = (p['emergency_contact_phone'] ?? '').toString();
  }

  Future<File?> _pickImageSheet(String title) async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      useSafeArea: true,
      builder: (ctx) => SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.camera_alt_rounded),
              title: Text('Take Photo ($title)'),
              onTap: () => Navigator.pop(ctx, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_rounded),
              title: Text('Choose from Gallery ($title)'),
              onTap: () => Navigator.pop(ctx, ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null) return null;
    final picked = await _picker.pickImage(
      source: source,
      maxWidth: 1800,
      maxHeight: 1800,
      imageQuality: 85,
    );
    if (picked == null) return null;
    return File(picked.path);
  }

  Future<void> _captureAadhaar(bool isFront) async {
    if (_isLocked) return;
    final file = await _pickImageSheet(
      isFront ? 'Aadhaar Front' : 'Aadhaar Back',
    );
    if (file == null) return;
    setState(() {
      if (isFront) {
        _aadhaarFrontFile = file;
      } else {
        _aadhaarBackFile = file;
      }
    });
    if (_aadhaarFrontFile != null || _aadhaarBackFile != null) {
      await _runAadhaarOcr();
    }
  }

  Future<void> _runAadhaarOcr() async {
    final hasAnyPhoto = _aadhaarFrontFile != null ||
        _aadhaarBackFile != null ||
        _profile['aadhaar_front_url'] != null;
    if (!hasAnyPhoto) {
      _showMsg('Please capture Aadhaar front or back photo first.', isError: true);
      return;
    }
    setState(() {
      _ocrRunning = true;
      _ocrStatus = 'Starting OCR...';
    });
    try {
      final states = ((_options['indian_states'] as List<dynamic>?) ?? [])
          .map((e) => e.toString())
          .toList();
      final res = await AadhaarOcrService.extract(
        frontImage: _aadhaarFrontFile,
        backImage: _aadhaarBackFile,
        api: widget.api,
        knownStates: states,
        onStatus: (s) {
          if (mounted) setState(() => _ocrStatus = s);
        },
      );
      if (!mounted) return;
      String? matchedState;
      if (res.state != null) {
        for (final s in states) {
          if (s.toLowerCase() == res.state!.trim().toLowerCase()) {
            matchedState = s;
            break;
          }
        }
      }

      final extractedName = (res.fullName ?? '').trim();
      final extractedDobIso = res.dob;

      if (extractedName.isNotEmpty) {
        _aadhaarExtractedName = extractedName;
      }
      if (extractedDobIso != null && extractedDobIso.isNotEmpty) {
        _aadhaarExtractedDobIso = extractedDobIso;
      }

      final filledNameNow = _fillNameIfEmpty(extractedName);
      final filledDobNow = _fillDobIfEmpty(extractedDobIso);
      final mismatches = _evaluateIdentityMismatches();

      setState(() {
        _aadhaarOcrMeta = res.toMetadataJson();
        _aadhaarMismatchAlert =
            mismatches.isEmpty ? null : mismatches.join('\n\n');
        if (res.hasValidAadhaar) {
          _aadhaarNumber = res.aadhaarNumber;
        }
        if (res.gender != null) {
          _gender = res.gender!;
        }
        if (res.address1 != null && _permAddr1Ctrl.text.trim().isEmpty) {
          _permAddr1Ctrl.text = res.address1!;
        }
        if (res.address2 != null && _permAddr2Ctrl.text.trim().isEmpty) {
          _permAddr2Ctrl.text = res.address2!;
        }
        if (res.city != null && _permCityCtrl.text.trim().isEmpty) {
          _permCityCtrl.text = res.city!;
        }
        if (matchedState != null && _permState.isEmpty) {
          _permState = matchedState;
        }
        if (res.postalCode != null && _permPinCtrl.text.trim().isEmpty) {
          _permPinCtrl.text = res.postalCode!;
        }
        // Mirror into Present Address if blank so user immediately sees extracted address
        if (_presAddr1Ctrl.text.trim().isEmpty && res.address1 != null) {
          _presAddr1Ctrl.text = res.address1!;
        }
        if (_presAddr2Ctrl.text.trim().isEmpty && res.address2 != null) {
          _presAddr2Ctrl.text = res.address2!;
        }
        if (_presCityCtrl.text.trim().isEmpty && res.city != null) {
          _presCityCtrl.text = res.city!;
        }
        if (_presState.isEmpty && matchedState != null) {
          _presState = matchedState;
        }
        if (_presPinCtrl.text.trim().isEmpty && res.postalCode != null) {
          _presPinCtrl.text = res.postalCode!;
        }
      });

      if (mismatches.isNotEmpty) {
        await _showIdentityMismatchDialog(mismatches: mismatches);
      } else if (res.hasValidAadhaar) {
        final notes = <String>[];
        if (filledNameNow) notes.add('Name filled');
        if (filledDobNow) notes.add('DOB filled');
        final extra = notes.isEmpty ? '' : ' (${notes.join(', ')})';
        _showMsg(
          'Aadhaar read via ${res.source == 'vision_llm' ? 'AI Vision' : 'On-device OCR'}: ${res.aadhaarNumber}$extra',
        );
      } else {
        final detail = res.fallbackError != null
            ? ' (${res.fallbackError})'
            : '';
        _showMsg(
          'Photos saved, but 12-digit Aadhaar could not be auto-read$detail. You can retake a clearer photo or submit for HR verification.',
          isError: true,
        );
      }
    } finally {
      if (mounted) {
        setState(() {
          _ocrRunning = false;
          _ocrStatus = '';
        });
      }
    }
  }

  String _normName(String s) => s
      .toLowerCase()
      .replaceAll(RegExp(r'[^a-z0-9\s]'), ' ')
      .replaceAll(RegExp(r'\s+'), ' ')
      .trim();

  String get _currentFilledFullName => [_firstNameCtrl.text.trim(), _lastNameCtrl.text.trim()]
      .where((p) => p.isNotEmpty)
      .join(' ');

  bool _fillNameIfEmpty(String? extractedName) {
    final clean = (extractedName ?? '').trim();
    if (clean.isEmpty || _currentFilledFullName.isNotEmpty) return false;
    final parts = clean.split(RegExp(r'\s+'));
    _firstNameCtrl.text = parts.length > 1
        ? parts.sublist(0, parts.length - 1).join(' ')
        : parts.first;
    _lastNameCtrl.text = parts.length > 1 ? parts.last : '';
    return true;
  }

  bool _fillDobIfEmpty(String? extractedDobIso) {
    final clean = (extractedDobIso ?? '').trim();
    if (clean.isEmpty) return false;
    if (_dobCtrl.text.trim().isNotEmpty &&
        toApiIsoDate(_dobCtrl.text.trim()) != null) {
      return false;
    }
    _dobCtrl.text = formatIndianDate(clean, fallback: '');
    return true;
  }

  void _applyFullName(String fullName) {
    final parts = fullName.trim().split(RegExp(r'\s+'));
    _firstNameCtrl.text = parts.length > 1
        ? parts.sublist(0, parts.length - 1).join(' ')
        : parts.first;
    _lastNameCtrl.text = parts.length > 1 ? parts.last : '';
  }

  List<String> _evaluateIdentityMismatches() {
    final mismatches = <String>[];
    final filledName = _currentFilledFullName;
    final aadhaarName = (_aadhaarExtractedName ?? '').trim();
    final panName = (_panExtractedName ?? '').trim();

    if (filledName.isNotEmpty &&
        aadhaarName.isNotEmpty &&
        _normName(filledName) != _normName(aadhaarName)) {
      mismatches.add(
        'Name mismatch (Profile vs Aadhaar):\n  • Profile: "$filledName"\n  • Aadhaar: "$aadhaarName"',
      );
    }
    if (filledName.isNotEmpty &&
        panName.isNotEmpty &&
        _normName(filledName) != _normName(panName)) {
      mismatches.add(
        'Name mismatch (Profile vs PAN Card):\n  • Profile: "$filledName"\n  • PAN Card: "$panName"',
      );
    }
    if (aadhaarName.isNotEmpty &&
        panName.isNotEmpty &&
        _normName(aadhaarName) != _normName(panName)) {
      mismatches.add(
        'Name mismatch (Aadhaar vs PAN Card):\n  • Aadhaar: "$aadhaarName"\n  • PAN Card: "$panName"',
      );
    }

    final filledDobIso = toApiIsoDate(_dobCtrl.text.trim());
    final aadhaarDobIso = (_aadhaarExtractedDobIso ?? '').trim();
    final panDobIso = (_panExtractedDobIso ?? '').trim();

    if (filledDobIso != null &&
        aadhaarDobIso.isNotEmpty &&
        filledDobIso != aadhaarDobIso) {
      mismatches.add(
        'DOB mismatch (Profile vs Aadhaar):\n  • Profile: "${_dobCtrl.text.trim()}"\n  • Aadhaar: "${formatIndianDate(aadhaarDobIso)}"',
      );
    }
    if (filledDobIso != null &&
        panDobIso.isNotEmpty &&
        filledDobIso != panDobIso) {
      mismatches.add(
        'DOB mismatch (Profile vs PAN Card):\n  • Profile: "${_dobCtrl.text.trim()}"\n  • PAN Card: "${formatIndianDate(panDobIso)}"',
      );
    }
    if (aadhaarDobIso.isNotEmpty &&
        panDobIso.isNotEmpty &&
        aadhaarDobIso != panDobIso) {
      mismatches.add(
        'DOB mismatch (Aadhaar vs PAN Card):\n  • Aadhaar: "${formatIndianDate(aadhaarDobIso)}"\n  • PAN Card: "${formatIndianDate(panDobIso)}"',
      );
    }

    return mismatches;
  }

  Future<void> _showIdentityMismatchDialog({
    required List<String> mismatches,
  }) async {
    if (!mounted) return;
    final aadhaarName = (_aadhaarExtractedName ?? '').trim();
    final aadhaarDobIso = (_aadhaarExtractedDobIso ?? '').trim();
    final panName = (_panExtractedName ?? '').trim();
    final panDobIso = (_panExtractedDobIso ?? '').trim();

    await showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Row(
          children: [
            Icon(Icons.warning_amber_rounded, color: Colors.orange),
            SizedBox(width: 8),
            Expanded(child: Text('KYC Name / DOB Mismatch')),
          ],
        ),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Extracted details do not match across Profile / Aadhaar / PAN:',
                style: TextStyle(fontSize: 13),
              ),
              const SizedBox(height: 10),
              Text(
                mismatches.join('\n\n'),
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Keep Filled Details'),
          ),
          if (aadhaarName.isNotEmpty || aadhaarDobIso.isNotEmpty)
            FilledButton.tonal(
              onPressed: () {
                setState(() {
                  if (aadhaarName.isNotEmpty) _applyFullName(aadhaarName);
                  if (aadhaarDobIso.isNotEmpty) {
                    _dobCtrl.text =
                        formatIndianDate(aadhaarDobIso, fallback: '');
                  }
                  final remaining = _evaluateIdentityMismatches();
                  _aadhaarMismatchAlert =
                      remaining.isEmpty ? null : remaining.join('\n\n');
                });
                Navigator.pop(ctx);
                _showMsg('Updated Name/DOB from Aadhaar.');
              },
              child: const Text('Use Aadhaar'),
            ),
          if (panName.isNotEmpty || panDobIso.isNotEmpty)
            FilledButton(
              onPressed: () {
                setState(() {
                  if (panName.isNotEmpty) _applyFullName(panName);
                  if (panDobIso.isNotEmpty) {
                    _dobCtrl.text = formatIndianDate(panDobIso, fallback: '');
                  }
                  final remaining = _evaluateIdentityMismatches();
                  _aadhaarMismatchAlert =
                      remaining.isEmpty ? null : remaining.join('\n\n');
                });
                Navigator.pop(ctx);
                _showMsg('Updated Name/DOB from PAN.');
              },
              child: const Text('Use PAN'),
            ),
        ],
      ),
    );
  }

  Future<void> _capturePanCard() async {
    if (_isLocked) return;
    final f = await _pickImageSheet('PAN Card');
    if (f == null) return;
    setState(() => _panCardFile = f);
    await _runPanOcr();
  }

  Future<void> _runPanOcr() async {
    if (_panCardFile == null) {
      _showMsg('Please capture PAN card photo first.', isError: true);
      return;
    }
    setState(() {
      _panOcrRunning = true;
      _panOcrStatus = 'Starting PAN OCR...';
    });
    try {
      final res = await AadhaarOcrService.extractPan(
        panImage: _panCardFile!,
        api: widget.api,
        onStatus: (s) {
          if (mounted) setState(() => _panOcrStatus = s);
        },
      );
      if (!mounted) return;

      final panName = (res.fullName ?? '').trim();
      final panDob = (res.dob ?? '').trim();
      if (panName.isNotEmpty) _panExtractedName = panName;
      if (panDob.isNotEmpty) _panExtractedDobIso = panDob;

      final filledNameNow = _fillNameIfEmpty(panName);
      final filledDobNow = _fillDobIfEmpty(panDob);
      final mismatches = _evaluateIdentityMismatches();

      setState(() {
        if (res.hasValidPan) {
          _panCtrl.text = res.panNumber!;
        }
        _aadhaarMismatchAlert =
            mismatches.isEmpty ? null : mismatches.join('\n\n');
      });

      if (mismatches.isNotEmpty) {
        await _showIdentityMismatchDialog(mismatches: mismatches);
      } else if (res.hasValidPan) {
        final notes = <String>[];
        if (filledNameNow) notes.add('Name filled');
        if (filledDobNow) notes.add('DOB filled');
        final extra = notes.isEmpty ? '' : ' (${notes.join(', ')})';
        _showMsg(
          'PAN read via ${res.source == 'vision_llm' ? 'AI Vision' : 'On-device OCR'}: ${res.panNumber}$extra',
        );
      } else {
        final detail = res.fallbackError != null ? ' (${res.fallbackError})' : '';
        _showMsg(
          'PAN card photo saved, but PAN number could not be auto-read$detail. Please verify or enter PAN manually.',
          isError: true,
        );
      }
    } finally {
      if (mounted) {
        setState(() {
          _panOcrRunning = false;
          _panOcrStatus = '';
        });
      }
    }
  }

  Future<void> _pickDate(
    TextEditingController ctrl, {
    bool adultOnly = false,
  }) async {
    if (_isLocked) return;
    final now = DateTime.now();
    final adultMax = DateTime(now.year - 18, now.month, now.day);
    final initial = parseFlexibleDate(ctrl.text) ??
        (adultOnly ? DateTime(now.year - 25, now.month, now.day) : now);
    final safeInitial =
        adultOnly && initial.isAfter(adultMax) ? adultMax : initial;

    final picked = await showDatePicker(
      context: context,
      initialDate: safeInitial,
      firstDate: DateTime(1940),
      lastDate: adultOnly ? adultMax : DateTime(now.year + 5),
    );
    if (picked != null) {
      setState(() => ctrl.text = formatIndianDate(picked));
    }
  }

  void _copyPresentToPermanent() {
    if (_isLocked) return;
    setState(() {
      _permAddr1Ctrl.text = _presAddr1Ctrl.text;
      _permAddr2Ctrl.text = _presAddr2Ctrl.text;
      _permCityCtrl.text = _presCityCtrl.text;
      _permState = _presState;
      _permPinCtrl.text = _presPinCtrl.text;
      _permCountryCtrl.text = _presCountryCtrl.text;
    });
  }

  void _showMsg(String msg, {bool isError = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(msg),
        backgroundColor: isError ? Colors.red.shade700 : Colors.teal.shade700,
      ),
    );
  }

  String _cleanIndianPhone(String raw) {
    var digits = raw.replaceAll(RegExp(r'\D+'), '').replaceFirst(RegExp(r'^0+'), '');
    if (digits.length > 10 && digits.startsWith('91')) {
      final rest = digits.substring(2).replaceFirst(RegExp(r'^0+'), '');
      if (rest.length == 10) digits = rest;
    }
    return digits;
  }

  bool _isValid10DigitPhone(String normalized) =>
      RegExp(r'^[1-9]\d{9}$').hasMatch(normalized);

  Future<void> _save(String action) async {
    if (_isLocked) return;

    final cleanPhone = _cleanIndianPhone(_phoneCtrl.text);
    final cleanPersonalPhone = _cleanIndianPhone(_personalPhoneCtrl.text);
    final cleanSpousePhone = _cleanIndianPhone(_spousePhoneCtrl.text);
    final cleanEmgPhone = _cleanIndianPhone(_emgPhoneCtrl.text);

    for (final entry in <String, String>{
      'Official Mobile': cleanPhone,
      'Personal Mobile': cleanPersonalPhone,
      'Spouse Phone': cleanSpousePhone,
      'Emergency Phone': cleanEmgPhone,
    }.entries) {
      if (entry.value.isNotEmpty && !_isValid10DigitPhone(entry.value)) {
        _showMsg(
          '${entry.key} must be a valid 10-digit Indian mobile number (without 0 or +91).',
          isError: true,
        );
        return;
      }
    }

    if (cleanPhone.isNotEmpty) _phoneCtrl.text = cleanPhone;
    if (cleanPersonalPhone.isNotEmpty) _personalPhoneCtrl.text = cleanPersonalPhone;
    if (cleanSpousePhone.isNotEmpty) _spousePhoneCtrl.text = cleanSpousePhone;
    if (cleanEmgPhone.isNotEmpty) _emgPhoneCtrl.text = cleanEmgPhone;

    if (_bankAccCtrl.text.trim().isNotEmpty &&
        _bankAccCtrl.text.trim() != _bankAccConfirmCtrl.text.trim()) {
      _showMsg('Bank Account numbers do not match.', isError: true);
      return;
    }

    if (action == 'submit') {
      final hasAvatar = _avatarFile != null || _profile['avatar_url'] != null;
      if (!hasAvatar) {
        _showMsg('Please capture or upload your profile photo.', isError: true);
        return;
      }
      if (_firstNameCtrl.text.trim().isEmpty) {
        _showMsg('First Name is required.', isError: true);
        return;
      }
      final dobDt = parseFlexibleDate(_dobCtrl.text);
      if (dobDt == null) {
        _showMsg('Birth Date (DOB) is required.', isError: true);
        return;
      }
      final now = DateTime.now();
      final adultCutoff = DateTime(now.year - 18, now.month, now.day);
      if (dobDt.isAfter(adultCutoff)) {
        _showMsg('Employee must be at least 18 years old.', isError: true);
        return;
      }
      final hasFront =
          _aadhaarFrontFile != null || _profile['aadhaar_front_url'] != null;
      final hasBack =
          _aadhaarBackFile != null || _profile['aadhaar_back_url'] != null;
      if (!hasFront || !hasBack) {
        _showMsg(
          'Please capture both Aadhaar front and back photos.',
          isError: true,
        );
        return;
      }
      if (_emgPersonCtrl.text.trim().isEmpty ||
          _emgPhoneCtrl.text.trim().isEmpty) {
        _showMsg(
          'Emergency Contact Person and Emergency Phone are mandatory.',
          isError: true,
        );
        return;
      }
    }

    setState(() => _saving = true);
    try {
      final kidsPayload = _children.asMap().entries.map((entry) {
        final idx = entry.key;
        final row = entry.value;
        return {
          'name': row['name']!.text.trim(),
          'dob': toApiIsoDate(row['dob']!.text) ?? '',
          'gender': _childGenders[idx],
          'birth_cert_no': row['birth_cert_no']!.text.trim(),
        };
      }).toList();

      final fields = <String, String>{
        'action': action,
        'first_name': _firstNameCtrl.text.trim(),
        'last_name': _lastNameCtrl.text.trim(),
        'gender': _gender,
        if (_maritalStatus.isNotEmpty) 'marital_status': _maritalStatus,
        if (toApiIsoDate(_dobCtrl.text) != null)
          'dob': toApiIsoDate(_dobCtrl.text)!,
        'official_email': _officialEmailCtrl.text.trim(),
        'phone': _phoneCtrl.text.trim(),
        'aadhaar_number': ?_aadhaarNumber,
        if (_aadhaarOcrMeta != null)
          'aadhaar_ocr_raw': jsonEncode(_aadhaarOcrMeta),
        'children_details': jsonEncode(kidsPayload),
        'payment_mode': _paymentMode,
        'account_holder_name': _accHolderCtrl.text.trim(),
        'bank_name': _bankNameCtrl.text.trim(),
        'bank_account_no': _bankAccCtrl.text.trim(),
        'bank_account_confirm': _bankAccConfirmCtrl.text.trim(),
        'bank_ifsc': _ifscCtrl.text.trim(),
        'account_type': _accountType,
        'pan_number': _panCtrl.text.trim().toUpperCase(),
        'uan_number': _uanCtrl.text.trim(),
        'esic_number': _esicCtrl.text.trim(),
        'pt_state_code': _ptStateCode,
        'tax_regime': _taxRegime,
        'pan_linked_aadhaar': _panLinkedAadhaar ? '1' : '0',
        'epf_enabled': _epfEnabled ? '1' : '0',
        'esic_enabled': _esicEnabled ? '1' : '0',
        'pt_enabled': _ptEnabled ? '1' : '0',
        'lwf_enabled': _lwfEnabled ? '1' : '0',
        'personal_email': _personalEmailCtrl.text.trim(),
        'personal_phone': _personalPhoneCtrl.text.trim(),
        if (_bloodGroup.isNotEmpty) 'blood_group': _bloodGroup,
        'nationality': _nationalityCtrl.text.trim(),
        'present_address': jsonEncode({
          'address1': _presAddr1Ctrl.text.trim(),
          'address2': _presAddr2Ctrl.text.trim(),
          'city': _presCityCtrl.text.trim(),
          'state': _presState,
          'postal_code': _presPinCtrl.text.trim(),
          'country': _presCountryCtrl.text.trim(),
        }),
        'permanent_address': jsonEncode({
          'address1': _permAddr1Ctrl.text.trim(),
          'address2': _permAddr2Ctrl.text.trim(),
          'city': _permCityCtrl.text.trim(),
          'state': _permState,
          'postal_code': _permPinCtrl.text.trim(),
          'country': _permCountryCtrl.text.trim(),
        }),
        'family_details': jsonEncode({
          'spouse_name': _spouseNameCtrl.text.trim(),
          'spouse_dob': toApiIsoDate(_spouseDobCtrl.text) ?? '',
          'spouse_occupation': _spouseOccCtrl.text.trim(),
          'spouse_phone': _spousePhoneCtrl.text.trim(),
          'father_name': _fatherNameCtrl.text.trim(),
          'father_dob': toApiIsoDate(_fatherDobCtrl.text) ?? '',
          'mother_name': _motherNameCtrl.text.trim(),
          'mother_dob': toApiIsoDate(_motherDobCtrl.text) ?? '',
        }),
        'emergency_contact_person': _emgPersonCtrl.text.trim(),
        'emergency_contact_relation': _emgRelationCtrl.text.trim(),
        'emergency_contact_phone': _emgPhoneCtrl.text.trim(),
      };

      final files = <String, File>{
        'avatar': ?_avatarFile,
        'aadhaar_front': ?_aadhaarFrontFile,
        'aadhaar_back': ?_aadhaarBackFile,
        'bank_proof': ?_bankProofFile,
        'pan_card': ?_panCardFile,
      };

      final res = await widget.api.multipartNamedFiles(
        '/hrms/profile',
        fields,
        files,
      );
      if (!mounted) return;
      _showMsg(res['message']?.toString() ?? 'Saved successfully.');
      if (action == 'submit') {
        Navigator.pop(context, true);
      } else {
        await _loadProfile();
      }
    } catch (e) {
      _showMsg(e.toString().replaceFirst('Exception: ', ''), isError: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final maritalOpts =
        (_options['marital_statuses'] as List<dynamic>?) ??
        [
          {'id': 'single', 'label': 'Single'},
          {'id': 'married', 'label': 'Married'},
          {'id': 'not_reported', 'label': 'Not Reported'},
        ];
    final bloodOpts =
        (_options['blood_groups'] as List<dynamic>?)
            ?.map((e) => e.toString())
            .toList() ??
        ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'Others'];
    final statesList =
        (_options['indian_states'] as List<dynamic>?)
            ?.map((e) => e.toString())
            .toList() ??
        <String>[];
    final ptStateOpts =
        (_options['pt_states'] as List<dynamic>?) ??
        [
          {'id': 'WB', 'label': 'West Bengal (WB)'},
          {'id': 'MH', 'label': 'Maharashtra (MH)'},
        ];

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'Employee Profile',
          style: TextStyle(fontWeight: FontWeight.w800),
        ),
      ),
      bottomNavigationBar: _isLocked
          ? null
          : SafeArea(
              top: false,
              child: Container(
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                decoration: const BoxDecoration(
                  color: Colors.white,
                  border: Border(top: BorderSide(color: Color(0xFFE2E8F0))),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: _saving ? null : () => _save('draft'),
                        child: const Text('Save Draft'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      flex: 2,
                      child: FilledButton(
                        onPressed: _saving ? null : () => _save('submit'),
                        child: _saving
                            ? const SizedBox.square(
                                dimension: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : const Text('Submit for Approval'),
                      ),
                    ),
                  ],
                ),
              ),
            ),
      body: SafeArea(
        top: false,
        bottom: _isLocked,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
                children: [
                  if (_error != null)
                    _BannerBox(text: _error!, color: Colors.red),
                  if (_profileStatus == 'submitted')
                    const _BannerBox(
                      text:
                          'Profile submitted and pending HR approval. Editing is locked while under review.',
                      color: Colors.amber,
                    ),
                  if (_profileStatus == 'approved')
                    const _BannerBox(
                      text: 'Your onboarding profile has been approved by HR.',
                      color: Colors.teal,
                    ),
                  if (_profileStatus == 'rejected')
                    _BannerBox(
                      text:
                          'HR requested updates: ${_profile['profile_rejection_reason'] ?? 'Please review and resubmit.'}',
                      color: Colors.red,
                    ),
                  if (_aadhaarMismatchAlert != null)
                    _BannerBox(
                      text:
                          'Aadhaar Mismatch Alert:\n$_aadhaarMismatchAlert',
                      color: Colors.orange,
                    ),

                  // 1. Basic Details
                  _FormSection(
                    title: '1. Basic Details',
                    children: [
                      _ReadOnlyField(
                        label: 'Employee Code (Auto)',
                        value: (_profile['emp_code'] ?? '-').toString(),
                      ),
                      const SizedBox(height: 10),
                      _ReadOnlyField(
                        label: 'Join Date',
                        value: formatIndianDate(_profile['date_of_joining']),
                      ),
                      const SizedBox(height: 10),
                      _ReadOnlyField(
                        label: 'Employment Status (Post Approval)',
                        value:
                            '${(_profile['employment_status'] ?? 'probation').toString().toUpperCase()} • Profile: ${_profileStatus.toUpperCase()}',
                      ),
                      const SizedBox(height: 12),
                      _DocCaptureTile(
                        label: 'Your Profile Photo *',
                        file: _avatarFile,
                        hasRemote: _profile['avatar_url'] != null,
                        remoteUrl: _profile['avatar_url'] != null
                            ? widget.api.resolveUrl(
                                _profile['avatar_url'].toString(),
                              )
                            : null,
                        authHeaders: widget.api.headers,
                        onTap: _isLocked
                            ? null
                            : () async {
                                final f = await _pickImageSheet('Profile Photo');
                                if (f != null) {
                                  setState(() => _avatarFile = f);
                                }
                              },
                      ),
                      const SizedBox(height: 12),
                      TextField(
                        controller: _firstNameCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'First Name *',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _lastNameCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Last Name',
                        ),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: _gender,
                        items: const [
                          DropdownMenuItem(value: 'male', child: Text('Male')),
                          DropdownMenuItem(
                            value: 'female',
                            child: Text('Female'),
                          ),
                          DropdownMenuItem(
                            value: 'other',
                            child: Text('Other'),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _gender = v ?? 'male'),
                        decoration: const InputDecoration(labelText: 'Gender'),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: maritalOpts.any(
                          (m) => m['id'] == _maritalStatus,
                        )
                            ? _maritalStatus
                            : '',
                        items: [
                          const DropdownMenuItem(
                            value: '',
                            child: Text(
                              '-- Select --',
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          ...maritalOpts.map(
                            (m) => DropdownMenuItem(
                              value: m['id'].toString(),
                              child: Text(
                                m['label'].toString(),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _maritalStatus = v ?? ''),
                        decoration: const InputDecoration(
                          labelText: 'Marital Status',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _dobCtrl,
                        readOnly: true,
                        onTap: () => _pickDate(_dobCtrl, adultOnly: true),
                        decoration: const InputDecoration(
                          labelText: 'Birth Date (DOB, 18+ Required) *',
                          suffixIcon: Icon(Icons.calendar_today_rounded),
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _officialEmailCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.emailAddress,
                        decoration: const InputDecoration(
                          labelText: 'Official Email (Mail ID)',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _phoneCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.phone,
                        maxLength: 10,
                        decoration: const InputDecoration(
                          labelText: 'Official Mobile (10 digits)',
                          hintText: '10-digit mobile without 0 or +91',
                          counterText: '',
                        ),
                      ),
                    ],
                  ),

                  // 2. Aadhaar Front & Back (OCR + AI Vision only — No typing)
                  _FormSection(
                    title: '2. Aadhaar Verification (Photo Scan Only)',
                    subtitle:
                        'Capture front and back photos. Data is read automatically — manual typing is disabled.',
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: _DocCaptureTile(
                              label: 'Aadhaar Front *',
                              file: _aadhaarFrontFile,
                              hasRemote: _profile['aadhaar_front_url'] != null,
                              onTap: _isLocked
                                  ? null
                                  : () => _captureAadhaar(true),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: _DocCaptureTile(
                              label: 'Aadhaar Back *',
                              file: _aadhaarBackFile,
                              hasRemote: _profile['aadhaar_back_url'] != null,
                              onTap: _isLocked
                                  ? null
                                  : () => _captureAadhaar(false),
                            ),
                          ),
                        ],
                      ),
                      if (_ocrRunning) ...[
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            const SizedBox.square(
                              dimension: 16,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                _ocrStatus,
                                style: const TextStyle(fontSize: 12),
                              ),
                            ),
                          ],
                        ),
                      ],
                      const SizedBox(height: 12),
                      _ReadOnlyField(
                        label: 'Extracted Aadhaar Number (No Manual Entry)',
                        value: _aadhaarNumber ??
                            ((_aadhaarFrontFile != null &&
                                    _aadhaarBackFile != null)
                                ? 'Photos attached (Pending OCR / HR verification)'
                                : 'Capture Front & Back Photos'),
                      ),
                      if (!_isLocked && _aadhaarFrontFile != null) ...[
                        const SizedBox(height: 8),
                        OutlinedButton.icon(
                          onPressed: _ocrRunning ? null : _runAadhaarOcr,
                          icon: const Icon(Icons.document_scanner_rounded),
                          label: const Text('Re-read Aadhaar from Photos'),
                        ),
                      ],
                    ],
                  ),

                  // 3. Dependant Children
                  _FormSection(
                    title: '3. Dependant Children Details (Optional)',
                    trailing: _isLocked
                        ? null
                        : TextButton.icon(
                            onPressed: () {
                              setState(() {
                                _children.add({
                                  'name': TextEditingController(),
                                  'dob': TextEditingController(),
                                  'birth_cert_no': TextEditingController(),
                                });
                                _childGenders.add('male');
                              });
                            },
                            icon: const Icon(Icons.add_rounded, size: 18),
                            label: const Text('Add Child'),
                          ),
                    children: [
                      if (_children.isEmpty)
                        const Text(
                          'No dependant children added.',
                          style: TextStyle(color: Colors.grey, fontSize: 13),
                        ),
                      ..._children.asMap().entries.map((entry) {
                        final idx = entry.key;
                        final row = entry.value;
                        return Container(
                          margin: const EdgeInsets.only(bottom: 10),
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: const Color(0xFFF8FAFC),
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: const Color(0xFFE2E8F0)),
                          ),
                          child: Column(
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      'Child ${idx + 1}',
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w700,
                                      ),
                                    ),
                                  ),
                                  if (!_isLocked)
                                    IconButton(
                                      icon: const Icon(
                                        Icons.delete_outline,
                                        color: Colors.red,
                                      ),
                                      onPressed: () {
                                        setState(() {
                                          _children.removeAt(idx);
                                          _childGenders.removeAt(idx);
                                        });
                                      },
                                    ),
                                ],
                              ),
                              TextField(
                                controller: row['name'],
                                enabled: !_isLocked,
                                decoration: const InputDecoration(
                                  labelText: 'Child Name',
                                ),
                              ),
                              const SizedBox(height: 8),
                              TextField(
                                controller: row['dob'],
                                readOnly: true,
                                onTap: () => _pickDate(row['dob']!),
                                decoration: const InputDecoration(
                                  labelText: 'DOB',
                                ),
                              ),
                              const SizedBox(height: 8),
                              DropdownButtonFormField<String>(
                                isExpanded: true,
                                initialValue: _childGenders[idx],
                                items: const [
                                  DropdownMenuItem(
                                    value: 'male',
                                    child: Text('Male'),
                                  ),
                                  DropdownMenuItem(
                                    value: 'female',
                                    child: Text('Female'),
                                  ),
                                ],
                                onChanged: _isLocked
                                    ? null
                                    : (v) => setState(
                                        () => _childGenders[idx] = v ?? 'male',
                                      ),
                                decoration: const InputDecoration(
                                  labelText: 'Gender',
                                ),
                              ),
                              const SizedBox(height: 8),
                              TextField(
                                controller: row['birth_cert_no'],
                                enabled: !_isLocked,
                                decoration: const InputDecoration(
                                  labelText: 'Birth Cert No',
                                ),
                              ),
                            ],
                          ),
                        );
                      }),
                    ],
                  ),

                  // 4. Bank Account Details + Photo
                  _FormSection(
                    title: '4. Bank Account Details',
                    children: [
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: _paymentMode,
                        items: const [
                          DropdownMenuItem(
                            value: 'bank',
                            child: Text('Bank Transfer'),
                          ),
                          DropdownMenuItem(value: 'cash', child: Text('Cash')),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) =>
                                setState(() => _paymentMode = v ?? 'bank'),
                        decoration: const InputDecoration(
                          labelText: 'Payment Mode',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _accHolderCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Account Holder Name',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _bankNameCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Bank Name',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _bankAccCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'Account Number',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _bankAccConfirmCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'Re-enter Account Number',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _ifscCtrl,
                        enabled: !_isLocked,
                        textCapitalization: TextCapitalization.characters,
                        decoration: const InputDecoration(
                          labelText: 'IFSC Code',
                        ),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: _accountType,
                        items: const [
                          DropdownMenuItem(
                            value: 'savings',
                            child: Text('Savings'),
                          ),
                          DropdownMenuItem(
                            value: 'current',
                            child: Text('Current'),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(
                                () => _accountType = v ?? 'savings',
                              ),
                        decoration: const InputDecoration(
                          labelText: 'Account Type',
                        ),
                      ),
                      const SizedBox(height: 12),
                      _DocCaptureTile(
                        label: 'Cancelled Cheque / Passbook Photo',
                        file: _bankProofFile,
                        hasRemote: _profile['bank_proof_url'] != null,
                        onTap: _isLocked
                            ? null
                            : () async {
                                final f = await _pickImageSheet(
                                  'Cheque / Passbook',
                                );
                                if (f != null) {
                                  setState(() => _bankProofFile = f);
                                }
                              },
                      ),
                    ],
                  ),

                  // 5. Statutory & Tax Identity + PAN Card Photo
                  _FormSection(
                    title: '5. India Statutory & Tax Identity',
                    children: [
                      TextField(
                        controller: _panCtrl,
                        enabled: !_isLocked,
                        textCapitalization: TextCapitalization.characters,
                        decoration: const InputDecoration(
                          labelText: 'PAN Number (e.g. ABCDE1234F)',
                        ),
                      ),
                      const SizedBox(height: 10),
                      _DocCaptureTile(
                        label: 'PAN Card Photo',
                        file: _panCardFile,
                        hasRemote: _profile['pan_card_url'] != null,
                        onTap: _isLocked ? null : _capturePanCard,
                      ),
                      if (_panOcrRunning) ...[
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            const SizedBox.square(
                              dimension: 16,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                _panOcrStatus,
                                style: const TextStyle(fontSize: 12),
                              ),
                            ),
                          ],
                        ),
                      ],
                      if (!_isLocked && _panCardFile != null) ...[
                        const SizedBox(height: 8),
                        OutlinedButton.icon(
                          onPressed: _panOcrRunning ? null : _runPanOcr,
                          icon: const Icon(Icons.document_scanner_rounded),
                          label: const Text('Re-read PAN from Photo'),
                        ),
                      ],
                      const SizedBox(height: 10),
                      TextField(
                        controller: _uanCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'UAN Number',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _esicCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'ESIC Number',
                        ),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: ptStateOpts.any(
                          (s) => s['id'] == _ptStateCode,
                        )
                            ? _ptStateCode
                            : ptStateOpts.first['id'].toString(),
                        items: ptStateOpts
                            .map(
                              (s) => DropdownMenuItem(
                                value: s['id'].toString(),
                                child: Text(
                                  s['label'].toString(),
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                            )
                            .toList(),
                        onChanged: _isLocked
                            ? null
                            : (v) =>
                                setState(() => _ptStateCode = v ?? 'WB'),
                        decoration: const InputDecoration(
                          labelText: 'PT State',
                        ),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: _taxRegime,
                        items: const [
                          DropdownMenuItem(
                            value: 'new',
                            child: Text('New Regime'),
                          ),
                          DropdownMenuItem(
                            value: 'old',
                            child: Text('Old Regime'),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _taxRegime = v ?? 'new'),
                        decoration: const InputDecoration(
                          labelText: 'Tax Regime',
                        ),
                      ),
                      SwitchListTile(
                        contentPadding: EdgeInsets.zero,
                        title: const Text('PAN Linked with Aadhaar'),
                        value: _panLinkedAadhaar,
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _panLinkedAadhaar = v),
                      ),
                      Wrap(
                        spacing: 8,
                        children: [
                          FilterChip(
                            label: const Text('EPF'),
                            selected: _epfEnabled,
                            onSelected: _isLocked
                                ? null
                                : (v) => setState(() => _epfEnabled = v),
                          ),
                          FilterChip(
                            label: const Text('ESIC'),
                            selected: _esicEnabled,
                            onSelected: _isLocked
                                ? null
                                : (v) => setState(() => _esicEnabled = v),
                          ),
                          FilterChip(
                            label: const Text('PT'),
                            selected: _ptEnabled,
                            onSelected: _isLocked
                                ? null
                                : (v) => setState(() => _ptEnabled = v),
                          ),
                          FilterChip(
                            label: const Text('LWF'),
                            selected: _lwfEnabled,
                            onSelected: _isLocked
                                ? null
                                : (v) => setState(() => _lwfEnabled = v),
                          ),
                        ],
                      ),
                    ],
                  ),

                  // 6. Personal Contact & Demographics
                  _FormSection(
                    title: '6. Personal Contact & Demographics',
                    children: [
                      TextField(
                        controller: _personalEmailCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.emailAddress,
                        decoration: const InputDecoration(
                          labelText: 'Personal Email',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _personalPhoneCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.phone,
                        maxLength: 10,
                        decoration: const InputDecoration(
                          labelText: 'Personal Mobile (10 digits)',
                          hintText: '10-digit mobile without 0 or +91',
                          counterText: '',
                        ),
                      ),
                      const SizedBox(height: 10),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue:
                            bloodOpts.contains(_bloodGroup) ? _bloodGroup : '',
                        items: [
                          const DropdownMenuItem(
                            value: '',
                            child: Text('-- N/A --'),
                          ),
                          ...bloodOpts.map(
                            (b) => DropdownMenuItem(value: b, child: Text(b)),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _bloodGroup = v ?? ''),
                        decoration: const InputDecoration(
                          labelText: 'Blood Group',
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _nationalityCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Nationality',
                        ),
                      ),
                    ],
                  ),

                  // 7. Present & Permanent Address
                  _FormSection(
                    title: '7. Present Address',
                    children: [
                      TextField(
                        controller: _presAddr1Ctrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Address Line 1',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _presAddr2Ctrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Address Line 2',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _presCityCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(labelText: 'City'),
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue:
                            statesList.contains(_presState) ? _presState : '',
                        items: [
                          const DropdownMenuItem(
                            value: '',
                            child: Text(
                              '-- Select State --',
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          ...statesList.map(
                            (s) => DropdownMenuItem(
                              value: s,
                              child: Text(s, overflow: TextOverflow.ellipsis),
                            ),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _presState = v ?? ''),
                        decoration: const InputDecoration(labelText: 'State'),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _presPinCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'Postal Code',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _presCountryCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(labelText: 'Country'),
                      ),
                    ],
                  ),

                  _FormSection(
                    title: '8. Permanent Address',
                    trailing: _isLocked
                        ? null
                        : TextButton.icon(
                            onPressed: _copyPresentToPermanent,
                            icon: const Icon(Icons.copy_rounded, size: 16),
                            label: const Text('Same as Present'),
                          ),
                    children: [
                      TextField(
                        controller: _permAddr1Ctrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Address Line 1',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _permAddr2Ctrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Address Line 2',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _permCityCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(labelText: 'City'),
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue:
                            statesList.contains(_permState) ? _permState : '',
                        items: [
                          const DropdownMenuItem(
                            value: '',
                            child: Text(
                              '-- Select State --',
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          ...statesList.map(
                            (s) => DropdownMenuItem(
                              value: s,
                              child: Text(s, overflow: TextOverflow.ellipsis),
                            ),
                          ),
                        ],
                        onChanged: _isLocked
                            ? null
                            : (v) => setState(() => _permState = v ?? ''),
                        decoration: const InputDecoration(labelText: 'State'),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _permPinCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'Postal Code',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _permCountryCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(labelText: 'Country'),
                      ),
                    ],
                  ),

                  // 9. Family & Mandatory Emergency Contact
                  _FormSection(
                    title: '9. Family & Emergency Contact',
                    children: [
                      TextField(
                        controller: _spouseNameCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Spouse Name',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _spouseDobCtrl,
                        readOnly: true,
                        onTap: () => _pickDate(_spouseDobCtrl),
                        decoration: const InputDecoration(
                          labelText: 'Spouse DOB',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _spouseOccCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Spouse Occupation',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _spousePhoneCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.phone,
                        maxLength: 10,
                        decoration: const InputDecoration(
                          labelText: 'Spouse Phone (10 digits)',
                          hintText: '10-digit mobile without 0 or +91',
                          counterText: '',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _fatherNameCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Father Name',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _fatherDobCtrl,
                        readOnly: true,
                        onTap: () => _pickDate(_fatherDobCtrl),
                        decoration: const InputDecoration(
                          labelText: 'Father DOB',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _motherNameCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Mother Name',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _motherDobCtrl,
                        readOnly: true,
                        onTap: () => _pickDate(_motherDobCtrl),
                        decoration: const InputDecoration(
                          labelText: 'Mother DOB',
                        ),
                      ),
                      const Divider(height: 24),
                      TextField(
                        controller: _emgPersonCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Emergency Contact Person *',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _emgRelationCtrl,
                        enabled: !_isLocked,
                        decoration: const InputDecoration(
                          labelText: 'Relationship',
                        ),
                      ),
                      const SizedBox(height: 8),
                      TextField(
                        controller: _emgPhoneCtrl,
                        enabled: !_isLocked,
                        keyboardType: TextInputType.phone,
                        maxLength: 10,
                        decoration: const InputDecoration(
                          labelText: 'Emergency Phone (10 digits) *',
                          hintText: '10-digit mobile without 0 or +91',
                          counterText: '',
                        ),
                      ),
                    ],
                  ),
                ],
              ),
      ),
    );
  }
}

class _BannerBox extends StatelessWidget {
  const _BannerBox({required this.text, required this.color});

  final String text;
  final MaterialColor color;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: color.shade50,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: color.shade200),
      ),
      child: Text(
        text,
        style: TextStyle(
          color: color.shade900,
          fontWeight: FontWeight.w700,
          fontSize: 13,
        ),
      ),
    );
  }
}

class _FormSection extends StatelessWidget {
  const _FormSection({
    required this.title,
    this.subtitle,
    this.trailing,
    required this.children,
  });

  final String title;
  final String? subtitle;
  final Widget? trailing;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w900,
                    color: appInk,
                  ),
                ),
              ),
              ?trailing,
            ],
          ),
          if (subtitle != null) ...[
            const SizedBox(height: 4),
            Text(
              subtitle!,
              style: TextStyle(fontSize: 12, color: Colors.blueGrey.shade600),
            ),
          ],
          const SizedBox(height: 12),
          ...children,
        ],
      ),
    );
  }
}

class _ReadOnlyField extends StatelessWidget {
  const _ReadOnlyField({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: const Color(0xFFF1F5F9),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: Colors.blueGrey.shade600,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            value,
            style: const TextStyle(
              fontSize: 14,
              fontWeight: FontWeight.w800,
              color: appInk,
            ),
          ),
        ],
      ),
    );
  }
}

class _DocCaptureTile extends StatelessWidget {
  const _DocCaptureTile({
    required this.label,
    required this.file,
    required this.hasRemote,
    this.remoteUrl,
    this.authHeaders,
    this.onTap,
  });

  final String label;
  final File? file;
  final bool hasRemote;
  final String? remoteUrl;
  final Map<String, String>? authHeaders;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final uploaded = file != null || hasRemote;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: uploaded ? const Color(0xFFECFDF5) : const Color(0xFFF8FAFC),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: uploaded ? const Color(0xFFA7F3D0) : const Color(0xFFCBD5E1),
          ),
        ),
        child: Column(
          children: [
            if (file != null)
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: Image.file(
                  file!,
                  height: 80,
                  width: double.infinity,
                  fit: BoxFit.cover,
                ),
              )
            else if (remoteUrl != null && remoteUrl!.isNotEmpty)
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: Image.network(
                  remoteUrl!,
                  headers: authHeaders,
                  height: 80,
                  width: double.infinity,
                  fit: BoxFit.cover,
                  errorBuilder: (context, error, stackTrace) => Icon(
                    Icons.check_circle_rounded,
                    color: Colors.teal,
                    size: 28,
                  ),
                ),
              )
            else
              Icon(
                uploaded
                    ? Icons.check_circle_rounded
                    : Icons.add_a_photo_rounded,
                color: uploaded ? Colors.teal : appAccent,
                size: 28,
              ),
            const SizedBox(height: 6),
            Text(
              label,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
            ),
            Text(
              file != null
                  ? 'Photo selected'
                  : (hasRemote ? 'Uploaded (Tap to replace)' : 'Tap to capture'),
              style: TextStyle(fontSize: 11, color: Colors.blueGrey.shade600),
            ),
          ],
        ),
      ),
    );
  }
}
