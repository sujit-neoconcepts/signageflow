import 'package:flutter/material.dart';

import '../../core/app_config.dart';
import '../../core/network/api_client.dart';
import '../../shared/utils/formatters.dart';
import 'complete_profile_screen.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({
    super.key,
    required this.api,
    this.initialUser,
    required this.onLogout,
    this.onProfileUpdated,
  });

  final ApiClient api;
  final Map<String, dynamic>? initialUser;
  final VoidCallback onLogout;
  final VoidCallback? onProfileUpdated;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  Map<String, dynamic>? _user;
  bool _loading = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _user = widget.initialUser;
    _refresh();
  }

  Future<void> _refresh() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await widget.api.getJson('/me');
      if (!mounted) return;
      setState(() {
        _user = (data['user'] as Map<String, dynamic>?) ?? _user;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  String _initials(String name) {
    final parts = name
        .trim()
        .split(RegExp(r'\s+'))
        .where((p) => p.isNotEmpty)
        .toList();
    if (parts.isEmpty) return 'U';
    if (parts.length == 1) return parts.first[0].toUpperCase();
    return (parts.first[0] + parts.last[0]).toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final user = _user ?? {};
    final name = (user['full_name'] ?? user['name'] ?? '').toString().trim();
    final email = (user['email'] ?? '').toString().trim();
    final phone = (user['phone'] ?? '').toString().trim();
    final empCode = (user['emp_code'] ?? '').toString().trim();
    final employee = user['employee'] as Map<String, dynamic>?;
    final permissions = (user['permissions'] as Map<String, dynamic>?) ?? {};
    final profileStatus = (user['profile_status'] ?? employee?['profile_status'] ?? '').toString().trim();
    final rejectionReason = (user['profile_rejection_reason'] ?? employee?['profile_rejection_reason'] ?? '').toString().trim();

    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'My Profile',
          style: TextStyle(fontWeight: FontWeight.w800),
        ),
      ),
      body: SafeArea(
        top: false,
        child: RefreshIndicator(
          onRefresh: _refresh,
          child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
          children: [
            Container(
              padding: const EdgeInsets.all(22),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(24),
                gradient: const LinearGradient(
                  colors: [appInk, Color(0xFF0E7490)],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
                boxShadow: const [
                  BoxShadow(
                    color: Color(0x290EA5E9),
                    blurRadius: 20,
                    offset: Offset(0, 10),
                  ),
                ],
              ),
              child: Row(
                children: [
                  CircleAvatar(
                    radius: 32,
                    backgroundColor: Colors.white.withValues(alpha: .18),
                    child: Text(
                      _initials(name.isEmpty ? 'User' : name),
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 22,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          name.isEmpty ? 'User' : name,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 20,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                        if (email.isNotEmpty) ...[
                          const SizedBox(height: 4),
                          Text(
                            email,
                            style: TextStyle(
                              color: Colors.white.withValues(alpha: .85),
                              fontSize: 13,
                              fontWeight: FontWeight.w500,
                            ),
                          ),
                        ],
                        if (empCode.isNotEmpty) ...[
                          const SizedBox(height: 8),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 10,
                              vertical: 4,
                            ),
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: .16),
                              borderRadius: BorderRadius.circular(999),
                            ),
                            child: Text(
                              'Emp ID: $empCode',
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 12,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ),
            ),
            if (_loading && _user == null)
              const Padding(
                padding: EdgeInsets.all(24),
                child: Center(child: CircularProgressIndicator()),
              ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: Colors.red.shade50,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Text(
                  _error!,
                  style: TextStyle(
                    color: Colors.red.shade800,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ],
            const SizedBox(height: 18),
            _SectionCard(
              title: 'Account Details',
              children: [
                _InfoRow(
                  icon: Icons.person_outline_rounded,
                  label: 'Full Name',
                  value: name.isEmpty ? '—' : name,
                ),
                _InfoRow(
                  icon: Icons.alternate_email_rounded,
                  label: 'Email',
                  value: email.isEmpty ? '—' : email,
                ),
                _InfoRow(
                  icon: Icons.phone_outlined,
                  label: 'Phone',
                  value: phone.isEmpty ? '—' : phone,
                ),
                _InfoRow(
                  icon: Icons.badge_outlined,
                  label: 'Employee ID',
                  value: empCode.isEmpty ? '—' : empCode,
                ),
              ],
            ),
            if (employee != null) ...[
              const SizedBox(height: 16),
              _SectionCard(
                title: 'HRMS Profile',
                children: [
                  _InfoRow(
                    icon: Icons.apartment_rounded,
                    label: 'Department',
                    value: (employee['department'] ?? '—').toString(),
                  ),
                  _InfoRow(
                    icon: Icons.work_outline_rounded,
                    label: 'Designation',
                    value: (employee['designation'] ?? '—').toString(),
                  ),
                  _InfoRow(
                    icon: Icons.location_on_outlined,
                    label: 'Work Location',
                    value: (employee['work_location'] ?? '—').toString(),
                  ),
                  _InfoRow(
                    icon: Icons.calendar_today_outlined,
                    label: 'Joining Date',
                    value: formatIndianDate(employee['date_of_joining'], fallback: '—'),
                  ),
                  _InfoRow(
                    icon: Icons.verified_user_outlined,
                    label: 'Status',
                    value: (employee['employment_status'] ?? '—')
                        .toString()
                        .toUpperCase(),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              _ProfileStatusCard(
                status: profileStatus.isEmpty ? 'pending' : profileStatus,
                rejectionReason: rejectionReason,
                onOpenCompleteProfile: () async {
                  await Navigator.push<bool>(
                    context,
                    MaterialPageRoute(
                      builder: (_) => CompleteProfileScreen(api: widget.api),
                    ),
                  );
                  await _refresh();
                  widget.onProfileUpdated?.call();
                },
              ),
            ],
            const SizedBox(height: 16),
            _SectionCard(
              title: 'Mobile Access',
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _AccessChip(
                      label: 'HRMS Attendance',
                      enabled: permissions['hrms_attendance'] == true,
                    ),
                    _AccessChip(
                      label: 'HRMS Leave',
                      enabled: permissions['hrms_leave'] == true,
                    ),
                    _AccessChip(
                      label: 'Payslips',
                      enabled: permissions['hrms_payslips'] == true,
                    ),
                    _AccessChip(
                      label: 'Back-date Expense',
                      enabled: permissions['expense_back_date_entry'] == true,
                    ),
                  ],
                ),
              ],
            ),
            const SizedBox(height: 22),
            SizedBox(
              width: double.infinity,
              height: 50,
              child: OutlinedButton.icon(
                style: OutlinedButton.styleFrom(
                  foregroundColor: Colors.red,
                  side: const BorderSide(color: Colors.redAccent),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(14),
                  ),
                ),
                onPressed: () {
                  Navigator.pop(context);
                  widget.onLogout();
                },
                icon: const Icon(Icons.logout_rounded),
                label: const Text(
                  'Logout',
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
              ),
            ),
          ],
        ),
      ),
      ),
    );
  }
}

class _SectionCard extends StatelessWidget {
  const _SectionCard({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: const TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w800,
              color: appInk,
            ),
          ),
          const SizedBox(height: 12),
          ...children,
        ],
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.icon,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Row(
        children: [
          Icon(icon, size: 19, color: Colors.blueGrey.shade500),
          const SizedBox(width: 12),
          SizedBox(
            width: 112,
            child: Text(
              label,
              style: TextStyle(
                color: Colors.blueGrey.shade600,
                fontSize: 13,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          Expanded(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: const TextStyle(
                color: appInk,
                fontSize: 13.5,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _AccessChip extends StatelessWidget {
  const _AccessChip({required this.label, required this.enabled});

  final String label;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: enabled
            ? const Color(0xFFECFDF5)
            : const Color(0xFFF1F5F9),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(
          color: enabled
              ? const Color(0xFFA7F3D0)
              : const Color(0xFFE2E8F0),
        ),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            enabled ? Icons.check_circle_rounded : Icons.remove_circle_outline,
            size: 14,
            color: enabled ? const Color(0xFF059669) : Colors.blueGrey,
          ),
          const SizedBox(width: 6),
          Text(
            label,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: enabled ? const Color(0xFF065F46) : Colors.blueGrey,
            ),
          ),
        ],
      ),
    );
  }
}

class _ProfileStatusCard extends StatelessWidget {
  const _ProfileStatusCard({
    required this.status,
    required this.rejectionReason,
    required this.onOpenCompleteProfile,
  });

  final String status;
  final String rejectionReason;
  final VoidCallback onOpenCompleteProfile;

  @override
  Widget build(BuildContext context) {
    final normalized = status.toLowerCase();
    final isRejected = normalized == 'rejected';
    final isSubmitted = normalized == 'submitted';
    final isApproved = normalized == 'approved';

    final Color bgColor;
    final Color borderColor;
    final Color accentColor;
    final IconData icon;
    final String title;
    final String subtitle;
    final String buttonLabel;

    if (isApproved) {
      bgColor = const Color(0xFFECFDF5);
      borderColor = const Color(0xFFA7F3D0);
      accentColor = const Color(0xFF047857);
      icon = Icons.verified_rounded;
      title = 'Onboarding Profile Approved';
      subtitle = 'Your employee onboarding profile has been verified by HR.';
      buttonLabel = 'View Submitted Profile';
    } else if (isSubmitted) {
      bgColor = const Color(0xFFEFF6FF);
      borderColor = const Color(0xFFBFDBFE);
      accentColor = const Color(0xFF1D4ED8);
      icon = Icons.hourglass_top_rounded;
      title = 'Profile Awaiting HR Approval';
      subtitle = 'Your profile is submitted and locked while HR reviews your details.';
      buttonLabel = 'View Submitted Profile';
    } else if (isRejected) {
      bgColor = const Color(0xFFFEF2F2);
      borderColor = const Color(0xFFFECACA);
      accentColor = const Color(0xFFB91C1C);
      icon = Icons.error_outline_rounded;
      title = 'Profile Returned by HR';
      subtitle = rejectionReason.isNotEmpty
          ? 'Reason: $rejectionReason'
          : 'Please update the requested information and resubmit.';
      buttonLabel = 'Update & Resubmit Profile';
    } else {
      bgColor = const Color(0xFFFFFBEB);
      borderColor = const Color(0xFFFDE68A);
      accentColor = const Color(0xFFB45309);
      icon = Icons.assignment_late_outlined;
      title = 'Complete Your Onboarding Profile';
      subtitle = 'You can punch attendance now, please complete your KYC, bank, and family details.';
      buttonLabel = 'Complete Profile';
    }

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: borderColor),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(icon, color: accentColor, size: 22),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  title,
                  style: TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                    color: accentColor,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            subtitle,
            style: TextStyle(
              fontSize: 13,
              height: 1.35,
              color: Colors.blueGrey.shade800,
            ),
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              style: FilledButton.styleFrom(
                backgroundColor: accentColor,
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12),
                ),
              ),
              onPressed: onOpenCompleteProfile,
              icon: Icon(
                isSubmitted || isApproved
                    ? Icons.visibility_outlined
                    : Icons.edit_document,
                size: 18,
              ),
              label: Text(
                buttonLabel,
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
