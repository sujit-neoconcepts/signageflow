import 'dart:io';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/app_config.dart';
import '../../core/network/api_client.dart';
import '../../shared/utils/formatters.dart';
import '../../shared/widgets/common_widgets.dart';

class AttendancePunchScreen extends StatefulWidget {
  const AttendancePunchScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<AttendancePunchScreen> createState() => AttendancePunchScreenState();
}

class AttendancePunchScreenState extends State<AttendancePunchScreen> {
  bool _loading = true;
  bool _punching = false;
  String? _error;
  Map<String, dynamic> _today = {};
  List<dynamic> _history = [];
  List<dynamic> _requests = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> refresh() => _load();

  Future<void> _load() async {
    if (!mounted) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final todayRes = await widget.api.getJson('/hrms/attendance/today');
      final histRes = await widget.api.getJson('/hrms/attendance/history');
      final reqRes = await widget.api.getJson('/hrms/attendance/requests');
      if (!mounted) return;
      setState(() {
        _today = todayRes;
        _history = (histRes['days'] as List<dynamic>?) ?? [];
        _requests = (reqRes['requests'] as List<dynamic>?) ?? [];
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<Position> _resolvePosition() async {
    final serviceEnabled = await Geolocator.isLocationServiceEnabled();
    if (!serviceEnabled) {
      throw Exception('Location services are disabled. Please enable GPS.');
    }
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied ||
        permission == LocationPermission.deniedForever) {
      throw Exception('Location permission is required for GPS attendance.');
    }
    return Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high),
    );
  }

  Future<void> _punch(String direction) async {
    setState(() => _punching = true);
    try {
      final pos = await _resolvePosition();
      final emp = (_today['employee'] as Map<String, dynamic>?) ?? {};
      File? selfieFile;
      if (emp['selfie_required'] == true) {
        final picked = await ImagePicker().pickImage(
          source: ImageSource.camera,
          preferredCameraDevice: CameraDevice.front,
          maxWidth: 1024,
          maxHeight: 1024,
          imageQuality: 70,
        );
        if (picked == null) {
          throw Exception('Selfie capture is required for attendance.');
        }
        selfieFile = File(picked.path);
      }

      final res = await widget.api.multipartSingleFile(
        '/hrms/attendance/punch',
        {
          'direction': direction,
          'latitude': pos.latitude.toString(),
          'longitude': pos.longitude.toString(),
        },
        'selfie',
        selfieFile,
      );

      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(res['message']?.toString() ?? 'Punch saved')),
      );
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(e.toString().replaceFirst('Exception: ', '')),
          backgroundColor: Colors.red,
        ),
      );
    } finally {
      if (mounted) setState(() => _punching = false);
    }
  }

  Future<void> _openRegularizationSheet() async {
    final summary = (_today['today_summary'] as Map<String, dynamic>?) ?? {};
    final todayIso = (summary['date'] ?? DateTime.now().toIso8601String().substring(0, 10)).toString();
    final defaultDate = formatIndianDate(todayIso);
    final defaultIn = (summary['first_in'] ?? '').toString();
    final defaultOut = (summary['last_out'] ?? '').toString();

    final dateCtrl = TextEditingController(text: defaultDate);
    final inCtrl = TextEditingController(text: defaultIn);
    final outCtrl = TextEditingController(text: defaultOut);
    final reasonCtrl = TextEditingController();
    String reqType = 'time_correction';
    String? modalError;
    bool submitting = false;

    void syncTimesForIsoDate(String isoDate) {
      if (isoDate == todayIso) {
        inCtrl.text = (summary['first_in'] ?? '').toString();
        outCtrl.text = (summary['last_out'] ?? '').toString();
        return;
      }
      final match = _history.cast<Map<String, dynamic>?>().firstWhere(
            (d) => d != null && toApiIsoDate(d['date']) == isoDate,
            orElse: () => null,
          );
      inCtrl.text = (match?['first_in'] ?? '').toString();
      outCtrl.text = (match?['last_out'] ?? '').toString();
    }

    Future<void> pickTime(BuildContext ctx, TextEditingController ctrl) async {
      TimeOfDay initial = TimeOfDay.now();
      final parts = ctrl.text.trim().split(':');
      if (parts.length == 2) {
        final h = int.tryParse(parts[0]);
        final m = int.tryParse(parts[1]);
        if (h != null && m != null && h >= 0 && h < 24 && m >= 0 && m < 60) {
          initial = TimeOfDay(hour: h, minute: m);
        }
      }
      final picked = await showTimePicker(
        context: ctx,
        initialTime: initial,
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
          child: child!,
        ),
      );
      if (picked != null) {
        final hh = picked.hour.toString().padLeft(2, '0');
        final mm = picked.minute.toString().padLeft(2, '0');
        ctrl.text = '$hh:$mm';
      }
    }

    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => SafeArea(
        top: false,
        child: SingleChildScrollView(
          padding: EdgeInsets.fromLTRB(
            20,
            12,
            20,
            MediaQuery.viewInsetsOf(ctx).bottom + 20,
          ),
          child: StatefulBuilder(
            builder: (ctx, setModalState) => Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    margin: const EdgeInsets.only(bottom: 16),
                    decoration: BoxDecoration(
                      color: Colors.blueGrey.shade200,
                      borderRadius: BorderRadius.circular(999),
                    ),
                  ),
                ),
                const Text(
                  'Attendance Regularization',
                  style: TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w900,
                    color: appInk,
                  ),
                ),
                const SizedBox(height: 16),
                DropdownButtonFormField<String>(
                  initialValue: reqType,
                  items: const [
                    DropdownMenuItem(value: 'time_correction', child: Text('Time Correction')),
                    DropdownMenuItem(value: 'missed_in', child: Text('Missed Punch In')),
                    DropdownMenuItem(value: 'missed_out', child: Text('Missed Punch Out')),
                    DropdownMenuItem(value: 'geofence_override', child: Text('Geofence Override')),
                  ],
                  onChanged: (v) => setModalState(() => reqType = v ?? 'time_correction'),
                  decoration: const InputDecoration(labelText: 'Request Type'),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: dateCtrl,
                  onChanged: (val) {
                    final iso = toApiIsoDate(val.trim());
                    if (iso != null) {
                      setModalState(() {
                        syncTimesForIsoDate(iso);
                        modalError = null;
                      });
                    }
                  },
                  decoration: InputDecoration(
                    labelText: 'Date (DD-MM-YYYY)',
                    suffixIcon: IconButton(
                      icon: const Icon(Icons.calendar_today_rounded, size: 18),
                      onPressed: () async {
                        final initial = parseFlexibleDate(dateCtrl.text) ?? DateTime.now();
                        final picked = await showDatePicker(
                          context: ctx,
                          initialDate: initial,
                          firstDate: DateTime.now().subtract(const Duration(days: 365)),
                          lastDate: DateTime.now(),
                        );
                        if (picked != null) {
                          final iso = toApiIsoDate(picked)!;
                          setModalState(() {
                            dateCtrl.text = formatIndianDate(picked);
                            syncTimesForIsoDate(iso);
                            modalError = null;
                          });
                        }
                      },
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: inCtrl,
                        decoration: InputDecoration(
                          labelText: 'In (HH:MM)',
                          suffixIcon: IconButton(
                            icon: const Icon(Icons.access_time_rounded, size: 18),
                            onPressed: () => pickTime(ctx, inCtrl),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: TextField(
                        controller: outCtrl,
                        decoration: InputDecoration(
                          labelText: 'Out (HH:MM)',
                          suffixIcon: IconButton(
                            icon: const Icon(Icons.access_time_rounded, size: 18),
                            onPressed: () => pickTime(ctx, outCtrl),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: reasonCtrl,
                  minLines: 2,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    labelText: 'Reason',
                    alignLabelWithHint: true,
                  ),
                ),
                if (modalError != null) ...[
                  const SizedBox(height: 14),
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: Colors.red.shade50,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: Colors.red.shade200),
                    ),
                    child: Text(
                      modalError!,
                      style: TextStyle(
                        color: Colors.red.shade800,
                        fontWeight: FontWeight.w700,
                        fontSize: 13,
                      ),
                    ),
                  ),
                ],
                const SizedBox(height: 18),
                SizedBox(
                  width: double.infinity,
                  height: 50,
                  child: FilledButton(
                    style: FilledButton.styleFrom(
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(14),
                      ),
                    ),
                    onPressed: submitting
                        ? null
                        : () async {
                            final isoDate = toApiIsoDate(dateCtrl.text.trim());
                            if (isoDate == null) {
                              setModalState(() => modalError = 'Please enter a valid date (DD-MM-YYYY).');
                              return;
                            }
                            if (isoDate == todayIso && (summary['last_out'] ?? '').toString().trim().isEmpty) {
                              setModalState(() {
                                modalError = 'Punch-out is not recorded for today yet. Regularization for today is not allowed until punch-out is recorded.';
                              });
                              return;
                            }
                            final reason = reasonCtrl.text.trim();
                            if (reason.isEmpty) {
                              setModalState(() => modalError = 'The reason field is required.');
                              return;
                            }
                            setModalState(() {
                              submitting = true;
                              modalError = null;
                            });
                            try {
                              await widget.api.postJson('/hrms/attendance/regularize', {
                                'attendance_date': isoDate,
                                'request_type': reqType,
                                if (inCtrl.text.trim().isNotEmpty)
                                  'requested_in_time': inCtrl.text.trim(),
                                if (outCtrl.text.trim().isNotEmpty)
                                  'requested_out_time': outCtrl.text.trim(),
                                'reason': reason,
                              });
                              if (!ctx.mounted) return;
                              Navigator.pop(ctx);
                              _load();
                            } catch (e) {
                              if (!ctx.mounted) return;
                              setModalState(() {
                                modalError = e.toString().replaceFirst('Exception: ', '');
                              });
                            } finally {
                              if (ctx.mounted) {
                                setModalState(() => submitting = false);
                              }
                            }
                          },
                    child: submitting
                        ? const SizedBox.square(
                            dimension: 18,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : const Text(
                            'Submit Request',
                            style: TextStyle(fontWeight: FontWeight.w800),
                          ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final shift = (_today['shift'] as Map<String, dynamic>?) ?? {};
    final summary = (_today['today_summary'] as Map<String, dynamic>?) ?? {};
    final punches = (_today['punches'] as List<dynamic>?) ?? [];

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_loading) const LinearProgressIndicator(),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Text(_error!, style: const TextStyle(color: Colors.red)),
            ),
          AppPanel(
            title: 'Today Clocking',
            trailing: AppPill(
              text: (summary['status'] ?? 'not_punched').toString().toUpperCase(),
              color: appAccent,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (shift.isNotEmpty)
                  Text(
                    'Shift: ${shift['name']} (${shift['start_time']} - ${shift['end_time']})',
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                const SizedBox(height: 6),
                Text(
                  'In: ${summary['first_in'] ?? '--:--'}  •  Out: ${summary['last_out'] ?? '--:--'}',
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        onPressed: _punching ? null : () => _punch('in'),
                        icon: const Icon(Icons.login_rounded),
                        label: const Text('Punch In'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: FilledButton.tonalIcon(
                        onPressed: _punching ? null : () => _punch('out'),
                        icon: const Icon(Icons.logout_rounded),
                        label: const Text('Punch Out'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  onPressed: _openRegularizationSheet,
                  icon: const Icon(Icons.edit_calendar_rounded),
                  label: const Text('Request Regularization'),
                ),
                if (punches.isNotEmpty) ...[
                  const Divider(height: 20),
                  ...punches.map(
                    (p) => Text(
                      '• ${p['direction'].toString().toUpperCase()} at ${p['punched_at']} (${p['channel']})'
                      '${p['is_out_of_geofence'] == true ? ' [Outside Geofence]' : ''}',
                      style: const TextStyle(fontSize: 12),
                    ),
                  ),
                ],
              ],
            ),
          ),
          AppPanel(
            title: 'Monthly Attendance Log',
            child: _history.isEmpty
                ? const Text('No attendance records for this month.')
                : Column(
                    children: _history.take(15).map((d) {
                      return ListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        title: Text('${formatIndianDate(d['date'])}  —  ${d['status'].toString().toUpperCase()}'),
                        subtitle: Text('In: ${d['first_in'] ?? '-'} | Out: ${d['last_out'] ?? '-'} | Worked: ${d['worked_minutes']}m'),
                      );
                    }).toList(),
                  ),
          ),
          AppPanel(
            title: 'My Regularization Requests',
            child: _requests.isEmpty
                ? const Text('No regularization requests submitted.')
                : Column(
                    children: _requests.take(10).map((r) {
                      return ListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        title: Text('${formatIndianDate(r['attendance_date'])} (${r['request_type']})'),
                        subtitle: Text(r['reason']?.toString() ?? ''),
                        trailing: AppPill(
                          text: r['approval_status'].toString().toUpperCase(),
                          color: r['approval_status'] == 'approved'
                              ? Colors.teal
                              : r['approval_status'] == 'rejected'
                              ? Colors.red
                              : Colors.orange,
                        ),
                      );
                    }).toList(),
                  ),
          ),
        ],
      ),
    );
  }
}
