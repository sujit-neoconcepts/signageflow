import 'dart:io';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/app_config.dart';
import '../../core/network/api_client.dart';
import '../../shared/widgets/common_widgets.dart';

class TodayClockingCard extends StatefulWidget {
  const TodayClockingCard({
    super.key,
    required this.api,
    this.onDataLoaded,
    this.onRegularize,
    this.onOpenHrms,
  });

  final ApiClient api;
  final ValueChanged<Map<String, dynamic>>? onDataLoaded;
  final VoidCallback? onRegularize;
  final VoidCallback? onOpenHrms;

  @override
  State<TodayClockingCard> createState() => TodayClockingCardState();
}

class TodayClockingCardState extends State<TodayClockingCard> {
  bool _loading = true;
  bool _punching = false;
  bool _hidden = false;
  String? _error;
  Map<String, dynamic> _today = {};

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
      if (!mounted) return;
      setState(() {
        _today = todayRes;
        _hidden = false;
      });
      widget.onDataLoaded?.call(todayRes);
    } catch (e) {
      if (!mounted) return;
      final msg = e.toString().replaceFirst('Exception: ', '');
      if (msg.toLowerCase().contains('no active hrms employee') ||
          msg.toLowerCase().contains('unauthorized') ||
          msg.toLowerCase().contains('forbidden')) {
        setState(() => _hidden = true);
      } else {
        setState(() => _error = msg);
      }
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

  @override
  Widget build(BuildContext context) {
    if (_hidden) return const SizedBox.shrink();

    final shift = (_today['shift'] as Map<String, dynamic>?) ?? {};
    final summary = (_today['today_summary'] as Map<String, dynamic>?) ?? {};
    final punches = (_today['punches'] as List<dynamic>?) ?? [];

    return AppPanel(
      title: 'Today Clocking',
      trailing: AppPill(
        text: (summary['status'] ?? 'not_punched').toString().toUpperCase(),
        color: appAccent,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (_loading && _today.isEmpty)
            const Padding(
              padding: EdgeInsets.only(bottom: 8),
              child: LinearProgressIndicator(borderRadius: BorderRadius.all(Radius.circular(4))),
            ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                _error!,
                style: const TextStyle(color: Colors.red, fontSize: 12),
              ),
            ),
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
          if (widget.onRegularize != null || widget.onOpenHrms != null) ...[
            const SizedBox(height: 8),
            if (widget.onRegularize != null)
              OutlinedButton.icon(
                onPressed: widget.onRegularize,
                icon: const Icon(Icons.edit_calendar_rounded),
                label: const Text('Request Regularization'),
              )
            else if (widget.onOpenHrms != null)
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton.icon(
                  onPressed: widget.onOpenHrms,
                  icon: const Icon(Icons.fingerprint_rounded, size: 18),
                  label: const Text('View Attendance Log & Regularize'),
                ),
              ),
          ],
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
    );
  }
}
