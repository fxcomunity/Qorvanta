# Hermes — Project Android Native (KiosPanel Build)

Folder `aplikasi/` ini berisi source code **Android Native** (tanpa hasil `.apk` pra-build) untuk dibuild langsung di **KiosPanel -> Aplikasi -> Project sendiri**.

## Pengaturan di KiosPanel
- **Jenis Project**: `Android native`
- **Folder project**: `aplikasi`
- **URL Aplikasi**: `https://qorvanta.my.id` (dapat diubah di `app/src/main/res/values/strings.xml`)

## Struktur
- `settings.gradle.kts`
- `build.gradle.kts`
- `gradle.properties`
- `gradle/wrapper/gradle-wrapper.properties`
- `app/build.gradle.kts`
- `app/src/main/AndroidManifest.xml`
- `app/src/main/java/id/my/qorvanta/hermes/MainActivity.java`
- `app/src/main/res/`

Ikon launcher dan adaptive icon menggunakan logo Qorvanta yang diberikan, dengan fallback bitmap untuk perangkat Android lama.
