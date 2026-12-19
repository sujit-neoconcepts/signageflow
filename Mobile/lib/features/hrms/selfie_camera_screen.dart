import 'dart:io';

import 'package:camera/camera.dart';
import 'package:flutter/material.dart';

class SelfieCameraScreen extends StatefulWidget {
  const SelfieCameraScreen({super.key});

  @override
  State<SelfieCameraScreen> createState() => _SelfieCameraScreenState();
}

class _SelfieCameraScreenState extends State<SelfieCameraScreen>
    with WidgetsBindingObserver {
  CameraController? _controller;
  List<CameraDescription> _cameras = const [];
  CameraLensDirection _lensDirection = CameraLensDirection.front;
  bool _initializing = true;
  bool _capturing = false;
  String? _error;
  File? _capturedFile;

  bool get _canSwitchCamera {
    final hasFront = _cameras.any(
      (c) => c.lensDirection == CameraLensDirection.front,
    );
    final hasBack = _cameras.any(
      (c) => c.lensDirection == CameraLensDirection.back,
    );
    return hasFront && hasBack;
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _initCamera();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller?.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final ctrl = _controller;
    if (ctrl == null || !ctrl.value.isInitialized) return;
    if (state == AppLifecycleState.inactive) {
      ctrl.dispose();
    } else if (state == AppLifecycleState.resumed && _capturedFile == null) {
      _initCamera();
    }
  }

  Future<void> _initCamera() async {
    setState(() {
      _initializing = true;
      _error = null;
    });
    try {
      final cameras = _cameras.isNotEmpty ? _cameras : await availableCameras();
      if (cameras.isEmpty) {
        throw Exception('No camera found on this device.');
      }
      _cameras = cameras;

      final matching = cameras.where((c) => c.lensDirection == _lensDirection);
      final selected = matching.isNotEmpty ? matching.first : cameras.first;
      _lensDirection = selected.lensDirection;

      await _controller?.dispose();
      final ctrl = CameraController(
        selected,
        ResolutionPreset.medium,
        enableAudio: false,
        imageFormatGroup: ImageFormatGroup.jpeg,
      );
      await ctrl.initialize();
      if (!mounted) {
        await ctrl.dispose();
        return;
      }
      setState(() => _controller = ctrl);
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _initializing = false);
    }
  }

  Future<void> _toggleCamera() async {
    if (_initializing || _capturing || !_canSwitchCamera) return;
    _lensDirection = _lensDirection == CameraLensDirection.front
        ? CameraLensDirection.back
        : CameraLensDirection.front;
    await _initCamera();
  }

  Future<void> _capture() async {
    final ctrl = _controller;
    if (ctrl == null || !ctrl.value.isInitialized || _capturing) return;
    setState(() => _capturing = true);
    try {
      final xfile = await ctrl.takePicture();
      if (!mounted) return;
      setState(() => _capturedFile = File(xfile.path));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(e.toString().replaceFirst('Exception: ', '')),
          backgroundColor: Colors.red,
        ),
      );
    } finally {
      if (mounted) setState(() => _capturing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final ctrl = _controller;

    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
        title: const Text(
          'Attendance Selfie',
          style: TextStyle(fontWeight: FontWeight.w800),
        ),
        actions: [
          if (_capturedFile == null && _canSwitchCamera)
            IconButton(
              tooltip: _lensDirection == CameraLensDirection.front
                  ? 'Switch to back camera'
                  : 'Switch to selfie camera',
              onPressed: (_initializing || _capturing) ? null : _toggleCamera,
              icon: const Icon(Icons.cameraswitch_rounded),
            ),
        ],
      ),
      body: SafeArea(
        top: false,
        child: Column(
          children: [
            Expanded(
              child: Center(
                child: _capturedFile != null
                    ? Image.file(_capturedFile!, fit: BoxFit.contain)
                    : _initializing
                    ? const CircularProgressIndicator(color: Colors.white)
                    : _error != null
                    ? Padding(
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(
                              Icons.videocam_off_rounded,
                              color: Colors.white70,
                              size: 48,
                            ),
                            const SizedBox(height: 12),
                            Text(
                              _error!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(color: Colors.white),
                            ),
                            const SizedBox(height: 16),
                            FilledButton(
                              onPressed: _initCamera,
                              child: const Text('Retry'),
                            ),
                          ],
                        ),
                      )
                    : (ctrl != null && ctrl.value.isInitialized)
                    ? Stack(
                        alignment: Alignment.center,
                        children: [
                          CameraPreview(ctrl),
                          IgnorePointer(
                            child: Container(
                              width: 240,
                              height: 290,
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(140),
                                border: Border.all(
                                  color: Colors.white.withValues(alpha: 0.7),
                                  width: 2.5,
                                ),
                              ),
                            ),
                          ),
                        ],
                      )
                    : const SizedBox.shrink(),
              ),
            ),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 20),
              color: Colors.black,
              child: _capturedFile != null
                  ? Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            style: OutlinedButton.styleFrom(
                              foregroundColor: Colors.white,
                              side: const BorderSide(color: Colors.white54),
                              padding: const EdgeInsets.symmetric(vertical: 14),
                            ),
                            onPressed: () =>
                                setState(() => _capturedFile = null),
                            icon: const Icon(Icons.refresh_rounded),
                            label: const Text('Retake'),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          flex: 2,
                          child: FilledButton.icon(
                            style: FilledButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 14),
                            ),
                            onPressed: () =>
                                Navigator.pop(context, _capturedFile),
                            icon: const Icon(Icons.check_rounded),
                            label: const Text(
                              'Use Selfie',
                              style: TextStyle(fontWeight: FontWeight.w800),
                            ),
                          ),
                        ),
                      ],
                    )
                  : SizedBox(
                      width: double.infinity,
                      child: FilledButton.icon(
                        style: FilledButton.styleFrom(
                          padding: const EdgeInsets.symmetric(vertical: 16),
                        ),
                        onPressed:
                            (_initializing || _error != null || _capturing)
                            ? null
                            : _capture,
                        icon: _capturing
                            ? const SizedBox.square(
                                dimension: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : const Icon(Icons.camera_alt_rounded),
                        label: const Text(
                          'Capture Selfie',
                          style: TextStyle(fontWeight: FontWeight.w800),
                        ),
                      ),
                    ),
            ),
          ],
        ),
      ),
    );
  }
}
