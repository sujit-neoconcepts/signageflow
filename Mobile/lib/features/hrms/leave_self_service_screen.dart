import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import '../../core/app_config.dart';
import '../../core/network/api_client.dart';
import '../../shared/utils/formatters.dart';
import '../../shared/widgets/common_widgets.dart';

class LeaveSelfServiceScreen extends StatefulWidget {
  const LeaveSelfServiceScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<LeaveSelfServiceScreen> createState() => LeaveSelfServiceScreenState();
}

class LeaveSelfServiceScreenState extends State<LeaveSelfServiceScreen> {
  bool _loading = true;
  String? _error;
  String _fy = '';
  List<dynamic> _balances = [];
  List<dynamic> _holidays = [];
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
      final sumRes = await widget.api.getJson('/hrms/leave/summary');
      final reqRes = await widget.api.getJson('/hrms/leave/requests');
      if (!mounted) return;
      setState(() {
        _fy = sumRes['financial_year']?.toString() ?? '';
        _balances = (sumRes['balances'] as List<dynamic>?) ?? [];
        _holidays = (sumRes['holidays'] as List<dynamic>?) ?? [];
        _requests = (reqRes['requests'] as List<dynamic>?) ?? [];
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openApplySheet() async {
    if (_balances.isEmpty) return;
    int selectedTypeId = _balances.first['leave_type_id'] as int;
    String dayMode = 'full';
    final startCtrl = TextEditingController(
      text: formatIndianDate(DateTime.now()),
    );
    final endCtrl = TextEditingController(
      text: formatIndianDate(DateTime.now()),
    );
    final reasonCtrl = TextEditingController();
    File? attachment;
    String? modalError;
    bool submitting = false;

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
              Text(
                'Apply Leave (FY $_fy)',
                style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w900,
                  color: appInk,
                ),
              ),
              const SizedBox(height: 16),
              DropdownButtonFormField<int>(
                initialValue: selectedTypeId,
                items: _balances
                    .map(
                      (b) => DropdownMenuItem<int>(
                        value: b['leave_type_id'] as int,
                        child: Text('${b['name']} (Avail: ${b['available']})'),
                      ),
                    )
                    .toList(),
                onChanged: (v) => setModalState(() => selectedTypeId = v ?? selectedTypeId),
                decoration: const InputDecoration(labelText: 'Leave Type'),
              ),
              const SizedBox(height: 14),
              DropdownButtonFormField<String>(
                initialValue: dayMode,
                items: const [
                  DropdownMenuItem(value: 'full', child: Text('Full Day')),
                  DropdownMenuItem(value: 'first_half', child: Text('First Half')),
                  DropdownMenuItem(value: 'second_half', child: Text('Second Half')),
                ],
                onChanged: (v) => setModalState(() => dayMode = v ?? 'full'),
                decoration: const InputDecoration(labelText: 'Day Mode'),
              ),
              const SizedBox(height: 14),
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: startCtrl,
                      decoration: InputDecoration(
                        labelText: 'Start (DD-MM-YYYY)',
                        suffixIcon: IconButton(
                          icon: const Icon(Icons.calendar_today_rounded, size: 18),
                          onPressed: () async {
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: parseFlexibleDate(startCtrl.text) ?? DateTime.now(),
                              firstDate: DateTime.now().subtract(const Duration(days: 365)),
                              lastDate: DateTime.now().add(const Duration(days: 365)),
                            );
                            if (picked != null) {
                              setModalState(() => startCtrl.text = formatIndianDate(picked));
                            }
                          },
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: TextField(
                      controller: endCtrl,
                      decoration: InputDecoration(
                        labelText: 'End (DD-MM-YYYY)',
                        suffixIcon: IconButton(
                          icon: const Icon(Icons.calendar_today_rounded, size: 18),
                          onPressed: () async {
                            final picked = await showDatePicker(
                              context: ctx,
                              initialDate: parseFlexibleDate(endCtrl.text) ?? DateTime.now(),
                              firstDate: DateTime.now().subtract(const Duration(days: 365)),
                              lastDate: DateTime.now().add(const Duration(days: 365)),
                            );
                            if (picked != null) {
                              setModalState(() => endCtrl.text = formatIndianDate(picked));
                            }
                          },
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
              const SizedBox(height: 10),
              TextButton.icon(
                onPressed: () async {
                  final res = await FilePicker.platform.pickFiles();
                  if (res != null && res.files.single.path != null) {
                    setModalState(() => attachment = File(res.files.single.path!));
                  }
                },
                icon: const Icon(Icons.attach_file_rounded),
                label: Text(attachment == null ? 'Attach Document (Optional)' : 'Attached: ${attachment!.path.split('/').last}'),
              ),
              if (modalError != null) ...[
                const SizedBox(height: 10),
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
              const SizedBox(height: 16),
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
                          final startIso = toApiIsoDate(startCtrl.text.trim());
                          final endIso = toApiIsoDate(endCtrl.text.trim());
                          if (startIso == null || endIso == null) {
                            setModalState(() => modalError = 'Please enter valid dates (DD-MM-YYYY).');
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
                            await widget.api.multipartSingleFile(
                              '/hrms/leave/requests',
                              {
                                'leave_type_id': selectedTypeId.toString(),
                                'start_date': startIso,
                                'end_date': endIso,
                                'day_mode': dayMode,
                                'reason': reason,
                              },
                              'attachment',
                              attachment,
                            );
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
                          'Submit Leave Request',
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

  Future<void> _cancelRequest(int id) async {
    try {
      await widget.api.postJson('/hrms/leave/requests/$id/cancel', {});
      await _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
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
            title: 'Leave Balances (FY $_fy)',
            trailing: FilledButton.icon(
              onPressed: _openApplySheet,
              icon: const Icon(Icons.add_rounded, size: 18),
              label: const Text('Apply'),
            ),
            child: _balances.isEmpty
                ? const Text('No leave balances initialized.')
                : Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    children: _balances.map((b) {
                      return Container(
                        width: 145,
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              b['code']?.toString() ?? '',
                              style: const TextStyle(
                                fontWeight: FontWeight.w900,
                                color: appAccent,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              '${b['available']}',
                              style: const TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w900,
                              ),
                            ),
                            Text(
                              'Taken: ${b['taken']} • Pend: ${b['pending']}',
                              style: const TextStyle(fontSize: 11, color: Colors.blueGrey),
                            ),
                          ],
                        ),
                      );
                    }).toList(),
                  ),
          ),
          AppPanel(
            title: 'My Leave Requests',
            child: _requests.isEmpty
                ? const Text('No leave requests.')
                : Column(
                    children: _requests.map((r) {
                      final status = r['approval_status'].toString();
                      final isPending = status.startsWith('pending');
                      return ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text('${r['leave_type']} (${r['total_days']}d)'),
                        subtitle: Text('${formatIndianDate(r['start_date'])} → ${formatIndianDate(r['end_date'])}\n${r['reason']}'),
                        trailing: isPending
                            ? TextButton(
                                onPressed: () => _cancelRequest(r['id'] as int),
                                child: const Text('Cancel', style: TextStyle(color: Colors.red)),
                              )
                            : AppPill(
                                text: status.toUpperCase(),
                                color: status == 'approved' ? Colors.teal : Colors.red,
                              ),
                      );
                    }).toList(),
                  ),
          ),
          if (_holidays.isNotEmpty)
            AppPanel(
              title: 'FY Holidays',
              child: Column(
                children: _holidays
                    .map(
                      (h) => ListTile(
                        dense: true,
                        contentPadding: EdgeInsets.zero,
                        title: Text(h['name'].toString()),
                        subtitle: Text('${formatIndianDate(h['start_date'])} (${h['holiday_type']})'),
                      ),
                    )
                    .toList(),
              ),
            ),
        ],
      ),
    );
  }
}
