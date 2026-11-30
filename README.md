# Hausverwaltung Schadensanierung

MasterDesk pro bringt die Portale für Mieter, Eigentümer, Professionist (Handwerker), Hausbetreuer und Haustafel-Redaktion als Android-App mit. Der Stand stammt aus dem gelieferten Projektordner und wurde so ergänzt, dass er mit dem mitgelieferten Gradle-Wrapper baubar ist.

Die App ist ein nativer Java-Rahmen (WebView). Standardportal, Discovery-Prüfung und Start-URL der WebView sind `https://codekreativ.at/Hausverwaltung`. Die Adresse leitet auf `https://www.codekreativ.at/Hausverwaltung/` weiter; die App folgt nur dieser HTTPS-Weiterleitung auf derselben Domain. Klartext-HTTP ist abgeschaltet. Eine reine Host-Adresse ohne Pfad nutzt weiter `https://<host>/api/mobile/discovery` und öffnet danach `https://<host>/mobile`. Zusätzlich liegt eine Offline-Demo in den App-Assets.

## Android-App bauen

Voraussetzungen: JDK 17 oder neuer, Android SDK 35. Der Wrapper nutzt Gradle 8.9 und das Android Gradle Plugin 8.7.3. `minSdk` ist 26, `targetSdk` und `compileSdk` sind 35. Paket-ID: `at.codekreativ.masterdesk.portal`.

`ANDROID_HOME` auf das SDK setzen. Alternativ `android/local.properties` mit `sdk.dir` anlegen. Diese Datei wird nicht versioniert.

```sh
cd android
./gradlew :app:assembleDebug
```

Die Debug-APK liegt danach unter `android/app/build/outputs/apk/debug/app-debug.apk`.

Auf einem Gerät mit USB-Debugging:

```sh
adb install -r app/build/outputs/apk/debug/app-debug.apk
```

Ein Release-Build braucht eine eigene Signierung. Im Projekt ist kein Release-Keystore hinterlegt. Die Debug-APK ist nur für die Entwicklung.

In Android Studio den Ordner `android/` öffnen und Gradle synchronisieren.

## Portal-Server

`server/` ist die lokale Entwicklungsfassung des MasterDesk-ERP mit mobilem Portal und Portalzentrale (Python, FastAPI, SQLite). Die App spricht nur diesen Portal-Endpunkt an, nicht eine beliebige Website.

- ERP: `http://127.0.0.1:8765/`
- Portal: `http://127.0.0.1:8765/mobile`
- Portalzentrale: `http://127.0.0.1:8765/mobile-admin`
- Discovery: `http://127.0.0.1:8765/api/mobile/discovery` muss `"product":"MasterDesk pro"` und `"portal_api":1` liefern

Linux/macOS: `cd server && bash start.sh` (Python 3.11+). Details, Tests und Betriebsgrenzen stehen in `server/README.md`. Für ein Gerät braucht die Domain gültiges HTTPS. Ein Muster für den Reverse Proxy liegt in `Caddyfile.example`. Der Android-Client speichert nach erfolgreicher Prüfung nur die Domain, kein Passwort.

## Grenzen

„Fertig“ heißt: die Debug-APK baut, startet mit dem Standardportal und lädt nach einer kurzen HTTPS-Prüfung genau diese Adresse in der WebView. Die öffentliche Seite ist eine HTML-Präsentation, keine JSON-Schnittstelle unter `/api/mobile/discovery`. Ein Lauf auf einem echten Gerät oder Emulator steht aus. Die Seite ist sehr groß; ob ein Telefon sie flüssig darstellt, ist damit nicht belegt. Es gibt keinen Push, keine Offline-Warteschlange, keine Release-Signierung und keine Produktivfreigabe. Die fachlichen Grenzen der optionalen Portal-API beschreibt `server/README.md`.
