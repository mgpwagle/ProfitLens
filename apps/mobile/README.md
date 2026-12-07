# ProfitLens Android client

This is the Flutter client foundation. It currently verifies connectivity to the Laravel liveness endpoint; it is not the complete business dashboard and does not store or calculate authoritative financial or inventory data.

## Local development

Install the Flutter stable SDK and Android Studio. Generate the Android platform scaffolding once:

```bash
flutter create --platforms=android --project-name profitlens_mobile .
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

For a physical Android device, set `API_BASE_URL` to the reachable HTTPS or LAN API origin. Android emulator uses `10.0.2.2` to reach the host machine.

Run checks:

```bash
flutter analyze
flutter test
flutter build apk --debug --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

Do not use real customer records in this foundation build.
