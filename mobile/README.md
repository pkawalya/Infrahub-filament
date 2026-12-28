# InfraHub phone app

A Flutter app for Android and iPhone. It uses the same accounts, permissions and data as the website, through `/api/v1/field` (see `FieldController`).

| Screen | What it does |
| --- | --- |
| Home | Active projects, progress, alerts, today's attendance |
| Project | Budget used, time left, tasks, timeline |
| Tasks | Filter, search, set progress |
| Report | Daily site report with photos, notes, weather, workers and an issue; kept as a draft until sent |
| Team | Check people in and out |
| Materials, Safety, Site reports, Notifications | Opened from Home or Me |

**Without a connection** the app shows the last copy it loaded and keeps new work on the phone. It sends that work when the connection returns. Every item carries a key, so the server saves it once even if it is sent twice.

## Run it

Needs [Flutter](https://docs.flutter.dev/get-started/install) 3.50 or newer.

```sh
cd mobile
flutter pub get
flutter run --dart-define=API=https://test.infrahub.click
```

Without `--dart-define` the app talks to the live site. The server must already have the `/api/v1/field` addresses.

## Check it

```sh
flutter analyze
flutter test
```

## Build it

```sh
flutter build apk --dart-define=API=https://test.infrahub.click   # to try on an Android phone
flutter build appbundle                                           # for Google Play
flutter build ipa                                                 # for the App Store, on a Mac
```

Google Play and the App Store need your own signing key; until one is set in `android/app/build.gradle.kts`, Android release builds use the debug key.

## Where things are

- `lib/api.dart`: sign-in, saved copies, unsent work
- `lib/theme.dart`, `lib/widgets.dart`: colours and shared parts
- `lib/screens/`: one file per screen
- `test/app_test.dart`: sending once, refusals, sign-out, screens on three sizes
